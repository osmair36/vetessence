<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Tutor;
use App\Models\TutorContact;
use App\Services\BranchContext;
use App\Services\Crm\TutorAccountService;
use App\Services\Crm\TutorStatementService;
use App\Services\Pdv\CashSessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TutorAccountController extends Controller
{
    public function __construct(
        private readonly TutorAccountService $accountService,
        private readonly TutorStatementService $statementService,
        private readonly CashSessionService $cashSessionService,
    ) {}

    public function statement(Request $request, Tutor $tutor)
    {
        if (!Gate::allows('tutor-account.view') && !Gate::allows('tutores')) {
            abort(403, 'Sem permissão para consultar extrato do tutor.');
        }

        $user = auth()->user();
        $forcedBranchId = $this->resolveForcedBranchId($user);
        $filters = $request->only(['date_from', 'date_to', 'pet_id', 'category_id', 'branch_id', 'status', 'type']);

        $statement = $this->statementService->getStatement($tutor, $filters, $forcedBranchId);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'tutor_id' => $tutor->id,
                'account' => $statement['account'],
                'filtered' => $statement['filtered'],
                'timeline_count' => $statement['timeline']->count(),
                'timeline' => $statement['timeline']->take(100)->values(),
            ]);
        }

        $tutor->load('pets');
        $categories = Category::orderBy('name')->get(['id', 'name']);
        $branches = Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $activeSession = $this->cashSessionService->getActiveSessionForOperator($user, $forcedBranchId ?? $user->branch_id);

        return view('tutors.statement', compact('tutor', 'statement', 'filters', 'categories', 'branches', 'activeSession', 'forcedBranchId'));
    }

    public function depositCredit(Request $request, Tutor $tutor)
    {
        if (!Gate::allows('tutor-account.credit')) {
            abort(403, 'Sem permissão para lançar crédito em conta-corrente.');
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'payment_method' => 'required|in:dinheiro,pix,cartao_debito,cartao_credito,transferencia,boleto,outro',
            'description' => 'nullable|string|max:255',
            'justification' => 'nullable|string|max:500',
            'idempotency_key' => 'nullable|string|max:100',
        ]);

        $user = auth()->user();
        $branchId = $this->resolveForcedBranchId($user) ?? $user->branch_id;
        $activeSession = $this->cashSessionService->getActiveSessionForOperator($user, $branchId);

        try {
            $entry = $this->accountService->depositCredit(
                $tutor,
                (float) $validated['amount'],
                $validated['payment_method'],
                $user,
                $validated['description'] ?? null,
                $validated['justification'] ?? null,
                $activeSession,
                $validated['idempotency_key'] ?? null,
                $branchId
            );
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
            }
            return back()->withErrors($e->errors())->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'entry' => $entry, 'balance' => (float) $entry->balance_after], 201);
        }

        return back()->with('success', sprintf('Crédito de R$ %s lançado na conta de %s.', number_format((float) $entry->amount, 2, ',', '.'), $tutor->name));
    }

    public function authorizeDebit(Request $request, Tutor $tutor)
    {
        if (!Gate::allows('tutor-account.debit')) {
            abort(403, 'Sem permissão para autorizar débito em conta-corrente.');
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'description' => 'nullable|string|max:255',
            'justification' => 'required|string|min:3|max:500',
            'idempotency_key' => 'nullable|string|max:100',
        ]);

        $user = auth()->user();
        $branchId = $this->resolveForcedBranchId($user) ?? $user->branch_id;

        try {
            $entry = $this->accountService->authorizeDebit(
                $tutor,
                (float) $validated['amount'],
                $user,
                $validated['justification'],
                null,
                null,
                $validated['description'] ?? null,
                $validated['idempotency_key'] ?? null,
                $branchId
            );
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
            }
            return back()->withErrors($e->errors())->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'entry' => $entry, 'balance' => (float) $entry->balance_after], 201);
        }

        return back()->with('success', sprintf('Débito autorizado de R$ %s registrado na conta de %s.', number_format((float) $entry->amount, 2, ',', '.'), $tutor->name));
    }

    public function settleDebit(Request $request, Tutor $tutor)
    {
        if (!Gate::allows('tutor-account.credit')) {
            abort(403, 'Sem permissão para receber quitação de débito.');
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'payment_method' => 'required|in:dinheiro,pix,cartao_debito,cartao_credito,transferencia,boleto,outro',
            'description' => 'nullable|string|max:255',
            'justification' => 'nullable|string|max:500',
            'idempotency_key' => 'nullable|string|max:100',
        ]);

        $user = auth()->user();
        $branchId = $this->resolveForcedBranchId($user) ?? $user->branch_id;
        $activeSession = $this->cashSessionService->getActiveSessionForOperator($user, $branchId);

        try {
            $entry = $this->accountService->settleDebit(
                $tutor,
                (float) $validated['amount'],
                $validated['payment_method'],
                $user,
                $validated['description'] ?? null,
                $validated['justification'] ?? null,
                $activeSession,
                $validated['idempotency_key'] ?? null,
                $branchId
            );
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
            }
            return back()->withErrors($e->errors())->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'entry' => $entry, 'balance' => (float) $entry->balance_after], 201);
        }

        return back()->with('success', sprintf('Quitação de R$ %s registrada com sucesso.', number_format((float) $entry->amount, 2, ',', '.')));
    }

    public function recordAdjustment(Request $request, Tutor $tutor)
    {
        if (!Gate::allows('tutor-account.adjust')) {
            abort(403, 'Sem permissão para lançar ajuste manual em conta-corrente.');
        }

        $validated = $request->validate([
            'direction' => 'required|in:credit,debit',
            'amount' => 'required|numeric|gt:0',
            'description' => 'nullable|string|max:255',
            'justification' => 'required|string|min:3|max:500',
            'idempotency_key' => 'nullable|string|max:100',
        ]);

        $user = auth()->user();
        $branchId = $this->resolveForcedBranchId($user) ?? $user->branch_id;

        try {
            $entry = $this->accountService->recordAdjustment(
                $tutor,
                $validated['direction'],
                (float) $validated['amount'],
                $validated['justification'],
                $user,
                $validated['description'] ?? null,
                $validated['idempotency_key'] ?? null,
                $branchId
            );
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
            }
            return back()->withErrors($e->errors())->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'entry' => $entry, 'balance' => (float) $entry->balance_after], 201);
        }

        return back()->with('success', 'Ajuste compensatório registrado na conta-corrente.');
    }

    public function storeContact(Request $request, Tutor $tutor)
    {
        if (!Gate::allows('crm.contacts.create')) {
            abort(403, 'Sem permissão para registrar contatos comerciais.');
        }

        $validated = $request->validate([
            'channel' => 'required|in:phone,whatsapp,email,in_person,portal,other',
            'direction' => 'required|in:outbound,inbound',
            'category' => 'required|in:relationship,budget,commercial_followup,billing,reactivation,feedback,other',
            'subject' => 'required|string|max:160',
            'summary' => 'required|string|min:3|max:2000',
            'outcome' => 'nullable|in:completed,no_answer,follow_up_needed,converted,declined',
            'next_follow_up_at' => 'nullable|date',
        ]);

        $user = auth()->user();
        $contact = TutorContact::create([
            'tutor_id' => $tutor->id,
            'branch_id' => $this->resolveForcedBranchId($user) ?? $user->branch_id,
            'user_id' => $user->id,
            'channel' => $validated['channel'],
            'direction' => $validated['direction'],
            'category' => $validated['category'],
            'subject' => trim($validated['subject']),
            'summary' => trim($validated['summary']),
            'outcome' => $validated['outcome'] ?? 'completed',
            'next_follow_up_at' => $validated['next_follow_up_at'] ?? null,
            'contacted_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'contact' => $contact], 201);
        }

        return back()->with('success', 'Interação comercial registrada com sucesso.');
    }

    private function resolveForcedBranchId($user): ?int
    {
        $ctx = BranchContext::get();
        if ($ctx !== null) {
            return (int) $ctx;
        }
        if ($user && !$user->isSuperAdmin() && !$user->hasRole('admin') && $user->branch_id) {
            return (int) $user->branch_id;
        }

        return null;
    }
}
