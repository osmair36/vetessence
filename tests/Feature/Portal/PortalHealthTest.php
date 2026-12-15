<?php

namespace Tests\Feature\Portal;

use App\Models\Branch;
use App\Models\HealthCertificate;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\PetExamAttachment;
use App\Models\PetExamResult;
use App\Models\Prescription;
use App\Models\Role;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class PortalHealthTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $vet;
    protected Tutor $tutorA;
    protected Tutor $tutorB;
    protected Pet $petA;
    protected Pet $petB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private_exams');

        if (!SpatieRole::where('name', 'super-admin')->where('guard_name', 'web')->exists()) {
            SpatieRole::create([
                'name' => 'super-admin',
                'guard_name' => 'web',
                'slug' => 'super-admin',
            ]);
        }
        foreach (['exam-results.view', 'exam-results.edit', 'exam-results.download'] as $perm) {
            if (!Permission::where('name', $perm)->where('guard_name', 'web')->exists()) {
                Permission::create(['name' => $perm, 'guard_name' => 'web']);
            }
        }

        $this->branch = Branch::factory()->create(['is_active' => true]);
        $this->vet = User::factory()->create([
            'name' => 'Dra. Danieli Hafemann',
            'crmv' => '10554',
            'is_active' => true,
            'is_veterinarian' => true,
            'branch_id' => $this->branch->id,
        ]);

        $this->tutorA = Tutor::factory()->create(['name' => 'Tutor A']);
        $this->tutorB = Tutor::factory()->create(['name' => 'Tutor B']);

        $this->petA = Pet::factory()->create(['name' => 'Thor', 'species' => 'canine', 'created_at_branch_id' => $this->branch->id]);
        $this->petA->tutors()->attach($this->tutorA->id, ['is_primary' => true, 'can_edit' => true]);

        $this->petB = Pet::factory()->create(['name' => 'Luna', 'species' => 'feline', 'created_at_branch_id' => $this->branch->id]);
        $this->petB->tutors()->attach($this->tutorB->id, ['is_primary' => true, 'can_edit' => true]);
    }

    public function test_pet_health_timeline_shows_only_published_records_and_blocks_cross_tutor(): void
    {
        MedicalRecord::factory()->create([
            'pet_id' => $this->petA->id,
            'user_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'diagnosis' => 'Otite externa leve',
            'notes' => 'ANOTACAO INTERNA SECRETA DA EQUIPE',
            'portal_summary' => 'Aplicar gotas otológicas por 7 dias.',
            'shared_with_tutor' => true,
        ]);

        MedicalRecord::factory()->create([
            'pet_id' => $this->petA->id,
            'user_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'diagnosis' => 'Rascunho confidencial não publicado',
            'shared_with_tutor' => false,
        ]);

        PetExamResult::create([
            'pet_id' => $this->petA->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Hemograma Liberado',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => now()->subDays(2),
            'shared_with_tutor' => true,
            'branch_id' => $this->branch->id,
        ]);

        PetExamResult::create([
            'pet_id' => $this->petA->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Biópsia Ainda Não Liberada',
            'category' => PetExamResult::CATEGORY_PATHOLOGY,
            'exam_date' => now()->subDay(),
            'shared_with_tutor' => false,
            'branch_id' => $this->branch->id,
        ]);

        $response = $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.pets.health', $this->petA->id));

        $response->assertOk()
            ->assertSee('Otite externa leve')
            ->assertSee('Aplicar gotas otológicas por 7 dias.')
            ->assertSee('Hemograma Liberado')
            ->assertDontSee('Rascunho confidencial não publicado')
            ->assertDontSee('ANOTACAO INTERNA SECRETA DA EQUIPE')
            ->assertDontSee('Biópsia Ainda Não Liberada');

        // Tutor B não acessa a linha do tempo de saúde do pet de Tutor A
        $this->actingAs($this->tutorB, 'tutor')
            ->get(route('portal.pets.health', $this->petA->id))
            ->assertNotFound();
    }

    public function test_vaccination_card_calculates_overdue_upcoming_and_up_to_date_accurately(): void
    {
        // Atrasada
        Vaccination::create([
            'pet_id' => $this->petA->id,
            'record_type' => Vaccination::TYPE_VACCINE,
            'vaccine' => 'V10 Atrasada',
            'date' => now()->subYear(),
            'next_date' => now()->subDays(5),
            'status' => Vaccination::STATUS_APPLIED,
            'followup_status' => Vaccination::FOLLOWUP_PENDING,
            'branch_id' => $this->branch->id,
        ]);

        // Próxima (em 5 dias)
        Vaccination::create([
            'pet_id' => $this->petA->id,
            'record_type' => Vaccination::TYPE_VACCINE,
            'vaccine' => 'Antirrábica Próxima',
            'date' => now()->subMonths(11),
            'next_date' => now()->addDays(5),
            'status' => Vaccination::STATUS_APPLIED,
            'followup_status' => Vaccination::FOLLOWUP_PENDING,
            'branch_id' => $this->branch->id,
        ]);

        // Em dia / concluída
        Vaccination::create([
            'pet_id' => $this->petA->id,
            'record_type' => Vaccination::TYPE_DEWORMER,
            'vaccine' => 'Vermífugo Em Dia',
            'date' => now()->subDays(10),
            'next_date' => null,
            'status' => Vaccination::STATUS_APPLIED,
            'followup_status' => Vaccination::FOLLOWUP_NONE,
            'branch_id' => $this->branch->id,
        ]);

        // Outro tutor (não pode vazar)
        Vaccination::create([
            'pet_id' => $this->petB->id,
            'record_type' => Vaccination::TYPE_VACCINE,
            'vaccine' => 'Vacina Outro Tutor',
            'date' => now()->subDays(1),
            'status' => Vaccination::STATUS_APPLIED,
            'branch_id' => $this->branch->id,
        ]);

        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.vaccinations.index'))
            ->assertOk()
            ->assertSee('V10 Atrasada')
            ->assertSee('Antirrábica Próxima')
            ->assertSee('Vermífugo Em Dia')
            ->assertDontSee('Vacina Outro Tutor');

        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.vaccinations.index', ['filtro' => 'atrasadas']))
            ->assertOk()
            ->assertSee('V10 Atrasada')
            ->assertDontSee('Antirrábica Próxima');

        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.vaccinations.index', ['filtro' => 'proximas']))
            ->assertOk()
            ->assertSee('Antirrábica Próxima')
            ->assertDontSee('V10 Atrasada');
    }

    public function test_exam_pdf_requires_shared_with_tutor_and_streams_securely_with_audit(): void
    {
        $pdfBytes = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF";
        $storedPath = 'pet-' . $this->petA->id . '/laudo-teste.pdf';
        Storage::disk('private_exams')->put($storedPath, $pdfBytes);

        $result = PetExamResult::create([
            'pet_id' => $this->petA->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Ultrassonografia Abdominal',
            'category' => PetExamResult::CATEGORY_IMAGING,
            'exam_date' => now()->subDay(),
            'laboratory_name' => 'LabVet Imagem',
            'shared_with_tutor' => false,
            'branch_id' => $this->branch->id,
        ]);

        $attachment = PetExamAttachment::create([
            'pet_exam_result_id' => $result->id,
            'pet_id' => $this->petA->id,
            'original_name' => 'ultrassom_thor.pdf',
            'stored_disk' => 'private_exams',
            'stored_path' => $storedPath,
            'mime_type' => 'application/pdf',
            'file_size' => strlen($pdfBytes),
            'sha256_hash' => hash('sha256', $pdfBytes),
            'version' => 1,
            'is_current' => true,
            'uploaded_by' => $this->vet->id,
        ]);

        // Enquanto shared_with_tutor = false, tutor A NÃO pode visualizar nem baixar
        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.exams.index'))
            ->assertOk()
            ->assertDontSee('Ultrassonografia Abdominal');

        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.exams.attachments.view', $attachment->id))
            ->assertNotFound();

        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.exams.attachments.download', $attachment->id))
            ->assertNotFound();

        // Equipe libera explicitamente o exame para o Portal do Tutor
        $adminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $staff = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true, 'can_login' => true]);
        $staff->assignRole('super-admin');

        $this->actingAs($staff, 'web')
            ->post(route('pets.exam-results.toggle-portal-share', [$this->petA->id, $result->id]))
            ->assertRedirect();

        $this->assertTrue($result->fresh()->shared_with_tutor);

        // Agora Tutor A visualiza na listagem, abre inline e baixa com auditoria
        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.exams.index'))
            ->assertOk()
            ->assertSee('Ultrassonografia Abdominal')
            ->assertSee('ultrassom_thor.pdf');

        $viewRes = $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.exams.attachments.view', $attachment->id));
        $viewRes->assertOk();
        $viewRes->assertHeader('Content-Type', 'application/pdf');
        $viewRes->assertHeader('X-Content-Type-Options', 'nosniff');

        $dlRes = $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.exams.attachments.download', $attachment->id));
        $dlRes->assertOk();
        $dlRes->assertHeader('Content-Type', 'application/pdf');

        $this->assertDatabaseHas('audit_logs', ['action' => 'portal_exam_pdf_viewed', 'model_id' => $this->tutorA->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'portal_exam_pdf_downloaded', 'model_id' => $this->tutorA->id]);

        // Tutor B continua bloqueado mesmo após liberação para Tutor A!
        $this->actingAs($this->tutorB, 'tutor')
            ->get(route('portal.exams.attachments.view', $attachment->id))
            ->assertNotFound();
    }

    public function test_prescription_pdf_download_respects_ownership_and_publication(): void
    {
        $record = MedicalRecord::factory()->create([
            'pet_id' => $this->petA->id,
            'user_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
        ]);

        $publishedRx = Prescription::factory()->create([
            'medical_record_id' => $record->id,
            'pet_id' => $this->petA->id,
            'tutor_id' => $this->tutorA->id,
            'vet_id' => $this->vet->id,
            'medication' => 'Cefalexina 500mg',
            'shared_with_tutor' => true,
            'branch_id' => $this->branch->id,
        ]);

        $hiddenRx = Prescription::factory()->create([
            'medical_record_id' => $record->id,
            'pet_id' => $this->petA->id,
            'tutor_id' => $this->tutorA->id,
            'vet_id' => $this->vet->id,
            'medication' => 'Receita Oculta',
            'shared_with_tutor' => false,
            'branch_id' => $this->branch->id,
        ]);

        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.prescriptions.index'))
            ->assertOk()
            ->assertSee('Cefalexina 500mg')
            ->assertDontSee('Receita Oculta');

        // Download PDF da receita publicada funciona
        $pdfRes = $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.prescriptions.download', $publishedRx->id));
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));

        // Receita não publicada e acesso cruzado retornam 404
        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.prescriptions.download', $hiddenRx->id))
            ->assertNotFound();

        $this->actingAs($this->tutorB, 'tutor')
            ->get(route('portal.prescriptions.download', $publishedRx->id))
            ->assertNotFound();
    }

    public function test_documents_center_unifies_authorized_documents_and_downloads_issued_certificates(): void
    {
        $issuedCert = HealthCertificate::create([
            'certificate_number' => 'HC-0001/2026',
            'pet_id' => $this->petA->id,
            'type' => 'domestic',
            'destination' => 'Brasil',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => now()->toDateString(),
            'expiration_date' => now()->addDays(10)->toDateString(),
            'status' => 'issued',
            'shared_with_tutor' => true,
            'branch_id' => $this->branch->id,
        ]);

        $draftCert = HealthCertificate::create([
            'certificate_number' => 'HC-0002/2026',
            'pet_id' => $this->petA->id,
            'type' => 'domestic',
            'destination' => 'Brasil',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => now()->toDateString(),
            'expiration_date' => now()->addDays(10)->toDateString(),
            'status' => 'draft',
            'shared_with_tutor' => true,
            'branch_id' => $this->branch->id,
        ]);

        Invoice::factory()->create([
            'tutor_id' => $this->tutorA->id,
            'pet_id' => $this->petA->id,
            'branch_id' => $this->branch->id,
            'invoice_number' => 'FAT-2026-0001',
            'total' => 180.00,
        ]);

        // Central lista certificado emitido + fatura, mas NÃO lista certificado em rascunho
        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.documents.index'))
            ->assertOk()
            ->assertSee('HC-0001/2026')
            ->assertSee('FAT-2026-0001')
            ->assertDontSee('HC-0002/2026');

        // Download PDF de certificado emitido funciona
        $certRes = $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.documents.certificate.download', $issuedCert->id));
        $certRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $certRes->headers->get('Content-Type'));

        // Rascunho e acesso cruzado retornam 404
        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.documents.certificate.download', $draftCert->id))
            ->assertNotFound();

        $this->actingAs($this->tutorB, 'tutor')
            ->get(route('portal.documents.certificate.download', $issuedCert->id))
            ->assertNotFound();
    }
}
