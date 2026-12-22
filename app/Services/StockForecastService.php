<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockForecastService
{
    public function calculateAvgDailyConsumption(Product $product, int $days = 30): float
    {
        $since = now()->subDays($days);
        // Inclui 'out' (gravado por vendas/PDV/fracionamento/vacinas) além de exit/loss/transfer_out
        $exits = StockMovement::where('product_id', $product->id)
            ->whereIn('type', ['out', 'exit', 'loss', 'transfer_out'])
            ->where('created_at', '>=', $since)
            ->sum('quantity');

        return $days > 0 ? round((float) $exits / $days, 4) : 0.0;
    }

    public function updateReorderPoint(Product $product): void
    {
        $avgDaily = $this->calculateAvgDailyConsumption($product);
        $leadTime = (int) ($product->supplier?->lead_time_days ?? 0);
        $safetyStock = (float) ($product->safety_stock ?: $product->min_stock ?: 0);
        $reorderPoint = ($avgDaily * $leadTime) + $safetyStock;

        $product->update([
            'avg_daily_consumption' => $avgDaily,
            'reorder_point' => round($reorderPoint, 2),
            'last_consumption_calculated_at' => now(),
        ]);
    }

    public function suggestPurchaseOrder(?Branch $branch = null): Collection
    {
        // Considera produtos onde estoque <= reorder_point OU estoque <= min_stock (quando min_stock > 0)
        $query = Product::with('supplier')
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where(fn ($r) => $r->where('reorder_point', '>', 0)->whereColumn('stock', '<=', 'reorder_point'))
                    ->orWhere(fn ($m) => $m->where('min_stock', '>', 0)->whereColumn('stock', '<=', 'min_stock'));
            });

        if ($branch) {
            $query->whereHas('movements', fn ($q) => $q->where('branch_id', $branch->id));
        }

        $products = $query->get();
        if ($products->isEmpty()) {
            return collect();
        }

        $productIds = $products->pluck('id')->all();

        // Desconta quantidades já em pedidos de compra abertos (draft ou ordered)
        $pendingPoQty = DB::table('purchase_order_items')
            ->join('purchase_orders', 'purchase_order_items.purchase_order_id', '=', 'purchase_orders.id')
            ->whereIn('purchase_orders.status', ['draft', 'ordered'])
            ->whereIn('purchase_order_items.product_id', $productIds)
            ->selectRaw('purchase_order_items.product_id, SUM(purchase_order_items.quantity) as pending_qty')
            ->groupBy('purchase_order_items.product_id')
            ->pluck('pending_qty', 'product_id');

        // Conta lotes prestes a vencer (próximos 30 dias) por produto
        $expiringBatches = InventoryBatch::query()
            ->whereIn('product_id', $productIds)
            ->where('quantity_available', '>', 0)
            ->whereNotNull('expiration_date')
            ->whereDate('expiration_date', '<=', now()->addDays(30)->toDateString())
            ->selectRaw('product_id, COUNT(*) as batches_count, SUM(quantity_available) as expiring_qty')
            ->groupBy('product_id')
            ->get()
            ->keyBy('product_id');

        return $products->map(function (Product $product) use ($pendingPoQty, $expiringBatches) {
            $leadTime = (int) ($product->supplier?->lead_time_days ?? 0);
            $effectivePoint = max((float) ($product->reorder_point ?? 0), (float) ($product->min_stock ?? 0));
            $targetStock = max($effectivePoint, (float) ($product->max_stock ?? 0));
            $inOpenOrders = (float) ($pendingPoQty[$product->id] ?? 0);
            $suggestedQty = max(0, (int) ceil($targetStock - (float) $product->stock - $inOpenOrders));
            $expInfo = $expiringBatches->get($product->id);

            return (object) [
                'product' => $product,
                'supplier' => $product->supplier,
                'current_stock' => (float) $product->stock,
                'min_stock' => (float) ($product->min_stock ?? 0),
                'avg_daily_consumption' => (float) ($product->avg_daily_consumption ?? 0),
                'reorder_point' => $effectivePoint,
                'lead_time_days' => $leadTime,
                'pending_po_quantity' => $inOpenOrders,
                'expiring_batches_count' => (int) ($expInfo->batches_count ?? 0),
                'expiring_batches_qty' => (float) ($expInfo->expiring_qty ?? 0),
                'suggested_quantity' => $suggestedQty,
            ];
        })->filter(fn ($item) => $item->suggested_quantity > 0)
            ->sortByDesc(fn ($item) => $item->suggested_quantity)
            ->values();
    }

    /**
     * Converte sugestões selecionadas em Pedido(s) de Compra (draft) agrupados por fornecedor.
     */
    public function convertToPurchaseOrders(array $items, User $operator, ?int $branchId = null, ?int $fallbackSupplierId = null): Collection
    {
        $resolvedItems = [];
        foreach ($items as $row) {
            $product = Product::with('supplier')->findOrFail((int) $row['product_id']);
            $qty = round((float) $row['quantity'], 2);
            if ($qty <= 0) {
                continue;
            }
            $supplierId = $product->supplier_id ?: $fallbackSupplierId ?: Supplier::where('is_active', true)->value('id');
            if (!$supplierId) {
                throw ValidationException::withMessages([
                    'supplier_id' => "Produto \"{$product->name}\" não possui fornecedor vinculado e nenhum fornecedor padrão foi encontrado.",
                ]);
            }
            $resolvedItems[$supplierId][] = [
                'product' => $product,
                'quantity' => $qty,
                'unit_price' => round((float) ($product->cost_price ?? 0), 2),
            ];
        }

        if (empty($resolvedItems)) {
            throw ValidationException::withMessages(['items' => 'Selecione ao menos um produto com quantidade válida para gerar pedido.']);
        }

        return DB::transaction(function () use ($resolvedItems, $operator, $branchId) {
            $created = collect();

            foreach ($resolvedItems as $supplierId => $groupItems) {
                $total = collect($groupItems)->sum(fn ($i) => round($i['quantity'] * $i['unit_price'], 2));
                $order = PurchaseOrder::create([
                    'order_number' => PurchaseOrder::generateNumber(),
                    'supplier_id' => $supplierId,
                    'requested_by' => $operator->id,
                    'status' => 'draft',
                    'total' => $total,
                    'notes' => 'Gerado automaticamente a partir da Sugestão de Reposição',
                    'branch_id' => $branchId ?? $operator->branch_id,
                ]);

                foreach ($groupItems as $g) {
                    PurchaseOrderItem::create([
                        'purchase_order_id' => $order->id,
                        'product_id' => $g['product']->id,
                        'quantity' => $g['quantity'],
                        'unit_price' => $g['unit_price'],
                    ]);
                }

                $created->push($order->fresh('items'));
            }

            return $created;
        });
    }

    public function expiringProducts(int $days = 30, ?Branch $branch = null): Collection
    {
        $query = Product::with('supplier')->expiringSoon($days)->where('is_active', true);

        if ($branch) {
            $query->whereHas('movements', fn ($q) => $q->where('branch_id', $branch->id));
        }

        return $query->get()->map(function (Product $product) {
            $daysToExpiry = now()->diffInDays($product->expiration_date, false);
            $totalValue = $product->stock * $product->cost_price;

            return (object) [
                'product' => $product,
                'days_to_expiry' => (int) $daysToExpiry,
                'total_value' => $totalValue,
                'batch_number' => $product->batch_number,
            ];
        })->sortBy('days_to_expiry')->values();
    }

    public function recalculateAll(): array
    {
        $count = 0;
        Product::where('is_active', true)->chunk(100, function ($products) use (&$count) {
            foreach ($products as $product) {
                $this->updateReorderPoint($product);
                $count++;
            }
        });
        return ['updated' => $count];
    }
}
