<?php

namespace App\Services\Pdv;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoiceRefund;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashSessionService
{
    public function ensureDefaultRegister(?int $branchId = null): CashRegister
    {
        $existing = CashRegister::withoutBranch()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => $q->whereNull('branch_id'))
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        return CashRegister::create([
            'branch_id' => $branchId,
            'name' => 'Caixa Principal',
            'code' => 'CX-01',
            'is_active' => true,
        ]);
    }

    public function getActiveSessionForOperator(User $operator, ?int $branchId = null): ?CashSession
    {
        $effectiveBranchId = $branchId ?? $operator->branch_id;

        return CashSession::withoutBranch()
            ->with(['cashRegister', 'opener'])
            ->where('status', CashSession::STATUS_OPEN)
            ->where('opened_by', $operator->id)
            ->when($effectiveBranchId !== null, fn ($q) => $q->where('branch_id', $effectiveBranchId))
            ->latest('opened_at')
            ->first();
    }

    public function openSession(CashRegister $register, User $operator, float $openingBalance, ?string $notes = null): CashSession
    {
        if (!$register->is_active) {
            throw ValidationException::withMessages([
                'cash_register_id' => 'Este terminal de caixa está inativo.',
            ]);
        }

        if ($openingBalance < 0) {
            throw ValidationException::withMessages([
                'opening_balance' => 'O saldo inicial não pode ser negativo.',
            ]);
        }

        $branchId = $register->branch_id ?? $operator->branch_id;

        if ($operator->branch_id !== null && $register->branch_id !== null && (int) $operator->branch_id !== (int) $register->branch_id) {
            throw ValidationException::withMessages([
                'cash_register_id' => 'Operador não autorizado a abrir caixa de outra filial.',
            ]);
        }

        return DB::transaction(function () use ($register, $operator, $openingBalance, $notes, $branchId) {
            $lockedRegister = CashRegister::withoutBranch()->lockForUpdate()->findOrFail($register->id);

            $alreadyOpenRegister = CashSession::withoutBranch()
                ->where('cash_register_id', $lockedRegister->id)
                ->where('status', CashSession::STATUS_OPEN)
                ->exists();

            if ($alreadyOpenRegister) {
                throw ValidationException::withMessages([
                    'cash_register_id' => 'Já existe uma sessão de caixa aberta para este terminal.',
                ]);
            }

            $alreadyOpenOperator = CashSession::withoutBranch()
                ->where('opened_by', $operator->id)
                ->where('status', CashSession::STATUS_OPEN)
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->exists();

            if ($alreadyOpenOperator) {
                throw ValidationException::withMessages([
                    'cash_register_id' => 'Você já possui uma sessão de caixa aberta nesta unidade.',
                ]);
            }

            $amount = round($openingBalance, 2);

            $session = CashSession::create([
                'cash_register_id' => $lockedRegister->id,
                'branch_id' => $branchId,
                'opened_by' => $operator->id,
                'opened_at' => now(),
                'opening_balance' => $amount,
                'expected_balance' => $amount,
                'divergence_amount' => 0,
                'status' => CashSession::STATUS_OPEN,
                'notes' => $notes,
            ]);

            CashMovement::create([
                'cash_session_id' => $session->id,
                'branch_id' => $branchId,
                'user_id' => $operator->id,
                'type' => CashMovement::TYPE_OPENING,
                'payment_method' => InvoicePayment::METHOD_CASH,
                'amount' => $amount,
                'description' => 'Abertura de caixa — saldo inicial',
                'justification' => $notes,
                'idempotency_key' => "cash-open:{$session->id}",
                'occurred_at' => $session->opened_at,
            ]);

            return $session->fresh(['cashRegister', 'opener']);
        });
    }

    public function recordSupply(CashSession $session, User $operator, float $amount, string $justification, ?string $idempotencyKey = null): CashMovement
    {
        return $this->recordManualMovement($session, $operator, CashMovement::TYPE_SUPPLY, $amount, 'Suprimento de caixa', $justification, $idempotencyKey);
    }

    public function recordBleed(CashSession $session, User $operator, float $amount, string $justification, ?string $idempotencyKey = null): CashMovement
    {
        return $this->recordManualMovement($session, $operator, CashMovement::TYPE_BLEED, $amount, 'Sangria de caixa', $justification, $idempotencyKey);
    }

    private function recordManualMovement(
        CashSession $session,
        User $operator,
        string $type,
        float $amount,
        string $description,
        string $justification,
        ?string $idempotencyKey = null
    ): CashMovement {
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'O valor da movimentação deve ser maior que zero.',
            ]);
        }

        if (trim($justification) === '') {
            throw ValidationException::withMessages([
                'justification' => 'Informe a justificativa obrigatória para esta operação de caixa.',
            ]);
        }

        return DB::transaction(function () use ($session, $operator, $type, $amount, $description, $justification, $idempotencyKey) {
            $lockedSession = CashSession::withoutBranch()->lockForUpdate()->findOrFail($session->id);

            if (!$lockedSession->isOpen()) {
                throw ValidationException::withMessages([
                    'cash_session_id' => 'Esta sessão de caixa já está fechada.',
                ]);
            }

            if ($idempotencyKey) {
                $existing = CashMovement::withoutBranch()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            $rounded = round($amount, 2);

            if ($type === CashMovement::TYPE_BLEED) {
                $summary = $this->summarizeSession($lockedSession);
                if ($this->toCents($rounded) > $this->toCents($summary['expected_cash_balance'])) {
                    throw ValidationException::withMessages([
                        'amount' => sprintf(
                            'Saldo em espécie insuficiente para sangria (disponível: R$ %s).',
                            number_format($summary['expected_cash_balance'], 2, ',', '.')
                        ),
                    ]);
                }
            }

            $movement = CashMovement::create([
                'cash_session_id' => $lockedSession->id,
                'branch_id' => $lockedSession->branch_id,
                'user_id' => $operator->id,
                'type' => $type,
                'payment_method' => InvoicePayment::METHOD_CASH,
                'amount' => $rounded,
                'description' => $description,
                'justification' => trim($justification),
                'idempotency_key' => $idempotencyKey,
                'occurred_at' => now(),
            ]);

            $summaryAfter = $this->summarizeSession($lockedSession);
            $lockedSession->update(['expected_balance' => $summaryAfter['expected_cash_balance']]);

            return $movement;
        });
    }

    public function recordSalePayment(CashSession $session, Invoice $invoice, InvoicePayment $payment, User $operator): ?CashMovement
    {
        if (!$session->isOpen() || $payment->status !== InvoicePayment::STATUS_CONFIRMED) {
            return null;
        }

        $key = "cash-sale:{$session->id}:payment:{$payment->id}";
        $existing = CashMovement::withoutBranch()->where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        $movement = CashMovement::create([
            'cash_session_id' => $session->id,
            'branch_id' => $session->branch_id,
            'user_id' => $operator->id,
            'invoice_id' => $invoice->id,
            'invoice_payment_id' => $payment->id,
            'type' => CashMovement::TYPE_SALE_IN,
            'payment_method' => $payment->method,
            'amount' => round((float) $payment->amount, 2),
            'description' => "Recebimento {$invoice->invoice_number} ({$payment->method_label})",
            'idempotency_key' => $key,
            'occurred_at' => $payment->paid_at ?? now(),
        ]);

        if ($payment->method === InvoicePayment::METHOD_CASH) {
            $summary = $this->summarizeSession($session);
            $session->update(['expected_balance' => $summary['expected_cash_balance']]);
        }

        return $movement;
    }

    public function recordRefundOut(CashSession $session, Invoice $invoice, InvoiceRefund $refund, float $amount, string $method, User $operator): ?CashMovement
    {
        if (!$session->isOpen() || $amount <= 0) {
            return null;
        }

        $key = "cash-refund:{$session->id}:refund:{$refund->id}:{$method}";
        $existing = CashMovement::withoutBranch()->where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        $movement = CashMovement::create([
            'cash_session_id' => $session->id,
            'branch_id' => $session->branch_id,
            'user_id' => $operator->id,
            'invoice_id' => $invoice->id,
            'invoice_refund_id' => $refund->id,
            'type' => CashMovement::TYPE_REFUND_OUT,
            'payment_method' => $method,
            'amount' => round($amount, 2),
            'description' => "Estorno {$invoice->invoice_number}",
            'justification' => $refund->reason,
            'idempotency_key' => $key,
            'occurred_at' => $refund->refunded_at ?? now(),
        ]);

        if ($method === InvoicePayment::METHOD_CASH) {
            $summary = $this->summarizeSession($session);
            $session->update(['expected_balance' => $summary['expected_cash_balance']]);
        }

        return $movement;
    }

    public function summarizeSession(CashSession $session): array
    {
        $movements = CashMovement::withoutBranch()
            ->where('cash_session_id', $session->id)
            ->orderBy('occurred_at')
            ->get();

        $openingCents = $this->toCents((float) $session->opening_balance);
        $supplyCents = 0;
        $bleedCents = 0;
        $expenseCents = 0;
        $cashSalesCents = 0;
        $cashRefundsCents = 0;
        $totalSalesCents = 0;
        $totalRefundsCents = 0;
        $byMethodCents = [];

        foreach ($movements as $m) {
            $cents = $this->toCents((float) $m->amount);
            $method = $m->payment_method ?: InvoicePayment::METHOD_CASH;

            switch ($m->type) {
                case CashMovement::TYPE_SUPPLY:
                    $supplyCents += $cents;
                    break;
                case CashMovement::TYPE_BLEED:
                    $bleedCents += $cents;
                    break;
                case CashMovement::TYPE_EXPENSE_OUT:
                    $expenseCents += $cents;
                    break;
                case CashMovement::TYPE_SALE_IN:
                    $totalSalesCents += $cents;
                    $byMethodCents[$method] = ($byMethodCents[$method] ?? 0) + $cents;
                    if ($method === InvoicePayment::METHOD_CASH) {
                        $cashSalesCents += $cents;
                    }
                    break;
                case CashMovement::TYPE_REFUND_OUT:
                    $totalRefundsCents += $cents;
                    if ($method === InvoicePayment::METHOD_CASH) {
                        $cashRefundsCents += $cents;
                    }
                    break;
            }
        }

        $expectedCashCents = $openingCents + $supplyCents + $cashSalesCents - $bleedCents - $expenseCents - $cashRefundsCents;

        $byMethod = [];
        foreach ($byMethodCents as $method => $cents) {
            $byMethod[$method] = $this->fromCents($cents);
        }

        return [
            'opening_balance' => $this->fromCents($openingCents),
            'supplies_total' => $this->fromCents($supplyCents),
            'bleeds_total' => $this->fromCents($bleedCents),
            'expenses_total' => $this->fromCents($expenseCents),
            'cash_sales_total' => $this->fromCents($cashSalesCents),
            'cash_refunds_total' => $this->fromCents($cashRefundsCents),
            'total_sales' => $this->fromCents($totalSalesCents),
            'total_refunds' => $this->fromCents($totalRefundsCents),
            'expected_cash_balance' => $this->fromCents($expectedCashCents),
            'sales_by_method' => $byMethod,
            'movements_count' => $movements->count(),
        ];
    }

    public function closeSession(
        CashSession $session,
        User $closer,
        float $countedBalance,
        ?string $divergenceJustification = null,
        ?string $notes = null
    ): CashSession {
        if ($countedBalance < 0) {
            throw ValidationException::withMessages([
                'counted_balance' => 'O valor conferido não pode ser negativo.',
            ]);
        }

        return DB::transaction(function () use ($session, $closer, $countedBalance, $divergenceJustification, $notes) {
            $lockedSession = CashSession::withoutBranch()->lockForUpdate()->findOrFail($session->id);

            if (!$lockedSession->isOpen()) {
                throw ValidationException::withMessages([
                    'cash_session_id' => 'Esta sessão de caixa já foi fechada.',
                ]);
            }

            $summary = $this->summarizeSession($lockedSession);
            $expectedCents = $this->toCents($summary['expected_cash_balance']);
            $countedCents = $this->toCents($countedBalance);
            $divergenceCents = $countedCents - $expectedCents;

            if ($divergenceCents !== 0 && trim((string) $divergenceJustification) === '') {
                throw ValidationException::withMessages([
                    'divergence_justification' => sprintf(
                        'Há divergência de R$ %s no fechamento. A justificativa é obrigatória.',
                        number_format($this->fromCents($divergenceCents), 2, ',', '.')
                    ),
                ]);
            }

            $lockedSession->update([
                'closed_by' => $closer->id,
                'closed_at' => now(),
                'expected_balance' => $this->fromCents($expectedCents),
                'counted_balance' => $this->fromCents($countedCents),
                'divergence_amount' => $this->fromCents($divergenceCents),
                'divergence_justification' => $divergenceCents !== 0 ? trim((string) $divergenceJustification) : null,
                'status' => CashSession::STATUS_CLOSED,
                'notes' => $notes ?? $lockedSession->notes,
            ]);

            if ($divergenceCents !== 0) {
                CashMovement::create([
                    'cash_session_id' => $lockedSession->id,
                    'branch_id' => $lockedSession->branch_id,
                    'user_id' => $closer->id,
                    'type' => CashMovement::TYPE_CLOSING_ADJUSTMENT,
                    'payment_method' => InvoicePayment::METHOD_CASH,
                    'amount' => $this->fromCents(abs($divergenceCents)),
                    'description' => $divergenceCents > 0
                        ? 'Sobra identificada no fechamento de caixa'
                        : 'Falta identificada no fechamento de caixa',
                    'justification' => trim((string) $divergenceJustification),
                    'idempotency_key' => "cash-close-adj:{$lockedSession->id}",
                    'occurred_at' => $lockedSession->closed_at,
                ]);
            }

            return $lockedSession->fresh(['cashRegister', 'opener', 'closer', 'movements']);
        });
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
