<?php

namespace App\Services\Pricing;

use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BulkPriceAdjustmentService
{
    /**
     * Simula reajuste em lote sem alterar o banco de dados.
     */
    public function simulate(array $criteria): array
    {
        $targetType = (string) ($criteria['target_type'] ?? 'products'); // products | services
        $categoryId = !empty($criteria['category_id']) ? (int) $criteria['category_id'] : null;
        $onlyActive = array_key_exists('only_active', $criteria) ? (bool) $criteria['only_active'] : true;
        $mode = (string) ($criteria['adjustment_mode'] ?? 'percent'); // percent | fixed
        $value = (float) ($criteria['adjustment_value'] ?? 0);
        $rounding = (string) ($criteria['rounding'] ?? 'none'); // none | 0.05 | 0.10 | 0.90 | 0.99

        if (!in_array($targetType, ['products', 'services'], true)) {
            throw ValidationException::withMessages(['target_type' => 'Tipo de alvo inválido para reajuste em lote.']);
        }
        if (!in_array($mode, ['percent', 'fixed'], true)) {
            throw ValidationException::withMessages(['adjustment_mode' => 'Modo de reajuste inválido.']);
        }
        if ($value == 0.0) {
            throw ValidationException::withMessages(['adjustment_value' => 'Informe um percentual ou valor de reajuste diferente de zero.']);
        }

        if ($targetType === 'products') {
            $query = Product::query()->with('category:id,name')->orderBy('name');
            if ($onlyActive) {
                $query->where('is_active', true);
            }
            if ($categoryId) {
                $query->where('category_id', $categoryId);
            }
            $records = $query->get();
            $priceField = 'sale_price';
            $itemType = 'product';
        } else {
            $query = Service::query()->with('category:id,name')->orderBy('name');
            if ($onlyActive) {
                $query->where('is_active', true);
            }
            if ($categoryId) {
                $query->where('category_id', $categoryId);
            }
            $records = $query->get();
            $priceField = 'price';
            $itemType = 'service';
        }

        $preview = [];
        $changedCount = 0;

        foreach ($records as $record) {
            $oldPrice = round((float) ($record->{$priceField} ?? 0), 2);
            $rawNew = $mode === 'percent'
                ? $oldPrice * (1 + ($value / 100))
                : $oldPrice + $value;

            $newPrice = $this->applyRounding(max(0.0, $rawNew), $rounding);
            $deltaAmount = round($newPrice - $oldPrice, 2);
            $deltaPercent = $oldPrice > 0 ? round(($deltaAmount / $oldPrice) * 100, 2) : null;

            if ($deltaAmount != 0.0) {
                $changedCount++;
            }

            $preview[] = [
                'item_type' => $itemType,
                'item_id' => $record->id,
                'name' => $record->name,
                'category' => $record->category?->name ?? '—',
                'field' => $priceField,
                'old_price' => $oldPrice,
                'new_price' => $newPrice,
                'delta_amount' => $deltaAmount,
                'delta_percent' => $deltaPercent,
            ];
        }

        return [
            'criteria' => [
                'target_type' => $targetType,
                'category_id' => $categoryId,
                'only_active' => $onlyActive,
                'adjustment_mode' => $mode,
                'adjustment_value' => $value,
                'rounding' => $rounding,
            ],
            'total_items' => count($preview),
            'changed_items' => $changedCount,
            'items' => $preview,
        ];
    }

    /**
     * Aplica o reajuste em lote dentro de transação e grava PriceHistory imutável para cada item alterado.
     */
    public function apply(array $criteria, User $operator, string $reason, ?int $branchId = null): array
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Informe a justificativa obrigatória para o reajuste em lote.']);
        }

        $simulation = $this->simulate($criteria);
        $batchUuid = (string) Str::uuid();
        $appliedCount = 0;

        DB::transaction(function () use ($simulation, $operator, $reason, $branchId, $batchUuid, &$appliedCount) {
            $now = now();

            foreach ($simulation['items'] as $row) {
                if ((float) $row['delta_amount'] === 0.0) {
                    continue;
                }

                if ($row['item_type'] === 'product') {
                    $model = Product::where('id', $row['item_id'])->lockForUpdate()->first();
                    if (!$model) {
                        continue;
                    }
                    $actualOld = round((float) $model->sale_price, 2);
                    $model->update(['sale_price' => $row['new_price']]);
                } else {
                    $model = Service::where('id', $row['item_id'])->lockForUpdate()->first();
                    if (!$model) {
                        continue;
                    }
                    $actualOld = round((float) $model->price, 2);
                    $model->update(['price' => $row['new_price']]);
                }

                $deltaPct = $actualOld > 0 ? round((($row['new_price'] - $actualOld) / $actualOld) * 100, 2) : null;

                PriceHistory::create([
                    'branch_id' => $branchId ?? $operator->branch_id,
                    'batch_uuid' => $batchUuid,
                    'item_type' => $row['item_type'],
                    'item_id' => $row['item_id'],
                    'item_name' => $row['name'],
                    'field_changed' => $row['field'],
                    'old_price' => $actualOld,
                    'new_price' => $row['new_price'],
                    'delta_percent' => $deltaPct,
                    'reason' => trim($reason),
                    'changed_by' => $operator->id,
                    'changed_at' => $now,
                ]);

                $appliedCount++;
            }
        });

        return [
            'batch_uuid' => $batchUuid,
            'applied_count' => $appliedCount,
            'total_evaluated' => $simulation['total_items'],
        ];
    }

    private function applyRounding(float $price, string $rounding): float
    {
        $price = max(0.0, $price);

        return match ($rounding) {
            '0.05' => round($price * 20) / 20,
            '0.10' => round($price, 1),
            '0.90' => $price >= 1 ? floor($price) + 0.90 : round($price, 2),
            '0.99' => $price >= 1 ? floor($price) + 0.99 : round($price, 2),
            default => round($price, 2),
        };
    }
}
