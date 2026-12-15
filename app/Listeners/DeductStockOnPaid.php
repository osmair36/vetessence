<?php

namespace App\Listeners;

use App\Events\InvoicePaid;
use App\Models\InventoryBatch;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\FractionalInventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DeductStockOnPaid
{
    public function __construct(?FractionalInventoryService $fractionalInventory = null)
    {
        $this->fractionalInventory = $fractionalInventory;
    }

    private ?FractionalInventoryService $fractionalInventory;

    public function handle(InvoicePaid $event): void
    {
        $invoice = $event->invoice;
        $this->fractionalInventory ??= app(FractionalInventoryService::class);
        $productItems = $invoice->items()->withoutBranch()->where('item_type', 'product')->with('product')->get();
        $hasIdempotencyCol = Schema::hasColumn('stock_movements', 'idempotency_key');

        foreach ($productItems as $item) {
            if (!$item->product || (float) $item->quantity <= 0) {
                continue;
            }

            $idempotencyKey = "invoice-paid:{$item->invoice_id}:item:{$item->id}";
            $reference = "invoice:{$item->invoice_id}:item:{$item->id}";
            $unit = $item->unit ?: ($item->product->dispensing_unit ?: $item->product->stock_unit ?: 'un');
            $hasFractionalLedger = $item->product->allows_fractional
                && InventoryBatch::where('product_id', $item->product_id)->exists();

            if ($hasFractionalLedger) {
                $movement = $this->fractionalInventory->consume($item->product, (float) $item->quantity, $unit, [
                    'reference' => $reference,
                    'reason' => $item->pricing_mode === 'fractional' ? 'fractional-sale' : 'sale',
                    'idempotency_key' => $idempotencyKey,
                    'user_id' => $item->invoice->user_id,
                ]);
                $item->update([
                    'inventory_batch_id' => $movement->inventory_batch_id,
                    'inventory_container_id' => $movement->inventory_container_id,
                ]);
                continue;
            }

            DB::transaction(function () use ($item, $idempotencyKey, $reference, $hasIdempotencyCol) {
                // Idempotência estrita: nunca realizar baixa duplicada para o mesmo item de fatura
                if ($hasIdempotencyCol && StockMovement::withoutBranch()->where('idempotency_key', $idempotencyKey)->exists()) {
                    return;
                }

                // Lock de linha no produto para prevenir race condition e estoque negativo
                $product = Product::lockForUpdate()->find($item->product_id);
                if (!$product) {
                    return;
                }

                $qty = (float) $item->quantity;
                if ((float) $product->stock < $qty) {
                    Log::warning('DeductStockOnPaid: estoque insuficiente ao confirmar pagamento; baixa ignorada para evitar saldo negativo.', [
                        'invoice_id' => $item->invoice_id,
                        'invoice_item_id' => $item->id,
                        'product_id' => $product->id,
                        'available_stock' => (float) $product->stock,
                        'requested_quantity' => $qty,
                    ]);
                    return;
                }

                $product->decrement('stock', $qty);
                $newBalance = $product->fresh()->stock;

                $movementData = [
                    'product_id' => $item->product_id,
                    'branch_id' => $item->invoice->branch_id,
                    'user_id' => $item->invoice->user_id ?: auth()->id() ?: \App\Models\User::orderBy('id')->value('id'),
                    'type' => 'out',
                    'quantity' => $qty,
                    'unit' => $item->unit,
                    'balance_after' => $newBalance,
                    'reference' => $reference,
                    'notes' => "Venda - Fatura #{$item->invoice_id}",
                ];

                if ($hasIdempotencyCol) {
                    $movementData['idempotency_key'] = $idempotencyKey;
                }

                StockMovement::create($movementData);
            });
        }
    }
}
