<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\Supplier;
use App\Services\DocumentPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:estoque');
    }

    public function index(Request $request)
    {
        $query = Product::with(['category', 'supplier']);

        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                  ->orWhere('sku', 'like', "%{$request->search}%")
                  ->orWhere('barcode', 'like', "%{$request->search}%");
            });
        }

        if ($request->barcode) {
            $barcode = trim((string) $request->barcode);
            $query->where(function ($q) use ($barcode) {
                $q->where('barcode', $barcode)
                    ->orWhere('sku', $barcode)
                    ->orWhere('barcode', 'like', "%{$barcode}%");
            });
        }

        if ($request->category_id) {
            $query->where('category_id', $request->category_id);
        }

        $products = $query->orderBy('name')->paginate(20);

        $categories = Category::where('type', 'product')->orderBy('name')->get();

        return view('products.index', compact('products', 'categories'));
    }

    public function create()
    {
        return redirect()->route('products.index');
    }

    public function store(Request $request)
    {
        $sku = trim((string) $request->input('sku', ''));
        $request->merge(['sku' => $sku !== '' ? $sku : null]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'manufacturer' => 'nullable|string|max:150',
            'product_type' => 'nullable|in:vaccine,dewormer,antiparasitic,medication,food,accessory,other',
            'sku' => 'nullable|string|max:50|unique:products,sku',
            'category_id' => 'nullable|exists:categories,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'cost_price' => 'nullable|numeric|min:0',
            'sale_price' => 'nullable|numeric|min:0',
            'stock' => 'nullable|numeric|min:0',
            'stock_unit' => 'nullable|in:ml,mg,g,comprimido,dose,un',
            'package_quantity' => 'nullable|numeric|gt:0',
            'batch_number' => 'nullable|string|max:100',
            'lot_number' => 'nullable|string|max:100',
            'expiration_date' => 'nullable|date',
            'active_ingredient' => 'nullable|string|max:200',
            'presentation' => 'nullable|string|max:120',
            'usage_instructions' => 'nullable|string|max:1000',
            'description' => 'nullable|string|max:2000',
            'target_species' => 'nullable|string|max:50',
            'reapplication_interval' => 'nullable|integer|min:1|max:3650',
            'reapplication_unit' => 'nullable|in:days,weeks,months|required_with:reapplication_interval',
            'dose_schedule_mode' => 'nullable|in:single,fixed_series,recurring,series_then_booster',
            'total_doses' => 'nullable|integer|min:1|max:24',
            'booster_interval_value' => 'nullable|integer|min:1|max:3650',
            'booster_interval_unit' => 'nullable|in:days,weeks,months|required_with:booster_interval_value',
            'auto_schedule_remaining_doses' => 'nullable|boolean',
            'is_active' => 'boolean',
            'available_online' => 'nullable|boolean',
        ]);

        $validated['stock'] = $validated['stock'] ?? 0;
        $validated['stock_unit'] = $validated['stock_unit'] ?? 'un';
        $validated['package_quantity'] = $validated['package_quantity'] ?? 1;
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['available_online'] = $request->boolean('available_online', false);
        if (!\Illuminate\Support\Facades\Schema::hasColumn('products', 'available_online')) {
            unset($validated['available_online']);
        }
        if ($request->has('auto_schedule_remaining_doses')) {
            $validated['auto_schedule_remaining_doses'] = $request->boolean('auto_schedule_remaining_doses', true);
        } else {
            $validated['auto_schedule_remaining_doses'] = true;
        }

        if (!\Illuminate\Support\Facades\Schema::hasColumn('products', 'reapplication_interval')) {
            unset($validated['active_ingredient'], $validated['target_species'], $validated['reapplication_interval'], $validated['reapplication_unit']);
        }
        if (!\Illuminate\Support\Facades\Schema::hasColumn('products', 'manufacturer')) {
            unset($validated['manufacturer'], $validated['product_type'], $validated['presentation'], $validated['usage_instructions']);
        }
        if (!\Illuminate\Support\Facades\Schema::hasColumn('products', 'dose_schedule_mode')) {
            unset($validated['dose_schedule_mode'], $validated['total_doses'], $validated['booster_interval_value'], $validated['booster_interval_unit'], $validated['auto_schedule_remaining_doses']);
        }

        $product = Product::create($validated);
        app(\App\Services\ProductExpiryAlertService::class)->syncForProduct($product);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'product' => $product], 201);
        }

        return redirect()->route('products.index')->with('success', 'Produto cadastrado com sucesso!');
    }

    public function show(Product $product)
    {
        $product->load(['category', 'supplier', 'movements.user']);
        return view('products.show', compact('product'));
    }

    public function edit($product)
    {
        return redirect()->route('products.index');
    }

    public function update(Request $request, Product $product)
    {
        $sku = trim((string) $request->input('sku', ''));
        $request->merge(['sku' => $sku !== '' ? $sku : null]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'manufacturer' => 'nullable|string|max:150',
            'product_type' => 'nullable|in:vaccine,dewormer,antiparasitic,medication,food,accessory,other',
            'sku' => 'nullable|string|max:50|unique:products,sku,' . $product->id,
            'category_id' => 'nullable|exists:categories,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'cost_price' => 'nullable|numeric|min:0',
            'sale_price' => 'nullable|numeric|min:0',
            'stock' => 'nullable|numeric|min:0',
            'batch_number' => 'nullable|string|max:100',
            'lot_number' => 'nullable|string|max:100',
            'expiration_date' => 'nullable|date',
            'active_ingredient' => 'nullable|string|max:200',
            'presentation' => 'nullable|string|max:120',
            'usage_instructions' => 'nullable|string|max:1000',
            'description' => 'nullable|string|max:2000',
            'target_species' => 'nullable|string|max:50',
            'reapplication_interval' => 'nullable|integer|min:1|max:3650',
            'reapplication_unit' => 'nullable|in:days,weeks,months|required_with:reapplication_interval',
            'dose_schedule_mode' => 'nullable|in:single,fixed_series,recurring,series_then_booster',
            'total_doses' => 'nullable|integer|min:1|max:24',
            'booster_interval_value' => 'nullable|integer|min:1|max:3650',
            'booster_interval_unit' => 'nullable|in:days,weeks,months|required_with:booster_interval_value',
            'auto_schedule_remaining_doses' => 'nullable|boolean',
            'is_active' => 'boolean',
            'available_online' => 'nullable|boolean',
        ]);

        if ($request->has('auto_schedule_remaining_doses')) {
            $validated['auto_schedule_remaining_doses'] = $request->boolean('auto_schedule_remaining_doses', true);
        }
        if ($request->has('available_online') && \Illuminate\Support\Facades\Schema::hasColumn('products', 'available_online')) {
            $validated['available_online'] = $request->boolean('available_online', false);
        } else {
            unset($validated['available_online']);
        }

        if (!\Illuminate\Support\Facades\Schema::hasColumn('products', 'reapplication_interval')) {
            unset($validated['active_ingredient'], $validated['target_species'], $validated['reapplication_interval'], $validated['reapplication_unit']);
        }
        if (!\Illuminate\Support\Facades\Schema::hasColumn('products', 'manufacturer')) {
            unset($validated['manufacturer'], $validated['product_type'], $validated['presentation'], $validated['usage_instructions']);
        }
        if (!\Illuminate\Support\Facades\Schema::hasColumn('products', 'dose_schedule_mode')) {
            unset($validated['dose_schedule_mode'], $validated['total_doses'], $validated['booster_interval_value'], $validated['booster_interval_unit'], $validated['auto_schedule_remaining_doses']);
        }

        $oldStock = (float) ($product->stock ?? 0);
        if (!$request->has('stock') || $validated['stock'] === null) {
            unset($validated['stock']);
        }

        $product->update($validated);

        if (isset($validated['stock'])) {
            $newStock = (float) $validated['stock'];
            if (abs($newStock - $oldStock) > 0.0001) {
                $branchId = auth()->user()?->branch_id
                    ?: \App\Models\Branch::where('is_active', true)->orderByDesc('is_main')->value('id');
                $userId = auth()->id() ?: \App\Models\User::orderBy('id')->value('id');
                if ($userId) {
                    \App\Models\StockMovement::create([
                        'product_id' => $product->id,
                        'branch_id' => $branchId,
                        'user_id' => $userId,
                        'type' => 'adjustment',
                        'quantity' => abs($newStock - $oldStock),
                        'unit' => $product->stock_unit ?: 'un',
                        'balance_after' => $newStock,
                        'notes' => sprintf('Ajuste de estoque na edição do produto (%s → %s)', $oldStock, $newStock),
                    ]);
                }
            }
        }

        app(\App\Services\ProductExpiryAlertService::class)->syncForProduct($product);

        return redirect()->route('products.index')->with('success', 'Produto atualizado com sucesso!');
    }

    public function destroy(Product $product)
    {
        if ($product->stock > 0) {
            return back()->with('error', 'Não é possível excluir produto com estoque.');
        }

        $product->delete();

        return redirect()->route('products.index')->with('success', 'Produto excluído com sucesso!');
    }

    public function inventoryPrint(Request $request)
    {
        $query = Product::with(['category', 'supplier']);

        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                  ->orWhere('sku', 'like', "%{$request->search}%");
            });
        }

        if ($request->category_id) {
            $query->where('category_id', $request->category_id);
        }

        $products = $query->orderBy('name')->get();

        return view('products.inventory-print', [
            'products' => $products,
            'pdfUrl' => route('products.inventory.pdf', $request->query()),
        ]);
    }

    public function inventoryPdf(Request $request)
    {
        $query = Product::with(['category', 'supplier']);

        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                  ->orWhere('sku', 'like', "%{$request->search}%");
            });
        }

        if ($request->category_id) {
            $query->where('category_id', $request->category_id);
        }

        $products = $query->orderBy('name')->get();
        $filename = 'inventario-estoque-' . date('Y-m-d') . '.pdf';

        return DocumentPdfService::download('products.inventory-print', [
            'products' => $products,
        ], $filename, 'landscape');
    }
}
