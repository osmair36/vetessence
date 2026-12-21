<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Tutor;
use App\Models\Service;
use App\Models\Product;
use App\Models\NfseConfig;
use App\Models\NfeConfig;
use App\Models\PaymentGateway;
use App\Events\InvoicePaid;
use App\Services\Nfse\NfseService;
use App\Services\Nfse\NfseResult;
use App\Services\Nfe\NfeService;
use App\Services\Nfe\NfeResult;
use App\Services\PaymentService;
use App\Services\DocumentPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:financeiro');
    }

    public function index(Request $request)
    {
        $query = Invoice::with(['tutor', 'pet', 'nfseInvoice', 'nfeInvoice'])
            ->withCount([
                'items as has_services' => fn($q) => $q->where('item_type', 'service'),
                'items as has_products' => fn($q) => $q->where('item_type', 'product'),
            ]);

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->date_from) {
            $query->whereDate('due_date', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->whereDate('due_date', '<=', $request->date_to);
        }

        $invoices = $query->orderByRaw("CASE status WHEN 'pending' THEN 1 WHEN 'overdue' THEN 2 WHEN 'cancelled' THEN 3 WHEN 'paid' THEN 4 ELSE 5 END")
            ->orderBy('invoice_number', 'desc')
            ->get();

        $hasNfseConfig = NfseConfig::where('is_active', true)->exists();
        $hasNfeConfig = NfeConfig::where('is_active', true)->exists();

        return view('invoices.index', compact('invoices', 'hasNfseConfig', 'hasNfeConfig'));
    }

    public function create(Request $request)
    {
        $tutors = Tutor::orderBy('name')->get();
        $services = Service::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('is_active', true)->where('stock', '>', 0)->orderBy('name')->get();
        
        $tutorId = $request->tutor_id;
        $tutor = $tutorId ? Tutor::with('primaryPets')->find($tutorId) : null;
        $returnTo = $request->query('return_to');

        return view('invoices.create', compact('tutors', 'services', 'products', 'tutor', 'returnTo'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tutor_id' => 'required|exists:tutors,id',
            'pet_id' => 'nullable|exists:pets,id',
            'due_date' => 'required|date',
            'items' => 'required|array|min:1',
            'items.*.description' => 'required|string',
            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.item_type' => 'required|string|in:service,product,avulso',
            'items.*.product_id' => 'required_if:items.*.item_type,product|exists:products,id',
            'items.*.service_id' => 'required_if:items.*.item_type,service|exists:services,id',
            'discount' => 'nullable|numeric|min:0',
            'discount_reason' => 'nullable|string|max:255',
        ]);

        DB::beginTransaction();
        try {
            $subtotalCents = 0;
            foreach ($validated['items'] as $item) {
                $subtotalCents += (int) round(((float) $item['quantity']) * ((float) $item['unit_price']) * 100);
            }

            $discountCents = (int) round(((float) ($validated['discount'] ?? 0)) * 100);
            if ($discountCents > 0 && !\Illuminate\Support\Facades\Gate::allows('pdv.discount')) {
                DB::rollBack();
                return back()->with('error', 'Você não possui permissão para conceder descontos.')->withInput();
            }
            if ($discountCents > $subtotalCents) {
                DB::rollBack();
                return back()->with('error', 'O desconto não pode ser maior que o subtotal da fatura.')->withInput();
            }

            $subtotal = round($subtotalCents / 100, 2);
            $discount = round($discountCents / 100, 2);
            $total = round(($subtotalCents - $discountCents) / 100, 2);

            $invoice = Invoice::create([
                'invoice_number' => Invoice::generateNumber(),
                'tutor_id' => $validated['tutor_id'],
                'pet_id' => $validated['pet_id'] ?? null,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'discount_authorized_by' => $discountCents > 0 ? auth()->id() : null,
                'discount_reason' => $discountCents > 0 ? ($validated['discount_reason'] ?? 'Desconto autorizado na fatura') : null,
                'total' => $total,
                'due_date' => $validated['due_date'],
                'status' => 'pending',
                'user_id' => auth()->id(),
            ]);

            foreach ($validated['items'] as $item) {
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'total' => $item['quantity'] * $item['unit_price'],
                    'item_type' => $item['item_type'] ?? 'service',
                    'product_id' => $item['product_id'] ?? null,
                    'service_id' => $item['service_id'] ?? null,
                ]);
            }

            DB::commit();
            $targetUrl = safe_return_to($request->input('return_to'), route('invoices.index'), $invoice->pet_id, null, $invoice->tutor_id);
            return redirect()->to($targetUrl)->with('success', 'Fatura criada com sucesso!');
        } catch (\Exception $e) {
            DB::rollBack();
            logger()->error('Erro ao criar fatura', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'input' => $request->except('_token'),
            ]);
            return back()->with('error', 'Erro ao criar fatura: ' . $e->getMessage())->withInput();
        }
    }

    public function show(Invoice $invoice)
    {
        $invoice->load([
            'tutor',
            'pet',
            'items.product',
            'creator',
            'nfseInvoice',
            'nfeInvoice',
            'appointments',
            'payments.receiver',
            'payments.gateway',
            'refunds.processor',
            'refunds.items',
            'cashSession.cashRegister',
        ]);

        $hasNfseConfig = NfseConfig::where('is_active', true)->exists();
        $hasNfeConfig = NfeConfig::where('is_active', true)->exists();

        $hasPdvGateway = PaymentGateway::withoutBranch()->active()->where(function ($q) {
            $q->where('channel', 'pdv')->orWhere('channel', 'both');
        })->where('provider', '!=', 'pix')->exists();

        $hasPixGateway = false;
        if ($invoice->branch_id) {
            $hasPixGateway = PaymentGateway::withoutBranch()->active()->where('provider', 'pix')
                ->where('branch_id', $invoice->branch_id)->exists();
        }
        if (!$hasPixGateway) {
            $hasPixGateway = PaymentGateway::withoutBranch()->active()->where('provider', 'pix')
                ->whereNull('branch_id')->exists();
        }

        return view('invoices.show', compact('invoice', 'hasNfseConfig', 'hasNfeConfig', 'hasPdvGateway', 'hasPixGateway'));
    }

    public function emitirNotaFiscal(Invoice $invoice, NfseService $nfseService, NfeService $nfeService)
    {
        $invoice->load('items');
        $user = auth()->user();
        $wantsJson = request()->expectsJson();

        if (!$user->can('nfse.emit') && !$user->can('nfe.emit')) {
            abort(403);
        }

        if ($invoice->status !== 'paid') {
            if ($wantsJson) return response()->json(['success' => false, 'message' => 'A nota fiscal só pode ser emitida após o pagamento da fatura.']);
            return back()->with('warning', 'A nota fiscal só pode ser emitida após o pagamento da fatura.');
        }

        $results = [];

        if ($user->can('nfse.emit')) {
            $results['nfse'] = $this->emitirNfseSePossivel($invoice, $nfseService);
        }

        if ($user->can('nfe.emit')) {
            $results['nfe'] = $this->emitirNfeSePossivel($invoice, $nfeService);
        }

        if (empty($results)) {
            if ($wantsJson) return response()->json(['success' => false, 'message' => 'Nenhuma nota fiscal necessária para esta fatura.']);
            return back()->with('info', 'Nenhuma nota fiscal necessária para esta fatura.');
        }

        // Check if any result is async (issuing)
        foreach ($results as $type => $result) {
            if ($result instanceof \App\Services\Nfe\NfeResult && $result->success && $result->nfceInvoiceId) {
                if ($wantsJson) {
                    return response()->json([
                        'issuing' => true,
                        'nfceInvoiceId' => $result->nfceInvoiceId,
                        'type' => $type,
                        'message' => 'NFC-e enviada para SEFAZ. Aguardando autorização...',
                    ]);
                }
                break;
            }
        }

        $messages = [];
        foreach ($results as $type => $result) {
            if ($result->success) {
                $messages[] = strtoupper($type) . ': emitida com sucesso.';
            } else {
                $messages[] = strtoupper($type) . ': ' . ($result->errorMessage ?? 'erro desconhecido');
            }
        }

        $hasError = collect($results)->contains(fn($r) => !$r->success);
        $flashType = $hasError ? 'warning' : 'success';

        if ($wantsJson) {
            return response()->json([
                'success' => !$hasError,
                'message' => implode(' | ', $messages),
            ]);
        }

        return back()->with($flashType, implode(' | ', $messages));
    }

    public function consultarNfceStatus(Invoice $invoice, \App\Services\Nfe\NfeService $nfeService, ?string $nfceInvoiceId = null)
    {
        $nfeInvoice = $invoice->nfeInvoice;

        if ($nfeInvoice && $nfeInvoice->status === 'issued') {
            return response()->json(['issued' => true]);
        }

        if ($nfeInvoice && $nfeInvoice->status === 'issuing' && $nfeInvoice->nfe_number) {
            $config = $nfeService->getConfig();
            if ($config && $config->provider === 'nfeio') {
                $provider = app(\App\Services\Nfe\NfeIoProvider::class);
                $apiInvoiceId = $nfceInvoiceId ?: $nfeInvoice->nfe_number;
                $result = $provider->consultarNfce($config, $apiInvoiceId);

                if ($result->success && $result->nfeNumber) {
                    $nfeInvoice->fill([
                        'nfe_number' => $result->nfeNumber,
                        'nfe_key' => $result->nfeKey,
                        'nfe_url_xml' => $result->xmlUrl,
                        'nfe_url_pdf' => $result->pdfUrl,
                        'danfe_url' => $result->danfeUrl,
                        'status' => 'issued',
                        'provider_response' => $result->rawResponse,
                    ])->save();

                    $invoice->update(['nfe_status' => 'issued']);

                    if (!empty($invoice->tutor?->email)) {
                        \App\Models\CommunicationQueue::create([
                            'branch_id' => $invoice->branch_id,
                            'tutor_id' => $invoice->tutor_id,
                            'pet_id' => $invoice->pet_id,
                            'channel' => 'email',
                            'destination' => $invoice->tutor->email,
                            'message_content' => "NFC-e emitida: {$result->nfeNumber} - Fatura {$invoice->invoice_number}. Acesse o sistema para visualizar o XML e DANFE.",
                            'status' => 'pending',
                            'scheduled_at' => now(),
                        ]);
                    }

                    return response()->json(['issued' => true, 'number' => $result->nfeNumber]);
                }

                return response()->json(['issuing' => true, 'status' => $result->flowStatus ?? 'Processando...']);
            }
        }

        return response()->json(['issued' => false, 'message' => 'NFC-e não encontrada ou não está sendo processada.']);
    }

    protected function emitirNfseSePossivel(Invoice $invoice, NfseService $nfseService): object
    {
        $hasServiceItems = $invoice->items->where('item_type', 'service')->isNotEmpty();

        if (!$hasServiceItems) {
            return (object) ['success' => true, 'message' => 'Nenhum serviço para emitir NFSe.'];
        }

        if ($invoice->nfse_status !== 'none') {
            return (object) ['success' => true, 'message' => 'NFSe já emitida anteriormente.'];
        }

        if (!NfseConfig::where('is_active', true)->exists()) {
            return NfseResult::error('NFSe não configurada. Configure o provedor de emissão em NFSe > Configurações.');
        }

        if (!$invoice->branch || !$invoice->branch->municipio_ibge) {
            return NfseResult::error('Dados fiscais da unidade incompletos. Configure o código IBGE no cadastro da unidade.');
        }

        return $nfseService->emitir($invoice);
    }

    protected function emitirNfeSePossivel(Invoice $invoice, NfeService $nfeService): object
    {
        $hasProductItems = $invoice->items->where('item_type', 'product')->isNotEmpty();

        if (!$hasProductItems) {
            return (object) ['success' => true, 'message' => 'Nenhum produto para emitir NFC-e.'];
        }

        if ($invoice->nfe_status !== 'none') {
            return (object) ['success' => true, 'message' => 'NFC-e já emitida anteriormente.'];
        }

        if (!NfeConfig::where('is_active', true)->exists()) {
            return NfeResult::error('NFC-e não configurada. Configure o provedor de emissão em NF-e / NFC-e > Configurações.');
        }

        if (!$invoice->branch || !$invoice->branch->cnpj) {
            return NfeResult::error('Dados fiscais da unidade incompletos. Configure o CNPJ no cadastro da unidade.');
        }

        return $nfeService->emitirNfce($invoice);
    }

    public function generatePix(Invoice $invoice)
    {
        if ($invoice->status === 'paid') {
            return response()->json(['error' => 'Fatura já foi paga.'], 400);
        }

        $qrcode = $invoice->generatePixCode();
        
        return response()->json([
            'qrcode' => $qrcode['qrcode_base64'],
            'payload' => $qrcode['payload'],
            'expiration' => $invoice->pix_expiration,
        ]);
    }

    public function edit(Invoice $invoice)
    {
        if ($invoice->status === 'paid') {
            return back()->with('error', 'Não é possível editar fatura paga.');
        }

        $invoice->load('items');
        $tutors = Tutor::orderBy('name')->get();

        return view('invoices.edit', compact('invoice', 'tutors'));
    }

    public function update(Request $request, Invoice $invoice)
    {
        if ($invoice->status === 'paid') {
            return back()->with('error', 'Não é possível editar fatura paga.');
        }

        $validated = $request->validate([
            'due_date' => 'required|date',
        ]);

        $invoice->update($validated);

        return redirect()->route('invoices.show', $invoice)->with('success', 'Fatura atualizada!');
    }

    public function destroy(Invoice $invoice)
    {
        if (in_array($invoice->status, ['paid', 'partially_paid', 'refunded'], true)
            || $invoice->payments()->exists()
            || $invoice->refunds()->exists()) {
            return back()->with('error', 'Faturas com pagamentos ou histórico financeiro não podem ser excluídas. Utilize Cancelamento ou Estorno para preservar a auditoria.');
        }

        $invoice->items()->delete();
        $invoice->delete();

        return redirect()->route('invoices.index')->with('success', 'Fatura excluída!');
    }

    public function cancel(Request $request, Invoice $invoice, \App\Services\Pdv\InvoiceRefundService $refundService)
    {
        if (!\Illuminate\Support\Facades\Gate::allows('pdv.cancel')) {
            abort(403, 'Sem permissão para cancelar faturas.');
        }

        if ($invoice->status === 'paid') {
            return back()->with('error', 'Não é possível cancelar fatura paga. Utilize a opção de Estorno / Devolução.');
        }

        $reason = trim((string) $request->input('reason', 'Cancelamento solicitado pelo operador'));
        $refundService->cancelPending($invoice, auth()->user(), $reason);

        return redirect()->route('invoices.index')->with('success', 'Fatura cancelada com histórico preservado!');
    }

    public function refund(Request $request, Invoice $invoice, \App\Services\Pdv\InvoiceRefundService $refundService)
    {
        if (!\Illuminate\Support\Facades\Gate::allows('pdv.refund')) {
            abort(403, 'Sem permissão para realizar estornos ou devoluções.');
        }

        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:500',
            'restock_items' => 'nullable|boolean',
            'refund_method' => 'nullable|in:dinheiro,pix,cartao_debito,cartao_credito,boleto,transferencia,credito_tutor,outro',
            'idempotency_key' => 'nullable|string|max:100',
            'items' => 'nullable|array',
            'items.*.invoice_item_id' => 'required_with:items|integer',
            'items.*.quantity' => 'required_with:items|numeric|gt:0',
        ]);

        $refund = $refundService->refund($invoice, auth()->user(), [
            'reason' => $validated['reason'],
            'restock_items' => $request->boolean('restock_items', true),
            'refund_method' => $validated['refund_method'] ?? null,
            'idempotency_key' => $validated['idempotency_key'] ?? null,
            'items' => $validated['items'] ?? null,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'refund_id' => $refund->id,
                'total_refunded' => (float) $refund->total_refunded,
                'invoice_status' => $refund->invoice->status,
                'fiscal_action_status' => $refund->fiscal_action_status,
            ]);
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('success', sprintf('Estorno registrado com sucesso (R$ %s).', number_format((float) $refund->total_refunded, 2, ',', '.')));
    }

    public function charge(Request $request, Invoice $invoice, PaymentService $paymentService)
    {
        if ($invoice->status === 'paid') {
            return response()->json(['success' => true, 'message' => 'Pagamento já confirmado.'], 200);
        }

        $result = $paymentService->charge($invoice, 'pdv');

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function cancelPdvCharge(Request $request, Invoice $invoice, PaymentService $paymentService)
    {
        $transactionId = $invoice->gateway_transaction_id;

        if (!$transactionId || !$invoice->gateway_id) {
            return response()->json(['success' => false, 'message' => 'Nenhuma transação PDV ativa.']);
        }

        $gateway = \App\Models\PaymentGateway::withoutBranch()->find($invoice->gateway_id);

        if (!$gateway) {
            return response()->json(['success' => false, 'message' => 'Gateway não encontrado.']);
        }

        $provider = app(\App\Services\Payment\PaymentGatewayProviderFactory::class)->make($gateway);
        $provider->cancelTransaction($transactionId);

        $invoice->update([
            'gateway_status' => 'cancelled',
            'gateway_transaction_id' => null,
        ]);

        return response()->json(['success' => true, 'message' => 'Cobrança cancelada.']);
    }

    public function pay(Request $request, Invoice $invoice, \App\Services\Pdv\CashSessionService $cashSessionService)
    {
        $validated = $request->validate([
            'payment_method' => 'required|in:pix,dinheiro,cartao_credito,cartao_debito,boleto,transferencia,convenio',
            'installments' => 'nullable|integer|min:1|max:12',
            'nsu' => 'nullable|string|max:60',
            'card_brand' => 'nullable|string|max:40',
        ]);

        $paidNow = DB::transaction(function () use ($invoice, $validated, $cashSessionService) {
            $locked = Invoice::withoutBranch()->lockForUpdate()->findOrFail($invoice->id);
            if ($locked->status === 'paid') {
                return false;
            }

            $operator = auth()->user();
            $activeSession = $operator ? $cashSessionService->getActiveSessionForOperator($operator, $locked->branch_id) : null;
            $remaining = $locked->remainingAmount();
            $installments = $validated['payment_method'] === 'cartao_credito'
                ? (int) ($validated['installments'] ?? 1)
                : 1;

            $payment = \App\Models\InvoicePayment::create([
                'invoice_id' => $locked->id,
                'branch_id' => $locked->branch_id,
                'cash_session_id' => $activeSession?->id,
                'received_by' => $operator?->id,
                'method' => $validated['payment_method'],
                'amount' => $remaining > 0 ? $remaining : (float) $locked->total,
                'installments' => $installments,
                'status' => \App\Models\InvoicePayment::STATUS_CONFIRMED,
                'nsu' => $validated['nsu'] ?? null,
                'card_brand' => $validated['card_brand'] ?? null,
                'paid_at' => now(),
            ]);

            $locked->update([
                'status' => 'paid',
                'paid_at' => now(),
                'payment_method' => $validated['payment_method'],
                'cash_session_id' => $locked->cash_session_id ?? $activeSession?->id,
            ]);

            if ($activeSession && $operator) {
                $cashSessionService->recordSalePayment($activeSession, $locked, $payment, $operator);
            }

            return true;
        });

        if (!$paidNow) {
            return redirect()->back()->with('info', 'Esta fatura já está paga.');
        }

        InvoicePaid::dispatch($invoice->fresh());

        return redirect()->back()->with('success', 'Pagamento registrado!');
    }

    public function payWithGateway(Request $request, Invoice $invoice)
    {
        if ($invoice->status === 'paid') {
            return response()->json(['success' => true, 'message' => 'Pagamento já confirmado.'], 200);
        }

        $validated = $request->validate([
            'payment_method' => 'required|in:pix,dinheiro,cartao_credito,cartao_debito,none,vale_refeicao,vale_alimentacao',
            'transaction_data' => 'nullable|array',
        ]);

        $invoice->update([
            'status' => 'paid',
            'paid_at' => now(),
            'payment_method' => $validated['payment_method'],
            'gateway_status' => 'paid',
            'gateway_paid_at' => now(),
        ]);

        InvoicePaid::dispatch($invoice);

        return response()->json(['success' => true, 'message' => 'Pagamento confirmado via gateway.']);
    }

    public function print(Invoice $invoice)
    {
        $invoice->load(['tutor', 'pet', 'items', 'appointments']);

        return view('invoices.print', [
            'invoice' => $invoice,
            'pdfUrl' => route('invoices.pdf', $invoice),
        ]);
    }

    public function pdf(Invoice $invoice)
    {
        $invoice->load(['tutor', 'pet', 'items', 'appointments']);
        $filename = ($invoice->status === 'paid' ? 'recibo-' : 'fatura-') . str_replace('/', '-', $invoice->invoice_number) . '.pdf';

        return DocumentPdfService::download('invoices.print', [
            'invoice' => $invoice,
        ], $filename);
    }
}
