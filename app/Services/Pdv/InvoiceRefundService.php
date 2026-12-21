<?php

namespace App\Services\Pdv;

use App\Models\CashSession;
use App\Models\CommissionLog;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoiceRefund;
use App\Models\InvoiceRefundItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Crm\TutorAccountService;
use App\Services\FractionalInventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class InvoiceRefundService
{
    public function __construct(
        protected CashSessionService $cashSessionService,
        protected FractionalInventoryService $fractionalInventoryService,
        protected TutorAccountService $tutorAccountService,
    ) {}

    /**
     * Cancela fatura ainda não liquidada preservando histórico integral.
     */
    public function cancelPending(Invoice $invoice, User $operator, string $reason, ?string $idempotencyKey = null): InvoiceRefund
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Informe o motivo do cancelamento.']);
        }

        return DB::transaction(function () use ($invoice, $operator, $reason, $idempotencyKey) {
            $locked = Invoice::withoutBranch()->lockForUpdate()->findOrFail($invoice->id);

            if ($idempotencyKey) {
                $existing = InvoiceRefund::withoutBranch()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            if ($locked->status === 'paid' || $locked->status === 'refunded') {
                throw ValidationException::withMessages([
                    'invoice' => 'Faturas já pagas devem ser estornadas/devolvidas pelo fluxo de estorno.',
                ]);
            }

            if ($locked->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'invoice' => 'Esta fatura já está cancelada.',
                ]);
            }

            $locked->payments()
                ->withoutBranch()
                ->where('status', InvoicePayment::STATUS_PENDING)
                ->update(['status' => InvoicePayment::STATUS_CANCELLED]);

            $locked->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $operator->id,
                'cancellation_reason' => trim($reason),
            ]);

            return InvoiceRefund::create([
                'invoice_id' => $locked->id,
                'branch_id' => $locked->branch_id,
                'cash_session_id' => $locked->cash_session_id,
                'processed_by' => $operator->id,
                'type' => InvoiceRefund::TYPE_CANCEL,
                'total_refunded' => 0,
                'reason' => trim($reason),
                'restock_items' => false,
                'commission_reversed' => false,
                'fiscal_action_status' => 'not_required',
                'idempotency_key' => $idempotencyKey,
                'refunded_at' => now(),
            ]);
        });
    }

    /**
     * Estorna venda faturada/paga (total ou devolução parcial de itens),
     * reintegrando estoque, estornando comissões e lançando saída de caixa sem apagar histórico.
     */
    public function refund(Invoice $invoice, User $operator, array $options): InvoiceRefund
    {
        $reason = trim((string) ($options['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'O motivo do estorno/devolução é obrigatório.']);
        }

        $restockItems = (bool) ($options['restock_items'] ?? true);
        $requestedItems = $options['items'] ?? null; // null = estorno total
        $idempotencyKey = !empty($options['idempotency_key']) ? trim((string) $options['idempotency_key']) : null;
        $refundMethod = $options['refund_method'] ?? null;

        return DB::transaction(function () use ($invoice, $operator, $reason, $restockItems, $requestedItems, $idempotencyKey, $refundMethod) {
            $locked = Invoice::withoutBranch()->with(['items.product', 'payments'])->lockForUpdate()->findOrFail($invoice->id);

            if ($idempotencyKey) {
                $existing = InvoiceRefund::withoutBranch()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            if (!in_array($locked->status, ['paid', 'partially_paid'], true)) {
                throw ValidationException::withMessages([
                    'invoice' => 'Somente faturas pagas ou parcialmente pagas podem ser estornadas.',
                ]);
            }

            $alreadyRefundedCents = (int) round(((float) $locked->refunded_amount) * 100);
            $paidCents = (int) round($locked->paidAmount() * 100);
            $remainingRefundableCents = max(0, $paidCents - $alreadyRefundedCents);

            if ($remainingRefundableCents <= 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'O valor total pago desta fatura já foi estornado.',
                ]);
            }

            $refundItemPayloads = [];
            $isFullRefund = empty($requestedItems);

            if ($isFullRefund) {
                foreach ($locked->items as $invItem) {
                    $alreadyReturnedQty = (float) InvoiceRefundItem::where('invoice_item_id', $invItem->id)->sum('quantity');
                    $qtyLeft = round((float) $invItem->quantity - $alreadyReturnedQty, 4);
                    if ($qtyLeft <= 0) {
                        continue;
                    }
                    $refundItemPayloads[] = [
                        'invoice_item' => $invItem,
                        'quantity' => $qtyLeft,
                        'unit_price' => (float) $invItem->unit_price,
                        'total' => round($qtyLeft * (float) $invItem->unit_price, 2),
                    ];
                }
                $refundTotalCents = $remainingRefundableCents;
            } else {
                $refundTotalCents = 0;
                foreach ($requestedItems as $reqItem) {
                    $invItem = $locked->items->firstWhere('id', (int) $reqItem['invoice_item_id']);
                    if (!$invItem) {
                        throw ValidationException::withMessages(['items' => 'Item informado não pertence a esta fatura.']);
                    }
                    $qty = round((float) $reqItem['quantity'], 4);
                    $alreadyReturnedQty = (float) InvoiceRefundItem::where('invoice_item_id', $invItem->id)->sum('quantity');
                    $qtyLeft = round((float) $invItem->quantity - $alreadyReturnedQty, 4);
                    if ($qty <= 0 || $qty > $qtyLeft) {
                        throw ValidationException::withMessages([
                            'items' => "Quantidade de devolução inválida para \"{$invItem->description}\" (disponível para devolução: {$qtyLeft}).",
                        ]);
                    }
                    $lineTotalCents = (int) round($qty * (float) $invItem->unit_price * 100);
                    $refundTotalCents += $lineTotalCents;
                    $refundItemPayloads[] = [
                        'invoice_item' => $invItem,
                        'quantity' => $qty,
                        'unit_price' => (float) $invItem->unit_price,
                        'total' => round($lineTotalCents / 100, 2),
                    ];
                }
                if ($refundTotalCents > $remainingRefundableCents) {
                    $refundTotalCents = $remainingRefundableCents;
                }
            }

            $refundTotal = round($refundTotalCents / 100, 2);
            $newRefundedTotalCents = $alreadyRefundedCents + $refundTotalCents;
            $becomesFullyRefunded = $newRefundedTotalCents >= $paidCents;

            // Determinar ação fiscal necessária (sem apagar histórico fiscal)
            $hasFiscalDoc = ($locked->nfe_status && $locked->nfe_status !== 'none')
                || ($locked->nfse_status && $locked->nfse_status !== 'none');

            $activeSession = $this->cashSessionService->getActiveSessionForOperator($operator, $locked->branch_id);

            $refund = InvoiceRefund::create([
                'invoice_id' => $locked->id,
                'branch_id' => $locked->branch_id,
                'cash_session_id' => $activeSession?->id ?? $locked->cash_session_id,
                'processed_by' => $operator->id,
                'type' => $isFullRefund ? InvoiceRefund::TYPE_REFUND : InvoiceRefund::TYPE_RETURN,
                'total_refunded' => $refundTotal,
                'reason' => $reason,
                'restock_items' => $restockItems,
                'commission_reversed' => false,
                'fiscal_action_status' => $hasFiscalDoc ? 'pending_cancellation' : 'not_required',
                'fiscal_notes' => $hasFiscalDoc
                    ? 'Nota fiscal emitida para esta venda. Verifique o prazo legal e acione o cancelamento ou nota de devolução junto ao provedor fiscal.'
                    : null,
                'idempotency_key' => $idempotencyKey,
                'refunded_at' => now(),
            ]);

            $hasIdempotencyCol = Schema::hasColumn('stock_movements', 'idempotency_key');

            foreach ($refundItemPayloads as $row) {
                $invItem = $row['invoice_item'];
                $restocked = false;

                if ($restockItems && $invItem->item_type === 'product' && $invItem->product) {
                    $restocked = $this->restockInvoiceItem($invItem, $row['quantity'], $refund, $operator, $hasIdempotencyCol);
                }

                InvoiceRefundItem::create([
                    'invoice_refund_id' => $refund->id,
                    'invoice_item_id' => $invItem->id,
                    'product_id' => $invItem->product_id,
                    'quantity' => $row['quantity'],
                    'unit_price' => $row['unit_price'],
                    'total' => $row['total'],
                    'restocked' => $restocked,
                ]);
            }

            // Estorno de comissões (preservando histórico — marca como 'reversed')
            $commissionReversed = $this->reverseCommissions($locked, $refundItemPayloads, $becomesFullyRefunded, $operator, $reason);
            if ($commissionReversed) {
                $refund->update(['commission_reversed' => true]);
            }

            // Atualizar pagamentos se estorno total
            if ($becomesFullyRefunded) {
                $locked->payments()
                    ->withoutBranch()
                    ->where('status', InvoicePayment::STATUS_CONFIRMED)
                    ->update(['status' => InvoicePayment::STATUS_REFUNDED]);
            }

            // Movimentação de reembolso: crédito em conta-corrente do tutor OU saída do caixa
            if ($refundMethod === InvoicePayment::METHOD_TUTOR_CREDIT && $refundTotal > 0) {
                if (!$locked->tutor) {
                    throw ValidationException::withMessages([
                        'refund_method' => 'Não é possível converter o estorno em crédito pois a fatura não possui tutor vinculado.',
                    ]);
                }
                $this->tutorAccountService->recordRefundCredit(
                    $locked->tutor,
                    $refundTotal,
                    $locked,
                    $refund,
                    $operator,
                    "refund-credit:{$refund->id}"
                );
            } elseif ($activeSession && $refundTotal > 0) {
                $method = $refundMethod ?: ($locked->payments->first()?->method ?? $locked->payment_method ?? InvoicePayment::METHOD_CASH);
                if ($method === 'mixed') {
                    $method = InvoicePayment::METHOD_CASH;
                }
                $this->cashSessionService->recordRefundOut($activeSession, $locked, $refund, $refundTotal, $method, $operator);
            }

            // Atualizar fatura mantendo registro histórico
            $locked->update([
                'refunded_amount' => round($newRefundedTotalCents / 100, 2),
                'status' => $becomesFullyRefunded ? 'refunded' : $locked->status,
                'cancelled_at' => $becomesFullyRefunded ? now() : $locked->cancelled_at,
                'cancelled_by' => $becomesFullyRefunded ? $operator->id : $locked->cancelled_by,
                'cancellation_reason' => $becomesFullyRefunded ? $reason : $locked->cancellation_reason,
            ]);

            return $refund->fresh(['items', 'invoice']);
        });
    }

    private function restockInvoiceItem($invItem, float $qty, InvoiceRefund $refund, User $operator, bool $hasIdempotencyCol): bool
    {
        $key = "invoice-refund:{$refund->id}:item:{$invItem->id}";
        if ($hasIdempotencyCol && StockMovement::withoutBranch()->where('idempotency_key', $key)->exists()) {
            return true;
        }

        if ($invItem->inventory_batch_id && $invItem->product->allows_fractional) {
            $batch = $invItem->inventoryBatch;
            if ($batch) {
                $unit = $invItem->unit ?: ($invItem->product->dispensing_unit ?: $invItem->product->stock_unit ?: 'un');
                $this->fractionalInventoryService->return($batch, $qty, $unit, [
                    'reference' => "refund:{$refund->id}:invoice:{$invItem->invoice_id}",
                    'reason' => 'sale-return',
                    'idempotency_key' => $key,
                    'user_id' => $operator->id,
                    'container' => $invItem->inventoryContainer,
                ]);
                return true;
            }
        }

        $product = Product::lockForUpdate()->find($invItem->product_id);
        if (!$product) {
            return false;
        }

        $product->increment('stock', $qty);
        $newBalance = $product->fresh()->stock;

        $movementData = [
            'product_id' => $product->id,
            'branch_id' => $refund->branch_id,
            'user_id' => $operator->id,
            'type' => 'in',
            'quantity' => $qty,
            'unit' => $invItem->unit ?: ($product->stock_unit ?: 'un'),
            'balance_after' => $newBalance,
            'reference' => "refund:{$refund->id}:invoice:{$invItem->invoice_id}",
            'notes' => "Devolução / Estorno Fatura #{$invItem->invoice_id} — {$refund->reason}",
        ];

        if ($hasIdempotencyCol) {
            $movementData['idempotency_key'] = $key;
        }

        StockMovement::create($movementData);

        return true;
    }

    private function reverseCommissions(Invoice $invoice, array $refundItemPayloads, bool $isFullRefund, User $operator, string $reason): bool
    {
        $query = CommissionLog::where('invoice_id', $invoice->id)
            ->where('status', '!=', 'reversed');

        if (!$isFullRefund) {
            $itemIds = collect($refundItemPayloads)->pluck('invoice_item.id')->filter()->all();
            if (!empty($itemIds)) {
                $query->whereIn('invoice_item_id', $itemIds);
            } else {
                return false;
            }
        }

        $affected = $query->update([
            'status' => 'reversed',
            'reversed_at' => now(),
            'reversed_by' => $operator->id,
            'reversal_reason' => mb_substr($reason, 0, 250),
        ]);

        return $affected > 0;
    }
}
