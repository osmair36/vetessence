<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Role;
use App\Services\DocumentPdfService;
use Illuminate\Http\Request;

class PurchaseOrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:purchase-orders.view')->only(['index', 'show', 'print', 'pdf']);
        $this->middleware('can:purchase-orders.create')->only(['create', 'store']);
        $this->middleware('can:purchase-orders.edit')->only(['edit', 'update']);
        $this->middleware('can:purchase-orders.delete')->only(['destroy']);
        $this->middleware('can:purchase-orders.approve')->only(['order']);
        $this->middleware('can:purchase-orders.receive')->only(['receive']);
    }

    public function index()
    {
        $orders = PurchaseOrder::with(['supplier', 'requester'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);
        return view('purchase-orders.index', compact('orders'));
    }

    public function create()
    {
        $branches = Branch::orderBy('name')->get();
        $suppliers = Supplier::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();
        return view('purchase-orders.create', compact('branches', 'suppliers', 'products'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'notes' => 'nullable|string',
            'branch_id' => 'nullable|exists:branches,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
        ]);

        $total = collect($data['items'])->sum(fn($i) => $i['quantity'] * $i['unit_price']);

        $order = PurchaseOrder::create([
            'order_number' => PurchaseOrder::generateNumber(),
            'supplier_id' => $data['supplier_id'],
            'requested_by' => auth()->id(),
            'status' => 'draft',
            'total' => $total,
            'notes' => $data['notes'] ?? null,
            'branch_id' => $data['branch_id'] ?? null,
        ]);

        foreach ($data['items'] as $item) {
            PurchaseOrderItem::create([
                'purchase_order_id' => $order->id,
                'product_id' => $item['product_id'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
            ]);
        }

        return redirect()->route('purchase-orders.show', $order)
            ->with('success', 'Pedido de compra criado.');
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['supplier', 'requester', 'approver', 'items.product']);
        return view('purchase-orders.show', compact('purchaseOrder'));
    }

    public function edit(PurchaseOrder $purchaseOrder)
    {
        if ($purchaseOrder->status !== 'draft') {
            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('error', 'Apenas pedidos em rascunho podem ser editados.');
        }
        $branches = Branch::orderBy('name')->get();
        $suppliers = Supplier::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();
        return view('purchase-orders.edit', compact('branches', 'purchaseOrder', 'suppliers', 'products'));
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder)
    {
        if ($purchaseOrder->status !== 'draft') {
            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('error', 'Apenas pedidos em rascunho podem ser editados.');
        }

        $data = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'notes' => 'nullable|string',
            'branch_id' => 'nullable|exists:branches,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
        ]);

        $total = collect($data['items'])->sum(fn($i) => $i['quantity'] * $i['unit_price']);

        $purchaseOrder->update([
            'supplier_id' => $data['supplier_id'],
            'total' => $total,
            'notes' => $data['notes'] ?? null,
            'branch_id' => $data['branch_id'] ?? null,
        ]);

        $purchaseOrder->items()->delete();
        foreach ($data['items'] as $item) {
            PurchaseOrderItem::create([
                'purchase_order_id' => $purchaseOrder->id,
                'product_id' => $item['product_id'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
            ]);
        }

        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('success', 'Pedido de compra atualizado.');
    }

    public function destroy(PurchaseOrder $purchaseOrder)
    {
        if ($purchaseOrder->status !== 'draft') {
            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('error', 'Apenas pedidos em rascunho podem ser excluídos.');
        }
        $purchaseOrder->items()->delete();
        $purchaseOrder->delete();
        return redirect()->route('purchase-orders.index')
            ->with('success', 'Pedido de compra excluído.');
    }

    public function order(PurchaseOrder $purchaseOrder)
    {
        if ($purchaseOrder->status !== 'draft') {
            return back()->with('error', 'Pedido já foi enviado.');
        }
        $purchaseOrder->update(['status' => 'ordered', 'ordered_at' => now()]);
        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('success', 'Pedido enviado ao fornecedor.');
    }

    public function receive(PurchaseOrder $purchaseOrder, Request $request)
    {
        if ($purchaseOrder->status !== 'ordered') {
            return back()->with('error', 'Pedido precisa estar como "enviado" para receber.');
        }

        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer',
            'items.*.received_quantity' => 'required|numeric|min:0',
            'items.*.batch_number' => 'nullable|string|max:100',
            'items.*.expiration_date' => 'nullable|date',
        ]);

        $hasIdempotencyCol = \Illuminate\Support\Facades\Schema::hasColumn('stock_movements', 'idempotency_key');

        \Illuminate\Support\Facades\DB::transaction(function () use ($purchaseOrder, $data, $hasIdempotencyCol) {
            $lockedOrder = PurchaseOrder::where('id', $purchaseOrder->id)->lockForUpdate()->firstOrFail();
            if ($lockedOrder->status !== 'ordered') {
                return;
            }

            $branchId = $lockedOrder->branch_id ?? auth()->user()?->branch_id;

            foreach ($data['items'] as $itemData) {
                // Escopa estritamente ao pedido atual (elimina IDOR)
                $poItem = $lockedOrder->items()->where('id', (int) $itemData['id'])->firstOrFail();
                $receivedQty = round((float) $itemData['received_quantity'], 4);
                $poItem->update(['received_quantity' => $receivedQty]);

                if ($receivedQty <= 0) {
                    continue;
                }

                $idemKey = "po-receive:{$lockedOrder->id}:item:{$poItem->id}";
                if ($hasIdempotencyCol && \App\Models\StockMovement::withoutBranch()->where('idempotency_key', $idemKey)->exists()) {
                    continue;
                }

                $product = Product::where('id', $poItem->product_id)->lockForUpdate()->first();
                if (!$product) {
                    continue;
                }

                $newBalance = round((float) $product->stock + $receivedQty, 4);
                $product->increment('stock', $receivedQty);

                $batchId = null;
                $batchNumber = !empty($itemData['batch_number']) ? trim((string) $itemData['batch_number']) : null;
                $expirationDate = $itemData['expiration_date'] ?? null;

                if ($batchNumber !== null || $expirationDate !== null) {
                    $resolvedBatchNum = $batchNumber ?: ('PO-' . $lockedOrder->order_number);
                    $batch = \App\Models\InventoryBatch::firstOrNew([
                        'product_id' => $product->id,
                        'branch_id' => $branchId,
                        'batch_number' => $resolvedBatchNum,
                    ]);
                    if (!$batch->exists) {
                        $batch->quantity_received = $receivedQty;
                        $batch->quantity_available = $receivedQty;
                        $batch->unit = $product->stock_unit ?: 'un';
                        $batch->status = 'active';
                        $batch->expiration_date = $expirationDate;
                        $batch->unit_cost = (float) ($poItem->unit_price ?? $product->cost_price ?? 0);
                        $batch->save();
                    } else {
                        $batch->increment('quantity_available', $receivedQty);
                        $batch->increment('quantity_received', $receivedQty);
                    }
                    $batchId = $batch->id;
                }

                $movementPayload = [
                    'product_id' => $product->id,
                    'inventory_batch_id' => $batchId,
                    'type' => 'entry',
                    'quantity' => $receivedQty,
                    'branch_id' => $branchId,
                    'batch_number' => $batchNumber,
                    'expiry_date' => $expirationDate,
                    'user_id' => auth()->id(),
                    'balance_after' => $newBalance,
                    'notes' => "Recebimento Pedido de Compra {$lockedOrder->order_number}",
                ];
                if ($hasIdempotencyCol) {
                    $movementPayload['idempotency_key'] = $idemKey;
                }

                \App\Models\StockMovement::create($movementPayload);
            }

            $lockedOrder->update(['status' => 'received', 'received_at' => now()]);
        });

        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('success', 'Pedido recebido e entrada de estoque registrada com sucesso.');
    }

    public function print(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['supplier', 'requester', 'approver', 'items.product']);

        return view('purchase-orders.print', [
            'purchaseOrder' => $purchaseOrder,
            'pdfUrl' => route('purchase-orders.pdf', $purchaseOrder),
        ]);
    }

    public function pdf(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['supplier', 'requester', 'approver', 'items.product']);
        $filename = 'pedido-compra-' . str_replace(['/', '\\'], '-', $purchaseOrder->order_number) . '.pdf';

        return DocumentPdfService::download('purchase-orders.print', [
            'purchaseOrder' => $purchaseOrder,
        ], $filename);
    }
}
