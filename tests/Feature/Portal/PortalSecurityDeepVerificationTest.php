<?php

namespace Tests\Feature\Portal;

use App\Events\InvoicePaid;
use App\Jobs\DispatchPortalExternalNotificationJob;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Exam;
use App\Models\HealthCertificate;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\NotificationLog;
use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\OnlineSlotReservation;
use App\Models\PaymentGateway;
use App\Models\Pet;
use App\Models\PetExamResult;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\Service;
use App\Models\StaffSchedule;
use App\Models\Tutor;
use App\Models\TutorNotification;
use App\Models\User;
use App\Policies\ExamPolicy;
use App\Services\Notification\NotificationChannel;
use App\Services\Notification\NotificationResult;
use App\Services\Notification\NotificationService;
use App\Services\OnlineOrders\OnlineReservationService;
use App\Services\Portal\PortalAppointmentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Mockery;
use RuntimeException;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class PortalSecurityDeepVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branchA;
    protected Branch $branchB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branchA = Branch::create([
            'name' => 'Unidade A',
            'slug' => 'unidade-a',
            'is_active' => true,
        ]);

        $this->branchB = Branch::create([
            'name' => 'Unidade B',
            'slug' => 'unidade-b',
            'is_active' => true,
        ]);

        foreach (['super-admin', 'admin', 'veterinario', 'recepcao'] as $roleName) {
            if (!SpatieRole::where('name', $roleName)->where('guard_name', 'web')->exists()) {
                SpatieRole::create(['name' => $roleName, 'guard_name' => 'web', 'slug' => $roleName]);
            }
        }

        foreach (['medical-records.edit', 'prescriptions.edit', 'health-certificates.edit', 'exams.edit', 'exam-results.edit', 'branches.manage'] as $permName) {
            if (!SpatiePermission::where('name', $permName)->where('guard_name', 'web')->exists()) {
                SpatiePermission::create(['name' => $permName, 'guard_name' => 'web']);
            }
        }
    }

    /**
     * Prova real de disputa concorrente usando 2 processos PHP paralelos (proc_open)
     * compartilhando o mesmo arquivo SQLite e o driver de cache `file` (driver padrão de produção):
     * 1) Mesmo horário (10:00 vs 10:00)
     * 2) Sobreposição parcial (10:00 vs 10:15 com duração de 30 min)
     * 3) Reagendamento concorrente para o mesmo slot livre (11:00)
     */
    public function test_real_parallel_processes_prevent_same_slot_partial_overlap_and_concurrent_reschedule(): void
    {
        $tmpDir = storage_path('framework/testing/concurrency_' . bin2hex(random_bytes(4)));
        @mkdir($tmpDir, 0777, true);
        $dbFile = $tmpDir . DIRECTORY_SEPARATOR . 'shared.sqlite';
        $cacheDir = $tmpDir . DIRECTORY_SEPARATOR . 'cache';
        @mkdir($cacheDir, 0777, true);
        touch($dbFile);

        $phpBin = PHP_BINARY;
        $basePath = base_path();

        try {
            // 1. Prepara schema e massa inicial no SQLite físico compartilhado
            $this->runChildPhp($phpBin, $basePath, $dbFile, $cacheDir, 'migrate');
            $setupOut = $this->runChildPhp($phpBin, $basePath, $dbFile, $cacheDir, 'setup');
            $meta = json_decode($setupOut, true);
            $this->assertIsArray($meta, 'Setup falhou: ' . $setupOut);

            // Cenário A: 2 processos simultâneos tentando agendar 10:00
            $sameSlotResults = $this->runTwoParallelChildPhp($phpBin, $basePath, $dbFile, $cacheDir, [
                ['book', (string) $meta['tutorA'], (string) $meta['petA'], (string) $meta['vet'], (string) $meta['branch'], $meta['date'], '10:00'],
                ['book', (string) $meta['tutorB'], (string) $meta['petB'], (string) $meta['vet'], (string) $meta['branch'], $meta['date'], '10:00'],
            ]);

            $sameSlotOk = count(array_filter($sameSlotResults, fn ($r) => str_starts_with($r, 'OK:')));
            $sameSlotFail = count(array_filter($sameSlotResults, fn ($r) => str_starts_with($r, 'CONFLICT:')));
            $this->assertSame(1, $sameSlotOk, 'Exatamente 1 processo deve vencer em 10:00 vs 10:00. Saídas: ' . json_encode($sameSlotResults));
            $this->assertSame(1, $sameSlotFail, 'Exatamente 1 processo deve receber conflito em 10:00 vs 10:00. Saídas: ' . json_encode($sameSlotResults));

            // Cenário B: 2 processos simultâneos com sobreposição parcial (14:00 vs 14:15, duração 30min)
            $overlapResults = $this->runTwoParallelChildPhp($phpBin, $basePath, $dbFile, $cacheDir, [
                ['book', (string) $meta['tutorA'], (string) $meta['petA'], (string) $meta['vet'], (string) $meta['branch'], $meta['date'], '14:00'],
                ['book', (string) $meta['tutorB'], (string) $meta['petB'], (string) $meta['vet'], (string) $meta['branch'], $meta['date'], '14:15'],
            ]);

            $overlapOk = count(array_filter($overlapResults, fn ($r) => str_starts_with($r, 'OK:')));
            $overlapFail = count(array_filter($overlapResults, fn ($r) => str_starts_with($r, 'CONFLICT:')));
            $this->assertSame(1, $overlapOk, 'Exatamente 1 processo deve vencer na sobreposição parcial 14:00 vs 14:15. Saídas: ' . json_encode($overlapResults));
            $this->assertSame(1, $overlapFail, 'Exatamente 1 processo deve falhar na sobreposição parcial 14:00 vs 14:15. Saídas: ' . json_encode($overlapResults));

            // Cenário C: 2 reagendamentos simultâneos disputando o mesmo horário livre 16:00
            $reschedSetup = json_decode($this->runChildPhp($phpBin, $basePath, $dbFile, $cacheDir, 'setup_reschedule', [
                (string) $meta['tutorA'], (string) $meta['petA'], (string) $meta['tutorB'], (string) $meta['petB'],
                (string) $meta['vet'], (string) $meta['branch'], $meta['date'],
            ]), true);
            $this->assertIsArray($reschedSetup);

            $reschedResults = $this->runTwoParallelChildPhp($phpBin, $basePath, $dbFile, $cacheDir, [
                ['reschedule', (string) $meta['tutorA'], (string) $reschedSetup['apptA'], (string) $meta['vet'], (string) $meta['branch'], $meta['date'], '16:00'],
                ['reschedule', (string) $meta['tutorB'], (string) $reschedSetup['apptB'], (string) $meta['vet'], (string) $meta['branch'], $meta['date'], '16:00'],
            ]);

            $reschedOk = count(array_filter($reschedResults, fn ($r) => str_starts_with($r, 'OK:')));
            $reschedFail = count(array_filter($reschedResults, fn ($r) => str_starts_with($r, 'CONFLICT:')));
            $this->assertSame(1, $reschedOk, 'Exatamente 1 reagendamento concorrente deve vencer. Saídas: ' . json_encode($reschedResults));
            $this->assertSame(1, $reschedFail, 'Exatamente 1 reagendamento concorrente deve falhar. Saídas: ' . json_encode($reschedResults));
        } finally {
            $this->deleteDirectory($tmpDir);
        }
    }

    public function test_portal_booking_and_online_service_reservation_mutually_block_same_and_overlapping_slots(): void
    {
        $vet = User::factory()->create(['is_veterinarian' => true, 'is_active' => true, 'branch_id' => $this->branchA->id]);
        $date = today()->addDays(4)->toDateString();

        StaffSchedule::create([
            'user_id' => $vet->id,
            'branch_id' => $this->branchA->id,
            'work_date' => $date,
            'start_time' => '08:00:00',
            'end_time' => '18:00:00',
            'is_vet_shift' => true,
        ]);

        $tutor = Tutor::create(['name' => 'Tutor Concorrência Online', 'phone' => '(44) 99911-4401']);
        $pet = Pet::create(['name' => 'Bob', 'species' => 'dog', 'gender' => 'male', 'is_active' => true]);
        $tutor->pets()->attach($pet->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);

        $service = Service::create([
            'name' => 'Consulta Clínica Online',
            'price' => 120.00,
            'duration' => 30,
            'is_active' => true,
            'available_online' => true,
        ]);

        $order = OnlineOrder::create([
            'order_number' => 'PED-CONC-ONLINE-1',
            'public_token' => bin2hex(random_bytes(16)),
            'tutor_id' => $tutor->id,
            'pet_id' => $pet->id,
            'branch_id' => $this->branchA->id,
            'origin' => 'portal',
            'status' => OnlineOrder::STATUS_AWAITING_PAYMENT,
            'fulfillment_type' => OnlineOrder::FULFILLMENT_PICKUP,
            'subtotal' => 120,
            'delivery_fee' => 0,
            'total' => 120,
        ]);

        OnlineOrderItem::create([
            'online_order_id' => $order->id,
            'item_type' => 'service',
            'service_id' => $service->id,
            'pet_id' => $pet->id,
            'description' => $service->name,
            'quantity' => 1,
            'unit_price' => 120,
            'subtotal' => 120,
            'scheduled_date' => $date,
            'scheduled_time' => '10:00',
            'duration_minutes' => 30,
            'professional_id' => $vet->id,
        ]);

        // 1. Reserva de serviço online em 10:00-10:30
        app(OnlineReservationService::class)->reserveForOrder($order, 30);

        // 2. Agendamento no portal em 10:00 e em sobreposição parcial 10:15 devem ser bloqueados
        $portalApptService = app(PortalAppointmentService::class);
        foreach (['10:00', '10:15'] as $blockedTime) {
            try {
                $portalApptService->book($tutor, [
                    'pet_id' => $pet->id,
                    'vet_id' => $vet->id,
                    'branch_id' => $this->branchA->id,
                    'date' => $date,
                    'time' => $blockedTime,
                    'type' => 'consulta',
                ]);
                $this->fail("Agendamento do portal às {$blockedTime} deveria ter sido bloqueado pela reserva online em 10:00.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('time', $e->errors());
            }
        }

        // 3. Agendamento no portal em 11:00 bloqueia reserva de serviço online no mesmo horário 11:00
        $portalApptService->book($tutor, [
            'pet_id' => $pet->id,
            'vet_id' => $vet->id,
            'branch_id' => $this->branchA->id,
            'date' => $date,
            'time' => '11:00',
            'type' => 'consulta',
        ]);

        $order2 = OnlineOrder::create([
            'order_number' => 'PED-CONC-ONLINE-2',
            'public_token' => bin2hex(random_bytes(16)),
            'tutor_id' => $tutor->id,
            'pet_id' => $pet->id,
            'branch_id' => $this->branchA->id,
            'origin' => 'portal',
            'status' => OnlineOrder::STATUS_AWAITING_PAYMENT,
            'fulfillment_type' => OnlineOrder::FULFILLMENT_PICKUP,
            'subtotal' => 120,
            'delivery_fee' => 0,
            'total' => 120,
        ]);

        OnlineOrderItem::create([
            'online_order_id' => $order2->id,
            'item_type' => 'service',
            'service_id' => $service->id,
            'pet_id' => $pet->id,
            'description' => $service->name,
            'quantity' => 1,
            'unit_price' => 120,
            'subtotal' => 120,
            'scheduled_date' => $date,
            'scheduled_time' => '11:00',
            'duration_minutes' => 30,
            'professional_id' => $vet->id,
        ]);

        $this->expectException(RuntimeException::class);
        app(OnlineReservationService::class)->reserveForOrder($order2, 30);
    }

    public function test_webhooks_fail_closed_without_secret_reject_replays_and_block_cross_gateway_spoofing(): void
    {
        $tutor = Tutor::create(['name' => 'Tutor Webhook', 'phone' => '(44) 99922-0001']);

        // 1. Mercado Pago SEM webhook_secret -> FAIL-CLOSED (401)
        $mpNoSecret = PaymentGateway::create([
            'name' => 'MP Sem Secret',
            'provider' => 'mercadopago',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => false,
            'secret_key' => 'APP_USR-fake-token',
            'webhook_secret' => null,
            'branch_id' => $this->branchA->id,
        ]);

        $this->postJson(route('api.payments.webhook', ['gateway' => $mpNoSecret->id]), [
            'action' => 'payment.updated',
            'type' => 'payment',
            'data' => ['id' => '123456'],
        ])->assertStatus(401);

        // 2. Mercado Pago COM webhook_secret mas timestamp expirado (replay > 5 min) -> 401
        $mpWithSecret = PaymentGateway::create([
            'name' => 'MP Com Secret',
            'provider' => 'mercadopago',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => false,
            'secret_key' => 'APP_USR-fake-token',
            'webhook_secret' => 'mp-secret-123',
            'branch_id' => $this->branchA->id,
        ]);

        $staleTs = (string) (time() - 600);
        $reqId = 'req-replay-1';
        $manifest = "id:123456;request-id:{$reqId};ts:{$staleTs};";
        $v1Stale = hash_hmac('sha256', $manifest, 'mp-secret-123');

        $this->postJson(route('api.payments.webhook', ['gateway' => $mpWithSecret->id]), [
            'action' => 'payment.updated',
            'type' => 'payment',
            'data' => ['id' => '123456'],
        ], [
            'x-signature' => "ts={$staleTs},v1={$v1Stale}",
            'x-request-id' => $reqId,
        ])->assertStatus(401);

        // 3. PIX PSP com X-Webhook-Timestamp antigo (replay > 5 min) -> 401
        $pixGatewayA = PaymentGateway::create([
            'name' => 'PIX Gateway A',
            'provider' => 'pix_psp',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => false,
            'secret_key' => 'api-key-a',
            'webhook_secret' => 'pix-secret-a',
            'config' => ['api_base_url' => 'https://api.pspa.example'],
            'branch_id' => $this->branchA->id,
        ]);

        $pixGatewayB = PaymentGateway::create([
            'name' => 'PIX Gateway B',
            'provider' => 'pix_psp',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => false,
            'secret_key' => 'api-key-b',
            'webhook_secret' => 'pix-secret-b',
            'config' => ['api_base_url' => 'https://api.pspb.example'],
            'branch_id' => $this->branchB->id,
        ]);

        $invoiceB = Invoice::create([
            'tutor_id' => $tutor->id,
            'branch_id' => $this->branchB->id,
            'gateway_id' => $pixGatewayB->id,
            'gateway_transaction_id' => 'TX-CROSS-GW-1',
            'invoice_number' => 'FAT-CROSS-GW-1',
            'date' => today()->toDateString(),
            'due_date' => today()->toDateString(),
            'subtotal' => 200.00,
            'total' => 200.00,
            'status' => 'pending',
        ]);

        $body = json_encode([
            'transaction_id' => 'TX-CROSS-GW-1',
            'status' => 'paid',
            'amount' => 200.00,
            'reference' => (string) $invoiceB->id,
        ], JSON_THROW_ON_ERROR);

        $freshTs = (string) time();
        $sigAStale = hash_hmac('sha256', "{$staleTs}.{$body}", 'pix-secret-a');
        $sigAFresh = hash_hmac('sha256', "{$freshTs}.{$body}", 'pix-secret-a');

        // Replay com timestamp vencido
        $this->call('POST', route('api.payments.webhook', ['gateway' => $pixGatewayA->id]), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sigAStale,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $staleTs,
        ], $body)->assertStatus(401);

        // Cross-gateway spoofing: Gateway A tentando dar baixa em fatura do Gateway B -> 401
        $this->call('POST', route('api.payments.webhook', ['gateway' => $pixGatewayA->id]), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sigAFresh,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $freshTs,
        ], $body)->assertStatus(401);

        $this->assertSame('pending', $invoiceB->fresh()->status);

        // Divergência de valor no gateway correto -> rejeitado (fatura permanece pending)
        $badAmountBody = json_encode([
            'transaction_id' => 'TX-CROSS-GW-1',
            'status' => 'paid',
            'amount' => 1.00,
            'reference' => (string) $invoiceB->id,
        ], JSON_THROW_ON_ERROR);
        $sigB = hash_hmac('sha256', "{$freshTs}.{$badAmountBody}", 'pix-secret-b');

        $this->call('POST', route('api.payments.webhook', ['gateway' => $pixGatewayB->id]), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sigB,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $freshTs,
        ], $badAmountBody)->assertOk()->assertJson(['success' => false]);

        $this->assertSame('pending', $invoiceB->fresh()->status);
    }

    public function test_generic_pix_psp_webhook_enforces_cryptographic_replay_protection_and_atomic_event_dedup(): void
    {
        $tutor = Tutor::create([
            'name' => 'Tutor Anti-Replay',
            'phone' => '(44) 99944-0001',
            'whatsapp_opt_in' => true,
        ]);

        $secret = 'super-strong-psp-secret-2026';
        $gateway = PaymentGateway::create([
            'name' => 'PSP PIX Anti-Replay',
            'provider' => 'pix_psp',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => false,
            'secret_key' => 'api-key-replay',
            'webhook_secret' => $secret,
            'config' => [
                'api_base_url' => 'https://api.psp-replay.example',
                'signature_header' => 'X-Webhook-Signature',
                'timestamp_header' => 'X-Webhook-Timestamp',
                'event_id_header' => 'X-Webhook-Event-Id',
                'signature_scheme' => 'timestamp_dot_body',
                'replay_window_seconds' => 300,
            ],
            'branch_id' => $this->branchA->id,
        ]);

        $invoice = Invoice::create([
            'tutor_id' => $tutor->id,
            'branch_id' => $this->branchA->id,
            'gateway_id' => $gateway->id,
            'gateway_transaction_id' => 'TX-REPLAY-001',
            'invoice_number' => 'FAT-REPLAY-001',
            'date' => today()->toDateString(),
            'due_date' => today()->toDateString(),
            'subtotal' => 150.00,
            'total' => 150.00,
            'status' => 'pending',
        ]);

        $body = json_encode([
            'transaction_id' => 'TX-REPLAY-001',
            'status' => 'paid',
            'amount' => 150.00,
            'reference' => (string) $invoice->id,
        ], JSON_THROW_ON_ERROR);

        $url = route('api.payments.webhook', ['gateway' => $gateway->id]);
        $nowTs = (string) time();

        // 1. Timestamp AUSENTE (mesmo com HMAC sobre o body) -> rejeitado (401)
        $bodyOnlySig = hash_hmac('sha256', $body, $secret);
        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $bodyOnlySig,
        ], $body)->assertStatus(401);
        $this->assertSame('pending', $invoice->fresh()->status);

        // 2. Timestamp EXPIRADO (> 300s) mesmo com HMAC válido para o timestamp antigo -> rejeitado (401)
        $expiredTs = (string) (time() - 600);
        $expiredSig = hash_hmac('sha256', "{$expiredTs}.{$body}", $secret);
        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $expiredSig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $expiredTs,
        ], $body)->assertStatus(401);
        $this->assertSame('pending', $invoice->fresh()->status);

        // 3. Assinatura INVÁLIDA com timestamp válido -> rejeitado (401)
        $invalidSig = hash_hmac('sha256', "{$nowTs}.{$body}", 'segredo-errado');
        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $invalidSig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $nowTs,
        ], $body)->assertStatus(401);
        $this->assertSame('pending', $invoice->fresh()->status);

        // 4. Timestamp ADULTERADO (HMAC gerado com ts1, mas header substituído por ts2 dentro da janela) -> rejeitado (401)
        $ts1 = (string) (time() - 20);
        $ts2 = (string) time();
        $sigForTs1 = hash_hmac('sha256', "{$ts1}.{$body}", $secret);
        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sigForTs1,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts2,
        ], $body)->assertStatus(401);
        $this->assertSame('pending', $invoice->fresh()->status);

        // 5. Assinatura VÁLIDA vinculada ao timestamp -> aceito (200), fatura paga e evento persistido atomicamente
        $validSig = hash_hmac('sha256', "{$nowTs}.{$body}", $secret);
        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $validSig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $nowTs,
            'HTTP_X_WEBHOOK_EVENT_ID' => 'evt-replay-unique-001',
        ], $body)->assertOk()->assertJson(['success' => true, 'new_status' => 'paid']);

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(1, DB::table('processed_payment_webhooks')->where('payment_gateway_id', $gateway->id)->count());

        // 6a. REPLAY exato da mensagem anteriormente aceita (mesmos headers e corpo) -> rejeitado atomicamente (401)
        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $validSig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $nowTs,
            'HTTP_X_WEBHOOK_EVENT_ID' => 'evt-replay-unique-001',
        ], $body)->assertStatus(401);

        // 6b. REPLAY do mesmo event_id mesmo com timestamp atualizado e reassinado -> rejeitado atomicamente (401)
        $newerTs = (string) (time() + 1);
        $newerSig = hash_hmac('sha256', "{$newerTs}.{$body}", $secret);
        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $newerSig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $newerTs,
            'HTTP_X_WEBHOOK_EVENT_ID' => 'evt-replay-unique-001',
        ], $body)->assertStatus(401);

        // 6c. REPLAY de mensagem SEM X-Webhook-Event-Id (deduplicação pelo hash da mensagem assinada)
        $invoice2 = Invoice::create([
            'tutor_id' => $tutor->id,
            'branch_id' => $this->branchA->id,
            'gateway_id' => $gateway->id,
            'gateway_transaction_id' => 'TX-REPLAY-002',
            'invoice_number' => 'FAT-REPLAY-002',
            'date' => today()->toDateString(),
            'due_date' => today()->toDateString(),
            'subtotal' => 90.00,
            'total' => 90.00,
            'status' => 'pending',
        ]);
        $body2 = json_encode([
            'transaction_id' => 'TX-REPLAY-002',
            'status' => 'paid',
            'amount' => 90.00,
            'reference' => (string) $invoice2->id,
        ], JSON_THROW_ON_ERROR);
        $sig2 = hash_hmac('sha256', "{$nowTs}.{$body2}", $secret);

        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sig2,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $nowTs,
        ], $body2)->assertOk()->assertJson(['success' => true, 'new_status' => 'paid']);

        // Reenvio idêntico da mensagem 2 sem event_id -> rejeitado (401)
        $this->call('POST', $url, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sig2,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $nowTs,
        ], $body2)->assertStatus(401);

        // 7. Gateway com webhook explicitamente desabilitado (ex.: PSP sem suporte HMAC+timestamp / mTLS-only) -> fail-closed (401)
        $disabledGateway = PaymentGateway::create([
            'name' => 'PSP mTLS-only (Webhook Desabilitado)',
            'provider' => 'pix_psp',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => false,
            'secret_key' => 'api-key-mtls',
            'webhook_secret' => $secret,
            'config' => [
                'api_base_url' => 'https://api.psp-mtls.example',
                'webhook_enabled' => false,
                'signature_scheme' => 'disabled',
            ],
            'branch_id' => $this->branchA->id,
        ]);

        $this->call('POST', route('api.payments.webhook', ['gateway' => $disabledGateway->id]), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $validSig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $nowTs,
        ], $body)->assertStatus(401);
    }

    public function test_clinical_publication_columns_enforce_not_null_and_default_false_at_database_level(): void
    {
        $clinicalTables = [
            'medical_records',
            'prescriptions',
            'health_certificates',
            'exams',
            'pet_exam_results',
        ];

        // 1. Verifica definição real de schema no SGBD ativo (SQLite via PRAGMA ou MySQL/MariaDB via information_schema): NOT NULL e DEFAULT 0
        $driver = DB::connection()->getDriverName();
        foreach ($clinicalTables as $tableName) {
            if ($driver === 'sqlite') {
                $columns = collect(DB::select("PRAGMA table_info('{$tableName}')"))->keyBy('name');
                $this->assertTrue($columns->has('shared_with_tutor'), "Tabela {$tableName} deve possuir coluna shared_with_tutor.");

                $col = $columns->get('shared_with_tutor');
                $this->assertSame(1, (int) $col->notnull, "Tabela {$tableName}.shared_with_tutor deve possuir restrição NOT NULL no banco.");
                $dflt = trim((string) $col->dflt_value, "'\"");
                $this->assertSame('0', $dflt, "Tabela {$tableName}.shared_with_tutor deve possuir DEFAULT 0 (false) no banco.");
            } else {
                $col = DB::selectOne(
                    'SELECT IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [$tableName, 'shared_with_tutor']
                );
                $this->assertNotNull($col, "Tabela {$tableName} deve possuir coluna shared_with_tutor.");
                $this->assertSame('NO', strtoupper((string) $col->IS_NULLABLE), "Tabela {$tableName}.shared_with_tutor deve possuir restrição NOT NULL no MySQL/MariaDB.");
                $dflt = trim((string) $col->COLUMN_DEFAULT, "'\"");
                $this->assertSame('0', $dflt, "Tabela {$tableName}.shared_with_tutor deve possuir DEFAULT 0 (false) no MySQL/MariaDB.");
            }
        }

        // 2. Insere registros sem informar shared_with_tutor e valida: default = 0 no banco + rejeição de NULL (QueryException)
        $vet = User::factory()->create(['is_veterinarian' => true, 'branch_id' => $this->branchA->id]);
        $pet = Pet::create(['name' => 'Thor Schema', 'species' => 'dog', 'gender' => 'male', 'is_active' => true]);

        $mr = MedicalRecord::create([
            'pet_id' => $pet->id,
            'user_id' => $vet->id,
            'branch_id' => $this->branchA->id,
            'type' => 'consulta',
            'date' => today()->toDateString(),
            'diagnosis' => 'Checkup NOT NULL',
        ]);

        $rx = Prescription::create([
            'medical_record_id' => $mr->id,
            'pet_id' => $pet->id,
            'vet_id' => $vet->id,
            'branch_id' => $this->branchA->id,
            'prescription_date' => today()->toDateString(),
            'medication' => 'Amoxicilina NOT NULL',
            'dosage' => '250mg',
            'frequency' => '12/12h',
            'duration' => '7 dias',
        ]);

        $hc = HealthCertificate::create([
            'pet_id' => $pet->id,
            'issuer_vet_id' => $vet->id,
            'branch_id' => $this->branchA->id,
            'certificate_number' => 'CERT-NOTNULL-001',
            'type' => 'domestic',
            'issue_date' => today()->toDateString(),
            'expiration_date' => today()->addDays(10)->toDateString(),
            'status' => 'issued',
        ]);

        $exam = Exam::create([
            'pet_id' => $pet->id,
            'branch_id' => $this->branchA->id,
            'type' => 'Hemograma NOT NULL',
            'requested_date' => today()->toDateString(),
            'status' => 'completed',
        ]);

        $per = PetExamResult::withoutBranch()->create([
            'pet_id' => $pet->id,
            'branch_id' => $this->branchA->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Bioquímico NOT NULL',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => today()->toDateString(),
        ]);

        // 2b. Verifica também INSERT SQL direto SEM coluna shared_with_tutor (prova DEFAULT 0 no nível do SGBD)
        $rawMrId = DB::table('medical_records')->insertGetId([
            'pet_id' => $pet->id,
            'user_id' => $vet->id,
            'branch_id' => $this->branchA->id,
            'type' => 'consulta',
            'date' => today()->toDateString(),
            'diagnosis' => 'Raw SQL Default Test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertSame(0, (int) DB::table('medical_records')->where('id', $rawMrId)->value('shared_with_tutor'));

        $createdIds = [
            'medical_records' => $mr->id,
            'prescriptions' => $rx->id,
            'health_certificates' => $hc->id,
            'exams' => $exam->id,
            'pet_exam_results' => $per->id,
        ];

        foreach ($createdIds as $tableName => $id) {
            $rawValue = DB::table($tableName)->where('id', $id)->value('shared_with_tutor');
            $this->assertSame(0, (int) $rawValue, "Novo registro em {$tableName} deve persistir shared_with_tutor = 0 por padrão.");

            $rejectedNull = false;
            try {
                DB::table($tableName)->where('id', $id)->update(['shared_with_tutor' => null]);
            } catch (QueryException $e) {
                $rejectedNull = true;
                $this->assertMatchesRegularExpression('/not null|cannot be null/i', $e->getMessage());
            }

            $this->assertTrue($rejectedNull, "Banco de dados DEVE rejeitar UPDATE shared_with_tutor = NULL em {$tableName}.");
        }
    }

    public function test_webhook_transient_failure_rolls_back_event_claim_allowing_safe_retry_and_blocking_replay_after_completion(): void
    {
        $tutor = Tutor::create([
            'name' => 'Tutor Retry Transacional',
            'phone' => '(44) 99955-0001',
            'whatsapp_opt_in' => true,
        ]);

        $secret = 'secret-transactional-pix-2026';
        $gateway = PaymentGateway::create([
            'name' => 'PSP PIX Transacional',
            'provider' => 'pix_psp',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => false,
            'secret_key' => 'api-key-tx',
            'webhook_secret' => $secret,
            'config' => [
                'api_base_url' => 'https://api.psp-tx.example',
                'signature_header' => 'X-Webhook-Signature',
                'timestamp_header' => 'X-Webhook-Timestamp',
                'event_id_header' => 'X-Webhook-Event-Id',
                'signature_scheme' => 'timestamp_dot_body',
                'replay_window_seconds' => 300,
            ],
            'branch_id' => $this->branchA->id,
        ]);

        // === CENÁRIO A: Fatura direta (Invoice + InvoicePaid) ===
        $invoice = Invoice::create([
            'tutor_id' => $tutor->id,
            'branch_id' => $this->branchA->id,
            'gateway_id' => $gateway->id,
            'gateway_transaction_id' => 'TX-TRANSIENT-INV-001',
            'invoice_number' => 'FAT-TRANSIENT-001',
            'date' => today()->toDateString(),
            'due_date' => today()->toDateString(),
            'subtotal' => 250.00,
            'total' => 250.00,
            'status' => 'pending',
        ]);

        $body = json_encode([
            'transaction_id' => 'TX-TRANSIENT-INV-001',
            'status' => 'paid',
            'amount' => 250.00,
            'reference' => (string) $invoice->id,
        ], JSON_THROW_ON_ERROR);

        $ts = (string) time();
        $sig = hash_hmac('sha256', "{$ts}.{$body}", $secret);
        $url = route('api.payments.webhook', ['gateway' => $gateway->id]);
        $headers = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_EVENT_ID' => 'evt-transient-inv-001',
        ];

        $shouldFailOnce = true;
        $completedListenerCalls = 0;

        Event::listen(InvoicePaid::class, function (InvoicePaid $event) use (&$shouldFailOnce, &$completedListenerCalls, $invoice): void {
            if ($event->invoice->id !== $invoice->id) {
                return;
            }
            if ($shouldFailOnce) {
                $shouldFailOnce = false;
                throw new RuntimeException('Falha transitória simulada após autenticação e antes da conclusão financeira.');
            }
            $completedListenerCalls++;
        });

        // 1. Tentativa 1: falha transitória ocorre DEPOIS da autenticação e ANTES do commit financeiro -> HTTP 500
        $this->call('POST', $url, [], [], [], $headers, $body)->assertStatus(500);

        // Consistência transacional: fatura segue pending E evento NÃO foi consumido em processed_payment_webhooks
        $this->assertSame('pending', $invoice->fresh()->status);
        $this->assertSame(0, DB::table('processed_payment_webhooks')->where('payment_gateway_id', $gateway->id)->count());
        $this->assertSame(0, $completedListenerCalls);

        // 2. Tentativa 2 (retry do PSP com o EXATO MESMO evento, headers e assinatura): agora conclui com sucesso!
        $this->call('POST', $url, [], [], [], $headers, $body)
            ->assertOk()
            ->assertJson(['success' => true, 'new_status' => 'paid']);

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(1, DB::table('processed_payment_webhooks')->where('payment_gateway_id', $gateway->id)->count());
        $this->assertSame(1, $completedListenerCalls);

        // 3. Tentativa 3 (replay do EXATO MESMO evento após conclusão): rejeitado atomicamente (HTTP 401), nunca processado 2x!
        $this->call('POST', $url, [], [], [], $headers, $body)->assertStatus(401);
        $this->assertSame(1, DB::table('processed_payment_webhooks')->where('payment_gateway_id', $gateway->id)->count());
        $this->assertSame(1, $completedListenerCalls);

        // === CENÁRIO B: Pedido Online (OnlineOrder + Invoice + Estoque + Notificação pós-commit) ===
        $staffUser = User::factory()->create(['branch_id' => $this->branchA->id]);
        $pet = Pet::create(['name' => 'Rex Retry', 'species' => 'dog', 'gender' => 'male', 'is_active' => true]);
        $product = Product::create([
            'name' => 'Ração Retry Transacional',
            'sku' => 'SKU-RETRY-TX-1',
            'price' => 120.00,
            'stock' => 10,
            'is_active' => true,
            'available_online' => true,
        ]);

        $orderInvoice = Invoice::create([
            'tutor_id' => $tutor->id,
            'user_id' => $staffUser->id,
            'branch_id' => $this->branchA->id,
            'gateway_id' => $gateway->id,
            'gateway_transaction_id' => 'TX-TRANSIENT-ORD-001',
            'invoice_number' => 'FAT-TRANSIENT-ORD-001',
            'date' => today()->toDateString(),
            'due_date' => today()->toDateString(),
            'subtotal' => 120.00,
            'total' => 120.00,
            'status' => 'pending',
        ]);

        $order = OnlineOrder::create([
            'order_number' => 'PED-RETRY-TX-001',
            'public_token' => bin2hex(random_bytes(16)),
            'tutor_id' => $tutor->id,
            'pet_id' => $pet->id,
            'branch_id' => $this->branchA->id,
            'invoice_id' => $orderInvoice->id,
            'fulfillment_type' => 'pickup',
            'status' => OnlineOrder::STATUS_AWAITING_PAYMENT,
            'subtotal' => 120.00,
            'delivery_fee' => 0.00,
            'total' => 120.00,
            'pix_txid' => 'TX-TRANSIENT-ORD-001',
            'reserved_until' => now()->addMinutes(30),
        ]);

        OnlineOrderItem::create([
            'online_order_id' => $order->id,
            'item_type' => 'product',
            'product_id' => $product->id,
            'description' => $product->name,
            'quantity' => 2,
            'unit_price' => 60.00,
            'subtotal' => 120.00,
        ]);

        $orderInvoice->items()->create([
            'item_type' => 'product',
            'product_id' => $product->id,
            'description' => $product->name,
            'quantity' => 2,
            'unit_price' => 60.00,
            'total' => 120.00,
        ]);

        $orderBody = json_encode([
            'transaction_id' => 'TX-TRANSIENT-ORD-001',
            'status' => 'paid',
            'amount' => 120.00,
            'reference' => (string) $orderInvoice->id,
        ], JSON_THROW_ON_ERROR);
        $orderSig = hash_hmac('sha256', "{$ts}.{$orderBody}", $secret);
        $orderHeaders = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $orderSig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_EVENT_ID' => 'evt-transient-ord-001',
        ];

        $failOrderOnce = true;
        Event::listen(InvoicePaid::class, function (InvoicePaid $event) use (&$failOrderOnce, $orderInvoice): void {
            if ($event->invoice->id !== $orderInvoice->id) {
                return;
            }
            if ($failOrderOnce) {
                $failOrderOnce = false;
                throw new RuntimeException('Falha transitória simulada durante liquidação de OnlineOrder.');
            }
        });

        // 1. Tentativa 1 falha -> rollback completo (order, invoice, estoque e processed_payment_webhooks!)
        $this->call('POST', $url, [], [], [], $orderHeaders, $orderBody)->assertStatus(500);

        $this->assertSame(OnlineOrder::STATUS_AWAITING_PAYMENT, $order->fresh()->status);
        $this->assertSame('pending', $orderInvoice->fresh()->status);
        $this->assertSame(10, (int) $product->fresh()->stock);
        $this->assertSame(0, DB::table('processed_payment_webhooks')->where('transaction_id', 'TX-TRANSIENT-ORD-001')->count());

        // 2. Tentativa 2 (mesmo evento) conclui atomicamente: pedido pago, fatura paga, estoque 10 -> 8, evento gravado
        $this->call('POST', $url, [], [], [], $orderHeaders, $orderBody)->assertOk()->assertJson(['success' => true]);

        $this->assertSame(OnlineOrder::STATUS_PAID, $order->fresh()->status);
        $this->assertSame('paid', $orderInvoice->fresh()->status);
        $this->assertSame(8, (int) $product->fresh()->stock);
        $this->assertSame(1, DB::table('processed_payment_webhooks')->where('transaction_id', 'TX-TRANSIENT-ORD-001')->count());

        // 3. Tentativa 3 (replay após conclusão) rejeitada com 401 e estoque permanece em 8
        $this->call('POST', $url, [], [], [], $orderHeaders, $orderBody)->assertStatus(401);
        $this->assertSame(8, (int) $product->fresh()->stock);
    }

    public function test_migration_170000_exclusively_creates_exams_shared_with_tutor_and_preserves_privacy_on_rollback(): void
    {
        // 1. Prova histórica: nenhuma migration anterior a 2026_12_15_170000 cria `exams.shared_with_tutor`
        $migrationFiles = glob(database_path('migrations/*.php')) ?: [];
        sort($migrationFiles);
        $pre170000Files = array_values(array_filter(
            $migrationFiles,
            fn (string $f) => strcmp(basename($f), '2026_12_15_170000_') < 0
        ));
        $this->assertNotEmpty($pre170000Files);

        foreach ($pre170000Files as $file) {
            $src = (string) file_get_contents($file);
            if (str_contains($src, 'shared_with_tutor')) {
                $this->assertDoesNotMatchRegularExpression(
                    "/Schema::(create|table)\(\s*['\"]exams['\"]/",
                    $src,
                    'Migration anterior ' . basename($file) . ' não deveria criar exams.shared_with_tutor.'
                );
            }
        }

        // 2. Prova física em SQLite isolado: antes de 170000 a coluna exams.shared_with_tutor NÃO existe;
        //    após up() ela existe com NOT NULL DEFAULT 0; após down() ela é removida de exams enquanto
        //    medical_records, prescriptions, health_certificates e pet_exam_results preservam NOT NULL DEFAULT 0.
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ab_mig170000_' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0777, true);
        $tmpDb = $tmpDir . DIRECTORY_SEPARATOR . 'verify.sqlite';
        $tmpScript = $tmpDir . DIRECTORY_SEPARATOR . 'run_check.php';
        touch($tmpDb);

        $phpBin = PHP_BINARY;
        $basePath = base_path();

        $scriptCode = <<<'PHP'
<?php
require __DIR__ . '/bootstrap_path.php';
PHP;
        // Executa via processo PHP isolado carregando o app Laravel contra o SQLite temporário
        $runnerCode = sprintf(<<<'PHP'
<?php
require %s;
$app = require %s;
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$dbFile = $argv[1];
$pdo = new PDO('sqlite:' . $dbFile);
$getCol = function (string $table) use ($pdo): ?array {
    foreach ($pdo->query("PRAGMA table_info('{$table}')") as $c) {
        if ($c['name'] === 'shared_with_tutor') {
            return ['notnull' => (int) $c['notnull'], 'dflt' => trim((string) $c['dflt_value'], "'\"")];
        }
    }
    return null;
};

// Executa todas as migrations exceto 170000 e 170100 usando o Migrator real
$migrator = $app->make('migrator');
$repo = $migrator->getRepository();
if (!$repo->repositoryExists()) {
    $repo->createRepository();
}
$allFiles = $migrator->getMigrationFiles(database_path('migrations'));
$preFiles = array_filter($allFiles, fn ($path, $name) => strcmp($name, '2026_12_15_170000_') < 0, ARRAY_FILTER_USE_BOTH);
$migrator->runPending($preFiles);

$result = [];
$result['before_170000_exams'] = $getCol('exams');

// Aplica exclusivamente 170000
$target = array_filter($allFiles, fn ($path, $name) => str_starts_with($name, '2026_12_15_170000_'), ARRAY_FILTER_USE_BOTH);
$migrator->runPending($target);
$result['after_up_exams'] = $getCol('exams');
$result['after_up_mr'] = $getCol('medical_records');

// Rollback exclusivo de 170000
$migrator->rollback([database_path('migrations')], ['step' => 1]);
$result['after_down_exams'] = $getCol('exams');
$result['after_down_mr'] = $getCol('medical_records');
$result['after_down_rx'] = $getCol('prescriptions');
$result['after_down_hc'] = $getCol('health_certificates');
$result['after_down_per'] = $getCol('pet_exam_results');

echo json_encode($result, JSON_THROW_ON_ERROR);
PHP,
            var_export($basePath . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php', true),
            var_export($basePath . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php', true)
        );
        file_put_contents($tmpScript, $runnerCode);

        try {
            $env = $this->childEnv($tmpDb, $tmpDir);
            $proc = proc_open([$phpBin, $tmpScript, $tmpDb], [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipes, $basePath, $env);

            $this->assertIsResource($proc);
            fclose($pipes[0]);
            $stdout = trim((string) stream_get_contents($pipes[1]));
            $stderr = trim((string) stream_get_contents($pipes[2]));
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($proc);

            $this->assertSame(0, $code, "Runner de verificação da migration falhou. STDOUT: {$stdout} | STDERR: {$stderr}");
            $data = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);

            // Antes de 170000: exams.shared_with_tutor NÃO existia (criação exclusiva comprovada!)
            $this->assertNull($data['before_170000_exams'], 'exams.shared_with_tutor não existia antes da migration 2026_12_15_170000.');

            // Após up(): criada com NOT NULL DEFAULT 0
            $this->assertSame(['notnull' => 1, 'dflt' => '0'], $data['after_up_exams']);
            $this->assertSame(['notnull' => 1, 'dflt' => '0'], $data['after_up_mr']);

            // Após down(): removida de exams, mas preservada com NOT NULL DEFAULT 0 em todas as demais tabelas clínicas
            $this->assertNull($data['after_down_exams'], 'Rollback de 170000 deve remover exams.shared_with_tutor criada exclusivamente por ela.');
            $this->assertSame(['notnull' => 1, 'dflt' => '0'], $data['after_down_mr']);
            $this->assertSame(['notnull' => 1, 'dflt' => '0'], $data['after_down_rx']);
            $this->assertSame(['notnull' => 1, 'dflt' => '0'], $data['after_down_hc']);
            $this->assertSame(['notnull' => 1, 'dflt' => '0'], $data['after_down_per']);

            // 3. Mesmo com exams.shared_with_tutor ausente (null no modelo), ExamPolicy continua fail-closed (false)
            $tutor = Tutor::create(['name' => 'Tutor Policy Rollback', 'phone' => '(44) 99955-0099']);
            $pet = Pet::create(['name' => 'Nina Rollback', 'species' => 'cat', 'gender' => 'female', 'is_active' => true]);
            $tutor->pets()->attach($pet->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);

            $examWithoutColumn = new Exam(['pet_id' => $pet->id, 'type' => 'Raio-X']);
            $this->assertFalse((new ExamPolicy())->view($tutor, $examWithoutColumn));
        } finally {
            $this->deleteDirectory($tmpDir);
        }
    }

    public function test_notification_job_retries_on_partial_failure_without_duplicating_already_sent_channel(): void
    {
        $tutor = Tutor::create([
            'name' => 'Tutor Retry',
            'phone' => '(44) 99933-0001',
            'email' => 'retry@example.com',
            'whatsapp_opt_in' => true,
            'notify_whatsapp' => true,
            'notify_email' => true,
        ]);

        $notification = TutorNotification::create([
            'tutor_id' => $tutor->id,
            'category' => TutorNotification::CATEGORY_ORDER,
            'title' => 'Pedido pronto',
            'body' => 'Seu pedido já pode ser retirado.',
            'channel_summary' => 'portal',
            'idempotency_key' => 'retry-partial-test-1',
        ]);

        $job = new DispatchPortalExternalNotificationJob($notification->id, true, true, $this->branchA->id);
        $this->assertSame(3, $job->tries);
        $this->assertSame([15, 60, 180], $job->backoff());

        // Tentativa 1: WhatsApp OK, E-mail FALHA -> Job DEVE lançar exceção para disparar retry/backoff
        $mockAttempt1 = Mockery::mock(NotificationService::class);
        $mockAttempt1->shouldReceive('send')
            ->once()
            ->with(NotificationChannel::WhatsApp, '5544999330001', Mockery::type('string'))
            ->andReturn(NotificationResult::success('cloudapi', 'wamid.OK1'));
        $mockAttempt1->shouldReceive('send')
            ->once()
            ->with(NotificationChannel::Email, 'retry@example.com', Mockery::type('string'), 'Pedido pronto')
            ->andReturn(NotificationResult::failed('smtp', 'SMTP timeout'));

        $thrown = false;
        try {
            $job->handle($mockAttempt1);
        } catch (RuntimeException $e) {
            $thrown = true;
            $this->assertStringContainsString('email', $e->getMessage());
        }
        $this->assertTrue($thrown, 'Falha no provedor de e-mail deve lançar RuntimeException para acionar retentativa com backoff.');

        $this->assertSame('portal,whatsapp', $notification->fresh()->channel_summary);
        $this->assertSame(1, NotificationLog::where('idempotency_key', 'retry-partial-test-1:wa')->where('status', 'sent')->count());
        $this->assertSame(1, NotificationLog::where('idempotency_key', 'retry-partial-test-1:email')->where('status', 'failed')->count());

        // Tentativa 2 (retry): WhatsApp NÃO pode ser chamado de novo; E-mail agora tem sucesso
        $mockAttempt2 = Mockery::mock(NotificationService::class);
        $mockAttempt2->shouldNotReceive('send')
            ->with(NotificationChannel::WhatsApp, Mockery::any(), Mockery::any());
        $mockAttempt2->shouldReceive('send')
            ->once()
            ->with(NotificationChannel::Email, 'retry@example.com', Mockery::type('string'), 'Pedido pronto')
            ->andReturn(NotificationResult::success('smtp', 'mail.OK2'));

        $job->handle($mockAttempt2);

        $this->assertSame('portal,whatsapp,email', $notification->fresh()->channel_summary);
        $this->assertSame(1, NotificationLog::where('idempotency_key', 'retry-partial-test-1:wa')->where('status', 'sent')->count());
        $this->assertSame(1, NotificationLog::where('idempotency_key', 'retry-partial-test-1:email')->where('status', 'sent')->count());
    }

    public function test_clinical_publication_enforces_strict_branch_isolation_and_granular_permissions(): void
    {
        $pet = Pet::create(['name' => 'Mel', 'species' => 'dog', 'gender' => 'female', 'is_active' => true]);

        // Papel com permissões granulares explícitas (compatível com role_has_permissions do projeto)
        $vetPublisherRole = SpatieRole::create(['name' => 'vet-publicador', 'guard_name' => 'web', 'slug' => 'vet-publicador']);
        $vetPublisherRole->givePermissionTo(['medical-records.edit', 'prescriptions.edit', 'exam-results.edit']);

        // Vet da Unidade A COM permissão granular medical-records.edit
        $vetBranchA = User::factory()->create([
            'is_veterinarian' => true,
            'is_active' => true,
            'can_login' => true,
            'branch_id' => $this->branchA->id,
        ]);
        $vetBranchA->assignRole($vetPublisherRole);

        // Vet da Unidade A SEM permissão granular medical-records.edit
        $vetNoPerm = User::factory()->create([
            'is_veterinarian' => true,
            'is_active' => true,
            'can_login' => true,
            'branch_id' => $this->branchA->id,
        ]);
        $vetNoPerm->assignRole('veterinario');

        // Super-admin global
        $superAdmin = User::factory()->create([
            'is_active' => true,
            'can_login' => true,
            'branch_id' => $this->branchA->id,
        ]);
        $superAdmin->assignRole('super-admin');

        $recordBranchA = MedicalRecord::create([
            'pet_id' => $pet->id,
            'user_id' => $vetBranchA->id,
            'branch_id' => $this->branchA->id,
            'type' => 'consulta',
            'date' => today()->toDateString(),
            'diagnosis' => 'Registro Unidade A',
        ]);

        $recordBranchB = MedicalRecord::create([
            'pet_id' => $pet->id,
            'user_id' => $vetBranchA->id,
            'branch_id' => $this->branchB->id,
            'type' => 'consulta',
            'date' => today()->toDateString(),
            'diagnosis' => 'Registro Unidade B',
        ]);

        $examResultBranchB = PetExamResult::withoutBranch()->create([
            'pet_id' => $pet->id,
            'branch_id' => $this->branchB->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Exame Unidade B',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => today()->toDateString(),
            'shared_with_tutor' => false,
        ]);

        // 1. Vet da Unidade A SEM permissão granular NÃO pode publicar nem na própria unidade (403)
        $this->actingAs($vetNoPerm, 'web')
            ->post(route('portal-publication.toggle', ['type' => 'medical_record', 'id' => $recordBranchA->id]), ['shared_with_tutor' => true])
            ->assertForbidden();
        $this->assertFalse((bool) $recordBranchA->fresh()->shared_with_tutor);

        // 2. Vet da Unidade A COM permissão granular NÃO pode publicar registro da Unidade B (403)
        $this->actingAs($vetBranchA, 'web')
            ->post(route('portal-publication.toggle', ['type' => 'medical_record', 'id' => $recordBranchB->id]), ['shared_with_tutor' => true])
            ->assertForbidden();
        $this->assertFalse((bool) $recordBranchB->fresh()->shared_with_tutor);

        // 3. Vet da Unidade A COM exam-results.edit NÃO pode alterar visibilidade de PetExamResult da Unidade B (403/404 via BranchScope + guard)
        $crossExamResp = $this->actingAs($vetBranchA, 'web')
            ->post(route('pets.exam-results.toggle-portal-share', ['pet' => $pet->id, 'examResult' => $examResultBranchB->id]), ['shared_with_tutor' => true]);
        $this->assertTrue(in_array($crossExamResp->status(), [403, 404], true), 'Esperava 403 ou 404 para exame de outra unidade, recebeu ' . $crossExamResp->status());
        $this->assertFalse((bool) $examResultBranchB->fresh()->shared_with_tutor);

        // 4. Vet da Unidade A COM permissão granular PODE publicar registro da Unidade A
        $this->actingAs($vetBranchA, 'web')
            ->post(route('portal-publication.toggle', ['type' => 'medical_record', 'id' => $recordBranchA->id]), ['shared_with_tutor' => true])
            ->assertRedirect();
        $this->assertTrue((bool) $recordBranchA->fresh()->shared_with_tutor);

        // 5. Super-admin (acesso multi-unidade) PODE publicar registro da Unidade B
        $this->actingAs($superAdmin, 'web')
            ->post(route('portal-publication.toggle', ['type' => 'medical_record', 'id' => $recordBranchB->id]), ['shared_with_tutor' => true])
            ->assertRedirect();
        $this->assertTrue((bool) $recordBranchB->fresh()->shared_with_tutor);
    }

    /**
     * Executa script auxiliar em processo filho PHP isolado conectado ao SQLite compartilhado + cache `file`.
     *
     * @param  array<int, string>  $extraArgs
     */
    protected function runChildPhp(string $phpBin, string $basePath, string $dbFile, string $cacheDir, string $action, array $extraArgs = []): string
    {
        $script = $this->workerScriptPath();
        $cmd = array_merge([$phpBin, $script, $action], $extraArgs);
        $env = $this->childEnv($dbFile, $cacheDir);

        $proc = proc_open($cmd, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, $basePath, $env);

        $this->assertIsResource($proc);
        fclose($pipes[0]);
        $stdout = trim((string) stream_get_contents($pipes[1]));
        $stderr = trim((string) stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        if ($code !== 0 && !str_starts_with($stdout, 'CONFLICT:')) {
            $this->fail("Child PHP ({$action}) exited with {$code}. STDOUT: {$stdout} | STDERR: {$stderr}");
        }

        return $stdout;
    }

    /**
     * Dispara 2 processos PHP verdadeiramente simultâneos usando proc_open.
     *
     * @param  array<int, array<int, string>>  $argSets
     * @return array<int, string>
     */
    protected function runTwoParallelChildPhp(string $phpBin, string $basePath, string $dbFile, string $cacheDir, array $argSets): array
    {
        $script = $this->workerScriptPath();
        $env = $this->childEnv($dbFile, $cacheDir);
        $procs = [];
        $pipesList = [];

        foreach ($argSets as $i => $args) {
            $cmd = array_merge([$phpBin, $script], $args);
            $pipes = [];
            $proc = proc_open($cmd, [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipes, $basePath, $env);

            $this->assertIsResource($proc);
            fclose($pipes[0]);
            $procs[$i] = $proc;
            $pipesList[$i] = $pipes;
        }

        $outputs = [];
        foreach ($procs as $i => $proc) {
            $stdout = trim((string) stream_get_contents($pipesList[$i][1]));
            $stderr = trim((string) stream_get_contents($pipesList[$i][2]));
            fclose($pipesList[$i][1]);
            fclose($pipesList[$i][2]);
            proc_close($proc);
            $outputs[$i] = $stdout !== '' ? $stdout : ('ERR:' . $stderr);
        }

        return $outputs;
    }

    /**
     * @return array<string, string>
     */
    protected function childEnv(string $dbFile, string $cacheDir): array
    {
        $env = [];
        foreach ($_ENV as $k => $v) {
            if (is_string($v)) {
                $env[$k] = $v;
            }
        }
        foreach (getenv() ?: [] as $k => $v) {
            if (is_string($v)) {
                $env[$k] = $v;
            }
        }

        $env['APP_ENV'] = 'testing';
        $env['DB_CONNECTION'] = 'sqlite';
        $env['DB_DATABASE'] = $dbFile;
        $env['CACHE_DRIVER'] = 'file';
        $env['CACHE_STORE'] = 'file';
        $env['QUEUE_CONNECTION'] = 'sync';
        $env['CONCURRENCY_CACHE_DIR'] = $cacheDir;

        return $env;
    }

    protected function workerScriptPath(): string
    {
        return base_path('tests/Support/concurrency_worker.php');
    }

    protected function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
