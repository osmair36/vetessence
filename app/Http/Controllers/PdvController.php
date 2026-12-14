<?php

namespace App\Http\Controllers;

use App\Events\InvoicePaid;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServicePriceTier;
use App\Models\Tutor;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PdvController extends Controller
{
    public function __construct(
        protected PaymentService $paymentService,
    ) {
        $this->middleware('can:financeiro');
    }

    public function index()
    {
        $services = Service::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $gateways = PaymentGateway::where('is_active', true)
            ->where(fn ($q) => $q->where('channel', 'pdv')->orWhere('channel', 'both'))
            ->get();

        return view('pdv.index', compact('services', 'products', 'gateways'));
    }

    public function search(Request $request)
    {
        $query = $request->get('q', '');

        $tutors = Tutor::where('name', 'like', "%{$query}%")
            ->orWhere('phone', 'like', "%{$query}%")
            ->orWhere('cpf', 'like', "%{$query}%")
            ->with('pets')
            ->limit(10)
            ->get()
            ->map(fn ($t) => [
                'id'    => $t->id,
                'name'  => $t->name,
                'phone' => $t->phone,
                'pets'  => $t->pets->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'species' => $p->species, 'size' => $p->size ?? null]),
            ]);

        return response()->json($tutors);
    }

    public function serviceTiers(Request $request, Service $service)
    {
        $tiers = ServicePriceTier::where('service_id', $service->id)->get();

        return response()->json([
            'base_price' => $service->price,
            'tiers' => $tiers->map(fn ($t) => [
                'species' => $t->species,
                'size'    => $t->size,
                'price'   => $t->price,
            ]),
        ]);
    }

    public function checkout(Request $request)
    {
        $request->validate([
            'items'          => 'required|array|min:1',
            'items.*.type'   => 'required|in:service,product',
            'items.*.id'     => 'required|integer',
            'items.*.qty'    => 'required|integer|min:1',
            'items.*.price'  => 'required|numeric|min:0',
            'items.*.name'   => 'required|string',
            'payment_method' => 'required|in:cash,card,pix,gateway',
            'tutor_id'       => 'nullable|exists:tutors,id',
            'pet_id'         => 'nullable|exists:pets,id',
            'gateway_id'     => 'nullable|exists:payment_gateways,id',
            'discount'       => 'nullable|numeric|min:0',
        ]);

        $paymentMethodMap = [
            'cash'    => 'dinheiro',
            'pix'     => 'pix',
            'card'    => 'cartao_credito',
            'gateway' => 'cartao_credito',
        ];
        $mappedMethod = $paymentMethodMap[$request->payment_method] ?? $request->payment_method;

        DB::beginTransaction();
        try {
            $tutor = $request->tutor_id ? Tutor::find($request->tutor_id) : null;

            foreach ($request->items as $item) {
                if ($item['type'] === 'product') {
                    $product = Product::lockForUpdate()->find($item['id']);
                    if (!$product) {
                        throw new \RuntimeException("Produto #{$item['id']} não encontrado.");
                    }
                    if ((float) $product->stock < (float) $item['qty']) {
                        throw new \RuntimeException(
                            "Estoque insuficiente para \"{$product->name}\" (disponível: {$product->stock})."
                        );
                    }
                }
            }

            $subtotal = round(collect($request->items)->sum(fn ($i) => $i['price'] * $i['qty']), 2);
            $discount = round((float) ($request->discount ?? 0), 2);
            $total    = round(max(0, $subtotal - $discount), 2);

            $invoiceData = [
                'invoice_number' => Invoice::generateNumber(),
                'tutor_id'       => $tutor?->id,
                'pet_id'         => $request->pet_id,
                'user_id'        => auth()->id(),
                'subtotal'       => $subtotal,
                'discount'       => $discount,
                'total'          => $total,
                'status'         => 'pending',
                'payment_method' => $mappedMethod,
                'notes'          => 'Venda PDV — ' . now()->format('d/m/Y H:i'),
                'due_date'       => today(),
                'branch_id'      => auth()->user()->branch_id ?? null,
            ];

            if (Schema::hasColumn('invoices', 'origin')) {
                $invoiceData['origin'] = 'pdv';
            }

            $invoice = Invoice::create($invoiceData);

            foreach ($request->items as $item) {
                $isProduct = $item['type'] === 'product';
                InvoiceItem::create([
                    'invoice_id'  => $invoice->id,
                    'description' => $item['name'],
                    'quantity'    => $item['qty'],
                    'unit_price'  => $item['price'],
                    'total'       => round($item['price'] * $item['qty'], 2),
                    'item_type'   => $item['type'],
                    'item_id'     => $item['id'],
                    'product_id'  => $isProduct ? $item['id'] : null,
                    'service_id'  => !$isProduct ? $item['id'] : null,
                    'branch_id'   => $invoice->branch_id,
                ]);
            }

            $gatewayResult = null;
            $shouldDispatchPaid = false;

            // Pagamento em dinheiro ou PIX presencial — liquida e dispara InvoicePaid (baixa estoque + fiscal)
            if (in_array($request->payment_method, ['cash', 'pix'], true)) {
                $invoice->update([
                    'status'         => 'paid',
                    'paid_at'        => now(),
                    'payment_method' => $mappedMethod,
                ]);
                $shouldDispatchPaid = true;
            } elseif ($request->payment_method === 'gateway') {
                $gatewayResult = $this->paymentService->charge($invoice, 'pdv');
            }

            DB::commit();

            if ($shouldDispatchPaid) {
                InvoicePaid::dispatch($invoice->fresh());
            }

            return response()->json([
                'success'     => true,
                'invoice_id'  => $invoice->id,
                'invoice_url' => route('invoices.show', $invoice),
                'total'       => number_format($total, 2, ',', '.'),
                'gateway'     => $gatewayResult,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
