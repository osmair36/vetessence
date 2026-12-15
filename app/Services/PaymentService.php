<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\PaymentGateway;
use App\Services\Payment\Contracts\DynamicPixProvider;
use App\Services\Payment\PaymentGatewayProviderFactory;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PaymentService
{
    public function __construct(
        protected PaymentGatewayProviderFactory $factory,
    ) {}

    public function charge(Invoice $invoice, string $channel = 'pdv'): array
    {
        $gateway = $this->getActiveGatewayForChannel($channel);

        if (!$gateway) {
            return [
                'success' => false,
                'message' => "Nenhum gateway ativo para o canal '{$channel}'.",
                'transaction_id' => null,
                'status' => 'failed',
                'redirect_url' => null,
                'raw_response' => [],
            ];
        }

        $provider = $this->factory->make($gateway);
        $result = $provider->charge($invoice);

        if ($result['success'] && $result['transaction_id']) {
            $invoice->update([
                'gateway_id' => $gateway->id,
                'gateway_transaction_id' => $result['transaction_id'],
                'gateway_status' => $result['status'],
            ]);
        }

        $result['gateway_name'] = $gateway->name;
        $result['gateway_provider'] = $gateway->provider;
        $result['is_sandbox'] = $gateway->is_sandbox;

        return $result;
    }

    public function checkout(Invoice $invoice): array
    {
        $gateway = $this->getActiveGatewayForChannel('portal');

        if (!$gateway) {
            $qrcode = $invoice->generatePixCode();
            return [
                'success' => true,
                'message' => 'QR Code PIX gerado.',
                'transaction_id' => 'PIX-' . $invoice->invoice_number,
                'status' => 'pending',
                'redirect_url' => null,
                'raw_response' => ['payload' => $qrcode['payload'], 'qrcode_base64' => $qrcode['qrcode_base64'] ?? null],
            ];
        }

        $provider = $this->factory->make($gateway);
        $result = $provider->checkout($invoice);

        if ($result['success'] && $result['transaction_id']) {
            $invoice->update([
                'gateway_id' => $gateway->id,
                'gateway_transaction_id' => $result['transaction_id'],
                'gateway_status' => $result['status'],
            ]);
        }

        $result['gateway_name'] = $gateway->name;
        $result['gateway_provider'] = $gateway->provider;
        $result['is_sandbox'] = $gateway->is_sandbox;

        return $result;
    }

    public function createDynamicPixCharge(
        Invoice $invoice,
        int $expiresInMinutes = 30,
        array $payer = [],
        ?int $branchId = null
    ): array {
        $gateway = $this->getActiveDynamicPixGateway($branchId ?? $invoice->branch_id);

        if (!$gateway) {
            return [
                'success' => false,
                'transaction_id' => null,
                'txid' => null,
                'status' => 'unconfigured',
                'qr_code' => null,
                'qr_code_base64' => null,
                'expires_at' => null,
                'message' => 'Nenhum gateway de PIX Dinâmico (PSP) ativo encontrado. Cadastre e ative o PSP da clínica em Financeiro > Gateways de Pagamento.',
                'raw_response' => [],
            ];
        }

        $provider = $this->factory->make($gateway);
        if (!$provider instanceof DynamicPixProvider || !$provider->supportsAutomaticConfirmation()) {
            return [
                'success' => false,
                'transaction_id' => null,
                'txid' => null,
                'status' => 'unsupported',
                'qr_code' => null,
                'qr_code_base64' => null,
                'expires_at' => null,
                'message' => 'O gateway selecionado não suporta cobrança PIX dinâmica com confirmação automática.',
                'raw_response' => [],
            ];
        }

        $result = $provider->createDynamicPixCharge($invoice, $expiresInMinutes, $payer);

        if (!empty($result['success']) && !empty($result['transaction_id'])) {
            $invoice->update([
                'gateway_id' => $gateway->id,
                'gateway_transaction_id' => $result['transaction_id'],
                'gateway_status' => $result['status'] ?? 'pending',
                'payment_method' => 'pix',
                'pix_code' => $result['qr_code'] ?? $invoice->pix_code,
                'pix_expiration' => !empty($result['expires_at'])
                    ? \Carbon\Carbon::parse($result['expires_at'])
                    : now()->addMinutes($expiresInMinutes),
            ]);
        }

        $result['gateway_id'] = $gateway->id;
        $result['gateway_name'] = $gateway->name;
        $result['gateway_provider'] = $gateway->provider;

        return $result;
    }

    public function queryDynamicPixCharge(Invoice $invoice): array
    {
        $gateway = $invoice->gateway_id
            ? PaymentGateway::withoutBranch()->find($invoice->gateway_id)
            : $this->getActiveDynamicPixGateway($invoice->branch_id);

        if (!$gateway || !$invoice->gateway_transaction_id) {
            return [
                'success' => false,
                'status' => 'unavailable',
                'message' => 'Fatura não possui transação PIX dinâmica vinculada.',
            ];
        }

        $provider = $this->factory->make($gateway);
        if ($provider instanceof DynamicPixProvider) {
            return $provider->queryDynamicPixCharge($invoice->gateway_transaction_id);
        }

        return $provider->queryTransaction($invoice->gateway_transaction_id);
    }

    public function refundDynamicPixCharge(Invoice $invoice, ?float $amount = null, ?string $reason = null): array
    {
        $gateway = $invoice->gateway_id
            ? PaymentGateway::withoutBranch()->find($invoice->gateway_id)
            : $this->getActiveDynamicPixGateway($invoice->branch_id);

        if (!$gateway || !$invoice->gateway_transaction_id) {
            return [
                'success' => false,
                'refund_id' => null,
                'status' => 'unavailable',
                'message' => 'Gateway ou transação PIX não encontrada para estorno.',
                'raw_response' => [],
            ];
        }

        $provider = $this->factory->make($gateway);
        if (!$provider instanceof DynamicPixProvider) {
            return [
                'success' => false,
                'refund_id' => null,
                'status' => 'unsupported',
                'message' => 'O gateway vinculado não suporta estorno automático de PIX. Realize o estorno diretamente no PSP.',
                'raw_response' => [],
            ];
        }

        return $provider->refundDynamicPixCharge($invoice->gateway_transaction_id, $amount, $reason);
    }

    public function getActiveDynamicPixGateway(?int $branchId = null): ?PaymentGateway
    {
        $branchId = $branchId ?? $this->getCurrentBranchId();

        $candidates = PaymentGateway::withoutBranch()->active()
            ->where(function ($q) use ($branchId) {
                $q->whereNull('branch_id');
                if ($branchId) {
                    $q->orWhere('branch_id', $branchId);
                }
            })
            ->whereIn('channel', ['portal', 'both'])
            ->orderByRaw('branch_id IS NULL ASC, id ASC')
            ->get();

        foreach ($candidates as $gateway) {
            try {
                $provider = $this->factory->make($gateway);
                if ($provider instanceof DynamicPixProvider && $provider->supportsAutomaticConfirmation()) {
                    return $gateway;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }

    public function processWebhook(PaymentGateway $gateway, array $payload, ?Request $request = null): array
    {
        $provider = $this->factory->make($gateway);

        if ($provider instanceof DynamicPixProvider) {
            if (!$request) {
                return ['success' => false, 'unauthorized' => true, 'message' => 'Requisição HTTP obrigatória para autenticar webhook PIX.'];
            }
            $data = $provider->verifyDynamicPixWebhook($request, $gateway);
            if (!$data || !isset($data['transaction_id'])) {
                return ['success' => false, 'unauthorized' => true, 'message' => 'Webhook PIX inválido ou assinatura não autorizada.'];
            }
        } else {
            // Comportamento FAIL-CLOSED: nenhum webhook pode ser aceito sem requisição HTTP e segredo de autenticação configurado
            if (!$request) {
                return ['success' => false, 'unauthorized' => true, 'message' => 'Requisição HTTP obrigatória para autenticar webhook de pagamento.'];
            }

            $secret = trim((string) ($gateway->webhook_secret ?? ''));
            if ($secret === '') {
                \Illuminate\Support\Facades\Log::warning('PaymentService: webhook rejeitado (fail-closed) por ausência de webhook_secret no gateway.', [
                    'gateway_id' => $gateway->id,
                    'provider' => $gateway->provider,
                ]);

                return ['success' => false, 'unauthorized' => true, 'message' => 'Webhook rejeitado: segredo de assinatura (webhook_secret) não configurado no gateway.'];
            }

            if (method_exists($provider, 'verifyWebhookSignature')) {
                if (!$provider->verifyWebhookSignature($request, $gateway)) {
                    return ['success' => false, 'unauthorized' => true, 'message' => 'Assinatura ou janela anti-replay do webhook inválida.'];
                }
            } else {
                // Fallback criptográfico fail-closed para provedores sem método específico
                $sigHeader = trim((string) ($request->header('X-Webhook-Signature') ?: $request->header('X-Signature') ?: ''));
                if ($sigHeader === '') {
                    return ['success' => false, 'unauthorized' => true, 'message' => 'Assinatura do webhook ausente.'];
                }
                $cleanSig = preg_replace('/^sha256=/i', '', $sigHeader) ?? $sigHeader;
                $expectedSig = hash_hmac('sha256', (string) $request->getContent(), $secret);
                if (!hash_equals($expectedSig, $cleanSig)) {
                    return ['success' => false, 'unauthorized' => true, 'message' => 'Assinatura HMAC do webhook inválida.'];
                }
            }

            $data = $provider->verifyWebhook($payload, $gateway);
        }

        if (!$data || !isset($data['transaction_id'])) {
            return ['success' => false, 'message' => 'Webhook inválido ou não processado.'];
        }

        $invoice = Invoice::withoutBranch()
            ->where('gateway_transaction_id', $data['transaction_id'])
            ->first();

        if (!$invoice) {
            $invoiceId = $data['reference'] ?? null;

            if ($gateway->is_sandbox && !$invoiceId && ctype_digit((string) $data['transaction_id'])) {
                $invoiceId = $data['transaction_id'];
            }

            if ($invoiceId) {
                $invoice = Invoice::withoutBranch()
                    ->where('id', $invoiceId)
                    ->where('gateway_id', $gateway->id)
                    ->first();
            }

            if (!$invoice) {
                return ['success' => false, 'message' => 'Nenhuma fatura encontrada para esta transação.'];
            }
        }

        // Valida correspondência estrita de gateway e transação (impede spoofing entre gateways/faturas)
        if ($invoice->gateway_id !== null && (int) $invoice->gateway_id !== (int) $gateway->id) {
            \Illuminate\Support\Facades\Log::warning('PaymentService: webhook rejeitado por divergência de gateway_id na fatura.', [
                'invoice_id' => $invoice->id,
                'expected_gateway_id' => $invoice->gateway_id,
                'received_gateway_id' => $gateway->id,
            ]);

            return ['success' => false, 'unauthorized' => true, 'message' => 'Gateway do webhook não corresponde à fatura vinculada.'];
        }

        if ($invoice->gateway_transaction_id !== null && (string) $invoice->gateway_transaction_id !== (string) $data['transaction_id']) {
            \Illuminate\Support\Facades\Log::warning('PaymentService: webhook rejeitado por divergência de transaction_id na fatura.', [
                'invoice_id' => $invoice->id,
                'expected_transaction_id' => $invoice->gateway_transaction_id,
                'received_transaction_id' => $data['transaction_id'],
            ]);

            return ['success' => false, 'message' => 'Identificador da transação diverge do registrado na fatura.'];
        }

        // Valida divergência de valor quando informado pelo PSP (tolerância de R$ 0,01)
        if ($data['status'] === 'paid' && isset($data['amount']) && $data['amount'] !== null) {
            $expected = round((float) $invoice->total, 2);
            $received = round((float) $data['amount'], 2);
            if (abs($expected - $received) > 0.01) {
                \Illuminate\Support\Facades\Log::warning('PaymentService: divergência de valor no webhook PIX', [
                    'invoice_id' => $invoice->id,
                    'expected' => $expected,
                    'received' => $received,
                    'transaction_id' => $data['transaction_id'],
                ]);

                return [
                    'success' => false,
                    'message' => "Valor recebido (R$ {$received}) diverge do total da fatura (R$ {$expected}).",
                    'invoice_id' => $invoice->id,
                ];
            }
        }

        // Se a fatura estiver vinculada a um Pedido Online, delega o tratamento atômico (incluindo pagamento atrasado)
        if (class_exists(\App\Models\OnlineOrder::class) && \Illuminate\Support\Facades\Schema::hasTable('online_orders')) {
            $onlineOrder = \App\Models\OnlineOrder::query()
                ->where('invoice_id', $invoice->id)
                ->first();

            if ($onlineOrder && class_exists(\App\Services\OnlineOrders\OnlineOrderService::class)) {
                return app(\App\Services\OnlineOrders\OnlineOrderService::class)
                    ->handlePaymentWebhook($onlineOrder, $invoice, $data);
            }
        }

        if ($data['status'] === 'paid') {
            $outcome = \Illuminate\Support\Facades\DB::transaction(function () use ($invoice, $data) {
                $locked = Invoice::withoutBranch()->lockForUpdate()->findOrFail($invoice->id);
                if ($locked->status === 'paid') {
                    return ['idempotent' => true, 'invoice' => $locked];
                }

                $locked->update([
                    'status' => 'paid',
                    'paid_at' => $data['paid_at'] ?: now(),
                    'gateway_status' => $data['gateway_status'],
                    'gateway_paid_at' => $data['paid_at'] ?: now(),
                    'payment_method' => $data['payment_method'] ?? 'cartao_credito',
                ]);

                return ['idempotent' => false, 'invoice' => $locked->fresh()];
            });

            if ($outcome['idempotent']) {
                return [
                    'success' => true,
                    'idempotent' => true,
                    'message' => 'Webhook duplicado ignorado: fatura já paga.',
                    'invoice_id' => $invoice->id,
                    'new_status' => $outcome['invoice']->status,
                ];
            }

            $invoice = $outcome['invoice'];
            \App\Events\InvoicePaid::dispatch($invoice);
        } elseif ($data['status'] === 'cancelled' && $invoice->status !== 'cancelled') {
            $invoice->update([
                'status' => 'cancelled',
                'gateway_status' => 'cancelled',
            ]);
        } elseif ($data['status'] !== $invoice->gateway_status) {
            $invoice->update([
                'gateway_status' => $data['gateway_status'],
            ]);
        }

        return [
            'success' => true,
            'message' => 'Webhook processado com sucesso.',
            'invoice_id' => $invoice->id,
            'new_status' => $invoice->status,
        ];
    }

    public function getActiveGatewayForChannel(string $channel): ?PaymentGateway
    {
        $branchId = $this->getCurrentBranchId();

        $query = PaymentGateway::withoutBranch()->active()
            ->where(function ($q) use ($branchId) {
                $q->whereNull('branch_id');
                if ($branchId) {
                    $q->orWhere('branch_id', $branchId);
                }
            })
            ->where(function ($q) use ($channel) {
                $q->where('channel', $channel);
                if ($channel === 'portal') {
                    $q->orWhere('channel', 'both');
                }
                if ($channel === 'pdv') {
                    $q->orWhere('channel', 'both');
                }
            });

        return $query->orderByRaw("provider = 'pix' ASC, id ASC")->first();
    }

    protected function getCurrentBranchId(): ?int
    {
        return \App\Services\BranchContext::hasBranch()
            ? \App\Services\BranchContext::get()
            : null;
    }
}
