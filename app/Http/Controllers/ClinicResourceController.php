<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\ClinicResource;
use App\Models\ResourceBlock;
use App\Services\BranchContext;
use Illuminate\Http\Request;

class ClinicResourceController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:resources.view')->only(['index']);
        $this->middleware('can:resources.manage')->only(['store', 'toggle', 'storeBlock', 'destroyBlock']);
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $branchId = $this->resolveBranchScope($user);

        $resources = ClinicResource::with(['branch:id,name', 'blocks' => fn ($q) => $q->where('end_at', '>=', now())->orderBy('start_at')])
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        $branches = Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $types = ClinicResource::TYPES;

        return view('scheduling.resources', compact('resources', 'branches', 'types'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:40',
            'type' => 'required|in:' . implode(',', array_keys(ClinicResource::TYPES)),
            'capacity' => 'required|integer|min:1|max:50',
            'branch_id' => 'nullable|exists:branches,id',
            'description' => 'nullable|string|max:500',
        ]);

        $user = auth()->user();
        $scopedBranch = $this->resolveBranchScope($user);
        $validated['branch_id'] = $scopedBranch ?? ($validated['branch_id'] ?? $user?->branch_id);
        $validated['is_active'] = true;

        $resource = ClinicResource::create($validated);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'resource' => $resource], 201);
        }

        return redirect()->route('clinic-resources.index')
            ->with('success', "Recurso \"{$resource->name}\" cadastrado com sucesso.");
    }

    public function toggle(Request $request, ClinicResource $clinicResource)
    {
        $this->assertBranchAccess($clinicResource);
        $clinicResource->update(['is_active' => !$clinicResource->is_active]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'is_active' => $clinicResource->is_active]);
        }

        return back()->with('success', 'Status do recurso atualizado.');
    }

    public function storeBlock(Request $request, ClinicResource $clinicResource)
    {
        $this->assertBranchAccess($clinicResource);

        $validated = $request->validate([
            'start_at' => 'required|date',
            'end_at' => 'required|date|after:start_at',
            'reason' => 'required|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);

        $block = ResourceBlock::create([
            'clinic_resource_id' => $clinicResource->id,
            'branch_id' => $clinicResource->branch_id ?? auth()->user()?->branch_id,
            'created_by' => auth()->id(),
            'start_at' => $validated['start_at'],
            'end_at' => $validated['end_at'],
            'reason' => $validated['reason'],
            'notes' => $validated['notes'] ?? null,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'block' => $block], 201);
        }

        return redirect()->route('clinic-resources.index')
            ->with('success', "Bloqueio registrado para \"{$clinicResource->name}\".");
    }

    public function destroyBlock(Request $request, ResourceBlock $resourceBlock)
    {
        $resource = $resourceBlock->resource;
        if ($resource) {
            $this->assertBranchAccess($resource);
        }
        $resourceBlock->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Bloqueio removido.');
    }

    private function resolveBranchScope($user): ?int
    {
        if ($user && !$user->isSuperAdmin() && !$user->hasRole('admin') && $user->branch_id) {
            return (int) $user->branch_id;
        }
        $ctx = BranchContext::get();

        return $ctx !== null ? (int) $ctx : null;
    }

    private function assertBranchAccess(ClinicResource $resource): void
    {
        $scope = $this->resolveBranchScope(auth()->user());
        if ($scope !== null && $resource->branch_id !== null && (int) $resource->branch_id !== $scope) {
            abort(403, 'Recurso pertence a outra unidade.');
        }
    }
}
