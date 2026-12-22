<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\CommercialPromotion;
use App\Models\Convenio;
use App\Models\CustomerGroup;
use App\Models\DiscountAuthorization;
use App\Models\Pet;
use App\Models\PriceHistory;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\Product;
use App\Models\Service;
use App\Models\Tutor;
use App\Services\BranchContext;
use App\Services\Pricing\BulkPriceAdjustmentService;
use App\Services\Pricing\PricingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PricingController extends Controller
{
    public function __construct(
        private readonly PricingService $pricingService,
        private readonly BulkPriceAdjustmentService $bulkService,
    ) {
        $this->middleware('can:pricing.view');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $branchId = $this->resolveBranchScope($user);

        $priceTables = PriceTable::with(['branch:id,name', 'convenio:id,name', 'customerGroup:id,name', 'items.product:id,name', 'items.service:id,name'])
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->orderBy('priority')
            ->orderBy('name')
            ->get();

        $promotions = CommercialPromotion::with(['branch:id,name', 'customerGroup:id,name', 'category:id,name', 'product:id,name', 'service:id,name'])
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->orderBy('priority')
            ->orderByDesc('created_at')
            ->get();

        $groups = CustomerGroup::withCount('tutors')
            ->with(['tutors:id,name,phone'])
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->orderBy('name')
            ->get();

        $histories = PriceHistory::with(['changedBy:id,name'])
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->orderByDesc('changed_at')
            ->limit(50)
            ->get();

        $discountAuths = DiscountAuthorization::with(['requester:id,name', 'authorizer:id,name', 'invoice:id,invoice_number'])
            ->when($branchId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->orderByDesc('authorized_at')
            ->limit(30)
            ->get();

        $products = Product::where('is_active', true)->orderBy('name')->limit(300)->get(['id', 'name', 'sale_price', 'category_id']);
        $services = Service::where('is_active', true)->orderBy('name')->limit(300)->get(['id', 'name', 'price', 'category_id']);
        $categories = Category::orderBy('name')->get(['id', 'name', 'type']);
        $branches = Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $convenios = Convenio::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $tutors = Tutor::orderBy('name')->limit(200)->get(['id', 'name', 'phone']);

        $bulkSimulation = session('bulk_simulation');

        return view('pricing.index', compact(
            'priceTables',
            'promotions',
            'groups',
            'histories',
            'discountAuths',
            'products',
            'services',
            'categories',
            'branches',
            'convenios',
            'tutors',
            'bulkSimulation',
            'branchId'
        ));
    }

    public function storeTable(Request $request)
    {
        if (!Gate::allows('pricing.manage')) {
            abort(403, 'Sem permissão para gerenciar tabelas de preços.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:40',
            'scope' => 'required|in:general,branch,customer_group,convenio,channel',
            'channel' => 'required|in:all,pdv,portal,public,invoice',
            'branch_id' => 'nullable|exists:branches,id',
            'convenio_id' => 'nullable|exists:convenios,id',
            'customer_group_id' => 'nullable|exists:customer_groups,id',
            'priority' => 'nullable|integer|min:1|max:999',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'description' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();
        $forcedBranch = $this->resolveBranchScope($user);

        $table = PriceTable::create([
            'name' => trim($validated['name']),
            'code' => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : null,
            'scope' => $validated['scope'],
            'channel' => $validated['channel'],
            'branch_id' => $forcedBranch ?? ($validated['branch_id'] ?? null),
            'convenio_id' => $validated['convenio_id'] ?? null,
            'customer_group_id' => $validated['customer_group_id'] ?? null,
            'priority' => (int) ($validated['priority'] ?? 100),
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'is_active' => true,
            'description' => $validated['description'] ?? null,
            'created_by' => $user->id,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'price_table' => $table], 201);
        }

        return redirect()->route('pricing.index', ['tab' => 'tabelas'])->with('success', "Tabela de preços \"{$table->name}\" criada.");
    }

    public function destroyTable(Request $request, PriceTable $priceTable)
    {
        if (!Gate::allows('pricing.manage')) {
            abort(403);
        }
        $this->assertBranchOwned($priceTable->branch_id);

        $priceTable->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('pricing.index', ['tab' => 'tabelas'])->with('success', 'Tabela de preços removida.');
    }

    public function storeTableItem(Request $request, PriceTable $priceTable)
    {
        if (!Gate::allows('pricing.manage')) {
            abort(403);
        }
        $this->assertBranchOwned($priceTable->branch_id);

        $validated = $request->validate([
            'item_type' => 'required|in:product,service',
            'product_id' => 'required_if:item_type,product|nullable|exists:products,id',
            'service_id' => 'required_if:item_type,service|nullable|exists:services,id',
            'pricing_mode' => 'nullable|in:unit,fractional',
            'species' => 'nullable|in:dog,cat,bird,rodent,reptile,other',
            'size' => 'nullable|in:mini,small,medium,large,giant',
            'min_quantity' => 'nullable|numeric|min:0.001',
            'price' => 'required|numeric|min:0',
        ]);

        $item = PriceTableItem::create([
            'price_table_id' => $priceTable->id,
            'item_type' => $validated['item_type'],
            'product_id' => $validated['item_type'] === 'product' ? $validated['product_id'] : null,
            'service_id' => $validated['item_type'] === 'service' ? $validated['service_id'] : null,
            'pricing_mode' => $validated['pricing_mode'] ?? 'unit',
            'species' => $validated['species'] ?? null,
            'size' => $validated['size'] ?? null,
            'min_quantity' => (float) ($validated['min_quantity'] ?? 1),
            'price' => round((float) $validated['price'], 2),
            'is_active' => true,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'item' => $item], 201);
        }

        return redirect()->route('pricing.index', ['tab' => 'tabelas'])->with('success', 'Item adicionado à tabela de preços.');
    }

    public function destroyTableItem(Request $request, PriceTableItem $item)
    {
        if (!Gate::allows('pricing.manage')) {
            abort(403);
        }
        $this->assertBranchOwned($item->priceTable?->branch_id);

        $item->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('pricing.index', ['tab' => 'tabelas'])->with('success', 'Item removido da tabela.');
    }

    public function storePromotion(Request $request)
    {
        if (!Gate::allows('pricing.manage')) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:40',
            'rule_type' => 'required|in:fixed_price,percent_discount,fixed_discount,quantity_tier',
            'value' => 'required|numeric|min:0',
            'min_quantity' => 'nullable|numeric|min:0.001',
            'channel' => 'required|in:all,pdv,portal,public,invoice',
            'stackable' => 'nullable|boolean',
            'priority' => 'nullable|integer|min:1|max:999',
            'branch_id' => 'nullable|exists:branches,id',
            'customer_group_id' => 'nullable|exists:customer_groups,id',
            'category_id' => 'nullable|exists:categories,id',
            'product_id' => 'nullable|exists:products,id',
            'service_id' => 'nullable|exists:services,id',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
        ]);

        if (in_array($validated['rule_type'], ['percent_discount', 'quantity_tier'], true) && (float) $validated['value'] > 100) {
            throw ValidationException::withMessages(['value' => 'O desconto percentual não pode ultrapassar 100%.']);
        }

        $user = auth()->user();
        $forcedBranch = $this->resolveBranchScope($user);

        $promo = CommercialPromotion::create([
            'branch_id' => $forcedBranch ?? ($validated['branch_id'] ?? null),
            'customer_group_id' => $validated['customer_group_id'] ?? null,
            'category_id' => $validated['category_id'] ?? null,
            'product_id' => $validated['product_id'] ?? null,
            'service_id' => $validated['service_id'] ?? null,
            'name' => trim($validated['name']),
            'code' => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : null,
            'rule_type' => $validated['rule_type'],
            'value' => round((float) $validated['value'], 2),
            'min_quantity' => (float) ($validated['min_quantity'] ?? 1),
            'channel' => $validated['channel'],
            'stackable' => $request->boolean('stackable', false),
            'priority' => (int) ($validated['priority'] ?? 100),
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'promotion' => $promo], 201);
        }

        return redirect()->route('pricing.index', ['tab' => 'promocoes'])->with('success', "Promoção \"{$promo->name}\" criada.");
    }

    public function togglePromotion(Request $request, CommercialPromotion $promotion)
    {
        if (!Gate::allows('pricing.manage')) {
            abort(403);
        }
        $this->assertBranchOwned($promotion->branch_id);

        $promotion->update(['is_active' => !$promotion->is_active]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'is_active' => $promotion->is_active]);
        }

        return redirect()->route('pricing.index', ['tab' => 'promocoes'])->with('success', 'Status da promoção atualizado.');
    }

    public function destroyPromotion(Request $request, CommercialPromotion $promotion)
    {
        if (!Gate::allows('pricing.manage')) {
            abort(403);
        }
        $this->assertBranchOwned($promotion->branch_id);

        $promotion->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('pricing.index', ['tab' => 'promocoes'])->with('success', 'Promoção removida.');
    }

    public function storeGroup(Request $request)
    {
        if (!Gate::allows('pricing.manage')) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'nullable|string|max:40',
            'description' => 'nullable|string|max:255',
            'default_discount_percent' => 'nullable|numeric|min:0|max:100',
        ]);

        $group = CustomerGroup::create([
            'branch_id' => $this->resolveBranchScope(auth()->user()),
            'name' => trim($validated['name']),
            'code' => !empty($validated['code']) ? strtoupper(trim($validated['code'])) : null,
            'description' => $validated['description'] ?? null,
            'default_discount_percent' => round((float) ($validated['default_discount_percent'] ?? 0), 2),
            'is_active' => true,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'group' => $group], 201);
        }

        return redirect()->route('pricing.index', ['tab' => 'grupos'])->with('success', "Grupo \"{$group->name}\" criado.");
    }

    public function attachTutorToGroup(Request $request, CustomerGroup $group)
    {
        if (!Gate::allows('pricing.manage')) {
            abort(403);
        }
        $this->assertBranchOwned($group->branch_id);

        $validated = $request->validate([
            'tutor_id' => 'required|exists:tutors,id',
        ]);

        $group->tutors()->syncWithoutDetaching([
            $validated['tutor_id'] => [
                'assigned_by' => auth()->id(),
                'assigned_at' => now(),
            ],
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('pricing.index', ['tab' => 'grupos'])->with('success', 'Tutor vinculado ao grupo de clientes.');
    }

    public function detachTutorFromGroup(Request $request, CustomerGroup $group, Tutor $tutor)
    {
        if (!Gate::allows('pricing.manage')) {
            abort(403);
        }
        $this->assertBranchOwned($group->branch_id);

        $group->tutors()->detach($tutor->id);

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('pricing.index', ['tab' => 'grupos'])->with('success', 'Tutor removido do grupo.');
    }

    public function destroyGroup(Request $request, CustomerGroup $group)
    {
        if (!Gate::allows('pricing.manage')) {
            abort(403);
        }
        $this->assertBranchOwned($group->branch_id);

        $group->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('pricing.index', ['tab' => 'grupos'])->with('success', 'Grupo de clientes removido.');
    }

    public function simulateBulk(Request $request)
    {
        if (!Gate::allows('pricing.bulk-adjust')) {
            abort(403, 'Sem permissão para simular ou aplicar reajuste em lote.');
        }

        $validated = $request->validate([
            'target_type' => 'required|in:products,services',
            'category_id' => 'nullable|exists:categories,id',
            'only_active' => 'nullable|boolean',
            'adjustment_mode' => 'required|in:percent,fixed',
            'adjustment_value' => 'required|numeric',
            'rounding' => 'nullable|in:none,0.05,0.10,0.90,0.99',
        ]);

        $simulation = $this->bulkService->simulate([
            'target_type' => $validated['target_type'],
            'category_id' => $validated['category_id'] ?? null,
            'only_active' => $request->boolean('only_active', true),
            'adjustment_mode' => $validated['adjustment_mode'],
            'adjustment_value' => (float) $validated['adjustment_value'],
            'rounding' => $validated['rounding'] ?? 'none',
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'simulation' => $simulation]);
        }

        return redirect()->route('pricing.index', ['tab' => 'reajuste'])->with('bulk_simulation', $simulation);
    }

    public function applyBulk(Request $request)
    {
        if (!Gate::allows('pricing.bulk-adjust')) {
            abort(403, 'Sem permissão para aplicar reajuste em lote.');
        }

        $validated = $request->validate([
            'target_type' => 'required|in:products,services',
            'category_id' => 'nullable|exists:categories,id',
            'only_active' => 'nullable|boolean',
            'adjustment_mode' => 'required|in:percent,fixed',
            'adjustment_value' => 'required|numeric',
            'rounding' => 'nullable|in:none,0.05,0.10,0.90,0.99',
            'reason' => 'required|string|min:3|max:255',
        ]);

        $result = $this->bulkService->apply([
            'target_type' => $validated['target_type'],
            'category_id' => $validated['category_id'] ?? null,
            'only_active' => $request->boolean('only_active', true),
            'adjustment_mode' => $validated['adjustment_mode'],
            'adjustment_value' => (float) $validated['adjustment_value'],
            'rounding' => $validated['rounding'] ?? 'none',
        ], auth()->user(), $validated['reason'], $this->resolveBranchScope(auth()->user()));

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'result' => $result]);
        }

        return redirect()->route('pricing.index', ['tab' => 'historico'])
            ->with('success', sprintf('Reajuste em lote aplicado em %d item(ns) com histórico auditado.', $result['applied_count']));
    }

    public function simulateItem(Request $request)
    {
        $validated = $request->validate([
            'item_type' => 'required|in:product,service',
            'item_id' => 'required|integer',
            'quantity' => 'nullable|numeric|gt:0',
            'channel' => 'nullable|in:pdv,portal,public,invoice',
            'tutor_id' => 'nullable|exists:tutors,id',
            'pet_id' => 'nullable|exists:pets,id',
            'pricing_mode' => 'nullable|in:unit,fractional',
        ]);

        $tutor = !empty($validated['tutor_id']) ? Tutor::find($validated['tutor_id']) : null;
        $pet = !empty($validated['pet_id']) ? Pet::find($validated['pet_id']) : null;
        $ctx = [
            'channel' => $validated['channel'] ?? PricingService::CHANNEL_PDV,
            'branch_id' => $this->resolveBranchScope(auth()->user()) ?? auth()->user()?->branch_id,
            'tutor' => $tutor,
            'pet' => $pet,
            'pricing_mode' => $validated['pricing_mode'] ?? 'unit',
        ];
        $qty = (float) ($validated['quantity'] ?? 1);

        if ($validated['item_type'] === 'product') {
            $product = Product::findOrFail($validated['item_id']);
            $resolved = $this->pricingService->resolveProductPrice($product, $qty, $ctx);
        } else {
            $service = Service::with('priceTiers')->findOrFail($validated['item_id']);
            $resolved = $this->pricingService->resolveServicePrice($service, $qty, $ctx);
        }

        return response()->json(['success' => true, 'pricing' => $resolved]);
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

    private function assertBranchOwned(?int $targetBranchId): void
    {
        $scope = $this->resolveBranchScope(auth()->user());
        if ($scope !== null && $targetBranchId !== null && (int) $targetBranchId !== $scope) {
            abort(403, 'Este registro pertence a outra filial.');
        }
    }
}
