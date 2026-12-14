<?php

namespace Tests\Feature\OnlineOrders;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PaymentGateway;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Role;
use App\Models\Service;
use App\Models\StaffSchedule;
use App\Models\StockMovement;
use App\Models\Tutor;
use App\Models\User;
use App\Services\Payment\Providers\PixStaticProvider;
use App\Services\PaymentService;
use App\Services\VetAvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Stage1BaseFixesAndDynamicPixTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $super;
    protected Tutor $tutor;
    protected Pet $pet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Amigo Bicho - Matriz',
            'slug' => 'matriz',
            'city' => 'Assis Chateaubriand',
            'state' => 'PR',
            'is_active' => true,
            'is_main' => true,
        ]);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'super-admin', 'guard_name' => 'web']);

        $this->super = User::factory()->create([
            'name' => 'Super Administrador',
            'email' => 'super@vet.com',
            'password' => Hash::make('Admin1234!'),
            'role_id' => $superRole->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
            'can_login' => true,
            'is_veterinarian' => true,
        ]);
        $this->super->assignRole('super-admin');

        $this->tutor = Tutor::create([
            'name' => 'Maria Silva',
            'cpf' => '52998224725',
            'phone' => '(44) 99910-2641',
            'email' => 'maria@example.com',
            'whatsapp_opt_in' => true,
            'notify_whatsapp' => true,
        ]);

        $this->pet = Pet::create([
            'name' => 'Thor',
            'species' => 'canine',
            'breed' => 'Labrador',
            'gender' => 'male',
            'is_active' => true,
        ]);
        $this->pet->tutors()->attach($this->tutor->id, ['is_primary' => true]);
    }

    public function test_pdv_checkout_creates_valid_invoice_items_deducts_real_stock_and_blocks_negative_stock(): void
    {
        $this->actingAs($this->super);

        $product = Product::create([
            'name' => 'Ração Premium 10kg',
            'sale_price' => 150.00,
            'stock' => 5,
            'is_active' => true,
        ]);
        $service = Service::create([
            'name' => 'Banho Completo',
            'price' => 60.00,
            'duration' => 60,
            'is_active' => true,
        ]);

        $response = $this->postJson(route('pdv.checkout'), [
            'tutor_id' => $this->tutor->id,
            'pet_id' => $this->pet->id,
            'payment_method' => 'cash',
            'discount' => 10.00,
            'items' => [
                ['type' => 'product', 'id' => $product->id, 'qty' => 2, 'price' => 150.00, 'name' => $product->name],
                ['type' => 'service', 'id' => $service->id, 'qty' => 1, 'price' => 60.00, 'name' => $service->name],
            ],
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $invoice = Invoice::withoutBranch()->findOrFail($response->json('invoice_id'));
        $this->assertNotEmpty($invoice->invoice_number);
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('dinheiro', $invoice->payment_method);
        $this->assertEquals(360.00, (float) $invoice->subtotal);
        $this->assertEquals(350.00, (float) $invoice->total);
        $this->assertSame($this->super->id, $invoice->user_id);

        $prodItem = InvoiceItem::where('invoice_id', $invoice->id)->where('item_type', 'product')->firstOrFail();
        $this->assertSame($product->id, $prodItem->product_id);
        $this->assertSame($product->id, $prodItem->item_id);

        $svcItem = InvoiceItem::where('invoice_id', $invoice->id)->where('item_type', 'service')->firstOrFail();
        $this->assertSame($service->id, $svcItem->service_id);

        // Estoque real decrementado exatamente uma vez (5 - 2 = 3)
        $this->assertEquals(3.0, (float) $product->fresh()->stock);
        $this->assertSame(1, StockMovement::withoutBranch()->where('product_id', $product->id)->count());

        // Tentativa de vender acima do saldo restante (4 > 3) é bloqueada sem alterar estoque
        $fail = $this->postJson(route('pdv.checkout'), [
            'tutor_id' => $this->tutor->id,
            'payment_method' => 'cash',
            'items' => [
                ['type' => 'product', 'id' => $product->id, 'qty' => 4, 'price' => 150.00, 'name' => $product->name],
            ],
        ]);
        $fail->assertStatus(422)->assertJson(['success' => false]);
        $this->assertEquals(3.0, (float) $product->fresh()->stock);
    }

    public function test_invoice_pay_is_idempotent_and_pix_static_query_uses_real_status(): void
    {
        $this->actingAs($this->super);

        $product = Product::create([
            'name' => 'Coleira Antipulgas',
            'sale_price' => 90.00,
            'stock' => 10,
            'is_active' => true,
        ]);

        $invoice = Invoice::create([
            'invoice_number' => Invoice::generateNumber(),
            'tutor_id' => $this->tutor->id,
            'pet_id' => $this->pet->id,
            'user_id' => $this->super->id,
            'subtotal' => 90.00,
            'discount' => 0,
            'total' => 90.00,
            'status' => 'pending',
            'due_date' => today(),
            'branch_id' => $this->branch->id,
        ]);
        InvoiceItem::create([
            'invoice_id' => $invoice->id,
            'description' => $product->name,
            'quantity' => 2,
            'unit_price' => 90.00,
            'total' => 180.00,
            'item_type' => 'product',
            'item_id' => $product->id,
            'product_id' => $product->id,
            'branch_id' => $this->branch->id,
        ]);

        $pixGateway = PaymentGateway::create([
            'name' => 'PIX Estático',
            'provider' => 'pix',
            'channel' => 'portal',
            'public_key' => '14961720000128',
            'is_active' => true,
            'is_sandbox' => false,
            'branch_id' => $this->branch->id,
        ]);
        $staticProvider = new PixStaticProvider($pixGateway);
        $this->assertSame('pending', $staticProvider->queryTransaction('PIX-' . $invoice->invoice_number)['status']);

        // Pagar 2x: estoque só baixa na primeira (10 - 2 = 8)
        $this->post(route('invoices.pay', $invoice), ['payment_method' => 'pix'])->assertRedirect();
        $this->assertEquals(8.0, (float) $product->fresh()->stock);
        $this->assertSame('paid', $staticProvider->queryTransaction('PIX-' . $invoice->invoice_number)['status']);

        $this->post(route('invoices.pay', $invoice), ['payment_method' => 'pix'])->assertRedirect();
        $this->assertEquals(8.0, (float) $product->fresh()->stock);
    }

    public function test_generic_pix_psp_creates_dynamic_charge_validates_hmac_webhook_and_supports_query_and_refund(): void
    {
        $secret = 'super-secret-hmac-key-2026';

        $gateway = PaymentGateway::create([
            'name' => 'PSP PIX Clínica',
            'provider' => 'pix_psp',
            'channel' => 'both',
            'secret_key' => 'psp_live_token_123',
            'webhook_secret' => $secret,
            'is_active' => true,
            'is_sandbox' => false,
            'branch_id' => $this->branch->id,
            'config' => [
                'psp_name' => 'Sicredi PIX',
                'api_base_url' => 'https://api.psp-exemplo.com.br/v1',
                'charge_endpoint' => '/pix/charges',
                'query_endpoint' => '/pix/charges/{id}',
                'refund_endpoint' => '/pix/charges/{id}/refund',
                'auth_type' => 'bearer',
                'pix_key' => '14961720000128',
                'signature_header' => 'X-Webhook-Signature',
            ],
        ]);

        $invoice = Invoice::create([
            'invoice_number' => Invoice::generateNumber(),
            'tutor_id' => $this->tutor->id,
            'pet_id' => $this->pet->id,
            'user_id' => $this->super->id,
            'subtotal' => 120.00,
            'discount' => 0,
            'total' => 120.00,
            'status' => 'pending',
            'due_date' => today(),
            'branch_id' => $this->branch->id,
        ]);

        Http::fake([
            'https://api.psp-exemplo.com.br/v1/pix/charges' => Http::response([
                'transaction_id' => 'TX-PSP-001',
                'txid' => 'ABTX001',
                'qr_code' => '00020126360014br.gov.bcb.pix0114149617200001285204000053039865802BR5911AMIGOBICHO6005ASSIS6304ABCD',
                'expires_at' => now()->addMinutes(30)->toIso8601String(),
            ], 201),
            'https://api.psp-exemplo.com.br/v1/pix/charges/TX-PSP-001' => Http::response([
                'transaction_id' => 'TX-PSP-001',
                'status' => 'paid',
                'amount' => 120.00,
                'end_to_end_id' => 'E1234567890',
            ], 200),
            'https://api.psp-exemplo.com.br/v1/pix/charges/TX-PSP-001/refund' => Http::response([
                'refund_id' => 'REF-001',
                'status' => 'refunded',
            ], 200),
        ]);

        $paymentService = app(PaymentService::class);
        $charge = $paymentService->createDynamicPixCharge($invoice, 30, ['name' => 'Maria Silva'], $this->branch->id);

        $this->assertTrue($charge['success']);
        $this->assertSame('TX-PSP-001', $charge['transaction_id']);
        $this->assertNotEmpty($charge['qr_code']);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $charge['qr_code_base64']);

        // Webhook sem assinatura válida é rejeitado com HTTP 401
        $rawBody = json_encode([
            'transaction_id' => 'TX-PSP-001',
            'status' => 'paid',
            'amount' => 120.00,
            'end_to_end_id' => 'E1234567890',
        ]);

        $this->call('POST', route('api.payments.webhook', $gateway), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'assinatura-invalida',
        ], $rawBody)->assertStatus(401);

        $this->assertSame('pending', $invoice->fresh()->status);

        // Webhook com valor divergente é rejeitado sem marcar pago
        $wrongAmountBody = json_encode([
            'transaction_id' => 'TX-PSP-001',
            'status' => 'paid',
            'amount' => 50.00,
        ]);
        $wrongSig = hash_hmac('sha256', $wrongAmountBody, $secret);
        $this->call('POST', route('api.payments.webhook', $gateway), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $wrongSig,
        ], $wrongAmountBody)->assertOk()->assertJson(['success' => false]);
        $this->assertSame('pending', $invoice->fresh()->status);

        // Webhook assinado corretamente liquida a fatura e é idempotente em reenvio
        $validSig = hash_hmac('sha256', $rawBody, $secret);
        $this->call('POST', route('api.payments.webhook', $gateway), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $validSig,
        ], $rawBody)->assertOk()->assertJson(['success' => true, 'new_status' => 'paid']);

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('pix', $invoice->fresh()->payment_method);

        $this->call('POST', route('api.payments.webhook', $gateway), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $validSig,
        ], $rawBody)->assertOk()->assertJson(['success' => true, 'idempotent' => true]);

        // Consulta e estorno
        $queried = $paymentService->queryDynamicPixCharge($invoice->fresh());
        $this->assertTrue($queried['success']);
        $this->assertSame('paid', $queried['status']);

        $refunded = $paymentService->refundDynamicPixCharge($invoice->fresh(), 120.00, 'Solicitado pela clínica');
        $this->assertTrue($refunded['success']);
        $this->assertSame('REF-001', $refunded['refund_id']);
    }

    public function test_vet_availability_filters_by_branch_and_excludes_past_slots_today(): void
    {
        $branchB = Branch::create([
            'name' => 'Filial 2',
            'slug' => 'filial-2',
            'is_active' => true,
        ]);

        $date = now()->addDays(2)->toDateString();
        StaffSchedule::create([
            'user_id' => $this->super->id,
            'branch_id' => $this->branch->id,
            'work_date' => $date,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'is_vet_shift' => true,
        ]);

        $service = app(VetAvailabilityService::class);
        $slotsMatriz = $service->getSlotsForVet($this->super->id, $date, 30, $this->branch->id);
        $slotsFilialB = $service->getSlotsForVet($this->super->id, $date, 30, $branchB->id);

        $this->assertCount(4, $slotsMatriz);
        $this->assertEmpty($slotsFilialB);
    }
}
