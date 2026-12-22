<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\InventoryCount;
use App\Models\Product;
use App\Services\BranchContext;
use App\Services\Inventory\InventoryCountService;
use App\Services\Inventory\ScannerLookupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class InventoryCountController extends Controller
{
    public function __construct(
        private readonly InventoryCountService $countService,
        private readonly ScannerLookupService $lookupService,
    ) {
        $this->middleware('can:inventory-counts.view')->only(['index', 'show']);
        $this->middleware('can:inventory-counts.create')->only(['store', 'recordItem', 'submit']);
        $this->middleware('can:inventory-counts.approve')->only(['approve']);
    }

    public function index()
    {
        $user = auth()->user();
        $branchId = $this->resolveBranchScope($user);

        $counts = InventoryCount::with(['branch:id,name', 'category:id,name', 'starter:id,name', 'approver:id,name'])
            ->withCount('items')
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderByDesc('started_at')
            ->paginate(20);

        $categories = Category::where('type', 'product')->orderBy('name')->get(['id', 'name']);

        return view('inventory-counts.index', compact('counts', 'categories'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'scope' => 'required|in:full,partial,category',
            'category_id' => 'required_if:scope,category|nullable|exists:categories,id',
            'notes' => 'nullable|string|max:500',
        ]);

        $user = auth()->user();
        $branchId = $this->resolveBranchScope($user) ?? $user->branch_id;
        $count = $this->countService->startCount($user, $validated, $branchId);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'count' => $count], 201);
        }

        return redirect()->route('inventory-counts.show', $count)
            ->with('success', "Sessão de inventário {$count->count_number} iniciada.");
    }

    public function show(InventoryCount $inventoryCount)
    {
        $this->assertBranchAccess($inventoryCount);
        $inventoryCount->load(['branch:id,name', 'category:id,name', 'starter:id,name', 'approver:id,name', 'items.product:id,name,sku,barcode,stock_unit', 'items.counter:id,name']);

        $products = Product::where('is_active', true)->orderBy('name')->limit(300)->get(['id', 'name', 'sku', 'barcode']);

        return view('inventory-counts.show', [
            'count' => $inventoryCount,
            'products' => $products,
        ]);
    }

    public function recordItem(Request $request, InventoryCount $inventoryCount)
    {
        $this->assertBranchAccess($inventoryCount);

        $validated = $request->validate([
            'product_id' => 'required_without:code|nullable|exists:products,id',
            'code' => 'required_without:product_id|nullable|string|max:120',
            'counted_quantity' => 'required|numeric|min:0',
            'increment' => 'nullable|boolean',
            'notes' => 'nullable|string|max:255',
        ]);

        $product = null;
        if (!empty($validated['product_id'])) {
            $product = Product::findOrFail((int) $validated['product_id']);
        } else {
            $lookup = $this->lookupService->lookup((string) $validated['code'], $inventoryCount->branch_id);
            if ($lookup['status'] !== 'found_exact') {
                throw ValidationException::withMessages(['code' => $lookup['message'] ?? 'Código não localizado.']);
            }
            $product = Product::findOrFail((int) $lookup['product']['id']);
        }

        $item = $this->countService->recordItemCount(
            $inventoryCount,
            $product,
            (float) $validated['counted_quantity'],
            auth()->user(),
            $request->boolean('increment', false),
            $validated['notes'] ?? null
        );

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'item' => $item]);
        }

        return redirect()->route('inventory-counts.show', $inventoryCount)
            ->with('success', "Contagem registrada para {$product->name}.");
    }

    public function submit(Request $request, InventoryCount $inventoryCount)
    {
        $this->assertBranchAccess($inventoryCount);
        $updated = $this->countService->submitForApproval($inventoryCount);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'status' => $updated->status]);
        }

        return redirect()->route('inventory-counts.show', $inventoryCount)
            ->with('success', 'Inventário enviado para conferência e aprovação.');
    }

    public function approve(Request $request, InventoryCount $inventoryCount)
    {
        $this->assertBranchAccess($inventoryCount);
        if (!Gate::allows('inventory-counts.approve')) {
            abort(403, 'Sem permissão para aprovar ajustes de inventário.');
        }

        $validated = $request->validate([
            'approval_notes' => 'nullable|string|max:500',
        ]);

        $result = $this->countService->approveAndApply($inventoryCount, auth()->user(), $validated['approval_notes'] ?? null);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'status' => $result['count']->status,
                'adjustments_created' => $result['adjustments_created'],
            ]);
        }

        return redirect()->route('inventory-counts.show', $inventoryCount)
            ->with('success', sprintf('Inventário aprovado! %d movimentação(ões) de ajuste gerada(s) no estoque.', $result['adjustments_created']));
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

    private function assertBranchAccess(InventoryCount $count): void
    {
        $scope = $this->resolveBranchScope(auth()->user());
        if ($scope !== null && $count->branch_id !== null && (int) $count->branch_id !== $scope) {
            abort(403, 'Sessão de inventário pertence a outra filial.');
        }
    }
}
