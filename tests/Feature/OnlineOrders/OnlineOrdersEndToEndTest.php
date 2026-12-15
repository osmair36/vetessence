<?php

namespace Tests\Feature\OnlineOrders;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\NotificationLog;
use App\Models\OnlineAccessToken;
use App\Models\OnlineOrder;
use App\Models\OnlineSlotReservation;
use App\Models\OnlineStockReservation;
use App\Models\PaymentGateway;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServicePriceTier;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\Tutor;
use App\Models\User;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OnlineOrdersEndToEndTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $super;
    protected User $regularUser;
    protected Tutor $tutorA;
    protected Tutor $tutorB;
    protected Pet $petA;
    protected Pet $petB;
    protected Product $product;
    protected Service $service;
    protected PaymentGateway $pixGateway;
    protected string $webhookSecret = 'segredo-hmac-pix-psp-2026';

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
        $basicRole = Role::firstOrCreate(['slug' => 'estoque-basico'], ['name' => 'estoque-basico', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'invoices.view', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'configuracoes.view', 'guard_name' => 'web']);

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

        $this->regularUser = User::factory()->create([
            'name' => 'Auxiliar Sem Financeiro',
            'email' => 'auxiliar@vet.com',
            'password' => Hash::make('Admin1234!'),
            'role_id' => $basicRole->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
            'can_login' => true,
        ]);
        $this->regularUser->assignRole('estoque-basico');

        $this->tutorA = Tutor::create([
            'name' => 'Maria Silva',
            'cpf' => '52998224725',
            'phone' => '(44) 99910-2641',
            'email' => 'maria@example.com',
            'address' => 'Rua das Flores',
            'number' => '123',
            'neighborhood' => 'Centro',
            'city' => 'Assis Chateaubriand',
            'state' => 'PR',
            'whatsapp_opt_in' => true,
            'notify_whatsapp' => true,
            'created_at_branch_id' => $this->branch->id,
        ]);

        $this->tutorB = Tutor::create([
            'name' => 'Carlos Souza',
            'cpf' => '11144477735',
            'phone' => '(44) 98822-1100',
            'email' => 'carlos@example.com',
            'whatsapp_opt_in' => false,
            'notify_whatsapp' => false,
            'created_at_branch_id' => $this->branch->id,
        ]);

        $this->petA = Pet::create([
            'name' => 'Thor',
            'species' => 'canine',
            'breed' => 'Golden Retriever',
            'size' => 'large',
            'sex' => 'male',
            'is_active' => true,
        ]);
        $this->tutorA->pets()->attach($this->petA->id, ['is_primary' => true]);

        $this->petB = Pet::create([
            'name' => 'Luna',
            'species' => 'feline',
            'breed' => 'SRD',
            'size' => 'small',
            'sex' => 'female',
            'is_active' => true,
        ]);
        $this->tutorB->pets()->attach($this->petB->id, ['is_primary' => true]);

        $prodCat = Category::create(['name' => 'Antiparasitários', 'type' => 'product']);
        $svcCat = Category::create(['name' => 'Banho e Tosa', 'type' => 'service']);

        $this->product = Product::create([
            'name' => 'Simparic 20-40kg',
            'sku' => 'SIMP-40',
            'category_id' => $prodCat->id,
            'sale_price' => 150.00,
            'stock' => 5,
            'stock_unit' => 'un',
            'is_active' => true,
            'available_online' => true,
        ]);

        $this->service = Service::create([
            'name' => 'Banho Completo',
            'category_id' => $svcCat->id,
            'price' => 70.00,
            'duration' => 60,
            'is_active' => true,
            'available_online' => true,
        ]);

        ServicePriceTier::create([
            'service_id' => $this->service->id,
            'species' => 'canine',
            'size' => 'large',
            'price' => 110.00,
        ]);

        $this->pixGateway = PaymentGateway::create([
            'branch_id' => $this->branch->id,
            'name' => 'PSP PIX Clínica',
            'provider' => 'pix_psp',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => true,
            'secret_key' => 'psp-api-token-test',
            'webhook_secret' => $this->webhookSecret,
            'config' => [
                'api_base_url' => 'https://psp.test/api',
                'charge_endpoint' => '/v1/pix/charges',
                'query_endpoint' => '/v1/pix/charges/{id}',
                'refund_endpoint' => '/v1/pix/charges/{id}/refund',
            ],
        ]);

        // Configura WhatsApp Cloud API (faked via Http::fake)
        Setting::set('notification_whatsapp_provider', 'cloudapi');
        Setting::setEncrypted('notification_whatsapp_cloudapi_access_token', 'meta-fake-token');
        Setting::set('notification_whatsapp_cloudapi_phone_number_id', '1234567890');
        Setting::set('notification_whatsapp_cloudapi_use_templates', '0');

        app(OnlineOrderConfigService::class)->save([
            'pickup_enabled' => true,
            'delivery_enabled' => true,
            'delivery_fee' => 15.00,
            'pickup_branch_ids' => [$this->branch->id],
            'delivery_branch_ids' => [$this->branch->id],
            'reservation_ttl_minutes' => 30,
            'business_hours_start' => '08:00',
            'business_hours_end' => '18:00',
            'slot_interval_minutes' => 60,
            'grooming_capacity' => 1,
            'notify_events' => [
                'order_received' => true,
                'delivery_approved_pix' => true,
                'pix_confirmed' => true,
                'preparing' => true,
                'ready_for_pickup' => true,
                'out_for_delivery' => true,
                'completed' => true,
                'cancelled_or_expired' => true,
            ],
        ]);
    }

    protected function fakeExternalApis(string $txid = 'TXID-PSP-001', bool $whatsappSuccess = true): void
    {
        Http::fake([
            'https://psp.test/api/v1/pix/charges' => Http::response([
                'transaction_id' => $txid,
                'txid' => $txid,
                'status' => 'pending',
                'qr_code' => '00020126580014BR.GOV.BCB.PIX0136fake-pix-' . $txid . '5204000053039865802BR5911AMIGOBICHO6005ASSIS6304ABCD',
                'expires_at' => now()->addMinutes(30)->toIso8601String(),
            ], 201),
            'https://psp.test/api/v1/pix/charges/*/refund' => Http::response([
                'refund_id' => 'REF-001',
                'status' => 'refunded',
            ], 200),
            'https://graph.facebook.com/*' => $whatsappSuccess
                ? Http::response(['messages' => [['id' => 'wamid.test123']]], 200)
                : Http::response(['error' => ['message' => 'Simulated Meta error']], 500),
        ]);
    }

    protected function sendSignedPixWebhook(
        string $txid,
        float $amount,
        string $status = 'paid',
        ?string $secretOverride = null,
        ?int $timestamp = null,
        ?string $eventId = null,
    ) {
        $body = json_encode([
            'transaction_id' => $txid,
            'status' => $status,
            'amount' => $amount,
        ]);

        $ts = (string) ($timestamp ?? time());
        $sig = hash_hmac('sha256', "{$ts}.{$body}", $secretOverride ?? $this->webhookSecret);

        $headers = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
        ];

        if ($eventId !== null) {
            $headers['HTTP_X_WEBHOOK_EVENT_ID'] = $eventId;
        }

        return $this->call(
            'POST',
            route('api.payments.webhook', ['gateway' => $this->pixGateway->id]),
            [],
            [],
            [],
            $headers,
            $body
        );
    }

    public function test_mixed_cart_pickup_recalculates_server_prices_blocks_tampering_confirms_pix_idempotently_and_counts_revenue(): void
    {
        $this->fakeExternalApis('TXID-MIXED-001');

        $token = OnlineAccessToken::generateForTutor($this->tutorA, $this->petA, $this->branch->id);
        $date = now()->addDays(2)->format('Y-m-d');

        // 1. Consulta catálogo e confirma preço tier (110.00 para canino grande)
        $this->getJson(route('online-store.catalog', ['token' => $token->token, 'pet_id' => $this->petA->id]))
            ->assertOk()
            ->assertJsonPath('products.0.unit_price', 150)
            ->assertJsonPath('services.0.unit_price', 110);

        // 2. Consulta horários disponíveis
        $this->getJson(route('online-store.slots', [
            'token' => $token->token,
            'service_id' => $this->service->id,
            'branch_id' => $this->branch->id,
            'date' => $date,
        ]))->assertOk()->assertJsonFragment(['time' => '09:00']);

        // 3. Checkout com tentativa de adulteração de preço pelo navegador (0.01) — servidor DEVE ignorar e calcular 2*150 + 110 = 410.00
        $resp = $this->postJson(route('online-store.checkout', ['token' => $token->token]), [
            'branch_id' => $this->branch->id,
            'pet_id' => $this->petA->id,
            'fulfillment_type' => 'pickup',
            'total' => 0.01,
            'items' => [
                [
                    'item_type' => 'product',
                    'product_id' => $this->product->id,
                    'quantity' => 2,
                    'unit_price' => 0.01,
                ],
                [
                    'item_type' => 'service',
                    'service_id' => $this->service->id,
                    'pet_id' => $this->petA->id,
                    'scheduled_date' => $date,
                    'scheduled_time' => '09:00',
                    'unit_price' => 0.01,
                ],
            ],
        ]);

        $resp->assertCreated()
            ->assertJsonPath('status', OnlineOrder::STATUS_AWAITING_PAYMENT)
            ->assertJsonPath('total', 410);

        $order = OnlineOrder::with(['items', 'invoice'])->firstOrFail();
        $this->assertEquals(410.00, (float) $order->total);
        $this->assertNotNull($order->invoice);
        $this->assertEquals('whatsapp', $order->invoice->origin);
        $this->assertEquals($this->branch->id, $order->invoice->branch_id);
        $this->assertEquals('pending', $order->invoice->status);
        $this->assertEquals(5, $this->product->fresh()->stock); // Ainda não baixou definitivamente!

        // Pedido pendente NÃO entra na receita do Dashboard
        $this->actingAs($this->super)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn ($s) => (float) $s['todayRevenue'] === 0.0 && (float) $s['monthRevenue'] === 0.0);

        // 4. Outro tutor NÃO pode comprar mais do que o saldo livre (5 - 2 reservados = 3) nem agendar o mesmo horário 09:00!
        $tokenB = OnlineAccessToken::generateForTutor($this->tutorB, $this->petB, $this->branch->id);

        $this->postJson(route('online-store.checkout', ['token' => $tokenB->token]), [
            'branch_id' => $this->branch->id,
            'pet_id' => $this->petB->id,
            'fulfillment_type' => 'pickup',
            'items' => [
                ['item_type' => 'product', 'product_id' => $this->product->id, 'quantity' => 4],
            ],
        ])->assertStatus(422);

        $this->postJson(route('online-store.checkout', ['token' => $tokenB->token]), [
            'branch_id' => $this->branch->id,
            'pet_id' => $this->petB->id,
            'fulfillment_type' => 'pickup',
            'items' => [
                [
                    'item_type' => 'service',
                    'service_id' => $this->service->id,
                    'pet_id' => $this->petB->id,
                    'scheduled_date' => $date,
                    'scheduled_time' => '09:00',
                ],
            ],
        ])->assertStatus(422);

        // 5. Webhook com assinatura inválida -> 401
        $this->sendSignedPixWebhook('TXID-MIXED-001', 410.00, 'paid', 'chave-errada')->assertStatus(401);

        // 6. Webhook com valor divergente -> rejeita sem pagar
        $this->sendSignedPixWebhook('TXID-MIXED-001', 100.00, 'paid')->assertStatus(200);
        $this->assertEquals(OnlineOrder::STATUS_AWAITING_PAYMENT, $order->fresh()->status);

        // 7. Webhook válido -> confirma pagamento, baixa estoque 1x (5 -> 3), cria Appointment + AppointmentService, envia WhatsApp!
        $paidTs = time();
        $this->sendSignedPixWebhook('TXID-MIXED-001', 410.00, 'paid', null, $paidTs, 'evt-mixed-001')->assertOk();

        $order->refresh();
        $this->assertEquals(OnlineOrder::STATUS_PAID, $order->status);
        $this->assertEquals('paid', $order->invoice->fresh()->status);
        $this->assertEquals(3, (int) $this->product->fresh()->stock);
        $this->assertEquals(1, StockMovement::where('product_id', $this->product->id)->where('type', 'out')->count());
        $this->assertEquals(1, Appointment::withoutGlobalScopes()->where('pet_id', $this->petA->id)->count());

        // 8a. Replay exato da mesma mensagem já aceita -> rejeitado atomicamente (HTTP 401)
        $this->sendSignedPixWebhook('TXID-MIXED-001', 410.00, 'paid', null, $paidTs, 'evt-mixed-001')->assertStatus(401);

        // 8b. Novo evento autenticado distinto para transação já paga -> 100% idempotente (não baixa estoque 2x nem cria 2º agendamento nem 2ª mensagem)
        $this->sendSignedPixWebhook('TXID-MIXED-001', 410.00, 'paid', null, $paidTs, 'evt-mixed-002')->assertOk();
        $this->assertEquals(3, (int) $this->product->fresh()->stock);
        $this->assertEquals(1, StockMovement::where('product_id', $this->product->id)->where('type', 'out')->count());
        $this->assertEquals(1, Appointment::withoutGlobalScopes()->where('pet_id', $this->petA->id)->count());
        $this->assertEquals(1, NotificationLog::withoutGlobalScopes()->where('idempotency_key', "online-order:{$order->id}:pix_confirmed")->count());

        // 9. Receitas Hoje e Mês no Dashboard somam exatamente R$ 410,00 (sem duplicidade) + uma venda presencial de R$ 90,00 = R$ 500,00
        Invoice::create([
            'branch_id' => $this->branch->id,
            'tutor_id' => $this->tutorA->id,
            'user_id' => $this->super->id,
            'invoice_number' => Invoice::generateNumber(),
            'origin' => 'pdv',
            'subtotal' => 90,
            'total' => 90,
            'status' => 'paid',
            'payment_method' => 'cash',
            'due_date' => now()->toDateString(),
            'paid_at' => now(),
        ]);

        // Fatura paga no mês passado não entra na receita do mês atual nem de hoje
        Invoice::create([
            'branch_id' => $this->branch->id,
            'tutor_id' => $this->tutorA->id,
            'user_id' => $this->super->id,
            'invoice_number' => Invoice::generateNumber(),
            'origin' => 'whatsapp',
            'subtotal' => 200,
            'total' => 200,
            'status' => 'paid',
            'payment_method' => 'pix',
            'due_date' => now()->subMonths(2)->toDateString(),
            'paid_at' => now()->subMonths(2),
        ]);

        $this->actingAs($this->super)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn ($s) => abs((float) $s['todayRevenue'] - 500.0) < 0.01 && abs((float) $s['monthRevenue'] - 500.0) < 0.01);
    }

    public function test_delivery_option_a_manual_review_approval_fixed_fee_and_unauthorized_delivery_blocked(): void
    {
        $this->fakeExternalApis('TXID-DELIVERY-001');

        $token = OnlineAccessToken::generateForTutor($this->tutorA, $this->petA, $this->branch->id);

        // 1. Cria pedido de entrega -> status awaiting_delivery_review (SEM PIX ainda)
        $resp = $this->postJson(route('online-store.checkout', ['token' => $token->token]), [
            'branch_id' => $this->branch->id,
            'pet_id' => $this->petA->id,
            'fulfillment_type' => 'delivery',
            'delivery_address' => 'Rua das Flores, 123 - Centro',
            'items' => [
                ['item_type' => 'product', 'product_id' => $this->product->id, 'quantity' => 1],
            ],
        ]);

        $resp->assertCreated()->assertJsonPath('status', OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW);

        $order = OnlineOrder::firstOrFail();
        $this->assertNull($order->invoice_id);
        $this->assertNull($order->pix_qr_code);
        $this->assertEquals(15.00, (float) $order->delivery_fee);
        $this->assertEquals(165.00, (float) $order->total);

        // 2. Equipe aprova entrega -> cria reserva 30 min + fatura com taxa fixa + gera PIX + envia WhatsApp
        $this->actingAs($this->super)
            ->post(route('online-orders.approve-delivery', $order), [
                'delivery_fee' => 15.00,
                'notes' => 'Bairro atendido pela rota da tarde',
            ])
            ->assertRedirect(route('online-orders.show', $order));

        $order->refresh();
        $this->assertEquals(OnlineOrder::STATUS_AWAITING_PAYMENT, $order->status);
        $this->assertTrue($order->delivery_approved);
        $this->assertNotNull($order->invoice_id);
        $this->assertNotNull($order->pix_qr_code);
        $this->assertEquals(165.00, (float) $order->invoice->total);
        $this->assertDatabaseHas('notification_logs', [
            'online_order_id' => $order->id,
            'type' => 'online_order_delivery_approved_pix',
            'status' => 'sent',
        ]);

        // 3. Confirma PIX + percorre transições operacionais de entrega e verifica notificações WhatsApp
        $this->sendSignedPixWebhook('TXID-DELIVERY-001', 165.00, 'paid')->assertOk();

        $this->actingAs($this->super)
            ->post(route('online-orders.transition', $order), ['status' => OnlineOrder::STATUS_PREPARING])
            ->assertRedirect();
        $this->actingAs($this->super)
            ->post(route('online-orders.transition', $order), ['status' => OnlineOrder::STATUS_OUT_FOR_DELIVERY])
            ->assertRedirect();
        $this->actingAs($this->super)
            ->post(route('online-orders.transition', $order), ['status' => OnlineOrder::STATUS_COMPLETED])
            ->assertRedirect();

        $this->assertEquals(OnlineOrder::STATUS_COMPLETED, $order->fresh()->status);
        $this->assertDatabaseHas('notification_logs', ['online_order_id' => $order->id, 'type' => 'online_order_preparing', 'status' => 'sent']);
        $this->assertDatabaseHas('notification_logs', ['online_order_id' => $order->id, 'type' => 'online_order_out_for_delivery', 'status' => 'sent']);
        $this->assertDatabaseHas('notification_logs', ['online_order_id' => $order->id, 'type' => 'online_order_completed', 'status' => 'sent']);

        // 4. Desabilitar entrega impede novos pedidos com entrega
        app(OnlineOrderConfigService::class)->save([
            'pickup_enabled' => true,
            'delivery_enabled' => false,
            'delivery_fee' => 15.00,
            'pickup_branch_ids' => [$this->branch->id],
            'delivery_branch_ids' => [],
            'reservation_ttl_minutes' => 30,
            'business_hours_start' => '08:00',
            'business_hours_end' => '18:00',
            'slot_interval_minutes' => 60,
            'grooming_capacity' => 1,
        ]);

        $this->postJson(route('online-store.checkout', ['token' => $token->token]), [
            'branch_id' => $this->branch->id,
            'pet_id' => $this->petA->id,
            'fulfillment_type' => 'delivery',
            'delivery_address' => 'Rua X, 99',
            'items' => [
                ['item_type' => 'product', 'product_id' => $this->product->id, 'quantity' => 1],
            ],
        ])->assertStatus(422);
    }

    public function test_expiration_releases_stock_and_slots_and_late_pix_payment_is_safely_flagged_and_refundable(): void
    {
        $this->fakeExternalApis('TXID-EXPIRE-001');

        $token = OnlineAccessToken::generateForTutor($this->tutorA, $this->petA, $this->branch->id);
        $date = now()->addDays(3)->format('Y-m-d');

        $this->postJson(route('online-store.checkout', ['token' => $token->token]), [
            'branch_id' => $this->branch->id,
            'pet_id' => $this->petA->id,
            'fulfillment_type' => 'pickup',
            'items' => [
                ['item_type' => 'product', 'product_id' => $this->product->id, 'quantity' => 5],
                [
                    'item_type' => 'service',
                    'service_id' => $this->service->id,
                    'pet_id' => $this->petA->id,
                    'scheduled_date' => $date,
                    'scheduled_time' => '10:00',
                ],
            ],
        ])->assertCreated();

        $order = OnlineOrder::firstOrFail();

        // Simula passagem de 31 minutos (expiração)
        $past = now()->subMinutes(5);
        $order->update(['reserved_until' => $past]);
        OnlineStockReservation::where('online_order_id', $order->id)->update(['expires_at' => $past]);
        OnlineSlotReservation::where('online_order_id', $order->id)->update(['expires_at' => $past]);

        Artisan::call('online-orders:expire');

        $order->refresh();
        $this->assertEquals(OnlineOrder::STATUS_EXPIRED, $order->status);
        $this->assertEquals('cancelled', $order->invoice->fresh()->status);
        $this->assertEquals(0, OnlineStockReservation::activeUnexpired()->count());
        $this->assertEquals(0, OnlineSlotReservation::activeUnexpired()->count());

        // Horário e estoque foram liberados — outro tutor consegue ver slot 10:00 disponível
        $tokenB = OnlineAccessToken::generateForTutor($this->tutorB, $this->petB, $this->branch->id);
        $this->getJson(route('online-store.slots', [
            'token' => $tokenB->token,
            'service_id' => $this->service->id,
            'branch_id' => $this->branch->id,
            'date' => $date,
        ]))->assertOk()->assertJsonFragment(['time' => '10:00']);

        // Webhook PIX chega atrasado após expiração -> marca paid_late, NÃO baixa estoque nem cria agendamento!
        $this->sendSignedPixWebhook('TXID-EXPIRE-001', (float) $order->total, 'paid')->assertOk();

        $order->refresh();
        $this->assertEquals(OnlineOrder::STATUS_PAID_LATE, $order->status);
        $this->assertTrue($order->late_payment_detected);
        $this->assertEquals(5, (int) $this->product->fresh()->stock);
        $this->assertEquals(0, Appointment::withoutGlobalScopes()->count());

        // Equipe solicita estorno no PSP e cancela o pedido
        $this->actingAs($this->super)
            ->post(route('online-orders.refund-late', $order), ['reason' => 'Estorno por expiração'])
            ->assertRedirect(route('online-orders.show', $order));

        $this->assertEquals(OnlineOrder::STATUS_CANCELLED, $order->fresh()->status);
    }

    public function test_whatsapp_respects_opt_in_and_logs_provider_failures_without_crashing(): void
    {
        $this->fakeExternalApis('TXID-OPTIN-001', false);

        // Tutor B tem whatsapp_opt_in = false -> logado como 'skipped', não dispara envio
        $tokenB = OnlineAccessToken::generateForTutor($this->tutorB, $this->petB, $this->branch->id);
        $respB = $this->postJson(route('online-store.checkout', ['token' => $tokenB->token]), [
            'branch_id' => $this->branch->id,
            'pet_id' => $this->petB->id,
            'fulfillment_type' => 'pickup',
            'items' => [
                ['item_type' => 'product', 'product_id' => $this->product->id, 'quantity' => 1],
            ],
        ]);
        $this->assertEquals(201, $respB->status(), $respB->getContent());

        $orderB = OnlineOrder::where('tutor_id', $this->tutorB->id)->firstOrFail();
        $this->assertDatabaseHas('notification_logs', [
            'online_order_id' => $orderB->id,
            'type' => 'online_order_order_received',
            'status' => 'skipped',
        ]);

        // Tela de detalhes do pedido exibe tudo em Português do Brasil (sem 'opt-in', 'skipped' ou 'online_order_order_received')
        $this->actingAs($this->super)
            ->get(route('online-orders.show', $orderB))
            ->assertOk()
            ->assertSee('Autorização WhatsApp:')
            ->assertSee('Não autorizado')
            ->assertSee('Pedido recebido')
            ->assertSee('Não enviada')
            ->assertDontSee('Sem opt-in')
            ->assertDontSee('online_order_order_received')
            ->assertDontSee('>skipped<', false);

        // Tutor A tem opt_in = true, mas provedor falha (HTTP 500) -> checkout continua OK e registra 'failed'
        $tokenA = OnlineAccessToken::generateForTutor($this->tutorA, $this->petA, $this->branch->id);
        $this->postJson(route('online-store.checkout', ['token' => $tokenA->token]), [
            'branch_id' => $this->branch->id,
            'pet_id' => $this->petA->id,
            'fulfillment_type' => 'pickup',
            'items' => [
                ['item_type' => 'product', 'product_id' => $this->product->id, 'quantity' => 1],
            ],
        ])->assertCreated();

        $orderA = OnlineOrder::where('tutor_id', $this->tutorA->id)->firstOrFail();
        $this->assertDatabaseHas('notification_logs', [
            'online_order_id' => $orderA->id,
            'type' => 'online_order_order_received',
            'status' => 'failed',
        ]);
    }

    public function test_security_tokens_tutor_isolation_identify_flow_and_admin_authorization(): void
    {
        // Token inválido ou expirado redireciona para identificação
        $this->get(route('online-store.show', ['token' => 'invalid-token']))
            ->assertRedirect(route('online-store.identify', ['expired' => 1]));

        $expiredToken = OnlineAccessToken::create([
            'token' => bin2hex(random_bytes(32)),
            'tutor_id' => $this->tutorA->id,
            'branch_id' => $this->branch->id,
            'expires_at' => now()->subHour(),
        ]);
        $this->get(route('online-store.show', ['token' => $expiredToken->token]))
            ->assertRedirect(route('online-store.identify', ['expired' => 1]));

        // Tutor A não consegue usar pet do Tutor B no catálogo nem no checkout
        $tokenA = OnlineAccessToken::generateForTutor($this->tutorA, $this->petA, $this->branch->id);
        $this->getJson(route('online-store.catalog', ['token' => $tokenA->token, 'pet_id' => $this->petB->id]))
            ->assertStatus(403);

        $this->postJson(route('online-store.checkout', ['token' => $tokenA->token]), [
            'branch_id' => $this->branch->id,
            'pet_id' => $this->petB->id,
            'fulfillment_type' => 'pickup',
            'items' => [
                ['item_type' => 'product', 'product_id' => $this->product->id, 'quantity' => 1],
            ],
        ])->assertStatus(422);

        // Pedido inexistente (ID sequencial / token falso) retorna 404
        $this->get(route('online-store.order.show', ['orderToken' => '1']))->assertNotFound();

        // Identificação pública válida gera token e redireciona para loja
        $this->post(route('online-store.identify.submit'), [
            'phone' => '44999102641',
            'pet_or_name' => 'Thor',
        ])->assertRedirect();

        // Rotas administrativas exigem autenticação e permissão
        $this->get(route('online-orders.index'))->assertRedirect(route('login'));
        $this->actingAs($this->regularUser)->get(route('online-orders.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($this->super)->get(route('online-orders.index'))->assertOk()->assertSee('Pedidos Online');
        $this->actingAs($this->super)->get(route('online-orders.settings'))->assertOk()->assertSee('Taxa fixa de entrega');
    }
}
