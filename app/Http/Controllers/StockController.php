<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Branch;
use App\Services\Nfe\NfeService;
use App\Services\StockForecastService;
use App\Services\DocumentPdfService;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:stock.view')->only([
            'movements', 'dashboard', 'reorderSuggestions', 'expiring',
            'movementsPrint', 'movementsPdf', 'expiringPrint', 'expiringPdf'
        ]);
        $this->middleware('can:stock.create')->only(['create', 'store']);
        $this->middleware('can:stock.transfer')->only(['transferForm', 'transfer']);
        $this->middleware('can:stock.reorder.convert')->only(['convertReorderToPurchaseOrder']);
    }

    public function movements(Request $request)
    {
        $query = StockMovement::with(['product', 'user']);

        if ($request->product_id) {
            $query->where('product_id', $request->product_id);
        }

        if ($request->type) {
            $query->where('type', $request->type);
        }

        if ($request->date_from) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $movements = $query->orderBy('created_at', 'desc')->get();

        $products = Product::orderBy('name')->get();

        return view('stock.movements', compact('movements', 'products'));
    }

    public function create()
    {
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        return view('stock.create', compact('products', 'branches'));
    }

    public function store(Request $request)
    {
        $rules = [
            'product_id' => 'required|exists:products,id',
            'type'       => 'required|in:entry,exit,adjustment,loss,return,transfer',
            'adjustment_direction' => 'nullable|in:in,out',
            'quantity'   => 'required|numeric|min:0.01',
            'batch_number' => 'nullable|string|max:100',
            'expiry_date'  => 'nullable|date',
            'notes'        => 'nullable|string',
        ];

        if ($request->type === 'transfer') {
            $rules['from_branch_id'] = 'required|exists:branches,id';
            $rules['to_branch_id'] = 'required|exists:branches,id|different:from_branch_id';
        } else {
            $rules['branch_id'] = 'required|exists:branches,id';
        }

        $data = $request->validate($rules);

        $product = Product::findOrFail($data['product_id']);

        if ($data['type'] === 'transfer') {
            if ($data['quantity'] > $product->stock) {
                return back()->withErrors(['quantity' => 'Quantidade superior ao estoque disponível do produto.'])->withInput();
            }
            if ($data['from_branch_id'] === $data['to_branch_id']) {
                return back()->withErrors(['to_branch_id' => 'A unidade de destino deve ser diferente da origem.'])->withInput();
            }

            $currentStock = $product->stock;

            StockMovement::create([
                'product_id'   => $data['product_id'],
                'quantity'     => $data['quantity'],
                'type'         => 'transfer_out',
                'branch_id'    => $data['from_branch_id'],
                'user_id'      => auth()->id(),
                'notes'        => "Transferido para filial #{$data['to_branch_id']}. " . ($data['notes'] ?? ''),
                'balance_after' => $currentStock,
            ]);

            StockMovement::create([
                'product_id'   => $data['product_id'],
                'quantity'     => $data['quantity'],
                'type'         => 'transfer_in',
                'branch_id'    => $data['to_branch_id'],
                'user_id'      => auth()->id(),
                'notes'        => "Recebido da filial #{$data['from_branch_id']}. " . ($data['notes'] ?? ''),
                'balance_after' => $currentStock,
            ]);

            return redirect()->route('stock.movements')
                ->with('success', 'Transferência realizada com sucesso.');
        }

        $isPositive = in_array($data['type'], ['entry', 'return'], true)
            || ($data['type'] === 'adjustment' && ($data['adjustment_direction'] ?? 'out') === 'in');

        \Illuminate\Support\Facades\DB::transaction(function () use ($data, $isPositive) {
            $lockedProduct = Product::where('id', $data['product_id'])->lockForUpdate()->firstOrFail();
            $currentStock = (float) $lockedProduct->stock;

            if ($isPositive) {
                $qty = (float) $data['quantity'];
                $balanceAfter = round($currentStock + $qty, 4);
                $lockedProduct->increment('stock', $qty);
            } else {
                $qty = (float) $data['quantity'];
                if ($qty > $currentStock) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'quantity' => "Quantidade informada ({$qty}) supera o saldo disponível em estoque ({$currentStock}).",
                    ]);
                }
                $balanceAfter = round($currentStock - $qty, 4);
                if ($qty > 0) {
                    $lockedProduct->decrement('stock', $qty);
                }
            }

            $batchId = null;
            if ($isPositive && !empty($data['batch_number'])) {
                $batch = \App\Models\InventoryBatch::firstOrNew([
                    'product_id' => $lockedProduct->id,
                    'branch_id' => $data['branch_id'],
                    'batch_number' => trim($data['batch_number']),
                ]);
                if (!$batch->exists) {
                    $batch->quantity_received = $qty;
                    $batch->quantity_available = $qty;
                    $batch->unit = $lockedProduct->stock_unit ?: 'un';
                    $batch->status = 'active';
                    $batch->expiration_date = $data['expiry_date'] ?? null;
                    $batch->unit_cost = (float) ($lockedProduct->cost_price ?? 0);
                    $batch->save();
                } else {
                    $batch->increment('quantity_available', $qty);
                    $batch->increment('quantity_received', $qty);
                    if (!empty($data['expiry_date']) && !$batch->expiration_date) {
                        $batch->update(['expiration_date' => $data['expiry_date']]);
                    }
                }
                $batchId = $batch->id;
            }

            StockMovement::create([
                'product_id'         => $lockedProduct->id,
                'inventory_batch_id' => $batchId,
                'type'               => $data['type'],
                'quantity'           => $qty,
                'branch_id'          => $data['branch_id'],
                'batch_number'       => $data['batch_number'] ?? null,
                'expiry_date'        => $data['expiry_date'] ?? null,
                'user_id'            => auth()->id(),
                'notes'              => $data['notes'] ?? null,
                'balance_after'      => $balanceAfter,
            ]);
        });

        return redirect()->route('stock.movements')
            ->with('success', 'Movimentação registrada com sucesso.');
    }

    public function transferForm()
    {
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        return view('stock.transfer', compact('products', 'branches'));
    }

    public function transfer(Request $request, NfeService $nfeService)
    {
        $data = $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|numeric|min:0.01',
            'from_branch_id' => 'required|exists:branches,id',
            'to_branch_id' => 'required|exists:branches,id|different:from_branch_id',
            'notes' => 'nullable|string',
            'emitir_nfe' => 'nullable|boolean',
        ]);

        $product = Product::findOrFail($data['product_id']);
        $fromBranch = Branch::findOrFail($data['from_branch_id']);
        $toBranch = Branch::findOrFail($data['to_branch_id']);

        if ((float) $data['quantity'] > (float) $product->stock) {
            return back()->withErrors(['quantity' => 'Quantidade superior ao estoque disponível do produto.'])->withInput();
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($data) {
            $lockedProduct = Product::where('id', $data['product_id'])->lockForUpdate()->firstOrFail();
            if ((float) $data['quantity'] > (float) $lockedProduct->stock) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'quantity' => 'Quantidade superior ao estoque disponível do produto.',
                ]);
            }
            $currentStock = (float) $lockedProduct->stock;

            StockMovement::create([
                'product_id'   => $data['product_id'],
                'quantity'     => $data['quantity'],
                'type'         => 'transfer_out',
                'branch_id'    => $data['from_branch_id'],
                'user_id'      => auth()->id(),
                'notes'        => "Transferido para filial #{$data['to_branch_id']}. " . ($data['notes'] ?? ''),
                'balance_after' => $currentStock,
            ]);

            StockMovement::create([
                'product_id'   => $data['product_id'],
                'quantity'     => $data['quantity'],
                'type'         => 'transfer_in',
                'branch_id'    => $data['to_branch_id'],
                'user_id'      => auth()->id(),
                'notes'        => "Recebido da filial #{$data['from_branch_id']}. " . ($data['notes'] ?? ''),
                'balance_after' => $currentStock,
            ]);
        });

        if (!empty($data['emitir_nfe'])) {
            $result = $nfeService->emitirTransferencia(
                $product,
                $fromBranch,
                $toBranch,
                (float) $data['quantity'],
                auth()->user(),
            );

            if (!$result->success) {
                return redirect()->route('stock.movements')
                    ->with('warning', "Transferência realizada, mas falha ao emitir NF-e: {$result->errorMessage}");
            }
        }

        return redirect()->route('stock.movements')
            ->with('success', 'Transferência realizada com sucesso.');
    }

    public function reorderSuggestions(StockForecastService $service)
    {
        $suggestions = $service->suggestPurchaseOrder();
        $suppliers = \App\Models\Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return view('stock.reorder-suggestions', compact('suggestions', 'suppliers'));
    }

    public function convertReorderToPurchaseOrder(Request $request, StockForecastService $service)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|gt:0',
            'supplier_id' => 'nullable|exists:suppliers,id',
        ]);

        $orders = $service->convertToPurchaseOrders(
            $data['items'],
            auth()->user(),
            auth()->user()?->branch_id,
            $data['supplier_id'] ?? null
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'orders_count' => $orders->count(),
                'order_ids' => $orders->pluck('id')->all(),
            ], 201);
        }

        if ($orders->count() === 1) {
            return redirect()->route('purchase-orders.show', $orders->first())
                ->with('success', 'Pedido de compra gerado a partir das sugestões de reposição.');
        }

        return redirect()->route('purchase-orders.index')
            ->with('success', sprintf('%d pedido(s) de compra gerado(s) em rascunho a partir da reposição.', $orders->count()));
    }

    public function expiring(StockForecastService $service, \App\Services\ProductExpiryAlertService $expiryService, Request $request)
    {
        $expiryService->syncAllAlerts();
        $alertDays = $expiryService->getAlertDays();
        $defaultWindow = max($alertDays);
        $days = $request->integer('days', $defaultWindow);

        $products = $service->expiringProducts($days);
        $summary = $expiryService->getDashboardSummary();
        $expiredProducts = $summary['expired_products'];
        $activeAlerts = $summary['active_alerts'];
        $recentHistory = $summary['recent_history'];

        return view('stock.expiring', compact(
            'products', 'days', 'alertDays', 'expiredProducts', 'activeAlerts', 'recentHistory'
        ));
    }

    public function updateExpiryAlertSettings(\App\Services\ProductExpiryAlertService $expiryService, Request $request)
    {
        $validated = $request->validate([
            'alert_1_days' => 'required|integer|min:1|max:730',
            'alert_2_days' => 'required|integer|min:1|max:730',
            'alert_3_days' => 'required|integer|min:1|max:730',
        ]);

        $expiryService->saveAlertDays(
            (int) $validated['alert_1_days'],
            (int) $validated['alert_2_days'],
            (int) $validated['alert_3_days']
        );
        $expiryService->syncAllAlerts();

        return redirect()->route('stock.expiring')
            ->with('success', 'Antecedências dos 3 avisos automáticos de vencimento salvas e sincronizadas!');
    }

    public function acknowledgeExpiryAlert(\App\Models\ProductExpiryAlert $alert, \App\Services\ProductExpiryAlertService $expiryService, Request $request)
    {
        $expiryService->acknowledge($alert, auth()->id(), $request->input('notes'));

        return back()->with('success', 'Ciência registrada para o aviso de vencimento.');
    }

    public function dashboard(StockForecastService $service)
    {
        $totalProducts = Product::where('is_active', true)->count();
        $lowStock = Product::whereColumn('stock', '<=', 'min_stock')->where('is_active', true)->count();
        $belowReorder = Product::needingReorder()->count();
        $expiringSoon = Product::expiringSoon(30)->count();
        $expired = Product::expired()->count();
        $totalStockValue = Product::where('is_active', true)->get()->sum(fn ($p) => $p->stock * $p->cost_price);

        return view('stock.index', compact(
            'totalProducts', 'lowStock', 'belowReorder',
            'expiringSoon', 'expired', 'totalStockValue'
        ));
    }

    public function movementsPrint(Request $request)
    {
        $query = StockMovement::with(['product', 'user']);

        if ($request->product_id) {
            $query->where('product_id', $request->product_id);
        }

        if ($request->type) {
            $query->where('type', $request->type);
        }

        if ($request->date_from) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $movements = $query->orderBy('created_at', 'desc')->get();

        return view('stock.movements-print', [
            'movements' => $movements,
            'pdfUrl' => route('stock.movements.pdf', $request->query()),
        ]);
    }

    public function movementsPdf(Request $request)
    {
        $query = StockMovement::with(['product', 'user']);

        if ($request->product_id) {
            $query->where('product_id', $request->product_id);
        }

        if ($request->type) {
            $query->where('type', $request->type);
        }

        if ($request->date_from) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $movements = $query->orderBy('created_at', 'desc')->get();
        $filename = 'movimentacoes-estoque-' . date('Y-m-d') . '.pdf';

        return DocumentPdfService::download('stock.movements-print', [
            'movements' => $movements,
        ], $filename, 'landscape');
    }

    public function expiringPrint(StockForecastService $service, Request $request)
    {
        $days = $request->integer('days', 30);
        $products = $service->expiringProducts($days);

        return view('stock.expiring-print', [
            'products' => $products,
            'days' => $days,
            'pdfUrl' => route('stock.expiring.pdf', ['days' => $days]),
        ]);
    }

    public function expiringPdf(StockForecastService $service, Request $request)
    {
        $days = $request->integer('days', 30);
        $products = $service->expiringProducts($days);
        $filename = 'produtos-vencendo-' . $days . 'dias-' . date('Y-m-d') . '.pdf';

        return DocumentPdfService::download('stock.expiring-print', [
            'products' => $products,
            'days' => $days,
        ], $filename, 'landscape');
    }
}
