<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\HealthCertificate;
use App\Models\Pet;
use App\Models\Role;
use App\Models\Tutor;
use App\Models\User;
use App\Services\HealthCertificateValidityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HealthCertificateValidityTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $super;
    protected User $vet;
    protected Tutor $tutor;
    protected Pet $pet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Amigo Bicho - Matriz',
            'slug' => 'matriz',
            'address' => 'Rua Rio de Janeiro',
            'number' => '178',
            'city' => 'Assis Chateaubriand',
            'state' => 'PR',
            'phone' => '(44) 3528-2481',
            'cnpj' => '14.961.720/0001-28',
            'is_active' => true,
            'is_main' => true,
        ]);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'super-admin', 'guard_name' => 'web']);
        $vetRole = Role::firstOrCreate(['slug' => 'veterinario'], ['name' => 'veterinario', 'guard_name' => 'web']);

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

        $this->vet = User::factory()->create([
            'name' => 'Dra. Danieli Cristiane Martins',
            'email' => 'danieli@vet.com',
            'password' => Hash::make('Vet12345!'),
            'role_id' => $vetRole->id,
            'branch_id' => $this->branch->id,
            'crmv' => 'CRMV-PR 10554',
            'is_active' => true,
            'can_login' => true,
            'is_veterinarian' => true,
        ]);
        $this->vet->assignRole('veterinario');

        $this->tutor = Tutor::create([
            'name' => 'Juliana Prado',
            'cpf' => '52998224725',
            'phone' => '(44) 99114-1369',
            'email' => 'juliana@example.com',
        ]);

        $this->pet = Pet::create([
            'name' => 'Thor',
            'species' => 'canine',
            'breed' => 'Labrador',
            'gender' => 'male',
            'birth_date' => now()->subYears(3)->toDateString(),
            'is_active' => true,
        ]);
        $this->pet->tutors()->attach($this->tutor->id, ['is_primary' => true]);
    }

    public function test_create_page_prefills_10_day_default_expiration_and_renders_presets(): void
    {
        $this->actingAs($this->super);

        $expectedIssue = today()->toDateString();
        $expectedExpiration = today()->addDays(10)->toDateString();

        $response = $this->get(route('health-certificates.create', ['pet_id' => $this->pet->id]));

        $response->assertOk();
        $response->assertSee('value="' . $expectedIssue . '"', false);
        $response->assertSee('value="' . $expectedExpiration . '"', false);
        $response->assertSee('10 dias (Padrão)');
        $response->assertSee('30 dias');
        $response->assertSee('60 dias');
        $response->assertSee('Automática (+10 dias)');
    }

    public function test_store_auto_calculates_10_days_when_expiration_is_blank_and_not_manual(): void
    {
        $this->actingAs($this->super);

        $response = $this->post(route('health-certificates.store'), [
            'pet_id' => $this->pet->id,
            'type' => 'domestic',
            'destination' => 'São Paulo / SP',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-10',
            'expiration_date' => '',
            'expiration_date_manual' => '0',
            'validity_days' => '10',
            'status' => 'issued',
        ]);

        $cert = HealthCertificate::latest('id')->firstOrFail();
        $response->assertRedirect(route('health-certificates.show', $cert));
        $this->assertSame('2026-12-20', $cert->expiration_date->toDateString());
        $this->assertSame(10, $cert->validity_days);
    }

    public function test_store_auto_calculates_30_and_60_days_presets_from_issue_date(): void
    {
        $this->actingAs($this->super);

        // Preset 30 dias
        $this->post(route('health-certificates.store'), [
            'pet_id' => $this->pet->id,
            'type' => 'boarding',
            'destination' => 'Curitiba / PR',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-01',
            'expiration_date' => '',
            'expiration_date_manual' => '0',
            'validity_days' => '30',
            'status' => 'issued',
        ])->assertRedirect();

        $cert30 = HealthCertificate::latest('id')->firstOrFail();
        $this->assertSame('2026-12-31', $cert30->expiration_date->toDateString());
        $this->assertSame(30, $cert30->validity_days);

        // Preset 60 dias (ex.: CVI Mercosul)
        $this->post(route('health-certificates.store'), [
            'pet_id' => $this->pet->id,
            'type' => 'international',
            'destination' => 'Argentina',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-01',
            'expiration_date' => '',
            'expiration_date_manual' => '0',
            'validity_days' => '60',
            'status' => 'issued',
        ])->assertRedirect();

        $cert60 = HealthCertificate::latest('id')->firstOrFail();
        $this->assertSame('2027-01-30', $cert60->expiration_date->toDateString());
        $this->assertSame(60, $cert60->validity_days);
    }

    public function test_store_manual_expiration_date_always_prevails_over_automatic_and_presets(): void
    {
        $this->actingAs($this->super);

        // Mesmo que validity_days=10 e manual=0 sejam enviados, uma data preenchida prevalece sempre
        $this->post(route('health-certificates.store'), [
            'pet_id' => $this->pet->id,
            'type' => 'international',
            'destination' => 'Portugal',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-10',
            'expiration_date' => '2026-12-25',
            'expiration_date_manual' => '0',
            'validity_days' => '10',
            'status' => 'issued',
        ])->assertRedirect();

        $cert1 = HealthCertificate::latest('id')->firstOrFail();
        $this->assertSame('2026-12-25', $cert1->expiration_date->toDateString());
        $this->assertSame(15, $cert1->validity_days);

        // E com flag manual=1 explícita
        $this->post(route('health-certificates.store'), [
            'pet_id' => $this->pet->id,
            'type' => 'domestic',
            'destination' => 'Florianópolis / SC',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-10',
            'expiration_date' => '2027-01-24',
            'expiration_date_manual' => '1',
            'validity_days' => '',
            'status' => 'issued',
        ])->assertRedirect();

        $cert2 = HealthCertificate::latest('id')->firstOrFail();
        $this->assertSame('2027-01-24', $cert2->expiration_date->toDateString());
        $this->assertSame(45, $cert2->validity_days);
    }

    public function test_store_respects_explicit_manual_clear_to_indeterminate(): void
    {
        $this->actingAs($this->super);

        $this->post(route('health-certificates.store'), [
            'pet_id' => $this->pet->id,
            'type' => 'other',
            'destination' => 'Uso interno',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-10',
            'expiration_date' => '',
            'expiration_date_manual' => '1',
            'validity_days' => '',
            'status' => 'issued',
        ])->assertRedirect();

        $cert = HealthCertificate::latest('id')->firstOrFail();
        $this->assertNull($cert->expiration_date);
        $this->assertNull($cert->validity_days);
    }

    public function test_store_and_update_reject_expiration_date_before_issue_date(): void
    {
        $this->actingAs($this->super);

        $respStore = $this->post(route('health-certificates.store'), [
            'pet_id' => $this->pet->id,
            'type' => 'domestic',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-10',
            'expiration_date' => '2026-12-09',
            'expiration_date_manual' => '1',
            'status' => 'issued',
        ]);
        $respStore->assertSessionHasErrors('expiration_date');

        $cert = HealthCertificate::create([
            'certificate_number' => HealthCertificate::generateNumber(),
            'pet_id' => $this->pet->id,
            'type' => 'domestic',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-10',
            'expiration_date' => '2026-12-20',
            'status' => 'issued',
            'branch_id' => $this->branch->id,
        ]);

        $respUpdate = $this->put(route('health-certificates.update', $cert), [
            'pet_id' => $this->pet->id,
            'type' => 'domestic',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-10',
            'expiration_date' => '2026-12-05',
            'expiration_date_manual' => '1',
            'status' => 'issued',
        ]);
        $respUpdate->assertSessionHasErrors('expiration_date');
        $this->assertSame('2026-12-20', $cert->fresh()->expiration_date->toDateString());
    }

    public function test_edit_preserves_existing_expiration_date_and_allows_preset_or_manual_update(): void
    {
        $this->actingAs($this->super);

        $cert = HealthCertificate::create([
            'certificate_number' => HealthCertificate::generateNumber(),
            'pet_id' => $this->pet->id,
            'type' => 'domestic',
            'destination' => 'Brasília / DF',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-10',
            'expiration_date' => '2026-12-22',
            'is_export' => true,
            'status' => 'issued',
            'branch_id' => $this->branch->id,
        ]);

        // Tela de edição preserva data salva (12 dias) e inicia em modo preservado (manual=1)
        $editResp = $this->get(route('health-certificates.edit', $cert));
        $editResp->assertOk();
        $editResp->assertSee('value="2026-12-22"', false);
        $editResp->assertSee('name="expiration_date_manual" id="expiration_date_manual" value="1"', false);
        $editResp->assertSee('Salva (12 dias)');

        // Edição aplicando preset 30 dias
        $this->put(route('health-certificates.update', $cert), [
            'pet_id' => $this->pet->id,
            'type' => 'domestic',
            'destination' => 'Brasília / DF',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-10',
            'expiration_date' => '',
            'expiration_date_manual' => '0',
            'validity_days' => '30',
            'status' => 'issued',
            // is_export omitido propositalmente para confirmar que desmarcar checkbox funciona
        ])->assertRedirect();

        $cert->refresh();
        $this->assertSame('2027-01-09', $cert->expiration_date->toDateString());
        $this->assertSame(30, $cert->validity_days);
        $this->assertFalse($cert->is_export);

        // Edição manual prevalece novamente
        $this->put(route('health-certificates.update', $cert), [
            'pet_id' => $this->pet->id,
            'type' => 'international',
            'destination' => 'Uruguai',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-10',
            'expiration_date' => '2027-01-15',
            'expiration_date_manual' => '1',
            'validity_days' => '',
            'status' => 'issued',
        ])->assertRedirect();

        $cert->refresh();
        $this->assertSame('2027-01-15', $cert->expiration_date->toDateString());
        $this->assertSame(36, $cert->validity_days);
    }

    public function test_show_and_print_render_saved_expiration_date_and_duration_correctly(): void
    {
        $this->actingAs($this->super);

        $cert = HealthCertificate::create([
            'certificate_number' => HealthCertificate::generateNumber(),
            'pet_id' => $this->pet->id,
            'type' => 'international',
            'destination' => 'Argentina',
            'issuer_vet_id' => $this->vet->id,
            'issue_date' => '2026-12-01',
            'expiration_date' => '2027-01-30',
            'status' => 'issued',
            'branch_id' => $this->branch->id,
        ]);

        $show = $this->get(route('health-certificates.show', $cert));
        $show->assertOk();
        $show->assertSee('30/01/2027');
        $show->assertSee('(60 dias)');

        $print = $this->get(route('health-certificates.print', $cert));
        $print->assertOk();
        $print->assertSee('01/12/2026');
        $print->assertSee('30/01/2027');
    }

    public function test_validity_service_mercosul_detection_and_diff_days(): void
    {
        $service = app(HealthCertificateValidityService::class);

        $this->assertTrue($service->isMercosulDestination('Buenos Aires - Argentina'));
        $this->assertTrue($service->isMercosulDestination('Montevidéu, Uruguai'));
        $this->assertTrue($service->isMercosulDestination('Paraguai'));
        $this->assertFalse($service->isMercosulDestination('Lisboa - Portugal'));
        $this->assertFalse($service->isMercosulDestination(''));

        $this->assertSame(10, $service->diffDays('2026-12-07', '2026-12-17'));
        $this->assertSame(60, $service->diffDays('2026-12-01', '2027-01-30'));
        $this->assertNull($service->diffDays('2026-12-07', null));
    }
}
