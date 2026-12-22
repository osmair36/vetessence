<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Pet;
use App\Models\PetDeathRecord;
use App\Models\Prescription;
use App\Models\Role;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use App\Models\VaccinationReminder;
use App\Models\WeightRecord;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class PetDeactivationVaccinationWeightAndPrescriptionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Clínica Matriz',
            'slug' => 'clinica-matriz',
            'is_active' => true,
            'is_main' => true,
        ]);

        $role = Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Administrador']
        );

        $this->admin = User::factory()->create([
            'role_id' => $role->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
            'is_veterinarian' => true,
            'crmv' => 'CRMV-PR 08147',
        ]);
    }

    private function createPetWithTutor(array $petOverrides = []): array
    {
        $tutor = Tutor::create([
            'name' => 'Maria Tutora',
            'phone' => '45999998888',
            'email' => 'maria@example.com',
            'whatsapp_opt_in' => true,
            'is_active' => true,
        ]);

        $pet = Pet::create(array_merge([
            'name' => 'Pipoca',
            'species' => 'canine',
            'breed' => 'Pinscher',
            'gender' => 'female',
            'birth_date' => today()->subYears(2)->toDateString(),
            'weight' => 0.250,
            'is_active' => true,
            'notifications_disabled' => false,
            'created_at_branch_id' => $this->branch->id,
        ], $petOverrides));

        $pet->tutors()->attach($tutor->id, ['is_primary' => true, 'relationship' => 'proprietário']);

        return [$pet, $tutor];
    }

    public function test_pet_deactivation_for_death_silences_all_future_notifications_and_creates_death_record(): void
    {
        [$pet, $tutor] = $this->createPetWithTutor([
            'birth_date' => today()->subYears(3)->toDateString(), // aniversário hoje
        ]);

        $vac = Vaccination::create([
            'pet_id' => $pet->id,
            'record_type' => Vaccination::TYPE_VACCINE,
            'vaccine' => 'V10',
            'date' => today()->subYear()->toDateString(),
            'next_date' => today()->toDateString(),
            'status' => Vaccination::STATUS_APPLIED,
            'followup_status' => Vaccination::FOLLOWUP_PENDING,
            'vet_id' => $this->admin->id,
            'branch_id' => $this->branch->id,
        ]);

        $pendingReminder = VaccinationReminder::create([
            'category' => VaccinationReminder::CATEGORY_VACCINATION,
            'vaccination_id' => $vac->id,
            'pet_id' => $pet->id,
            'tutor_id' => $tutor->id,
            'reminder_type' => VaccinationReminder::TYPE_DUE_TODAY,
            'reference_date' => today()->toDateString(),
            'attempt_number' => 1,
            'idempotency_key' => 'test-deactivate-' . $vac->id,
            'scheduled_date' => today()->toDateString(),
            'channel' => 'whatsapp',
            'destination' => '5545999998888',
            'message_body' => 'Lembrete de vacina',
            'status' => VaccinationReminder::STATUS_PENDING,
            'branch_id' => $this->branch->id,
        ]);

        $response = $this->actingAs($this->admin)->post(route('pets.deactivate', $pet), [
            'inactivation_reason' => 'falecimento',
            'death_date' => today()->toDateString(),
            'death_cause' => 'Causas naturais',
            'inactivation_notes' => 'Baixa solicitada pela equipe.',
            'disable_notifications' => '1',
        ]);

        $response->assertRedirect(route('pets.show', $pet));

        $pet->refresh();
        $this->assertFalse($pet->is_active);
        $this->assertTrue($pet->notifications_disabled);
        $this->assertEquals('falecimento', $pet->inactivation_reason);
        $this->assertNotNull($pet->inactivated_at);

        // Registro de óbito criado automaticamente
        $this->assertDatabaseHas('pet_death_records', [
            'pet_id' => $pet->id,
            'cause' => 'Causas naturais',
        ]);

        // Lembrete pendente cancelado automaticamente
        $pendingReminder->refresh();
        $this->assertEquals(VaccinationReminder::STATUS_CANCELLED, $pendingReminder->status);

        // Não entra mais em pendências futuras, estatísticas nem rotina de envio
        $this->assertEquals(0, Vaccination::openPending()->where('pet_id', $pet->id)->count());
        $this->assertEquals(0, Vaccination::overduePreventive()->where('pet_id', $pet->id)->count());

        $center = app(VaccinationNotificationCenterService::class);
        $stats = $center->getDashboardStats(true);
        $this->assertEquals(0, $stats['due_today']);
        $this->assertEquals(0, $stats['birthdays_today']);

        $prep = $center->prepareReminders(false);
        $this->assertEquals(0, $prep['checked_due_today']);
        $this->assertEquals(0, $prep['checked_birthdays']);

        // Envio manual de lembrete antigo também fica bloqueado
        $sendResp = $this->actingAs($this->admin)->post(route('vaccination-reminders.send', $pendingReminder));
        $sendResp->assertRedirect(route('vaccination-reminders.index'));
        $sendResp->assertSessionHas('warning');

        // Campanha de aniversário via comando Artisan ignora pet inativo
        Artisan::call('birthday:process');
        $this->assertDatabaseMissing('communication_queue', ['pet_id' => $pet->id]);

        // Reativação restaura ficha
        $this->actingAs($this->admin)->post(route('pets.reactivate', $pet))
            ->assertRedirect(route('pets.show', $pet));
        $pet->refresh();
        $this->assertTrue($pet->is_active);
        $this->assertFalse($pet->notifications_disabled);
    }

    public function test_creating_death_record_directly_deactivates_pet_and_disables_notifications(): void
    {
        [$pet] = $this->createPetWithTutor();

        PetDeathRecord::create([
            'pet_id' => $pet->id,
            'death_date' => today()->toDateString(),
            'cause' => 'Insuficiência cardíaca',
            'registered_by' => $this->admin->id,
        ]);

        $pet->refresh();
        $this->assertFalse($pet->is_active);
        $this->assertTrue($pet->notifications_disabled);
        $this->assertEquals('falecimento', $pet->inactivation_reason);
    }

    public function test_vaccinations_dewormers_and_antiparasitics_can_be_edited_and_deleted(): void
    {
        [$pet] = $this->createPetWithTutor();

        $vaccine = Vaccination::create([
            'pet_id' => $pet->id,
            'record_type' => Vaccination::TYPE_VACCINE,
            'vaccine' => 'V8',
            'date' => today()->toDateString(),
            'status' => Vaccination::STATUS_APPLIED,
            'vet_id' => $this->admin->id,
            'branch_id' => $this->branch->id,
        ]);

        $dewormer = Vaccination::create([
            'pet_id' => $pet->id,
            'record_type' => Vaccination::TYPE_DEWORMER,
            'vaccine' => 'Drontal Plus',
            'date' => today()->toDateString(),
            'status' => Vaccination::STATUS_APPLIED,
            'vet_id' => $this->admin->id,
            'branch_id' => $this->branch->id,
        ]);

        $antiparasitic = Vaccination::create([
            'pet_id' => $pet->id,
            'record_type' => Vaccination::TYPE_ANTIPARASITIC,
            'vaccine' => 'Simparic',
            'date' => today()->toDateString(),
            'status' => Vaccination::STATUS_APPLIED,
            'vet_id' => $this->admin->id,
            'branch_id' => $this->branch->id,
        ]);

        // Listagem, detalhe e ficha do pet exibem botões de Editar e Excluir
        $this->actingAs($this->admin)->get(route('vaccinations.index'))
            ->assertOk()
            ->assertSee(route('vaccinations.edit', $vaccine), false)
            ->assertSee(route('vaccinations.destroy', $vaccine), false);

        $this->actingAs($this->admin)->get(route('vaccinations.show', $dewormer))
            ->assertOk()
            ->assertSee('Excluir')
            ->assertSee('Editar');

        $this->actingAs($this->admin)->get(route('pets.show', $pet))
            ->assertOk()
            ->assertSee(route('vaccinations.destroy', $antiparasitic), false);

        // Excluir cada tipo com sucesso
        foreach ([$vaccine, $dewormer, $antiparasitic] as $item) {
            $this->actingAs($this->admin)
                ->delete(route('vaccinations.destroy', $item))
                ->assertRedirect();
            $this->assertDatabaseMissing('vaccinations', ['id' => $item->id]);
        }
    }

    public function test_vaccination_status_can_be_manually_edited_between_realizada_avisado_and_atrasada(): void
    {
        [$pet] = $this->createPetWithTutor();

        $vac = Vaccination::create([
            'pet_id' => $pet->id,
            'record_type' => Vaccination::TYPE_VACCINE,
            'vaccine' => 'Antirrábica',
            'date' => today()->toDateString(),
            'next_date' => today()->addYear()->toDateString(),
            'status' => Vaccination::STATUS_APPLIED,
            'vet_id' => $this->admin->id,
            'branch_id' => $this->branch->id,
        ]);

        $this->assertEquals('Realizada', $vac->status_label);

        // Alterar de Realizada -> Avisado via rota rápida PATCH
        $this->actingAs($this->admin)
            ->patch(route('vaccinations.update-status', $vac), ['manual_status' => 'avisado'])
            ->assertRedirect();

        $vac->refresh();
        $this->assertEquals('avisado', $vac->manual_status);
        $this->assertEquals('Avisado', $vac->status_label);
        $this->assertNotNull($vac->last_contact_at);

        // Alterar de Avisado -> Atrasada via rota rápida PATCH
        $this->actingAs($this->admin)
            ->patch(route('vaccinations.update-status', $vac), ['manual_status' => 'atrasada'])
            ->assertRedirect();

        $vac->refresh();
        $this->assertEquals('atrasada', $vac->manual_status);
        $this->assertEquals('Atrasada', $vac->status_label);
        $this->assertTrue($vac->is_overdue);

        // Alterar de Atrasada -> Realizada via formulário completo PUT
        $this->actingAs($this->admin)
            ->put(route('vaccinations.update', $vac), [
                'record_type' => Vaccination::TYPE_VACCINE,
                'vaccine' => 'Antirrábica',
                'manual_status' => 'realizada',
                'date' => today()->toDateString(),
                'next_date' => today()->addYear()->toDateString(),
                'vet_id' => $this->admin->id,
            ])
            ->assertRedirect();

        $vac->refresh();
        $this->assertEquals('realizada', $vac->manual_status);
        $this->assertEquals('Realizada', $vac->status_label);
    }

    public function test_pet_and_weight_records_support_and_display_three_decimal_places(): void
    {
        [$pet, $tutor] = $this->createPetWithTutor(['weight' => 0.250]);

        // Persiste 0,250 kg com vírgula via PetController::update
        $this->actingAs($this->admin)->put(route('pets.update', $pet), [
            'name' => 'Pipoca',
            'species' => 'canine',
            'gender' => 'female',
            'weight' => '0,250',
        ])->assertRedirect(route('pets.index'));

        $pet->refresh();
        $this->assertEquals('0.250', $pet->weight);
        $this->assertEquals('0,250 kg', $pet->formatted_weight);

        // Exibe 0,250 kg na ficha do pet e na impressão
        $this->actingAs($this->admin)->get(route('pets.show', $pet))
            ->assertOk()
            ->assertSee('0,250 kg');

        $this->actingAs($this->admin)->get(route('pets.print', $pet))
            ->assertOk()
            ->assertSee('0,250 kg');

        // WeightRecord também preserva 3 casas decimais (ex.: 0,255 kg)
        $this->actingAs($this->admin)->post(route('weight-records.store'), [
            'pet_id' => $pet->id,
            'weight' => '0,255',
            'measurement_date' => today()->toDateString(),
        ])->assertRedirect();

        $wr = WeightRecord::where('pet_id', $pet->id)->latest('id')->firstOrFail();
        $this->assertEquals('0.255', $wr->weight);

        $this->actingAs($this->admin)->get(route('weight-records.show', $wr))
            ->assertOk()
            ->assertSee('0,255 kg');
    }

    public function test_prescription_print_does_not_render_qr_code_and_formats_weight_with_three_decimals(): void
    {
        [$pet, $tutor] = $this->createPetWithTutor(['weight' => 0.250]);

        $prescription = Prescription::create([
            'pet_id' => $pet->id,
            'tutor_id' => $tutor->id,
            'vet_id' => $this->admin->id,
            'prescription_date' => today()->toDateString(),
            'medication' => 'Amoxicilina 50mg',
            'dosage' => '1',
            'unit' => 'ml',
            'frequency' => '12/12h',
            'duration' => '7 dias',
            'verification_hash' => hash('sha256', 'rx-test-hash'),
            'branch_id' => $this->branch->id,
        ]);

        $response = $this->actingAs($this->admin)->get(route('prescriptions.print', $prescription));

        $response->assertOk()
            ->assertSee('Amoxicilina 50mg')
            ->assertSee('0,250 kg')
            ->assertDontSee('Verificação digital')
            ->assertDontSee('Documento sujeito à assinatura e carimbo do profissional responsável.')
            ->assertDontSee('<svg', false);
    }
}
