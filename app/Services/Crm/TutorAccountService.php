<?php

namespace App\Services\Crm;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoiceRefund;
use App\Models\Tutor;
use App\Models\TutorAccountEntry;
use App\Models\User;
use App\Services\BranchContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TutorAccountService
{
    public function getBalanceCents(Tutor $tutor, ?int $branchId = null): int
    {
        $query = TutorAccountEntry::query()->where('tutor_id', $tutor->id);
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $this->toCents((float) $query->sum('signed_amount'));
    }

    public function getBalance(Tutor $tutor, ?int $branchId = null): float
    {
        return $this->fromCents($this->getBalanceCents($tutor, $branchId));
    }

    public function getAvailableCreditCents(Tutor $tutor, ?int $branchId = null): int
    {
        return max(0, $this->getBalanceCents($tutor, $branchId));
    }

    public function getSummary(Tutor $tutor, ?int $branchId = null): array
    {
        $entriesQuery = TutorAccountEntry::query()->where('tutor_id', $tutor->id);
        if ($branchId !== null) {
            $entriesQuery->where('branch_id', $branchId);
        }

        $balanceCents = $this->toCents((float) (clone $entriesQuery)->sum('signed_amount'));
        $totalCreditsCents = $this->toCents((float) (clone $entriesQuery)->where('direction', TutorAccountEntry::DIRECTION_CREDIT)->sum('amount'));
        $totalDebitsCents = $this->toCents((float) (clone $entriesQuery)->where('direction', TutorAccountEntry::DIRECTION_DEBIT)->sum('amount'));
        $entriesCount = (clone $entriesQuery)->count();

        $openInvoicesQuery = Invoice::withoutBranch()
            ->where('tutor_id', $tutor->id)
            ->whereIn('status', ['pending', 'partially_paid', 'overdue']);
        if ($branchId !== null) {
            $openInvoicesQuery->where('branch_id', $branchId);
        }

        $openInvoices = $openInvoicesQuery->with('payments')->get();
        $openInvoicesCents = 0;
        foreach ($openInvoices as $inv) {
            $paid = $inv->payments->where('status', InvoicePayment::STATUS_CONFIRMED)->sum('amount');
            $remaining = max(0, $this->toCents((float) $inv->total) - $this->toCents((float) $paid));
            $openInvoicesCents += $remaining;
        }

        $creditAvailableCents = max(0, $balanceCents);
        $debitOwedCents = max(0, -$balanceCents);

        return [
            'balance' => $this->fromCents($balanceCents),
            'balance_cents' => $balanceCents,
            'available_credit' => $this->fromCents($creditAvailableCents),
            'available_credit_cents' => $creditAvailableCents,
            'debit_owed' => $this->fromCents($debitOwedCents),
            'debit_owed_cents' => $debitOwedCents,
            'total_credits' => $this->fromCents($totalCreditsCents),
            'total_debits' => $this->fromCents($totalDebitsCents),
            'entries_count' => $entriesCount,
            'open_invoices_count' => $openInvoices->count(),
            'open_invoices_amount' => $this->fromCents($openInvoicesCents),
            'net_position' => $this->fromCents($balanceCents - $openInvoicesCents),
        ];
    }

    public function depositCredit(
        Tutor $tutor,
        float $amount,
        string $paymentMethod,
        User $operator,
        ?string $description = null,
        ?string $justification = null,
        ?CashSession $cashSession = null,
        ?string $idempotencyKey = null,
        ?int $branchId = null
    ): TutorAccountEntry {
        $amountCents = $this->toCents($amount);
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Informe um valor de crédito maior que zero.']);
        }

        $resolvedBranchId = $this->resolveBranchId($operator, $branchId);

        return $this->runLocked($tutor, $idempotencyKey, function () use (
            $tutor, $amountCents, $paymentMethod, $operator, $description, $justification, $cashSession, $idempotencyKey, $resolvedBranchId
        ) {
            $currentCents = $this->getBalanceCents($tutor, $resolvedBranchId);
            $newBalanceCents = $currentCents + $amountCents;

            $entry = TutorAccountEntry::create([
                'tutor_id' => $tutor->id,
                'branch_id' => $resolvedBranchId,
                'cash_session_id' => $cashSession?->id,
                'user_id' => $operator->id,
                'type' => TutorAccountEntry::TYPE_CREDIT_DEPOSIT,
                'direction' => TutorAccountEntry::DIRECTION_CREDIT,
                'amount' => $this->fromCents($amountCents),
                'signed_amount' => $this->fromCents($amountCents),
                'balance_after' => $this->fromCents($newBalanceCents),
                'payment_method' => $paymentMethod,
                'description' => $description ?: 'Crédito antecipado em conta-corrente',
                'justification' => $justification,
                'idempotency_key' => $idempotencyKey,
                'occurred_at' => now(),
            ]);

            if ($cashSession && $cashSession->isOpen()) {
                $this->recordCashMovementIfApplicable(
                    $cashSession,
                    $operator,
                    $paymentMethod,
                    $this->fromCents($amountCents),
                    "Crédito conta-corrente — {$tutor->name}",
                    $justification,
                    $idempotencyKey ? "{$idempotencyKey}:cash" : null
                );
            }

            return $entry;
        });
    }

    public function consumeCredit(
        Tutor $tutor,
        float $amount,
        User $operator,
        ?Invoice $invoice = null,
        ?InvoicePayment $payment = null,
        ?string $description = null,
        ?string $idempotencyKey = null,
        ?int $branchId = null
    ): TutorAccountEntry {
        $amountCents = $this->toCents($amount);
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Valor de uso de crédito inválido.']);
        }

        $resolvedBranchId = $this->resolveBranchId($operator, $branchId ?? $invoice?->branch_id);

        return $this->runLocked($tutor, $idempotencyKey, function () use (
            $tutor, $amountCents, $operator, $invoice, $payment, $description, $idempotencyKey, $resolvedBranchId
        ) {
            $availableCents = $this->getAvailableCreditCents($tutor, $resolvedBranchId);
            if ($amountCents > $availableCents) {
                throw ValidationException::withMessages([
                    'payments' => sprintf(
                        'Crédito insuficiente na conta-corrente do tutor. Disponível: R$ %s; solicitado: R$ %s.',
                        number_format($this->fromCents($availableCents), 2, ',', '.'),
                        number_format($this->fromCents($amountCents), 2, ',', '.')
                    ),
                ]);
            }

            $currentCents = $this->getBalanceCents($tutor, $resolvedBranchId);
            $newBalanceCents = $currentCents - $amountCents;

            return TutorAccountEntry::create([
                'tutor_id' => $tutor->id,
                'branch_id' => $resolvedBranchId,
                'pet_id' => $invoice?->pet_id,
                'invoice_id' => $invoice?->id,
                'invoice_payment_id' => $payment?->id,
                'cash_session_id' => $payment?->cash_session_id ?? $invoice?->cash_session_id,
                'user_id' => $operator->id,
                'type' => TutorAccountEntry::TYPE_CREDIT_USE,
                'direction' => TutorAccountEntry::DIRECTION_DEBIT,
                'amount' => $this->fromCents($amountCents),
                'signed_amount' => -$this->fromCents($amountCents),
                'balance_after' => $this->fromCents($newBalanceCents),
                'payment_method' => InvoicePayment::METHOD_TUTOR_CREDIT,
                'description' => $description ?: ($invoice ? "Uso de crédito na fatura {$invoice->invoice_number}" : 'Uso de crédito em conta-corrente'),
                'idempotency_key' => $idempotencyKey,
                'occurred_at' => now(),
            ]);
        });
    }

    public function authorizeDebit(
        Tutor $tutor,
        float $amount,
        User $operator,
        string $justification,
        ?Invoice $invoice = null,
        ?InvoicePayment $payment = null,
        ?string $description = null,
        ?string $idempotencyKey = null,
        ?int $branchId = null
    ): TutorAccountEntry {
        $amountCents = $this->toCents($amount);
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Informe um valor de débito maior que zero.']);
        }
        if (trim($justification) === '') {
            throw ValidationException::withMessages(['justification' => 'Informe a justificativa para autorização do débito em conta-corrente.']);
        }
        if (!$operator->can('tutor-account.debit')) {
            throw ValidationException::withMessages(['payments' => 'Operador sem permissão para autorizar débito em conta-corrente (tutor-account.debit).']);
        }

        $resolvedBranchId = $this->resolveBranchId($operator, $branchId ?? $invoice?->branch_id);

        return $this->runLocked($tutor, $idempotencyKey, function () use (
            $tutor, $amountCents, $operator, $justification, $invoice, $payment, $description, $idempotencyKey, $resolvedBranchId
        ) {
            $currentCents = $this->getBalanceCents($tutor, $resolvedBranchId);
            $newBalanceCents = $currentCents - $amountCents;

            return TutorAccountEntry::create([
                'tutor_id' => $tutor->id,
                'branch_id' => $resolvedBranchId,
                'pet_id' => $invoice?->pet_id,
                'invoice_id' => $invoice?->id,
                'invoice_payment_id' => $payment?->id,
                'cash_session_id' => $payment?->cash_session_id ?? $invoice?->cash_session_id,
                'user_id' => $operator->id,
                'authorized_by' => $operator->id,
                'type' => TutorAccountEntry::TYPE_AUTHORIZED_DEBIT,
                'direction' => TutorAccountEntry::DIRECTION_DEBIT,
                'amount' => $this->fromCents($amountCents),
                'signed_amount' => -$this->fromCents($amountCents),
                'balance_after' => $this->fromCents($newBalanceCents),
                'payment_method' => InvoicePayment::METHOD_TUTOR_ACCOUNT_DEBIT,
                'description' => $description ?: ($invoice ? "Débito autorizado — fatura {$invoice->invoice_number}" : 'Débito autorizado em conta-corrente'),
                'justification' => trim($justification),
                'idempotency_key' => $idempotencyKey,
                'occurred_at' => now(),
            ]);
        });
    }

    public function settleDebit(
        Tutor $tutor,
        float $amount,
        string $paymentMethod,
        User $operator,
        ?string $description = null,
        ?string $justification = null,
        ?CashSession $cashSession = null,
        ?string $idempotencyKey = null,
        ?int $branchId = null
    ): TutorAccountEntry {
        $amountCents = $this->toCents($amount);
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Informe um valor de quitação maior que zero.']);
        }

        $resolvedBranchId = $this->resolveBranchId($operator, $branchId);

        return $this->runLocked($tutor, $idempotencyKey, function () use (
            $tutor, $amountCents, $paymentMethod, $operator, $description, $justification, $cashSession, $idempotencyKey, $resolvedBranchId
        ) {
            $currentCents = $this->getBalanceCents($tutor, $resolvedBranchId);
            if ($currentCents >= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Este tutor não possui saldo devedor em conta-corrente para quitação. Use "Lançar Crédito" para adiantamentos.',
                ]);
            }

            $newBalanceCents = $currentCents + $amountCents;

            $entry = TutorAccountEntry::create([
                'tutor_id' => $tutor->id,
                'branch_id' => $resolvedBranchId,
                'cash_session_id' => $cashSession?->id,
                'user_id' => $operator->id,
                'type' => TutorAccountEntry::TYPE_DEBIT_SETTLEMENT,
                'direction' => TutorAccountEntry::DIRECTION_CREDIT,
                'amount' => $this->fromCents($amountCents),
                'signed_amount' => $this->fromCents($amountCents),
                'balance_after' => $this->fromCents($newBalanceCents),
                'payment_method' => $paymentMethod,
                'description' => $description ?: 'Quitação de débito em conta-corrente',
                'justification' => $justification,
                'idempotency_key' => $idempotencyKey,
                'occurred_at' => now(),
            ]);

            if ($cashSession && $cashSession->isOpen()) {
                $this->recordCashMovementIfApplicable(
                    $cashSession,
                    $operator,
                    $paymentMethod,
                    $this->fromCents($amountCents),
                    "Quitação conta-corrente — {$tutor->name}",
                    $justification,
                    $idempotencyKey ? "{$idempotencyKey}:cash" : null
                );
            }

            return $entry;
        });
    }

    public function recordRefundCredit(
        Tutor $tutor,
        float $amount,
        Invoice $invoice,
        InvoiceRefund $refund,
        User $operator,
        ?string $idempotencyKey = null
    ): TutorAccountEntry {
        $amountCents = $this->toCents($amount);
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Valor de estorno em crédito inválido.']);
        }

        $resolvedBranchId = $this->resolveBranchId($operator, $invoice->branch_id);

        return $this->runLocked($tutor, $idempotencyKey, function () use (
            $tutor, $amountCents, $invoice, $refund, $operator, $idempotencyKey, $resolvedBranchId
        ) {
            $currentCents = $this->getBalanceCents($tutor, $resolvedBranchId);
            $newBalanceCents = $currentCents + $amountCents;

            return TutorAccountEntry::create([
                'tutor_id' => $tutor->id,
                'branch_id' => $resolvedBranchId,
                'pet_id' => $invoice->pet_id,
                'invoice_id' => $invoice->id,
                'invoice_refund_id' => $refund->id,
                'user_id' => $operator->id,
                'authorized_by' => $operator->id,
                'type' => TutorAccountEntry::TYPE_REFUND_CREDIT,
                'direction' => TutorAccountEntry::DIRECTION_CREDIT,
                'amount' => $this->fromCents($amountCents),
                'signed_amount' => $this->fromCents($amountCents),
                'balance_after' => $this->fromCents($newBalanceCents),
                'payment_method' => InvoicePayment::METHOD_TUTOR_CREDIT,
                'description' => "Estorno convertido em crédito — fatura {$invoice->invoice_number}",
                'justification' => $refund->reason,
                'idempotency_key' => $idempotencyKey,
                'occurred_at' => now(),
            ]);
        });
    }

    public function recordAdjustment(
        Tutor $tutor,
        string $direction,
        float $amount,
        string $justification,
        User $operator,
        ?string $description = null,
        ?string $idempotencyKey = null,
        ?int $branchId = null
    ): TutorAccountEntry {
        if (!in_array($direction, [TutorAccountEntry::DIRECTION_CREDIT, TutorAccountEntry::DIRECTION_DEBIT], true)) {
            throw ValidationException::withMessages(['direction' => 'Direção do ajuste inválida.']);
        }
        $amountCents = $this->toCents($amount);
        if ($amountCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Informe um valor de ajuste maior que zero.']);
        }
        if (trim($justification) === '') {
            throw ValidationException::withMessages(['justification' => 'Justificativa obrigatória para ajuste manual de conta-corrente.']);
        }
        if (!$operator->can('tutor-account.adjust')) {
            throw ValidationException::withMessages(['justification' => 'Operador sem permissão para lançar ajuste manual (tutor-account.adjust).']);
        }

        $resolvedBranchId = $this->resolveBranchId($operator, $branchId);

        return $this->runLocked($tutor, $idempotencyKey, function () use (
            $tutor, $direction, $amountCents, $justification, $operator, $description, $idempotencyKey, $resolvedBranchId
        ) {
            $currentCents = $this->getBalanceCents($tutor, $resolvedBranchId);
            $signedCents = $direction === TutorAccountEntry::DIRECTION_CREDIT ? $amountCents : -$amountCents;
            $newBalanceCents = $currentCents + $signedCents;

            return TutorAccountEntry::create([
                'tutor_id' => $tutor->id,
                'branch_id' => $resolvedBranchId,
                'user_id' => $operator->id,
                'authorized_by' => $operator->id,
                'type' => $direction === TutorAccountEntry::DIRECTION_CREDIT
                    ? TutorAccountEntry::TYPE_ADJUSTMENT_CREDIT
                    : TutorAccountEntry::TYPE_ADJUSTMENT_DEBIT,
                'direction' => $direction,
                'amount' => $this->fromCents($amountCents),
                'signed_amount' => $this->fromCents($signedCents),
                'balance_after' => $this->fromCents($newBalanceCents),
                'payment_method' => 'ajuste',
                'description' => $description ?: ($direction === TutorAccountEntry::DIRECTION_CREDIT ? 'Ajuste compensatório a crédito' : 'Ajuste compensatório a débito'),
                'justification' => trim($justification),
                'idempotency_key' => $idempotencyKey,
                'occurred_at' => now(),
            ]);
        });
    }

    private function runLocked(Tutor $tutor, ?string $idempotencyKey, callable $callback): TutorAccountEntry
    {
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $existing = TutorAccountEntry::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
        }

        $lock = Cache::lock("tutor_account:{$tutor->id}", 10);

        return $lock->block(5, function () use ($tutor, $idempotencyKey, $callback) {
            return DB::transaction(function () use ($tutor, $idempotencyKey, $callback) {
                // Trava a linha do tutor no banco (MySQL InnoDB / Postgres) para serializar escritas concorrentes
                Tutor::where('id', $tutor->id)->lockForUpdate()->firstOrFail();

                if ($idempotencyKey !== null && $idempotencyKey !== '') {
                    $existing = TutorAccountEntry::where('idempotency_key', $idempotencyKey)->first();
                    if ($existing) {
                        return $existing;
                    }
                }

                return $callback();
            });
        });
    }

    private function recordCashMovementIfApplicable(
        CashSession $session,
        User $operator,
        string $paymentMethod,
        float $amount,
        string $description,
        ?string $justification,
        ?string $idempotencyKey
    ): void {
        if ($idempotencyKey && CashMovement::withoutBranch()->where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        CashMovement::create([
            'cash_session_id' => $session->id,
            'branch_id' => $session->branch_id,
            'user_id' => $operator->id,
            'type' => CashMovement::TYPE_SALE_IN,
            'payment_method' => $paymentMethod,
            'amount' => $amount,
            'description' => $description,
            'justification' => $justification,
            'idempotency_key' => $idempotencyKey,
            'occurred_at' => now(),
        ]);
    }

    private function resolveBranchId(User $operator, ?int $branchId): ?int
    {
        if ($branchId !== null) {
            return $branchId;
        }

        return BranchContext::get() ?? $operator->branch_id;
    }

    private function toCents(float $value): int
    {
        return (int) round($value * 100);
    }

    private function fromCents(int $cents): float
    {
        return round($cents / 100, 2);
    }
}
