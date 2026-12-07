<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ImagingExam;
use App\Models\LaboratoryOrder;
use App\Models\LaboratoryTest;
use App\Models\Pet;
use App\Models\PetExamAttachment;
use App\Models\PetExamResult;
use App\Models\Role;
use App\Models\Tutor;
use App\Models\User;
use App\Services\Backup\BackupService;
use App\Services\BranchContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PetExamResultsPdfTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch1;
    protected Branch $branch2;
    protected User $admin;
    protected User $vet;
    protected User $noPermUser;
    protected Tutor $tutor;
    protected Pet $petA;
    protected Pet $petB;
    protected string $testDiskRoot;

    protected function setUp(): void
    {
        parent::setUp();

        // Isola o armazenamento físico dos testes em diretório temporário fora dos dados da clínica
        $this->testDiskRoot = storage_path('framework/testing/exam-attachments-' . Str::random(8));
        @mkdir($this->testDiskRoot, 0775, true);
        config()->set('filesystems.disks.private_exams.root', $this->testDiskRoot);
        Storage::forgetDisk('private_exams');

        $this->branch1 = Branch::create([
            'name' => 'Amigo Bicho - Matriz',
            'slug' => 'matriz',
            'is_active' => true,
            'is_main' => true,
        ]);

        $this->branch2 = Branch::create([
            'name' => 'Amigo Bicho - Filial Sul',
            'slug' => 'filial-sul',
            'is_active' => true,
            'is_main' => false,
        ]);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'super-admin', 'guard_name' => 'web']);
        $vetRole = Role::firstOrCreate(['slug' => 'veterinario'], ['name' => 'veterinario', 'guard_name' => 'web']);
        $basicRole = Role::firstOrCreate(['slug' => 'estoque'], ['name' => 'estoque', 'guard_name' => 'web']);

        // Garante permissões Spatie completas (como em produção)
        $this->seed(\Database\Seeders\PermissionSeeder::class);
        foreach (['pets.view', 'laboratory.view', 'imaging.view', 'exam-results.view', 'exam-results.create', 'exam-results.edit', 'exam-results.replace', 'exam-results.delete', 'exam-results.download'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        \Spatie\Permission\Models\Role::findByName('veterinario', 'web')->givePermissionTo([
            'pets.view',
            'laboratory.view',
            'imaging.view',
            'exam-results.view',
            'exam-results.create',
            'exam-results.edit',
            'exam-results.replace',
            'exam-results.download',
        ]);

        $this->admin = User::factory()->create([
            'name' => 'Super Administrador',
            'email' => 'super@vet.com',
            'role_id' => $superRole->id,
            'branch_id' => $this->branch1->id,
            'is_active' => true,
            'can_login' => true,
            'is_veterinarian' => true,
        ]);
        $this->admin->assignRole('super-admin');

        $this->vet = User::factory()->create([
            'name' => 'Dra. Danieli Cristiane Martins Hafemann',
            'email' => 'danieli@vet.com',
            'crmv' => 'CRMV-PR 10554',
            'role_id' => $vetRole->id,
            'branch_id' => $this->branch1->id,
            'is_active' => true,
            'can_login' => true,
            'is_veterinarian' => true,
        ]);
        $this->vet->assignRole('veterinario');

        $this->noPermUser = User::factory()->create([
            'name' => 'Usuário Sem Permissão Exames',
            'email' => 'estoque@vet.com',
            'role_id' => $basicRole->id,
            'branch_id' => $this->branch1->id,
            'is_active' => true,
            'can_login' => true,
            'is_veterinarian' => false,
        ]);
        $this->noPermUser->assignRole('estoque');

        $this->tutor = Tutor::create([
            'name' => 'João Tutor',
            'phone' => '(44) 99988-1122',
        ]);

        $this->petA = Pet::create([
            'name' => 'Thor',
            'species' => 'Canino',
            'breed' => 'Golden Retriever',
            'gender' => 'male',
            'birth_date' => today()->subYears(3)->toDateString(),
            'created_at_branch_id' => $this->branch1->id,
            'is_active' => true,
        ]);
        $this->petA->tutors()->attach($this->tutor->id);

        $this->petB = Pet::create([
            'name' => 'Mia',
            'species' => 'Felino',
            'breed' => 'SRD',
            'gender' => 'female',
            'birth_date' => today()->subYears(2)->toDateString(),
            'created_at_branch_id' => $this->branch1->id,
            'is_active' => true,
        ]);
        $this->petB->tutors()->attach($this->tutor->id);

        BranchContext::clear();
    }

    protected function tearDown(): void
    {
        BranchContext::clear();
        $this->deleteDirectory($this->testDiskRoot);
        parent::tearDown();
    }

    protected function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    protected function makeValidPdf(string $filename = 'hemograma.pdf', string $marker = 'RESULTADO_VALIDO'): UploadedFile
    {
        $content = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\n% {$marker}\n%%EOF\n";
        return UploadedFile::fake()->createWithContent($filename, $content);
    }

    public function test_17_1_upload_external_exam_multiple_pdfs_accents_and_validation_rejects_invalid_corrupted_disguised_and_oversized(): void
    {
        $this->actingAs($this->admin);

        // 1. Cadastrar exame externo com 2 PDFs (incluindo acentos e caracteres especiais no nome)
        $pdf1 = $this->makeValidPdf('Hemograma — São João (çãé).pdf', 'PDF_UNO');
        $pdf2 = $this->makeValidPdf('Imagens Complementares #2.pdf', 'PDF_DOIS');
        $token = (string) Str::uuid();

        $resp = $this->post(route('pets.exam-results.store', $this->petA), [
            'submission_token' => $token,
            'exam_name' => 'Ultrassonografia Abdominal',
            'category' => PetExamResult::CATEGORY_IMAGING,
            'exam_date' => '2026-12-01',
            'result_date' => '2026-12-02',
            'laboratory_name' => 'LabVet Externo',
            'requesting_vet_id' => $this->vet->id,
            'notes' => 'Sem alterações significativas.',
            'file_description' => 'Laudo + imagens',
            'files' => [$pdf1, $pdf2],
        ]);
        $resp->assertRedirect(route('pets.show', $this->petA) . '#card-exames');

        $result = PetExamResult::with('currentAttachments')->where('pet_id', $this->petA->id)->firstOrFail();
        $this->assertEquals(PetExamResult::ORIGIN_EXTERNAL, $result->origin);
        $this->assertFalse($result->shared_with_tutor);
        $this->assertCount(2, $result->currentAttachments);

        $firstAtt = $result->currentAttachments->first();
        $this->assertStringContainsString('São João', $firstAtt->original_name);
        $this->assertEquals('private_exams', $firstAtt->stored_disk);
        $this->assertTrue(Storage::disk('private_exams')->exists($firstAtt->stored_path));
        $this->assertFalse(file_exists(public_path('storage/' . $firstAtt->stored_path)));

        // Proteção contra duplo clique com o mesmo submission_token
        $this->post(route('pets.exam-results.store', $this->petA), [
            'submission_token' => $token,
            'exam_name' => 'Ultrassonografia Abdominal',
            'category' => PetExamResult::CATEGORY_IMAGING,
            'exam_date' => '2026-12-01',
            'files' => [$this->makeValidPdf('dup.pdf', 'DUP')],
        ])->assertRedirect();
        $this->assertEquals(1, PetExamResult::where('pet_id', $this->petA->id)->count());

        // 2. Rejeitar arquivo que não é PDF (.txt)
        $notPdf = UploadedFile::fake()->createWithContent('laudo.txt', 'texto simples');
        $this->post(route('pets.exam-results.store', $this->petA), [
            'exam_name' => 'Teste Inválido',
            'category' => 'laboratory',
            'exam_date' => today()->toDateString(),
            'files' => [$notPdf],
        ])->assertSessionHasErrors('files');

        // 3. Rejeitar executável Windows disfarçado de PDF (header MZ)
        $fakeExe = UploadedFile::fake()->createWithContent('malware.pdf', "MZ\x90\x00\x03\x00\x00\x00executavel falso");
        $this->post(route('pets.exam-results.store', $this->petA), [
            'exam_name' => 'Teste Executável',
            'category' => 'laboratory',
            'exam_date' => today()->toDateString(),
            'files' => [$fakeExe],
        ])->assertSessionHasErrors('files');

        // 4. Rejeitar arquivo corrompido (sem estrutura/assinatura PDF válida)
        $corrupted = UploadedFile::fake()->createWithContent('corrompido.pdf', '%PDF-1.4 lixo truncado sem estrutura');
        $this->post(route('pets.exam-results.store', $this->petA), [
            'exam_name' => 'Teste Corrompido',
            'category' => 'laboratory',
            'exam_date' => today()->toDateString(),
            'files' => [$corrupted],
        ])->assertSessionHasErrors('files');

        // 5. Rejeitar arquivo acima do limite configurável
        config()->set('exam_attachments.max_size_mb', 1);
        $oversizedContent = "%PDF-1.4\n" . str_repeat('A', 1024 * 1024 + 5000) . "\n%%EOF\n";
        $oversized = UploadedFile::fake()->createWithContent('gigante.pdf', $oversizedContent);
        $this->post(route('pets.exam-results.store', $this->petA), [
            'exam_name' => 'Teste Grande',
            'category' => 'laboratory',
            'exam_date' => today()->toDateString(),
            'files' => [$oversized],
        ])->assertSessionHasErrors('files');

        // Nenhum registro espúrio criado nas rejeições
        $this->assertEquals(1, PetExamResult::where('pet_id', $this->petA->id)->count());
    }

    public function test_17_2_and_17_3_viewer_streaming_download_permissions_cross_pet_and_branch_isolation(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('pets.exam-results.store', $this->petA), [
            'exam_name' => 'Hemograma Completo',
            'category' => 'laboratory',
            'exam_date' => today()->toDateString(),
            'laboratory_name' => 'LabVet',
            'files' => [$this->makeValidPdf('hemograma_thor.pdf', 'THOR_HEMO')],
        ])->assertRedirect();

        $attachment = PetExamAttachment::where('pet_id', $this->petA->id)->firstOrFail();

        // 1. Visualizador integrado, stream inline e download funcionam para usuário autorizado (veterinário)
        $this->actingAs($this->vet);

        $viewer = $this->get(route('pets.exam-results.attachments.viewer', [$this->petA, $attachment]));
        $viewer->assertOk();
        $viewer->assertSee('Hemograma Completo');
        $viewer->assertSee('hemograma_thor.pdf');

        $stream = $this->get(route('pets.exam-results.attachments.stream', [$this->petA, $attachment]));
        $stream->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $stream->headers->get('content-type'));
        $this->assertStringContainsString('inline', (string) $stream->headers->get('content-disposition'));
        $this->assertEquals('nosniff', $stream->headers->get('x-content-type-options'));

        $download = $this->get(route('pets.exam-results.attachments.download', [$this->petA, $attachment]));
        $download->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('content-disposition'));

        // Auditoria registrou upload, visualização e download
        $this->assertTrue(AuditLog::where('action', 'exam_pdf_uploaded')->where('model_id', $attachment->id)->exists());
        $this->assertTrue(AuditLog::where('action', 'exam_pdf_viewed')->where('model_id', $attachment->id)->exists());
        $this->assertTrue(AuditLog::where('action', 'exam_pdf_downloaded')->where('model_id', $attachment->id)->exists());

        // 2. Veterinário NÃO pode excluir/arquivar (sem permissão exam-results.delete) → bloqueado pelo handler de autorização
        $this->delete(route('pets.exam-results.attachments.archive', [$this->petA, $attachment]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('pet_exam_attachments', ['id' => $attachment->id, 'deleted_at' => null]);

        // 3. Cross-pet attack: tentar acessar anexo do Pet A via URL do Pet B → 404!
        $this->get(route('pets.exam-results.attachments.stream', [$this->petB, $attachment]))->assertStatus(404);
        $this->get(route('pets.exam-results.attachments.download', [$this->petB, $attachment]))->assertStatus(404);
        $this->get(route('pets.exam-results.attachments.viewer', [$this->petB, $attachment]))->assertStatus(404);

        // 4. Usuário sem permissão (estoque) NÃO consegue visualizar, baixar ou excluir → bloqueado (redirect dashboard com erro, nunca retorna PDF)
        $this->actingAs($this->noPermUser);
        $this->get(route('pets.exam-results.attachments.viewer', [$this->petA, $attachment]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');
        $this->get(route('pets.exam-results.attachments.stream', [$this->petA, $attachment]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');
        $this->get(route('pets.exam-results.attachments.download', [$this->petA, $attachment]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');
        $this->delete(route('pets.exam-results.attachments.archive', [$this->petA, $attachment]))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('pet_exam_attachments', ['id' => $attachment->id, 'deleted_at' => null]);

        // 5. Visitante não autenticado redireciona para login
        auth()->logout();
        $this->get(route('pets.exam-results.attachments.stream', [$this->petA, $attachment]))->assertRedirect(route('login'));

        // 6. Isolamento multi-filial (BranchScoped): filial 2 não enxerga anexo da filial 1
        $attachment->update(['branch_id' => $this->branch1->id]);
        $userBranch2 = User::factory()->create([
            'name' => 'Vet Filial 2',
            'email' => 'vet2@vet.com',
            'role_id' => $this->vet->role_id,
            'branch_id' => $this->branch2->id,
            'is_active' => true,
            'can_login' => true,
        ]);
        $userBranch2->assignRole('veterinario');
        $this->actingAs($userBranch2);
        BranchContext::set($this->branch2->id);
        $this->get(route('pets.exam-results.attachments.stream', [$this->petA, $attachment]))->assertStatus(404);
        BranchContext::clear();
    }

    public function test_17_4_versioning_complement_replace_edit_history_and_soft_archive_preserve_original_exam(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('pets.exam-results.store', $this->petA), [
            'exam_name' => 'Bioquímica Sanguínea',
            'category' => 'laboratory',
            'exam_date' => '2026-12-05',
            'laboratory_name' => 'LabVet',
            'files' => [$this->makeValidPdf('bioquimica_v1.pdf', 'V1_BODY')],
        ])->assertRedirect();

        $result = PetExamResult::where('pet_id', $this->petA->id)->firstOrFail();
        $v1 = $result->currentAttachments()->firstOrFail();

        // 1. Anexar documento complementar ao mesmo exame
        $this->post(route('pets.exam-results.attach-more', [$this->petA, $result]), [
            'file_description' => 'Complemento renal',
            'files' => [$this->makeValidPdf('complemento_renal.pdf', 'COMP_BODY')],
        ])->assertRedirect();
        $this->assertEquals(2, $result->currentAttachments()->count());

        // 2. Substituir v1 por v2 (preserva v1 fisicamente e no histórico)
        $this->post(route('pets.exam-results.attachments.replace', [$this->petA, $v1]), [
            'replacement_reason' => 'Retificação de valor de creatinina pelo laboratório',
            'file' => $this->makeValidPdf('bioquimica_v2_corrigida.pdf', 'V2_BODY'),
        ])->assertRedirect();

        $v1->refresh();
        $this->assertFalse($v1->is_current);
        $this->assertNotNull($v1->replaced_by_id);
        $this->assertEquals('Retificação de valor de creatinina pelo laboratório', $v1->replacement_reason);
        $this->assertTrue(Storage::disk('private_exams')->exists($v1->stored_path));

        $v2 = PetExamAttachment::findOrFail($v1->replaced_by_id);
        $this->assertEquals(2, $v2->version);
        $this->assertTrue($v2->is_current);
        $this->assertTrue(Storage::disk('private_exams')->exists($v2->stored_path));

        // 3. Editar metadados do exame
        $this->put(route('pets.exam-results.update', [$this->petA, $result]), [
            'exam_name' => 'Bioquímica Sanguínea Completa',
            'category' => 'laboratory',
            'exam_date' => '2026-12-05',
            'result_date' => '2026-12-06',
            'laboratory_name' => 'LabVet Central',
            'notes' => 'Creatinina retificada para normal.',
        ])->assertRedirect();
        $this->assertEquals('Bioquímica Sanguínea Completa', $result->fresh()->exam_name);

        // 4. Arquivar (exclusão lógica) apenas o anexo v2 → exame original permanece íntegro!
        $this->delete(route('pets.exam-results.attachments.archive', [$this->petA, $v2]), [
            'archived_reason' => 'Arquivo incorreto',
        ])->assertRedirect();

        $this->assertSoftDeleted('pet_exam_attachments', ['id' => $v2->id]);
        $this->assertDatabaseHas('pet_exam_results', ['id' => $result->id, 'deleted_at' => null]);

        // 5. Histórico retorna todas as versões + arquivados + logs de auditoria
        $histResp = $this->getJson(route('pets.exam-results.history', [$this->petA, $result]));
        $histResp->assertOk();
        $histResp->assertJsonPath('exam_name', 'Bioquímica Sanguínea Completa');
        $this->assertCount(3, $histResp->json('attachments')); // v1 (substituído), complemento (atual), v2 (arquivado)
        $this->assertNotEmpty($histResp->json('audit_logs'));
    }

    public function test_17_5_integration_with_existing_lab_order_imaging_exam_pet_sheet_and_timeline_without_duplication(): void
    {
        $this->actingAs($this->admin);

        // Cria 1 Solicitação Laboratorial e 1 Exame de Imagem existentes
        $labOrder = LaboratoryOrder::create([
            'order_number' => 'LAB-20261207-0001',
            'pet_id' => $this->petA->id,
            'vet_id' => $this->vet->id,
            'branch_id' => $this->branch1->id,
            'order_date' => '2026-12-04',
            'urgency' => 'routine',
            'status' => 'requested',
        ]);
        LaboratoryTest::create([
            'laboratory_order_id' => $labOrder->id,
            'test_name' => 'Hemograma Completo',
        ]);

        $imgExam = ImagingExam::create([
            'exam_number' => 'IMG-20261207-0001',
            'pet_id' => $this->petA->id,
            'vet_id' => $this->vet->id,
            'branch_id' => $this->branch1->id,
            'exam_type' => 'ultrasound',
            'region' => 'Abdominal',
            'status' => 'performed',
            'exam_date' => '2026-12-05',
        ]);

        // Anexa PDF à Solicitação Laboratorial (Cenário A)
        $this->post(route('pets.exam-results.store', $this->petA), [
            'linked_exam_type' => 'laboratory_order',
            'linked_exam_id' => $labOrder->id,
            'laboratory_name' => 'LabParaná',
            'result_date' => '2026-12-06',
            'files' => [$this->makeValidPdf('lab_hemograma.pdf', 'LAB_HEMO')],
        ])->assertRedirect();

        // Anexa PDF ao Exame de Imagem (Cenário A)
        $this->post(route('pets.exam-results.store', $this->petA), [
            'linked_exam_type' => 'imaging_exam',
            'linked_exam_id' => $imgExam->id,
            'laboratory_name' => 'VetImagem',
            'files' => [$this->makeValidPdf('usg_abdominal.pdf', 'IMG_USG')],
        ])->assertRedirect();

        // Registra também 1 Exame Externo (Cenário B)
        $this->post(route('pets.exam-results.store', $this->petA), [
            'exam_name' => 'Ecocardiograma Externo',
            'category' => 'cardiology',
            'exam_date' => '2026-12-07',
            'laboratory_name' => 'CardioVet',
            'files' => [$this->makeValidPdf('eco_thor.pdf', 'ECO_EXT')],
        ])->assertRedirect();

        // Ficha do pet exibe os 3 resultados e todos os PDFs
        $petSheet = $this->get(route('pets.show', $this->petA));
        $petSheet->assertOk();
        $petSheet->assertSee('Exames e Resultados');
        $petSheet->assertSee('lab_hemograma.pdf');
        $petSheet->assertSee('usg_abdominal.pdf');
        $petSheet->assertSee('eco_thor.pdf');
        $petSheet->assertSee('LAB-20261207-0001');
        $petSheet->assertSee('IMG-20261207-0001');

        // Telas dos módulos de origem exibem o mesmo PDF sem duplicação
        $this->get(route('laboratory-orders.show', $labOrder))
            ->assertOk()
            ->assertSee('lab_hemograma.pdf');

        $this->get(route('imaging-exams.show', $imgExam))
            ->assertOk()
            ->assertSee('usg_abdominal.pdf');

        // Timeline mostra exatamente 3 eventos de exame (1 lab + 1 imagem + 1 externo) — ZERO duplicação — todos com badge PDF
        $timeline = $this->get(route('pets.timeline', $this->petA));
        $timeline->assertOk();
        $timeline->assertSee('Exame Laboratorial');
        $timeline->assertSee('Exame de Imagem');
        $timeline->assertSee('Ecocardiograma Externo');
        $timeline->assertSee('Laudo PDF anexado');
        $this->assertEquals(3, substr_count($timeline->getContent(), 'Abrir PDF'));
    }
}
