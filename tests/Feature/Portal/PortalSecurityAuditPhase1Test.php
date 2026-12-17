<?php

namespace Tests\Feature\Portal;

use App\Events\InvoicePaid;
use App\Jobs\DispatchPortalExternalNotificationJob;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Exam;
use App\Models\HealthCertificate;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\MedicalRecord;
use App\Models\OnlineOrder;
use App\Models\OnlineSlotReservation;
use App\Models\PaymentGateway;
use App\Models\Pet;
use App\Models\PetExamAttachment;
use App\Models\PetExamResult;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\Service;
use App\Models\StaffSchedule;
use App\Models\StockMovement;
use App\Models\Tutor;
use App\Models\TutorNotification;
use App\Models\TutorPortalSession;
use App\Models\User;
use App\Services\Portal\PortalAppointmentService;
use App\Services\Portal\PortalHealthService;
use App\Services\Portal\PortalNotificationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class PortalSecurityAuditPhase1Test extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Clínica Matriz Amigo Bicho',
            'slug' => 'matriz-sec',
            'is_active' => true,
        ]);

        foreach (['super-admin', 'admin', 'veterinario', 'recepcao', 'tutor'] as $roleName) {
            if (!SpatieRole::where('name', $roleName)->where('guard_name', 'web')->exists()) {
                SpatieRole::create([
                    'name' => $roleName,
                    'guard_name' => 'web',
                    'slug' => $roleName,
                ]);
            }
        }

        foreach (['medical-records.edit', 'prescriptions.edit', 'health-certificates.edit', 'exams.edit', 'exam-results.edit', 'branches.manage'] as $permName) {
            if (!SpatiePermission::where('name', $permName)->where('guard_name', 'web')->exists()) {
                SpatiePermission::create(['name' => $permName, 'guard_name' => 'web']);
            }
        }
    }

    public function test_clinical_records_are_private_by_default_and_null_is_never_authorized(): void
    {
        $vetRole = SpatieRole::where('name', 'veterinario')->where('guard_name', 'web')->firstOrFail();
        $vetRole->givePermissionTo(['medical-records.edit', 'prescriptions.edit', 'health-certificates.edit', 'exams.edit', 'exam-results.edit']);

        $vet = User::factory()->create(['is_veterinarian' => true, 'is_active' => true, 'can_login' => true, 'branch_id' => $this->branch->id]);
        $vet->assignRole($vetRole);

        $staffWithoutPerm = User::factory()->create(['is_active' => true, 'can_login' => true, 'branch_id' => $this->branch->id]);
        $staffWithoutPerm->assignRole('recepcao');

        $tutor = Tutor::create(['name' => 'Tutor Privado', 'phone' => '(44) 99901-0001']);
        $pet = Pet::create(['name' => 'Luna', 'species' => 'cat', 'gender' => 'female', 'is_active' => true]);
        $tutor->pets()->attach($pet->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);

        // Criação padrão SEM informar shared_with_tutor -> deve nascer privado (false)
        $record = MedicalRecord::create([
            'pet_id' => $pet->id,
            'user_id' => $vet->id,
            'branch_id' => $this->branch->id,
            'type' => 'consulta',
            'date' => today()->toDateString(),
            'diagnosis' => 'Diagnóstico Sigiloso Privado',
        ]);

        $prescription = Prescription::create([
            'medical_record_id' => $record->id,
            'pet_id' => $pet->id,
            'vet_id' => $vet->id,
            'branch_id' => $this->branch->id,
            'prescription_date' => today()->toDateString(),
            'medication' => 'Medicamento Sigiloso',
            'dosage' => '10mg',
            'frequency' => '12/12h',
            'duration' => '7 dias',
        ]);

        $certificate = HealthCertificate::create([
            'pet_id' => $pet->id,
            'issuer_vet_id' => $vet->id,
            'branch_id' => $this->branch->id,
            'certificate_number' => 'CERT-PRIV-001',
            'type' => 'domestic',
            'status' => 'issued',
            'issue_date' => today()->toDateString(),
            'expiration_date' => today()->addDays(10)->toDateString(),
        ]);

        $this->assertFalse((bool) $record->fresh()->shared_with_tutor);
        $this->assertFalse((bool) $prescription->fresh()->shared_with_tutor);
        $this->assertFalse((bool) $certificate->fresh()->shared_with_tutor);

        // Tutor NÃO vê nenhum registro não publicado
        $this->actingAs($tutor, 'tutor')->get(route('portal.medical-records.index'))
            ->assertOk()
            ->assertDontSee('Diagnóstico Sigiloso Privado');

        $this->actingAs($tutor, 'tutor')->get(route('portal.medical-records.show', $pet->id))
            ->assertOk()
            ->assertDontSee('Diagnóstico Sigiloso Privado');

        $this->actingAs($tutor, 'tutor')->get(route('portal.prescriptions.download', $prescription->id))
            ->assertNotFound();

        $this->actingAs($tutor, 'tutor')->get(route('portal.documents.certificate.download', $certificate->id))
            ->assertNotFound();

        $timeline = app(PortalHealthService::class)->timelineForPet($pet);
        $this->assertCount(0, $timeline);

        // Prova de defesa em profundidade: mesmo que um modelo em memória/legado traga NULL,
        // TODAS as Policies clínicas devem negar estritamente (NULL nunca é autorizado).
        $nullRecord = clone $record;
        $nullRecord->setRawAttributes(array_merge($record->getAttributes(), ['shared_with_tutor' => null]));
        $nullPrescription = clone $prescription;
        $nullPrescription->setRawAttributes(array_merge($prescription->getAttributes(), ['shared_with_tutor' => null]));
        $nullCertificate = clone $certificate;
        $nullCertificate->setRawAttributes(array_merge($certificate->getAttributes(), ['shared_with_tutor' => null]));

        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($tutor)->allows('view', $nullRecord));
        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($tutor)->allows('view', $nullPrescription));
        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($tutor)->allows('view', $nullCertificate));

        // Usuário sem permissão NÃO pode publicar
        $this->actingAs($staffWithoutPerm, 'web')
            ->post(route('portal-publication.toggle', ['type' => 'medical_record', 'id' => $record->id]), ['shared_with_tutor' => true])
            ->assertForbidden();

        // Veterinário autorizado publica explicitamente -> registra shared_by/shared_at + AuditLog
        $this->actingAs($vet, 'web')
            ->post(route('portal-publication.toggle', ['type' => 'medical_record', 'id' => $record->id]), ['shared_with_tutor' => true])
            ->assertRedirect();

        $record->refresh();
        $this->assertTrue($record->shared_with_tutor);
        $this->assertSame($vet->id, (int) $record->shared_by);
        $this->assertNotNull($record->shared_at);
        $this->assertTrue(AuditLog::where('action', 'clinical_portal_share_toggled')->where('model_id', $record->id)->exists());

        // Agora aparece para o tutor dono
        $this->actingAs($tutor, 'tutor')->get(route('portal.medical-records.show', $pet->id))
            ->assertOk()
            ->assertSee('Diagnóstico Sigiloso Privado');
    }

    public function test_legacy_exams_are_private_by_default_and_soft_deleted_exam_pdfs_are_blocked(): void
    {
        Storage::fake('private_exams');

        $vetRole = SpatieRole::where('name', 'veterinario')->where('guard_name', 'web')->firstOrFail();
        $vetRole->givePermissionTo(['exams.edit', 'exam-results.edit']);

        $vet = User::factory()->create(['is_veterinarian' => true, 'is_active' => true, 'can_login' => true, 'branch_id' => $this->branch->id]);
        $vet->assignRole($vetRole);

        $tutor = Tutor::create(['name' => 'Tutor Exames', 'phone' => '(44) 99901-0002']);
        $pet = Pet::create(['name' => 'Rex', 'species' => 'dog', 'gender' => 'male', 'is_active' => true]);
        $tutor->pets()->attach($pet->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);

        // 1. Exame legado não publicado NÃO deve aparecer
        $legacyExam = Exam::create([
            'pet_id' => $pet->id,
            'branch_id' => $this->branch->id,
            'type' => 'Raio-X Legado Privado',
            'status' => 'completed',
            'requested_date' => today()->toDateString(),
        ]);

        $this->assertFalse((bool) $legacyExam->fresh()->shared_with_tutor);

        $this->actingAs($tutor, 'tutor')->get(route('portal.exams.index'))
            ->assertOk()
            ->assertDontSee('Raio-X Legado Privado');

        // Publicação explícita pelo veterinário libera o exame legado
        $this->actingAs($vet, 'web')
            ->post(route('portal-publication.toggle', ['type' => 'exam', 'id' => $legacyExam->id]), ['shared_with_tutor' => true])
            ->assertRedirect();

        $this->actingAs($tutor, 'tutor')->get(route('portal.exams.index'))
            ->assertOk()
            ->assertSee('Raio-X Legado Privado');

        // 2. PetExamResult publicado e depois excluído logicamente (soft-deleted) NÃO pode aparecer nem baixar PDF
        $examResult = PetExamResult::withoutBranch()->create([
            'pet_id' => $pet->id,
            'branch_id' => $this->branch->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Hemograma Arquivado',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => today()->toDateString(),
            'shared_with_tutor' => true,
            'shared_by' => $vet->id,
            'shared_at' => now(),
        ]);

        Storage::disk('private_exams')->put('pet-1/sample.pdf', "%PDF-1.4\n%sample");

        $attachment = PetExamAttachment::create([
            'pet_exam_result_id' => $examResult->id,
            'pet_id' => $pet->id,
            'branch_id' => $this->branch->id,
            'stored_disk' => 'private_exams',
            'stored_path' => 'pet-1/sample.pdf',
            'original_name' => 'laudo-hemograma.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 16,
            'sha256_hash' => hash('sha256', "%PDF-1.4\n%sample"),
            'version' => 1,
            'is_current' => true,
            'uploaded_by' => $vet->id,
        ]);

        // Antes de arquivar, tutor dono consegue visualizar
        $this->actingAs($tutor, 'tutor')
            ->get(route('portal.exams.attachments.view', $attachment->id))
            ->assertOk();

        // Soft-delete do resultado de exame -> bloqueio imediato em listagem, timeline, visualização e download!
        $examResult->delete();

        $this->actingAs($tutor, 'tutor')->get(route('portal.exams.index'))
            ->assertOk()
            ->assertDontSee('Hemograma Arquivado');

        $this->actingAs($tutor, 'tutor')
            ->get(route('portal.exams.attachments.view', $attachment->id))
            ->assertNotFound();

        $this->actingAs($tutor, 'tutor')
            ->get(route('portal.exams.attachments.download', $attachment->id))
            ->assertNotFound();
    }

    public function test_cross_tutor_idor_is_blocked_across_all_portal_resources(): void
    {
        $tutorA = Tutor::create(['name' => 'Tutor A', 'phone' => '(44) 99902-0001']);
        $tutorB = Tutor::create(['name' => 'Tutor B', 'phone' => '(44) 99902-0002']);

        $petB = Pet::create(['name' => 'PetB', 'species' => 'dog', 'gender' => 'male', 'is_active' => true]);
        $tutorB->pets()->attach($petB->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);

        $vet = User::factory()->create(['is_veterinarian' => true, 'is_active' => true]);

        $recordB = MedicalRecord::create([
            'pet_id' => $petB->id,
            'user_id' => $vet->id,
            'branch_id' => $this->branch->id,
            'type' => 'consulta',
            'date' => today()->toDateString(),
            'diagnosis' => 'DiagB',
            'shared_with_tutor' => true,
        ]);

        $prescriptionB = Prescription::create([
            'medical_record_id' => $recordB->id,
            'pet_id' => $petB->id,
            'vet_id' => $vet->id,
            'branch_id' => $this->branch->id,
            'prescription_date' => today()->toDateString(),
            'medication' => 'MedB',
            'dosage' => '5mg',
            'frequency' => '24/24h',
            'duration' => '5 dias',
            'shared_with_tutor' => true,
        ]);

        $certB = HealthCertificate::create([
            'pet_id' => $petB->id,
            'issuer_vet_id' => $vet->id,
            'branch_id' => $this->branch->id,
            'certificate_number' => 'CERT-B-01',
            'type' => 'domestic',
            'status' => 'issued',
            'issue_date' => today()->toDateString(),
            'expiration_date' => today()->addDays(10)->toDateString(),
            'shared_with_tutor' => true,
        ]);

        $apptB = Appointment::create([
            'pet_id' => $petB->id,
            'vet_id' => $vet->id,
            'branch_id' => $this->branch->id,
            'type' => 'consulta',
            'date' => today()->addDays(2)->toDateString(),
            'time' => '10:00',
            'status' => 'scheduled',
        ]);

        $orderB = OnlineOrder::create([
            'order_number' => 'PED-IDOR-B',
            'public_token' => bin2hex(random_bytes(16)),
            'tutor_id' => $tutorB->id,
            'pet_id' => $petB->id,
            'branch_id' => $this->branch->id,
            'origin' => 'portal',
            'status' => OnlineOrder::STATUS_AWAITING_PAYMENT,
            'fulfillment_type' => OnlineOrder::FULFILLMENT_PICKUP,
            'subtotal' => 50,
            'delivery_fee' => 0,
            'total' => 50,
        ]);

        $invoiceB = Invoice::create([
            'tutor_id' => $tutorB->id,
            'branch_id' => $this->branch->id,
            'invoice_number' => 'FAT-IDOR-B',
            'date' => today()->toDateString(),
            'due_date' => today()->addDays(5)->toDateString(),
            'subtotal' => 50,
            'total' => 50,
            'status' => 'pending',
        ]);

        $notifB = TutorNotification::create([
            'tutor_id' => $tutorB->id,
            'category' => 'order',
            'title' => 'Aviso B',
            'body' => 'Privado B',
        ]);

        $sessionB = TutorPortalSession::create([
            'tutor_id' => $tutorB->id,
            'token_hash' => hash('sha256', bin2hex(random_bytes(32))),
            'expires_at' => now()->addDays(30),
        ]);

        $this->actingAs($tutorA, 'tutor')->get(route('portal.pets.show', $petB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->get(route('portal.pets.health', $petB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->get(route('portal.medical-records.show', $petB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->get(route('portal.prescriptions.download', $prescriptionB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->get(route('portal.documents.certificate.download', $certB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->get(route('portal.appointments.show', $apptB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->post(route('portal.appointments.cancel', $apptB->id), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->get(route('portal.orders.show', $orderB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->get(route('portal.invoices.show', $invoiceB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->get(route('portal.invoices.download', $invoiceB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->post(route('portal.notifications.read', $notifB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->delete(route('portal.account.sessions.revoke', $sessionB->id))->assertForbidden();
    }

    public function test_concurrent_appointment_and_online_slot_reservations_are_enforced_by_database_lock_key(): void
    {
        $vet = User::factory()->create(['is_veterinarian' => true, 'is_active' => true]);
        $targetDate = today()->addDays(3);
        if ($targetDate->isSunday()) {
            $targetDate = $targetDate->addDay();
        }

        StaffSchedule::create([
            'user_id' => $vet->id,
            'branch_id' => $this->branch->id,
            'work_date' => $targetDate->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '18:00:00',
            'is_vet_shift' => true,
        ]);

        $tutorA = Tutor::create(['name' => 'Tutor Slot A', 'phone' => '(44) 99903-0001']);
        $tutorB = Tutor::create(['name' => 'Tutor Slot B', 'phone' => '(44) 99903-0002']);
        $petA = Pet::create(['name' => 'ThorA', 'species' => 'dog', 'gender' => 'male', 'is_active' => true]);
        $petB = Pet::create(['name' => 'ThorB', 'species' => 'dog', 'gender' => 'male', 'is_active' => true]);
        $tutorA->pets()->attach($petA->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);
        $tutorB->pets()->attach($petB->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);

        $service = app(PortalAppointmentService::class);
        $dateStr = $targetDate->toDateString();

        $appt = $service->book($tutorA, [
            'pet_id' => $petA->id,
            'vet_id' => $vet->id,
            'branch_id' => $this->branch->id,
            'date' => $dateStr,
            'time' => '10:00',
            'type' => 'consulta',
        ]);

        $this->assertSame("vet:{$vet->id}:{$dateStr}:10:00", $appt->slot_lock_key);

        // Segunda tentativa via serviço falha com ValidationException
        try {
            $service->book($tutorB, [
                'pet_id' => $petB->id,
                'vet_id' => $vet->id,
                'branch_id' => $this->branch->id,
                'date' => $dateStr,
                'time' => '10:00',
                'type' => 'consulta',
            ]);
            $this->fail('Esperava ValidationException ao reservar horário já ocupado.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('time', $e->errors());
        }

        // Prova de integridade no BANCO (simulando race condition direta entre 2 conexões simultâneas)
        $uniqueCaught = false;
        try {
            Appointment::create([
                'pet_id' => $petB->id,
                'vet_id' => $vet->id,
                'branch_id' => $this->branch->id,
                'date' => $dateStr,
                'time' => '10:00',
                'type' => 'consulta',
                'status' => 'scheduled',
                'slot_lock_key' => Appointment::buildSlotLockKey($vet->id, $dateStr, '10:00'),
            ]);
        } catch (QueryException $e) {
            $uniqueCaught = true;
        }
        $this->assertTrue($uniqueCaught, 'O índice único slot_lock_key deve bloquear dupla gravação concorrente no banco.');

        // Cancelamento libera slot_lock_key, permitindo nova reserva no mesmo horário
        $service->cancel($tutorA, $appt, 'Imprevisto pessoal');
        $this->assertNull($appt->fresh()->slot_lock_key);

        $rebooked = $service->book($tutorB, [
            'pet_id' => $petB->id,
            'vet_id' => $vet->id,
            'branch_id' => $this->branch->id,
            'date' => $dateStr,
            'time' => '10:00',
            'type' => 'consulta',
        ]);
        $this->assertSame("vet:{$vet->id}:{$dateStr}:10:00", $rebooked->slot_lock_key);

        // Prova equivalente para OnlineSlotReservation
        $srv = Service::create(['name' => 'Banho Teste', 'price' => 60, 'duration' => 60, 'is_active' => true, 'available_online' => true]);
        $order = OnlineOrder::create([
            'order_number' => 'PED-SLOT-1',
            'public_token' => bin2hex(random_bytes(16)),
            'tutor_id' => $tutorA->id,
            'branch_id' => $this->branch->id,
            'origin' => 'portal',
            'status' => OnlineOrder::STATUS_AWAITING_PAYMENT,
            'fulfillment_type' => OnlineOrder::FULFILLMENT_PICKUP,
            'subtotal' => 60,
            'delivery_fee' => 0,
            'total' => 60,
        ]);

        OnlineSlotReservation::create([
            'online_order_id' => $order->id,
            'branch_id' => $this->branch->id,
            'service_id' => $srv->id,
            'professional_id' => $vet->id,
            'resource_type' => 'vet',
            'date' => $dateStr,
            'start_time' => '14:00',
            'end_time' => '15:00',
            'status' => OnlineSlotReservation::STATUS_ACTIVE,
            'slot_lock_key' => OnlineSlotReservation::buildSlotLockKey($vet->id, $dateStr, '14:00'),
            'expires_at' => now()->addMinutes(30),
        ]);

        $resUniqueCaught = false;
        try {
            OnlineSlotReservation::create([
                'online_order_id' => $order->id,
                'branch_id' => $this->branch->id,
                'service_id' => $srv->id,
                'professional_id' => $vet->id,
                'resource_type' => 'vet',
                'date' => $dateStr,
                'start_time' => '14:00',
                'end_time' => '15:00',
                'status' => OnlineSlotReservation::STATUS_ACTIVE,
                'slot_lock_key' => OnlineSlotReservation::buildSlotLockKey($vet->id, $dateStr, '14:00'),
                'expires_at' => now()->addMinutes(30),
            ]);
        } catch (QueryException $e) {
            $resUniqueCaught = true;
        }
        $this->assertTrue($resUniqueCaught, 'OnlineSlotReservation deve rejeitar dupla reserva concorrente no banco.');
    }

    public function test_stock_deduction_is_idempotent_and_never_goes_negative(): void
    {
        $user = User::factory()->create();
        $tutor = Tutor::create(['name' => 'Tutor Estoque', 'phone' => '(44) 99904-0001']);
        $product = Product::create([
            'name' => 'Ração Teste Idempotente',
            'price' => 100.00,
            'stock' => 5,
            'is_active' => true,
            'available_online' => true,
            'allows_fractional' => false,
        ]);

        $invoice = Invoice::create([
            'tutor_id' => $tutor->id,
            'user_id' => $user->id,
            'branch_id' => $this->branch->id,
            'invoice_number' => 'FAT-STK-1',
            'date' => today()->toDateString(),
            'due_date' => today()->toDateString(),
            'subtotal' => 200.00,
            'total' => 200.00,
            'status' => 'paid',
        ]);

        InvoiceItem::create([
            'branch_id' => $this->branch->id,
            'invoice_id' => $invoice->id,
            'item_type' => 'product',
            'item_id' => $product->id,
            'product_id' => $product->id,
            'description' => $product->name,
            'quantity' => 2,
            'unit_price' => 100.00,
            'total' => 200.00,
        ]);

        // Dispara o evento InvoicePaid 2 vezes -> baixa deve ocorrer APENAS 1 vez!
        event(new InvoicePaid($invoice));
        event(new InvoicePaid($invoice));

        $this->assertEquals(3, (float) $product->fresh()->stock);
        $this->assertSame(1, StockMovement::withoutBranch()->where('product_id', $product->id)->count());

        // Nova fatura com quantidade maior que estoque (10 > 3) -> nunca fica negativo
        $invoiceOver = Invoice::create([
            'tutor_id' => $tutor->id,
            'user_id' => $user->id,
            'branch_id' => $this->branch->id,
            'invoice_number' => 'FAT-STK-2',
            'date' => today()->toDateString(),
            'due_date' => today()->toDateString(),
            'subtotal' => 1000.00,
            'total' => 1000.00,
            'status' => 'paid',
        ]);

        InvoiceItem::create([
            'branch_id' => $this->branch->id,
            'invoice_id' => $invoiceOver->id,
            'item_type' => 'product',
            'item_id' => $product->id,
            'product_id' => $product->id,
            'description' => $product->name,
            'quantity' => 10,
            'unit_price' => 100.00,
            'total' => 1000.00,
        ]);

        event(new InvoicePaid($invoiceOver));
        $this->assertEquals(3, (float) $product->fresh()->stock);
    }

    public function test_payment_bypass_via_get_and_simulated_mercadopago_webhook_are_blocked(): void
    {
        $tutor = Tutor::create(['name' => 'Tutor Pagamento', 'phone' => '(44) 99905-0001']);

        // Gateway Mercado Pago sem credenciais reais (antes caía em simulatedVerifyWebhook -> paid!)
        $gateway = PaymentGateway::create([
            'name' => 'Mercado Pago Sem Credenciais',
            'provider' => 'mercadopago',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => true,
            'webhook_secret' => 'segredo-hmac-teste',
            'branch_id' => $this->branch->id,
        ]);

        $invoice = Invoice::create([
            'tutor_id' => $tutor->id,
            'branch_id' => $this->branch->id,
            'gateway_id' => $gateway->id,
            'gateway_transaction_id' => '99887766',
            'invoice_number' => 'FAT-SEC-PAY-1',
            'date' => today()->toDateString(),
            'due_date' => today()->addDays(2)->toDateString(),
            'subtotal' => 150.00,
            'total' => 150.00,
            'status' => 'pending',
        ]);

        // 1. GET /portal/invoices/{id}?payment_id=... NÃO pode marcar fatura como paga
        $this->actingAs($tutor, 'tutor')
            ->get(route('portal.invoices.show', $invoice->id) . '?payment_id=99887766')
            ->assertOk();

        $this->assertSame('pending', $invoice->fresh()->status);

        // 2. Webhook POST sem assinatura HMAC válida deve retornar 401
        $this->postJson(route('api.payments.webhook', ['gateway' => $gateway->id]), [
            'action' => 'payment.updated',
            'type' => 'payment',
            'data' => ['id' => '99887766'],
        ])->assertStatus(401);

        $this->assertSame('pending', $invoice->fresh()->status);

        // 3. Mesmo com assinatura HMAC válida, gateway sem credenciais reais NUNCA aprova pagamento simulado
        $ts = (string) time();
        $reqId = 'req-test-123';
        $manifest = "id:99887766;request-id:{$reqId};ts:{$ts};";
        $v1 = hash_hmac('sha256', $manifest, 'segredo-hmac-teste');

        $this->postJson(route('api.payments.webhook', ['gateway' => $gateway->id]), [
            'action' => 'payment.updated',
            'type' => 'payment',
            'data' => ['id' => '99887766'],
        ], [
            'x-signature' => "ts={$ts},v1={$v1}",
            'x-request-id' => $reqId,
        ])->assertOk()->assertJson(['success' => false]);

        $this->assertSame('pending', $invoice->fresh()->status);
    }

    public function test_portal_notifications_dispatch_external_channels_via_queue_job(): void
    {
        Queue::fake();

        $tutor = Tutor::create([
            'name' => 'Tutor Notif',
            'phone' => '(44) 99906-0001',
            'email' => 'notif@example.com',
            'whatsapp_opt_in' => true,
            'notify_whatsapp' => true,
            'notify_email' => true,
        ]);

        $service = app(PortalNotificationService::class);
        $notif = $service->notify(
            $tutor,
            TutorNotification::CATEGORY_ORDER,
            'Pedido atualizado',
            'Seu pedido está pronto para retirada.',
            [
                'send_whatsapp' => true,
                'send_email' => true,
                'idempotency_key' => 'queue-test-order-1',
            ]
        );

        $this->assertNotNull($notif);
        Queue::assertPushed(DispatchPortalExternalNotificationJob::class, function (DispatchPortalExternalNotificationJob $job) use ($notif) {
            return $job->tutorNotificationId === $notif->id
                && $job->sendWhatsApp === true
                && $job->sendEmail === true;
        });

        // Segunda chamada com mesma idempotency_key não duplica notificação nem enfileira segundo Job
        $service->notify(
            $tutor,
            TutorNotification::CATEGORY_ORDER,
            'Pedido atualizado',
            'Seu pedido está pronto para retirada.',
            [
                'send_whatsapp' => true,
                'send_email' => true,
                'idempotency_key' => 'queue-test-order-1',
            ]
        );

        Queue::assertPushed(DispatchPortalExternalNotificationJob::class, 1);
    }

    public function test_api_v1_login_blocks_tutor_only_password_authentication_and_allows_staff(): void
    {
        $tutorUser = User::factory()->create([
            'email' => 'tutor-api@example.com',
            'password' => Hash::make('secret123'),
            'is_active' => true,
            'can_login' => true,
        ]);
        $tutorUser->assignRole('tutor');

        $staffUser = User::factory()->create([
            'email' => 'vet-api@example.com',
            'password' => Hash::make('secret123'),
            'is_active' => true,
            'can_login' => true,
        ]);
        $staffUser->assignRole('veterinario');

        $this->postJson('/api/v1/login', [
            'email' => 'tutor-api@example.com',
            'password' => 'secret123',
            'device_name' => 'test-device',
        ])->assertForbidden();

        $this->postJson('/api/v1/login', [
            'email' => 'vet-api@example.com',
            'password' => 'secret123',
            'device_name' => 'test-device',
        ])->assertOk()->assertJsonStructure(['token', 'user']);
    }
}
