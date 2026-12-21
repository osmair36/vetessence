<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\CashSession;
use App\Services\DocumentPdfService;
use App\Services\Pdv\CashSessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CashSessionController extends Controller
{
    public function __construct(
        protected CashSessionService $cashSessionService,
    ) {
        $this->middleware('can:pdv.access');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $branchId = $user?->branch_id;

        $this->cashSessionService->ensureDefaultRegister($branchId);

        $registers = CashRegister::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->with('openSession.opener')
            ->orderBy('name')
            ->get();

        $activeSession = $user ? $this->cashSessionService->getActiveSessionForOperator($user, $branchId) : null;
        $activeSummary = $activeSession ? $this->cashSessionService->summarizeSession($activeSession) : null;

        $sessionsQuery = CashSession::with(['cashRegister', 'opener', 'closer'])
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('operator_id'), fn ($q) => $q->where('opened_by', (int) $request->input('operator_id')))
            ->orderByDesc('opened_at');

        $sessions = $sessionsQuery->paginate(20)->withQueryString();

        return view('cash-sessions.index', compact(
            'registers',
            'activeSession',
            'activeSummary',
            'sessions'
        ));
    }

    public function storeRegister(Request $request)
    {
        if (!Gate::allows('cash-register.open')) {
            abort(403, 'Sem permissão para cadastrar caixas.');
        }

        $branchId = auth()->user()?->branch_id;

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:40',
        ]);

        $code = strtoupper(trim($validated['code']));
        $exists = CashRegister::withoutBranch()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => $q->whereNull('branch_id'))
            ->where('code', $code)
            ->exists();

        if ($exists) {
            return back()->with('error', "Já existe um caixa com o código {$code} nesta unidade.")->withInput();
        }

        CashRegister::create([
            'branch_id' => $branchId,
            'name' => trim($validated['name']),
            'code' => $code,
            'is_active' => true,
        ]);

        return redirect()->route('cash-sessions.index')->with('success', 'Caixa cadastrado com sucesso!');
    }

    public function open(Request $request)
    {
        if (!Gate::allows('cash-register.open')) {
            abort(403, 'Sem permissão para abrir caixa.');
        }

        $validated = $request->validate([
            'cash_register_id' => 'required|integer|exists:cash_registers,id',
            'opening_balance' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $register = CashRegister::withoutBranch()->findOrFail($validated['cash_register_id']);

        try {
            $session = $this->cashSessionService->openSession(
                $register,
                auth()->user(),
                (float) $validated['opening_balance'],
                $validated['notes'] ?? null
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'session' => $session,
                    'summary' => $this->cashSessionService->summarizeSession($session),
                ]);
            }

            $redirectTo = $request->input('redirect_to') === 'pdv'
                ? route('pdv.index')
                : route('cash-sessions.show', $session);

            return redirect()->to($redirectTo)->with('success', 'Caixa aberto com sucesso!');
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => collect($e->errors())->flatten()->first(),
                    'errors' => $e->errors(),
                ], 422);
            }
            return back()->withErrors($e->errors())->withInput();
        }
    }

    public function show(CashSession $cashSession)
    {
        $this->authorizeBranch($cashSession);

        $cashSession->load([
            'cashRegister',
            'opener',
            'closer',
            'movements.user',
            'movements.invoice',
        ]);

        $summary = $this->cashSessionService->summarizeSession($cashSession);

        return view('cash-sessions.show', compact('cashSession', 'summary'));
    }

    public function supply(Request $request, CashSession $cashSession)
    {
        if (!Gate::allows('cash-register.supply')) {
            abort(403, 'Sem permissão para registrar suprimento de caixa.');
        }

        $this->authorizeBranch($cashSession);

        $validated = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'justification' => 'required|string|min:3|max:500',
            'idempotency_key' => 'nullable|string|max:100',
        ]);

        $movement = $this->cashSessionService->recordSupply(
            $cashSession,
            auth()->user(),
            (float) $validated['amount'],
            $validated['justification'],
            $validated['idempotency_key'] ?? null
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'movement' => $movement,
                'summary' => $this->cashSessionService->summarizeSession($cashSession->fresh()),
            ]);
        }

        return back()->with('success', 'Suprimento registrado com sucesso!');
    }

    public function bleed(Request $request, CashSession $cashSession)
    {
        if (!Gate::allows('cash-register.bleed')) {
            abort(403, 'Sem permissão para realizar sangria de caixa.');
        }

        $this->authorizeBranch($cashSession);

        $validated = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'justification' => 'required|string|min:3|max:500',
            'idempotency_key' => 'nullable|string|max:100',
        ]);

        try {
            $movement = $this->cashSessionService->recordBleed(
                $cashSession,
                auth()->user(),
                (float) $validated['amount'],
                $validated['justification'],
                $validated['idempotency_key'] ?? null
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'movement' => $movement,
                    'summary' => $this->cashSessionService->summarizeSession($cashSession->fresh()),
                ]);
            }

            return back()->with('success', 'Sangria registrada com sucesso!');
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => collect($e->errors())->flatten()->first(),
                    'errors' => $e->errors(),
                ], 422);
            }
            return back()->withErrors($e->errors())->withInput();
        }
    }

    public function close(Request $request, CashSession $cashSession)
    {
        if (!Gate::allows('cash-register.close')) {
            abort(403, 'Sem permissão para fechar caixa.');
        }

        $this->authorizeBranch($cashSession);

        $validated = $request->validate([
            'counted_balance' => 'required|numeric|min:0',
            'divergence_justification' => 'nullable|string|max:1000',
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            $closed = $this->cashSessionService->closeSession(
                $cashSession,
                auth()->user(),
                (float) $validated['counted_balance'],
                $validated['divergence_justification'] ?? null,
                $validated['notes'] ?? null
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'session' => $closed,
                    'report_url' => route('cash-sessions.report', $closed),
                ]);
            }

            return redirect()->route('cash-sessions.show', $closed)
                ->with('success', 'Caixa fechado e conferido com sucesso!');
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => collect($e->errors())->flatten()->first(),
                    'errors' => $e->errors(),
                ], 422);
            }
            return back()->withErrors($e->errors())->withInput();
        }
    }

    public function report(CashSession $cashSession)
    {
        if (!Gate::allows('cash-register.reports')) {
            abort(403, 'Sem permissão para visualizar relatórios de caixa.');
        }

        $this->authorizeBranch($cashSession);
        $cashSession->load(['cashRegister', 'opener', 'closer', 'movements.user', 'movements.invoice']);
        $summary = $this->cashSessionService->summarizeSession($cashSession);

        return view('cash-sessions.print', [
            'cashSession' => $cashSession,
            'summary' => $summary,
            'pdfUrl' => route('cash-sessions.pdf', $cashSession),
        ]);
    }

    public function pdf(CashSession $cashSession)
    {
        if (!Gate::allows('cash-register.reports')) {
            abort(403, 'Sem permissão para exportar relatórios de caixa.');
        }

        $this->authorizeBranch($cashSession);
        $cashSession->load(['cashRegister', 'opener', 'closer', 'movements.user', 'movements.invoice']);
        $summary = $this->cashSessionService->summarizeSession($cashSession);

        return DocumentPdfService::download('cash-sessions.print', [
            'cashSession' => $cashSession,
            'summary' => $summary,
        ], 'fechamento-caixa-' . $cashSession->id . '.pdf');
    }

    private function authorizeBranch(CashSession $cashSession): void
    {
        $userBranchId = auth()->user()?->branch_id;
        if ($userBranchId !== null && $cashSession->branch_id !== null && (int) $userBranchId !== (int) $cashSession->branch_id) {
            abort(403, 'Você não tem permissão para acessar sessões de caixa de outra unidade.');
        }
    }
}
