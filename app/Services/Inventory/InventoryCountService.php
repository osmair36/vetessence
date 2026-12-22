<?php

namespace App\Services\Inventory;

use App\Models\InventoryCount;
use App\Models\InventoryCountItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class InventoryCountService
{
    public function startCount(User $operator, array $params, ?int $branchId = null): InventoryCount
    {
        $scope = (string) ($params['scope'] ?? 'full'); // full|partial|category
        $categoryId = !empty($params['category_id']) ? (int) $params['category_id'] : null;

        if (!in_array($scope, ['full', 'partial', 'category'], true)) {
            throw ValidationException::withMessages(['scope' => 'Escopo de inventário inválido.']);
        }
        if ($scope === 'category' && !$categoryId) {
            throw ValidationException::withMessages(['category_id' => 'Selecione uma categoria para inventário por categoria.']);
        }

        return DB::transaction(function () use ($operator, $params, $branchId, $scope, $categoryId) {
            $count = InventoryCount::create([
                'count_number' => InventoryCount::generateNumber(),
                'branch_id' => $branchId ?? $operator->branch_id,
                'category_id' => $categoryId,
                'scope' => $scope,
                'status' => InventoryCount::STATUS_IN_PROGRESS,
                'started_by' => $operator->id,
                'started_at' => now(),
                'notes' => !empty($params['notes']) ? trim((string) $params['notes']) : null,
            ]);

            if ($scope !== 'partial') {
                $productsQuery = Product::where('is_active', true)->orderBy('name');
                if ($scope === 'category' && $categoryId) {
                    $productsQuery->where('category_id', $categoryId);
                }

                $productsQuery->chunk(200, function ($products) use ($count) {
                    foreach ($products as $product) {
                        InventoryCountItem::create([
                            'inventory_count_id' => $count->id,
                            'product_id' => $product->id,
                            'expected_quantity' => (float) $product->stock,
                            'counted_quantity' => null,
                            'divergence' => 0,
                            'unit_cost' => (float) ($product->cost_price ?? 0),
                            'divergence_value' => 0,
                        ]);
                    }
                });
            }

            return $count->fresh(['items.product']);
        });
    }

    public function recordItemCount(
        InventoryCount $count,
        Product $product,
        float $quantity,
        User $operator,
        bool $increment = false,
        ?string $notes = null
    ): InventoryCountItem {
        if ($count->status !== InventoryCount::STATUS_IN_PROGRESS) {
            throw ValidationException::withMessages(['status' => 'Esta sessão de inventário não está aberta para contagem.']);
        }
        if ($quantity < 0) {
            throw ValidationException::withMessages(['counted_quantity' => 'A quantidade contada não pode ser negativa.']);
        }

        return DB::transaction(function () use ($count, $product, $quantity, $operator, $increment, $notes) {
            $item = InventoryCountItem::where('inventory_count_id', $count->id)
                ->where('product_id', $product->id)
                ->whereNull('inventory_batch_id')
                ->lockForUpdate()
                ->first();

            if (!$item) {
                $item = InventoryCountItem::create([
                    'inventory_count_id' => $count->id,
                    'product_id' => $product->id,
                    'expected_quantity' => (float) $product->stock,
                    'counted_quantity' => 0,
                    'divergence' => 0,
                    'unit_cost' => (float) ($product->cost_price ?? 0),
                    'divergence_value' => 0,
                ]);
            }

            $newCounted = $increment
                ? round((float) ($item->counted_quantity ?? 0) + $quantity, 4)
                : round($quantity, 4);

            $divergence = round($newCounted - (float) $item->expected_quantity, 4);
            $divValue = round($divergence * (float) $item->unit_cost, 2);

            $item->update([
                'counted_quantity' => $newCounted,
                'divergence' => $divergence,
                'divergence_value' => $divValue,
                'counted_by' => $operator->id,
                'counted_at' => now(),
                'notes' => $notes !== null ? trim($notes) : $item->notes,
            ]);

            return $item->fresh('product');
        });
    }

    public function submitForApproval(InventoryCount $count): InventoryCount
    {
        if ($count->status !== InventoryCount::STATUS_IN_PROGRESS) {
            throw ValidationException::withMessages(['status' => 'Apenas inventários em contagem podem ser enviados para aprovação.']);
        }

        $countedItems = $count->items()->whereNotNull('counted_quantity')->count();
        if ($countedItems === 0) {
            throw ValidationException::withMessages(['items' => 'Registre a contagem física de pelo menos um produto antes de enviar para aprovação.']);
        }

        $count->update([
            'status' => InventoryCount::STATUS_AWAITING_APPROVAL,
            'submitted_at' => now(),
        ]);

        return $count->fresh();
    }

    /**
     * Aprova o inventário físico (exige permissão inventory-counts.approve) e aplica
     * todas as divergências via StockMovement auditável e idempotente.
     */
    public function approveAndApply(InventoryCount $count, User $approver, ?string $approvalNotes = null): array
    {
        if (!Gate::forUser($approver)->allows('inventory-counts.approve')) {
            throw ValidationException::withMessages(['approval' => 'Operador sem permissão para aprovar ajustes de inventário (inventory-counts.approve).']);
        }

        if (!in_array($count->status, [InventoryCount::STATUS_IN_PROGRESS, InventoryCount::STATUS_AWAITING_APPROVAL], true)) {
            throw ValidationException::withMessages(['status' => 'Este inventário já foi finalizado ou cancelado.']);
        }

        $hasIdempotencyCol = Schema::hasColumn('stock_movements', 'idempotency_key');
        $adjustmentsCreated = 0;

        DB::transaction(function () use ($count, $approver, $approvalNotes, $hasIdempotencyCol, &$adjustmentsCreated) {
            $lockedCount = InventoryCount::where('id', $count->id)->lockForUpdate()->firstOrFail();
            if ($lockedCount->status === InventoryCount::STATUS_APPROVED) {
                return;
            }

            $items = $lockedCount->items()->whereNotNull('counted_quantity')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Nenhum item contado para aplicar.']);
            }

            foreach ($items as $item) {
                $product = Product::where('id', $item->product_id)->lockForUpdate()->first();
                if (!$product) {
                    continue;
                }

                $currentStock = round((float) $product->stock, 4);
                $targetStock = round((float) $item->counted_quantity, 4);
                $delta = round($targetStock - $currentStock, 4);

                if (abs($delta) < 0.0001) {
                    continue;
                }

                $idemKey = "inv-count:{$lockedCount->id}:item:{$item->id}";
                if ($hasIdempotencyCol && StockMovement::withoutBranch()->where('idempotency_key', $idemKey)->exists()) {
                    continue;
                }

                $directionLabel = $delta > 0 ? 'Sobra (+)' : 'Falta (-)';
                $movementData = [
                    'product_id' => $product->id,
                    'type' => 'adjustment',
                    'quantity' => abs($delta),
                    'branch_id' => $lockedCount->branch_id ?? $approver->branch_id,
                    'user_id' => $approver->id,
                    'balance_after' => $targetStock,
                    'notes' => sprintf(
                        'Inventário %s — %s %.2f (sistema %.2f → físico %.2f)%s',
                        $lockedCount->count_number,
                        $directionLabel,
                        abs($delta),
                        $currentStock,
                        $targetStock,
                        $approvalNotes ? " | {$approvalNotes}" : ''
                    ),
                ];
                if ($hasIdempotencyCol) {
                    $movementData['idempotency_key'] = $idemKey;
                }

                $movement = StockMovement::create($movementData);
                $product->update(['stock' => $targetStock]);

                $item->update([
                    'divergence' => $delta,
                    'divergence_value' => round($delta * (float) $item->unit_cost, 2),
                    'stock_movement_id' => $movement->id,
                ]);

                $adjustmentsCreated++;
            }

            $lockedCount->update([
                'status' => InventoryCount::STATUS_APPROVED,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'approval_notes' => $approvalNotes ? trim($approvalNotes) : null,
            ]);
        });

        return [
            'count' => $count->fresh(['items.product', 'approver']),
            'adjustments_created' => $adjustmentsCreated,
        ];
    }
}
