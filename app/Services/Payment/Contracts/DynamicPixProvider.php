<?php

namespace App\Services\Payment\Contracts;

use App\Models\Invoice;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;

/**
 * Contrato plugável para qualquer PSP de PIX Dinâmico (Efí, Sicredi, Sicoob, Asaas, Cora, Banco do Brasil, etc.).
 * Permite cadastrar e implementar provedores PIX com cobrança individual, webhook autenticado, consulta e estorno
 * sem alterar o fluxo financeiro nem o MercadoPagoProvider existente.
 */
interface DynamicPixProvider extends PaymentGatewayProvider
{
    /**
     * Cria uma cobrança PIX dinâmica individual com expiração definida (padrão 30 minutos).
     *
     * @return array{
     *   success: bool,
     *   transaction_id: ?string,
     *   txid: ?string,
     *   status: string,
     *   qr_code: ?string,
     *   qr_code_base64: ?string,
     *   expires_at: ?string,
     *   message: string,
     *   raw_response: array
     * }
     */
    public function createDynamicPixCharge(Invoice $invoice, int $expiresInMinutes = 30, array $payer = []): array;

    /**
     * Consulta o status real da cobrança diretamente na API do PSP.
     *
     * @return array{
     *   success: bool,
     *   status: string,
     *   transaction_id: string,
     *   paid_at: ?string,
     *   amount: ?float,
     *   end_to_end_id: ?string,
     *   message: string,
     *   raw_response: array
     * }
     */
    public function queryDynamicPixCharge(string $transactionId): array;

    /**
     * Autentica e interpreta o webhook enviado pelo PSP.
     * Deve validar assinatura/segredo antes de retornar os dados; retorna null se inválido.
     *
     * @return array{
     *   transaction_id: string,
     *   txid: ?string,
     *   status: string,
     *   gateway_status: string,
     *   amount: ?float,
     *   paid_at: ?string,
     *   end_to_end_id: ?string,
     *   payment_method: string,
     *   reference: ?string
     * }|null
     */
    public function verifyDynamicPixWebhook(Request $request, PaymentGateway $gateway): ?array;

    /**
     * Solicita estorno (devolução PIX) junto ao PSP quando suportado.
     *
     * @return array{success: bool, refund_id: ?string, status: string, message: string, raw_response: array}
     */
    public function refundDynamicPixCharge(string $transactionId, ?float $amount = null, ?string $reason = null): array;

    /**
     * Indica se o provedor suporta confirmação automática via webhook autenticado.
     */
    public function supportsAutomaticConfirmation(): bool;
}
