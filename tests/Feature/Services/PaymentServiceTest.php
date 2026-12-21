<?php

namespace Tests\Feature\Services;

use App\Models\Invoice;
use App\Models\PaymentGateway;
use App\Models\Pet;
use App\Models\Tutor;
use App\Services\PaymentService;
use App\Services\PixService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class PaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private PaymentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        PaymentGateway::withoutBranch()->update(['is_active' => false]);
        $this->service = app(PaymentService::class);
    }

    public function test_get_active_gateway_returns_null_when_none_active(): void
    {
        PaymentGateway::factory()->create(['channel' => 'portal', 'is_active' => false, 'is_sandbox' => true]);

        $result = $this->service->charge(Invoice::factory()->create([
            'tutor_id' => Tutor::factory()->create()->id,
            'total' => 100.00,
            'status' => 'pending',
        ]));

        $this->assertFalse($result['success']);
    }

    public function test_mercadopago_checkout_returns_redirect(): void
    {
        PaymentGateway::withoutBranch()->update(['is_active' => false]);

        PaymentGateway::factory()->create([
            'provider' => 'mercadopago', 'channel' => 'portal', 'is_active' => true, 'is_sandbox' => true,
        ]);

        $tutor = Tutor::factory()->create();
        $pet = Pet::factory()->create();
        $pet->tutors()->attach($tutor->id, ['is_primary' => true]);
        $invoice = Invoice::factory()->create([
            'tutor_id' => $tutor->id,
            'total' => 150.00,
            'status' => 'pending',
        ]);

        $result = $this->service->checkout($invoice);

        $this->assertTrue($result['success']);
        $this->assertEquals('mercadopago', $result['gateway_provider']);
        $this->assertStringContainsString('sandbox.mercadopago.com.br', $result['redirect_url']);
    }

    public function test_charge_fails_without_active_gateway(): void
    {
        $tutor = Tutor::factory()->create();
        $pet = Pet::factory()->create();
        $pet->tutors()->attach($tutor->id, ['is_primary' => true]);
        $invoice = Invoice::factory()->create([
            'tutor_id' => $tutor->id,
            'total' => 150.00,
            'status' => 'pending',
        ]);

        $result = $this->service->charge($invoice);
        $this->assertFalse($result['success']);
    }

    public function test_process_webhook_rejects_unauthenticated_mercadopago_and_accepts_signed_pix_psp(): void
    {
        $tutor = Tutor::factory()->create();
        $pet = Pet::factory()->create();
        $pet->tutors()->attach($tutor->id, ['is_primary' => true]);

        // 1. Mercado Pago sem credenciais nunca simula confirmação de pagamento
        $mpGateway = PaymentGateway::factory()->create([
            'provider' => 'mercadopago',
            'is_active' => true,
            'is_sandbox' => true,
            'secret_key' => null,
        ]);

        $mpInvoice = Invoice::factory()->create([
            'tutor_id' => $tutor->id,
            'total' => 100.00,
            'status' => 'pending',
            'gateway_id' => $mpGateway->id,
        ]);

        $mpResult = $this->service->processWebhook($mpGateway, [
            'action' => 'payment.updated',
            'data' => ['id' => (string) $mpInvoice->id],
        ]);

        $this->assertFalse($mpResult['success']);
        $this->assertSame('pending', $mpInvoice->fresh()->status);

        // 2. Webhook PIX dinâmico com assinatura HMAC-SHA256 válida confirma fatura de forma idempotente
        $pixGateway = PaymentGateway::create([
            'name' => 'PSP PIX Dinâmico Teste',
            'provider' => 'pix_psp',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => true,
            'secret_key' => 'psp-api-key',
            'webhook_secret' => 'psp-hmac-secret',
            'config' => ['api_base_url' => 'https://api.psp.example'],
        ]);

        $pixInvoice = Invoice::factory()->create([
            'tutor_id' => $tutor->id,
            'total' => 100.00,
            'status' => 'pending',
            'gateway_id' => $pixGateway->id,
            'gateway_transaction_id' => 'TX-SVC-001',
        ]);

        $body = json_encode([
            'transaction_id' => 'TX-SVC-001',
            'status' => 'paid',
            'amount' => 100.00,
            'reference' => (string) $pixInvoice->id,
        ], JSON_THROW_ON_ERROR);

        $ts = (string) time();
        $sig = hash_hmac('sha256', "{$ts}.{$body}", 'psp-hmac-secret');
        $req = Request::create('/api/payments/webhook/' . $pixGateway->id, 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_EVENT_ID' => 'evt-svc-001',
        ], $body);

        $pixResult = $this->service->processWebhook($pixGateway, json_decode($body, true), $req);
        $this->assertTrue($pixResult['success']);
        $this->assertEquals($pixInvoice->id, $pixResult['invoice_id']);
        $this->assertEquals('paid', $pixResult['new_status']);

        // Replay exato da mesma mensagem/evento -> rejeitado atomicamente (unauthorized)
        $replayResult = $this->service->processWebhook($pixGateway, json_decode($body, true), $req);
        $this->assertFalse($replayResult['success']);
        $this->assertTrue((bool) ($replayResult['unauthorized'] ?? false));

        // Novo evento autenticado distinto para a mesma transação já paga -> idempotente na fatura
        $reqNewEvent = Request::create('/api/payments/webhook/' . $pixGateway->id, 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_EVENT_ID' => 'evt-svc-002',
        ], $body);
        $dupResult = $this->service->processWebhook($pixGateway, json_decode($body, true), $reqNewEvent);
        $this->assertTrue($dupResult['success']);
        $this->assertTrue((bool) ($dupResult['idempotent'] ?? false));
    }

    public function test_pix_service_generates_valid_emv_payload_and_png_qrcode_on_php84(): void
    {
        $gateway = PaymentGateway::create([
            'name' => 'PIX Clínica QR',
            'provider' => 'pix',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => false,
            'public_key' => 'pix@amigobicho.vet.br',
            'config' => ['is_unique_payment' => false],
        ]);

        $pix = new PixService($gateway);
        $generated = $pix->generateQRCode(149.90, 'PED12345', 240);

        $this->assertArrayHasKey('payload', $generated);
        $this->assertArrayHasKey('qrcode_base64', $generated);
        $this->assertStringStartsWith('000201', $generated['payload']);
        $this->assertStringContainsString('br.gov.bcb.pix', $generated['payload']);
        $this->assertStringContainsString('149.90', $generated['payload']);
        $this->assertStringStartsWith('data:image/png;base64,', $generated['qrcode_base64']);

        // Valida assinatura binária PNG real decodificada do base64
        $pngBytes = base64_decode(substr($generated['qrcode_base64'], strlen('data:image/png;base64,')), true);
        $this->assertIsString($pngBytes);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $pngBytes);

        // Valida geração direta a partir de payload existente
        $fromPayload = $pix->generateQRCodeFromPayload($generated['payload'], 200);
        $this->assertStringStartsWith('data:image/png;base64,', $fromPayload);
        $pngFromPayload = base64_decode(substr($fromPayload, strlen('data:image/png;base64,')), true);
        $this->assertIsString($pngFromPayload);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $pngFromPayload);
    }
}
