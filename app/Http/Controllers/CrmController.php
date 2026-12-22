<?php

namespace App\Http\Controllers;

use App\Models\CrmSegment;
use App\Services\BranchContext;
use App\Services\Crm\CrmAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CrmController extends Controller
{
    public function __construct(
        private readonly CrmAnalyticsService $analyticsService
    ) {
        $this->middleware('can:crm.view');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $branchId = $this->resolveBranchScope($user);

        $segmentsQuery = CrmSegment::query()->where('is_active', true)->orderBy('name');
        if ($branchId !== null) {
            $segmentsQuery->where(function ($q) use ($branchId) {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            });
        }
        $segments = $segmentsQuery->get();

        $filters = $request->only([
            'search', 'status', 'inactive_days', 'min_total_spent', 'max_total_spent',
            'min_purchases', 'only_inactive', 'only_recurring', 'has_open_balance',
            'has_credit', 'only_whatsapp_opt_in', 'only_email_opt_in', 'only_marketing_opt_in', 'sort',
        ]);

        $activeSegment = null;
        if ($request->filled('segment_id')) {
            $activeSegment = $segments->firstWhere('id', (int) $request->input('segment_id'));
            if ($activeSegment && is_array($activeSegment->filters)) {
                $filters = array_merge($activeSegment->filters, array_filter($filters, fn ($v) => $v !== null && $v !== ''));
            }
        }

        $portfolio = $this->analyticsService->getPortfolioData($filters, $branchId, 20);

        return view('crm.index', [
            'kpis' => $portfolio['kpis'],
            'rows' => $portfolio['rows'],
            'matchingCount' => $portfolio['matching_count'],
            'segments' => $segments,
            'activeSegment' => $activeSegment,
            'filters' => $filters,
        ]);
    }

    public function storeSegment(Request $request)
    {
        if (!Gate::allows('crm.segments.manage')) {
            abort(403, 'Sem permissão para gerenciar segmentos comerciais.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:255',
            'filters' => 'required|array',
        ]);

        // Whitelist estrita: impede gravar qualquer filtro clínico em segmentos comerciais
        $allowedKeys = [
            'search', 'status', 'inactive_days', 'min_total_spent', 'max_total_spent',
            'min_purchases', 'only_inactive', 'only_recurring', 'has_open_balance',
            'has_credit', 'only_whatsapp_opt_in', 'only_email_opt_in', 'only_marketing_opt_in',
        ];
        $sanitizedFilters = array_intersect_key($validated['filters'], array_flip($allowedKeys));

        $user = auth()->user();
        $segment = CrmSegment::create([
            'branch_id' => $this->resolveBranchScope($user),
            'created_by' => $user->id,
            'name' => trim($validated['name']),
            'description' => !empty($validated['description']) ? trim($validated['description']) : null,
            'filters' => $sanitizedFilters,
            'is_active' => true,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'segment' => $segment], 201);
        }

        return redirect()->route('crm.index', ['segment_id' => $segment->id])
            ->with('success', "Segmento comercial \"{$segment->name}\" salvo com sucesso.");
    }

    public function destroySegment(Request $request, CrmSegment $segment)
    {
        if (!Gate::allows('crm.segments.manage')) {
            abort(403, 'Sem permissão para gerenciar segmentos comerciais.');
        }

        $user = auth()->user();
        $branchId = $this->resolveBranchScope($user);
        if ($branchId !== null && $segment->branch_id !== null && (int) $segment->branch_id !== (int) $branchId) {
            abort(403, 'Segmento pertence a outra filial.');
        }

        $segment->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('crm.index')->with('success', 'Segmento removido com sucesso.');
    }

    private function resolveBranchScope($user): ?int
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
