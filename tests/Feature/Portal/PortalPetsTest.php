<?php

namespace Tests\Feature\Portal;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\Role;
use App\Models\Tutor;
use App\Models\User;
use App\Models\WeightRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class PortalPetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private_pet_photos');
        Storage::fake('public');

        if (!SpatieRole::where('name', 'super-admin')->where('guard_name', 'web')->exists()) {
            SpatieRole::create([
                'name' => 'super-admin',
                'guard_name' => 'web',
                'slug' => 'super-admin',
            ]);
        }
        if (!Permission::where('name', 'pets.view')->where('guard_name', 'web')->exists()) {
            Permission::create(['name' => 'pets.view', 'guard_name' => 'web']);
        }
    }

    public function test_tutor_lists_only_own_pets_with_latest_weight_and_translated_labels(): void
    {
        $tutor = Tutor::factory()->create();
        $otherTutor = Tutor::factory()->create();

        $myPet = Pet::factory()->create([
            'name' => 'Thor',
            'species' => 'canine',
            'breed' => 'Golden Retriever',
            'gender' => 'male',
            'weight' => 12.00,
            'is_active' => true,
        ]);
        $myPet->tutors()->attach($tutor->id, ['is_primary' => true, 'relationship' => 'proprietário', 'can_edit' => true]);

        WeightRecord::create([
            'pet_id' => $myPet->id,
            'weight' => 14.50,
            'measurement_date' => now()->subDays(2),
        ]);

        $otherPet = Pet::factory()->create(['name' => 'Luna Secreta', 'species' => 'feline']);
        $otherPet->tutors()->attach($otherTutor->id, ['is_primary' => true]);

        $response = $this->actingAs($tutor, 'tutor')->get(route('portal.pets.index'));

        $response->assertOk()
            ->assertSee('Thor')
            ->assertSee('Canino')
            ->assertSee('Macho')
            ->assertSee('14,500 kg')
            ->assertDontSee('Luna Secreta');
    }

    public function test_tutor_can_create_pet_with_safe_private_photo_and_pending_review_status(): void
    {
        $branch = Branch::factory()->create(['is_active' => true]);
        $tutor = Tutor::factory()->create(['created_at_branch_id' => $branch->id]);

        $photo = UploadedFile::fake()->image('thor.jpg', 1600, 1200);

        $response = $this->actingAs($tutor, 'tutor')->post(route('portal.pets.store'), [
            'name' => 'Bidu',
            'species' => 'canine',
            'breed' => 'SRD',
            'gender' => 'male',
            'birth_date' => '2023-05-10',
            'color' => 'Caramelo',
            'size' => 'medium',
            'weight' => '11.40',
            'is_neutered' => '1',
            'microchip_number' => '985112000123456',
            'portal_notes' => 'Dócil, gosta de petiscos.',
            'photo' => $photo,
        ]);

        $pet = Pet::where('name', 'Bidu')->firstOrFail();
        $response->assertRedirect(route('portal.pets.show', $pet->id));

        $this->assertTrue($pet->created_via_portal);
        $this->assertSame(Pet::PORTAL_REVIEW_PENDING, $pet->portal_review_status);
        $this->assertTrue($pet->is_neutered);
        $this->assertSame('Dócil, gosta de petiscos.', $pet->portal_notes);
        $this->assertSame($branch->id, $pet->created_at_branch_id);
        $this->assertStringStartsWith('private:pet-' . $pet->id . '/', (string) $pet->photo);

        $relativePath = substr((string) $pet->photo, strlen('private:'));
        Storage::disk('private_pet_photos')->assertExists($relativePath);

        // Vínculo primário criado corretamente
        $link = $pet->tutors()->where('tutors.id', $tutor->id)->first();
        $this->assertNotNull($link);
        $this->assertTrue((bool) $link->pivot->is_primary);
        $this->assertTrue((bool) $link->pivot->can_edit);

        // Foto servida via rota autenticada com nosniff
        $photoRes = $this->actingAs($tutor, 'tutor')->get(route('portal.pets.photo', $pet->id));
        $photoRes->assertOk();
        $photoRes->assertHeader('X-Content-Type-Options', 'nosniff');

        // Auditoria registrada
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'portal_pet_created',
            'model_id' => $tutor->id,
        ]);
    }

    public function test_pet_creation_validates_required_and_invalid_fields(): void
    {
        $tutor = Tutor::factory()->create();

        $response = $this->actingAs($tutor, 'tutor')->from(route('portal.pets.create'))
            ->post(route('portal.pets.store'), [
                'name' => '',
                'species' => 'dinossauro',
                'gender' => 'unknown',
                'birth_date' => now()->addDays(5)->toDateString(),
            ]);

        $response->assertRedirect(route('portal.pets.create'));
        $response->assertSessionHasErrors(['name', 'species', 'gender', 'birth_date']);
        $this->assertSame(0, Pet::count());
    }

    public function test_pet_creation_blocks_duplicates_by_name_species_and_global_microchip(): void
    {
        $tutorA = Tutor::factory()->create();
        $tutorB = Tutor::factory()->create();

        $existing = Pet::factory()->create([
            'name' => 'Rex',
            'species' => 'canine',
            'microchip_number' => 'CHIP-999999',
            'is_active' => true,
        ]);
        $existing->tutors()->attach($tutorA->id, ['is_primary' => true]);

        // Mesmo tutor tentando duplicar nome + espécie (case-insensitive)
        $dupName = $this->actingAs($tutorA, 'tutor')->post(route('portal.pets.store'), [
            'name' => '  rex  ',
            'species' => 'canine',
            'gender' => 'male',
        ]);
        $dupName->assertSessionHasErrors('name');

        // Outro tutor tentando cadastrar microchip já existente no sistema
        $dupChip = $this->actingAs($tutorB, 'tutor')->post(route('portal.pets.store'), [
            'name' => 'Outro Nome',
            'species' => 'canine',
            'gender' => 'male',
            'microchip_number' => 'CHIP-999999',
        ]);
        $dupChip->assertSessionHasErrors('microchip_number');
    }

    public function test_approved_pet_edit_preserves_clinical_fields_and_allows_non_clinical_updates(): void
    {
        $tutor = Tutor::factory()->create();
        $pet = Pet::factory()->create([
            'name' => 'Mel',
            'species' => 'feline',
            'breed' => 'Siamês',
            'gender' => 'female',
            'color' => 'Bege',
            'weight' => 4.20,
            'notes' => 'Nota clínica interna do veterinário',
            'pathologies' => 'Doença renal crônica estágio 1',
            'surgical_history' => 'OSH em 2024',
            'is_aggressive' => true,
            'portal_review_status' => Pet::PORTAL_REVIEW_APPROVED,
        ]);
        $pet->tutors()->attach($tutor->id, ['is_primary' => true, 'can_edit' => true]);

        // Tutor tenta enviar alteração legítima (color, portal_notes) junto com tentativa de sobrescrever campos clínicos
        $response = $this->actingAs($tutor, 'tutor')->put(route('portal.pets.update', $pet->id), [
            'name' => 'Nome Hackeado',
            'species' => 'canine',
            'gender' => 'male',
            'weight' => '99.00',
            'color' => 'Creme e marrom',
            'coat' => 'Curta',
            'portal_notes' => 'Usa ração renal',
            'notes' => 'Tentativa de apagar nota clínica',
            'pathologies' => 'Nenhuma',
            'surgical_history' => 'Nenhuma',
            'is_aggressive' => '0',
        ]);

        $response->assertRedirect(route('portal.pets.show', $pet->id));

        $pet->refresh();
        // Campos não-clínicos atualizados
        $this->assertSame('Creme e marrom', $pet->color);
        $this->assertSame('Curta', $pet->coat);
        $this->assertSame('Usa ração renal', $pet->portal_notes);

        // Campos clínicos e validados permanecem intactos!
        $this->assertSame('Mel', $pet->name);
        $this->assertSame('feline', $pet->species);
        $this->assertSame('female', $pet->gender);
        $this->assertEquals(4.20, (float) $pet->weight);
        $this->assertSame('Nota clínica interna do veterinário', $pet->notes);
        $this->assertSame('Doença renal crônica estágio 1', $pet->pathologies);
        $this->assertSame('OSH em 2024', $pet->surgical_history);
        $this->assertTrue($pet->is_aggressive);
    }

    public function test_pending_portal_pet_allows_editing_basic_fields_and_photo_removal(): void
    {
        $tutor = Tutor::factory()->create();
        $photo = UploadedFile::fake()->image('pet.png', 600, 600);

        $this->actingAs($tutor, 'tutor')->post(route('portal.pets.store'), [
            'name' => 'Pipo',
            'species' => 'canine',
            'gender' => 'male',
            'photo' => $photo,
        ]);

        $pet = Pet::where('name', 'Pipo')->firstOrFail();
        $oldRelative = substr((string) $pet->photo, strlen('private:'));
        Storage::disk('private_pet_photos')->assertExists($oldRelative);

        $this->actingAs($tutor, 'tutor')->put(route('portal.pets.update', $pet->id), [
            'name' => 'Pipoca',
            'species' => 'canine',
            'gender' => 'female',
            'remove_photo' => '1',
        ])->assertRedirect(route('portal.pets.show', $pet->id));

        $pet->refresh();
        $this->assertSame('Pipoca', $pet->name);
        $this->assertSame('female', $pet->gender);
        $this->assertNull($pet->photo);
        Storage::disk('private_pet_photos')->assertMissing($oldRelative);
    }

    public function test_malicious_or_fake_photo_upload_is_rejected(): void
    {
        $tutor = Tutor::factory()->create();

        // Arquivo PHP malicioso disfarçado com extensão .jpg
        $fakeImage = UploadedFile::fake()->createWithContent('shell.jpg', '<?php system($_GET["c"]); ?>');

        $response = $this->actingAs($tutor, 'tutor')->post(route('portal.pets.store'), [
            'name' => 'Buddy',
            'species' => 'canine',
            'gender' => 'male',
            'photo' => $fakeImage,
        ]);

        $response->assertSessionHasErrors('photo');
        $this->assertSame(0, Pet::count());
    }

    public function test_cross_tutor_cannot_view_edit_deactivate_or_download_photo_of_other_tutor_pet(): void
    {
        $tutorA = Tutor::factory()->create();
        $tutorB = Tutor::factory()->create();

        $this->actingAs($tutorB, 'tutor')->post(route('portal.pets.store'), [
            'name' => 'Bob',
            'species' => 'canine',
            'gender' => 'male',
            'photo' => UploadedFile::fake()->image('bob.jpg', 400, 400),
        ]);
        $petB = Pet::where('name', 'Bob')->firstOrFail();

        $this->actingAs($tutorA, 'tutor')->get(route('portal.pets.show', $petB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->get(route('portal.pets.edit', $petB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->put(route('portal.pets.update', $petB->id), ['color' => 'Azul'])->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->post(route('portal.pets.deactivate', $petB->id))->assertNotFound();
        $this->actingAs($tutorA, 'tutor')->get(route('portal.pets.photo', $petB->id))->assertNotFound();
    }

    public function test_secondary_tutor_respects_view_edit_and_deactivate_permissions(): void
    {
        $primary = Tutor::factory()->create(['name' => 'Tutor Principal']);
        $secondaryReadOnly = Tutor::factory()->create(['name' => 'Responsável Secundário']);

        $pet = Pet::factory()->create(['name' => 'Nina', 'species' => 'feline', 'is_active' => true]);
        $pet->tutors()->attach($primary->id, ['is_primary' => true, 'relationship' => 'proprietário', 'can_edit' => true]);
        $pet->tutors()->attach($secondaryReadOnly->id, ['is_primary' => false, 'relationship' => 'familiar', 'can_edit' => false]);

        // Secundário somente-leitura pode ver a ficha
        $this->actingAs($secondaryReadOnly, 'tutor')
            ->get(route('portal.pets.show', $pet->id))
            ->assertOk()
            ->assertSee('Nina')
            ->assertSee('Tutor Principal');

        // Secundário sem can_edit não pode editar nem desativar
        $this->actingAs($secondaryReadOnly, 'tutor')
            ->get(route('portal.pets.edit', $pet->id))
            ->assertForbidden();

        $this->actingAs($secondaryReadOnly, 'tutor')
            ->put(route('portal.pets.update', $pet->id), ['color' => 'Preto'])
            ->assertForbidden();

        $this->actingAs($secondaryReadOnly, 'tutor')
            ->post(route('portal.pets.deactivate', $pet->id))
            ->assertForbidden();
    }

    public function test_primary_tutor_can_deactivate_and_reactivate_pet_preserving_clinical_history(): void
    {
        $tutor = Tutor::factory()->create();
        $vet = User::factory()->create(['is_active' => true, 'is_veterinarian' => true]);
        $pet = Pet::factory()->create(['name' => 'Fred', 'species' => 'canine', 'is_active' => true]);
        $pet->tutors()->attach($tutor->id, ['is_primary' => true, 'can_edit' => true]);

        $record = MedicalRecord::factory()->create(['pet_id' => $pet->id, 'user_id' => $vet->id, 'diagnosis' => 'Check-up anual']);

        $this->actingAs($tutor, 'tutor')
            ->post(route('portal.pets.deactivate', $pet->id))
            ->assertRedirect(route('portal.pets.index'));

        $pet->refresh();
        $this->assertFalse($pet->is_active);
        $this->assertNotNull($pet->deactivated_by_tutor_at);
        // Histórico clínico 100% preservado
        $this->assertDatabaseHas('medical_records', ['id' => $record->id, 'pet_id' => $pet->id]);

        // Não aparece na listagem ativa padrão, mas aparece com ?inativos=1
        $this->actingAs($tutor, 'tutor')->get(route('portal.pets.index'))->assertDontSee('Fred');
        $this->actingAs($tutor, 'tutor')->get(route('portal.pets.index', ['inativos' => 1]))->assertSee('Fred');

        // Reativação funciona
        $this->actingAs($tutor, 'tutor')
            ->post(route('portal.pets.reactivate', $pet->id))
            ->assertRedirect(route('portal.pets.show', $pet->id));

        $this->assertTrue($pet->fresh()->is_active);
    }

    public function test_admin_sees_portal_pet_and_can_approve_and_view_private_photo(): void
    {
        $tutor = Tutor::factory()->create();
        $this->actingAs($tutor, 'tutor')->post(route('portal.pets.store'), [
            'name' => 'Amora',
            'species' => 'feline',
            'gender' => 'female',
            'photo' => UploadedFile::fake()->image('amora.png', 500, 500),
        ]);
        $pet = Pet::where('name', 'Amora')->firstOrFail();
        $this->assertTrue($pet->isPendingPortalReview());

        $adminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $staff = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true, 'can_login' => true]);
        $staff->assignRole('super-admin');

        // Admin vê badge de validação pendente na listagem
        $this->actingAs($staff, 'web')
            ->get(route('pets.index'))
            ->assertOk()
            ->assertSee('Amora')
            ->assertSee('Portal — Validar');

        // Admin acessa a foto privada via rota autenticada de equipe
        $this->actingAs($staff, 'web')
            ->get(route('pets.photo', $pet->id))
            ->assertOk();

        // Admin aprova o cadastro vindo do portal
        $this->actingAs($staff, 'web')
            ->post(route('pets.approve-portal', $pet->id))
            ->assertRedirect();

        $pet->refresh();
        $this->assertFalse($pet->isPendingPortalReview());
        $this->assertSame(Pet::PORTAL_REVIEW_APPROVED, $pet->portal_review_status);
        $this->assertSame($staff->id, $pet->portal_reviewed_by);
        $this->assertNotNull($pet->portal_reviewed_at);

        // Pet criado pela equipe aparece imediatamente no Portal do Tutor
        $adminPet = Pet::factory()->create(['name' => 'Zeca da Clínica', 'species' => 'canine']);
        $adminPet->tutors()->attach($tutor->id, ['is_primary' => true]);

        $this->actingAs($tutor, 'tutor')
            ->get(route('portal.pets.index'))
            ->assertOk()
            ->assertSee('Zeca da Clínica');
    }
}
