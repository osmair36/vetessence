<?php

namespace Tests\Feature;

use App\Livewire\ProductForm;
use App\Models\Branch;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Role;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use App\Models\VaccinationReminder;
use App\Services\ApplicationScheduleService;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductDoseScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $vet;
    protected Branch $branch;
    protected Tutor $tutor;
    protected Pet $pet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Clínica Veterinária Amigo Bicho',
            'slug' => 'matriz',
            'is_active' => true,
            'is_main' => true,
        ]);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'super-admin', 'guard_name' => 'web']);
        $vetRole = Role::firstOrCreate(['slug' => 'veterinario'], ['name' => 'veterinario', 'guard_name' => 'web']);

        $this->admin = User::factory()->create([
            'name' => 'Super Administrador',
            'email' => 'super@vet.com',
            'role_id' => $superRole->id,
            'branch_id' => $this->branch->id,
            'is_veterinarian' => true,
            'can_login' => true,
            'is_active' => true,
        ]);
        $this->admin->assignRole('super-admin');

        $this->vet = User::factory()->create([
            'name' => 'Dra. Danieli Cristiane Martins Hafemann',
            'email' => 'danieli@vet.com',
            'role_id' => $vetRole->id,
            'branch_id' => $this->branch->id,
            'crmv' => 'CRMV-PR 10554',
            'is_veterinarian' => true,
            'can_login' => false,
            'is_active' => true,
        ]);
        $this->vet->assignRole('veterinario');

        $this->tutor = Tutor::create([
            'name' => 'Carlos Tutor',
            'phone' => '(44) 99988-7766',
            'whatsapp_opt_in' => true,
            'notify_whatsapp' => true,
        ]);

        $this->pet = Pet::create([
            'name' => 'Rex',
            'species' => 'Canino',
            'breed' => 'SRD',
            'gender' => 'male',
            'birth_date' => today()->subMonths(6)->toDateString(),
            'is_active' => true,
        ]);
        $this->pet->tutors()->attach($this->tutor->id);

        $this->actingAs($this->admin);
        ApplicationScheduleService::clearSchemaCache();
    }

    public function test_pillar_1_product_form_and_controller_save_dose_schedule_modes_with_only_name_required(): void
    {
        // 1. Livewire ProductForm cria medicamento de 3 doses (série fixa) a cada 7 dias
        Livewire::test(ProductForm::class)
            ->set('name', 'Antibiótico Triplo 3 Doses')
            ->set('product_type', 'medication')
            ->set('dose_schedule_mode', Product::SCHEDULE_FIXED_SERIES)
            ->set('total_doses', '3')
            ->set('reapplication_interval', '7')
            ->set('reapplication_unit', 'days')
            ->set('auto_schedule_remaining_doses', true)
            ->call('save')
            ->assertHasNoErrors();

        $med = Product::where('name', 'Antibiótico Triplo 3 Doses')->firstOrFail();
        $this->assertEquals(Product::SCHEDULE_FIXED_SERIES, $med->dose_schedule_mode);
        $this->assertEquals(3, $med->total_doses);
        $this->assertEquals(7, $med->reapplication_interval);
        $this->assertEquals('days', $med->reapplication_unit);
        $this->assertTrue($med->auto_schedule_remaining_doses);
        $this->assertStringContainsString('3 doses', (string) $med->dose_schedule_summary);

        // 2. ProductController cria vacina de 3 doses + reforço anual (12 meses)
        $resp = $this->postJson(route('products.store'), [
            'name' => 'Vacina Especial 3D + Anual',
            'product_type' => 'vaccine',
            'dose_schedule_mode' => Product::SCHEDULE_SERIES_THEN_BOOSTER,
            'total_doses' => 3,
            'reapplication_interval' => 21,
            'reapplication_unit' => 'days',
            'booster_interval_value' => 12,
            'booster_interval_unit' => 'months',
            'auto_schedule_remaining_doses' => true,
        ]);
        $resp->assertStatus(201);

        $vac = Product::where('name', 'Vacina Especial 3D + Anual')->firstOrFail();
        $this->assertEquals(Product::SCHEDULE_SERIES_THEN_BOOSTER, $vac->resolved_schedule_mode);
        $this->assertEquals(12, $vac->booster_interval_value);
        $this->assertEquals('months', $vac->booster_interval_unit);
        $this->assertStringContainsString('reforço a cada 12 meses', (string) $vac->dose_schedule_summary);

        // 3. Apenas nome continua obrigatório (todos os campos de dose são opcionais)
        $this->postJson(route('products.store'), [
            'name' => 'Produto Simples Sem Esquema',
        ])->assertStatus(201);

        $simple = Product::where('name', 'Produto Simples Sem Esquema')->firstOrFail();
        $this->assertNull($simple->resolved_schedule_mode);
        $this->assertNull($simple->dose_schedule_summary);
    }

    public function test_pillar_3_projection_engine_returns_full_series_and_recognizes_single_and_completed_series(): void
    {
        $med3 = Product::create([
            'name' => 'Medicamento Série 3 Doses',
            'product_type' => 'medication',
            'dose_schedule_mode' => Product::SCHEDULE_FIXED_SERIES,
            'total_doses' => 3,
            'reapplication_interval' => 7,
            'reapplication_unit' => 'days',
            'auto_schedule_remaining_doses' => true,
            'is_active' => true,
        ]);

        // Dose 1 em 2026-12-10 → projeta Dose 2 (17/12) e Dose 3 (24/12)
        $calcResp = $this->postJson(route('application-schedule.calculate'), [
            'application_date' => '2026-12-10',
            'product_id' => $med3->id,
            'pet_id' => $this->pet->id,
            'context' => 'vaccination',
        ]);
        $calcResp->assertOk();
        $calcResp->assertJsonPath('calculated', true);
        $calcResp->assertJsonPath('next_date', '2026-12-17');
        $calcResp->assertJsonPath('projection.has_series', true);
        $calcResp->assertJsonPath('projection.auto_schedule', true);
        $calcResp->assertJsonPath('projection.total_doses', 3);
        $calcResp->assertJsonPath('projection.current_dose_number', 1);
        $calcResp->assertJsonPath('projection.remaining_doses', 2);
        $calcResp->assertJsonPath('projection.suggested_dose_label', '1ª dose (1/3)');
        $calcResp->assertJsonPath('projection.suggested_record_type', 'medication');

        $projected = $calcResp->json('projection.projected_dates');
        $this->assertCount(3, $projected);
        $this->assertEquals('2026-12-10', $projected[0]['date']);
        $this->assertEquals('2026-12-17', $projected[1]['date']);
        $this->assertEquals('2026-12-24', $projected[2]['date']);

        // Na 3ª dose explícita de uma série fixa de 3 doses → esquema concluído (sem nova data)
        $lastResp = $this->postJson(route('application-schedule.calculate'), [
            'application_date' => '2026-12-24',
            'product_id' => $med3->id,
            'pet_id' => $this->pet->id,
            'dose' => '3ª dose (3/3)',
            'context' => 'vaccination',
        ]);
        $lastResp->assertOk();
        $lastResp->assertJsonPath('calculated', false);
        $lastResp->assertJsonPath('series_completed', true);
        $lastResp->assertJsonPath('remaining_doses', 0);

        // Produto de dose única → sem reaplicação obrigatória
        $singleProd = Product::create([
            'name' => 'Aplicação Única Spot',
            'product_type' => 'medication',
            'dose_schedule_mode' => Product::SCHEDULE_SINGLE,
            'total_doses' => 1,
            'is_active' => true,
        ]);

        $singleResp = $this->postJson(route('application-schedule.calculate'), [
            'application_date' => '2026-12-10',
            'product_id' => $singleProd->id,
            'pet_id' => $this->pet->id,
        ]);
        $singleResp->assertOk();
        $singleResp->assertJsonPath('calculated', false);
        $singleResp->assertJsonPath('series_completed', true);
        $singleResp->assertJsonPath('projection.suggested_dose_label', 'Dose única');
    }

    public function test_pillars_2_4_5_6_end_to_end_3_dose_medication_series_notifications_isolation_and_cascade_confirm(): void
    {
        $med = Product::create([
            'name' => 'Cefovecina Protocolo 3D',
            'product_type' => 'medication',
            'dose_schedule_mode' => Product::SCHEDULE_FIXED_SERIES,
            'total_doses' => 3,
            'reapplication_interval' => 14,
            'reapplication_unit' => 'days',
            'auto_schedule_remaining_doses' => true,
            'stock' => 10,
            'is_active' => true,
        ]);

        $d1 = today()->subDays(14)->toDateString(); // Dose 1 aplicada há 14 dias
        $d2 = today()->toDateString();              // Dose 2 prevista para HOJE
        $d3 = today()->addDays(14)->toDateString(); // Dose 3 prevista para daqui a 14 dias

        // 1. Lança série de 3 doses como Medicamento / Aplicação (1ª já aplicada + 2 futuras)
        $storeResp = $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'record_type' => Vaccination::TYPE_MEDICATION,
            'product_id' => $med->id,
            'vaccine' => $med->name,
            'dose' => '1ª dose (1/3)',
            'date' => $d1,
            'vet_id' => $this->vet->id,
            'schedule_future' => '1',
            'first_already_applied' => '1',
            'interval_value' => 14,
            'interval_unit' => 'days',
            'future_count' => 2,
        ]);
        $storeResp->assertRedirect();

        $all = Vaccination::where('pet_id', $this->pet->id)->orderBy('sequence_number')->get();
        $this->assertCount(3, $all);

        [$dose1, $dose2, $dose3] = [$all[0], $all[1], $all[2]];

        // Verifica estrutura das 3 doses + anti-duplicação na Dose 1
        $this->assertEquals(Vaccination::TYPE_MEDICATION, $dose1->record_type);
        $this->assertEquals(Vaccination::STATUS_APPLIED, $dose1->status);
        $this->assertEquals(Vaccination::FOLLOWUP_COMPLETED, $dose1->followup_status);
        $this->assertEquals('1ª dose (1/3)', $dose1->dose);

        $this->assertEquals(Vaccination::STATUS_SCHEDULED, $dose2->status);
        $this->assertEquals(Vaccination::FOLLOWUP_PENDING, $dose2->followup_status);
        $this->assertEquals($d2, $dose2->scheduled_date->toDateString());
        $this->assertEquals('2ª dose (2/3)', $dose2->dose);

        $this->assertEquals(Vaccination::STATUS_SCHEDULED, $dose3->status);
        $this->assertEquals(Vaccination::FOLLOWUP_PENDING, $dose3->followup_status);
        $this->assertEquals($d3, $dose3->scheduled_date->toDateString());
        $this->assertNull($dose3->next_date); // Última dose tem next_date = NULL!
        $this->assertEquals('3ª dose (3/3)', $dose3->dose);

        // Estoque baixado SOMENTE 1 vez (1ª dose aplicada; doses planejadas não baixam estoque ainda)
        $this->assertEquals(9, (int) $med->fresh()->stock);

        // 2. Isolamento rigoroso da Carteira de Vacinação: Medicamento NUNCA aparece na carteira!
        $cardResp = $this->get(route('pets.vaccinations.card.print', $this->pet));
        $cardResp->assertOk();
        $cardResp->assertDontSee('Cefovecina Protocolo 3D');

        // 3. Central de Notificações e Dashboard enxergam Dose 2 (hoje) sem duplicar Dose 1, e adaptam mensagem para Medicamento!
        $center = app(VaccinationNotificationCenterService::class);
        $stats = $center->getDashboardStats(true);
        $this->assertEquals(1, $stats['due_today']);
        $this->assertEquals(1, $stats['next_30_days']); // Dose 3 (em +14 dias com next_date=NULL) É ENXERGADA!

        $todayItems = $center->getTodayVaccinations();
        $this->assertCount(1, $todayItems);
        $this->assertEquals($dose2->id, $todayItems->first()->id);

        $prepToday = $center->prepareReminders(false, Carbon::today());
        $this->assertEquals(1, $prepToday['checked_due_today']);
        $this->assertEquals(1, $prepToday['prepared']);

        $rem2 = VaccinationReminder::where('vaccination_id', $dose2->id)->firstOrFail();
        $this->assertStringContainsString('💊 Medicamento:', $rem2->message_body);
        $this->assertStringContainsString('2ª dose (2/3)', $rem2->message_body);
        $this->assertStringNotContainsString('💉 Vacina:', $rem2->message_body);
        $this->assertEquals(0, VaccinationReminder::where('vaccination_id', $dose1->id)->count());

        // 4. Confirmar Dose 2 com 3 dias de atraso e shift_subsequent=1 → recalcula Dose 3 em +3 dias!
        $appliedD2 = today()->addDays(3)->toDateString();
        $expectedNewD3 = today()->addDays(17)->toDateString();

        $this->post(route('vaccinations.confirm', $dose2), [
            'application_date' => $appliedD2,
            'vet_id' => $this->vet->id,
            'shift_subsequent' => '1',
        ])->assertRedirect();

        $dose2->refresh();
        $dose3->refresh();

        $this->assertEquals(Vaccination::STATUS_APPLIED, $dose2->status);
        $this->assertEquals($appliedD2, $dose2->date->toDateString());
        $this->assertEquals(Vaccination::FOLLOWUP_COMPLETED, $dose2->followup_status);
        $this->assertEquals($expectedNewD3, $dose2->next_date->toDateString());
        $this->assertEquals($expectedNewD3, $dose3->scheduled_date->toDateString());
        $this->assertEquals(8, (int) $med->fresh()->stock); // 2ª baixa de estoque

        // 5. Preparar lembretes no dia da ÚLTIMA dose (Dose 3, com next_date = NULL!) → prepara lembrete com sucesso!
        $prepD3 = $center->prepareReminders(false, Carbon::parse($expectedNewD3));
        $this->assertEquals(1, $prepD3['checked_due_today']);
        $rem3 = VaccinationReminder::where('vaccination_id', $dose3->id)->firstOrFail();
        $this->assertStringContainsString('3ª dose (3/3)', $rem3->message_body);

        // 6. Confirmar Dose 3 (última dose de série fixa) → encerra série sem próxima data nem alerta falso!
        $this->post(route('vaccinations.confirm', $dose3), [
            'application_date' => $expectedNewD3,
            'vet_id' => $this->vet->id,
        ])->assertRedirect();

        $dose3->refresh();
        $this->assertEquals(Vaccination::STATUS_APPLIED, $dose3->status);
        $this->assertNull($dose3->next_date);
        $this->assertEquals(Vaccination::FOLLOWUP_COMPLETED, $dose3->followup_status);
        $this->assertEquals(7, (int) $med->fresh()->stock); // 3ª baixa de estoque
    }

    public function test_pillar_6_confirming_last_dose_of_series_then_booster_schedules_post_series_booster(): void
    {
        $vacProd = Product::create([
            'name' => 'Polivalente Série + Anual',
            'product_type' => 'vaccine',
            'dose_schedule_mode' => Product::SCHEDULE_SERIES_THEN_BOOSTER,
            'total_doses' => 2,
            'reapplication_interval' => 21,
            'reapplication_unit' => 'days',
            'booster_interval_value' => 12,
            'booster_interval_unit' => 'months',
            'auto_schedule_remaining_doses' => true,
            'stock' => 5,
            'is_active' => true,
        ]);

        $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'record_type' => Vaccination::TYPE_VACCINE,
            'product_id' => $vacProd->id,
            'vaccine' => $vacProd->name,
            'date' => '2026-11-01',
            'vet_id' => $this->vet->id,
            'schedule_future' => '1',
            'first_already_applied' => '1',
            'interval_value' => 21,
            'interval_unit' => 'days',
            'future_count' => 1,
        ])->assertRedirect();

        $dose2 = Vaccination::where('pet_id', $this->pet->id)
            ->where('status', Vaccination::STATUS_SCHEDULED)
            ->firstOrFail();

        $this->post(route('vaccinations.confirm', $dose2), [
            'application_date' => '2026-11-22',
            'vet_id' => $this->vet->id,
        ])->assertRedirect();

        $dose2->refresh();
        $this->assertEquals(Vaccination::STATUS_APPLIED, $dose2->status);
        $this->assertEquals('2027-11-22', $dose2->next_date->toDateString());
        $this->assertEquals(Vaccination::FOLLOWUP_PENDING, $dose2->followup_status);
    }
}
