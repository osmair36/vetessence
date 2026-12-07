<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ParasiteControl;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Role;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class UnifiedPreventiveModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected User $vet;
    protected Branch $branch;
    protected Tutor $tutor;
    protected Pet $pet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Amigo Bicho - Matriz',
            'slug' => 'amigo-bicho-matriz',
            'is_active' => true,
        ]);

        $vetRole = Role::firstOrCreate(
            ['slug' => 'veterinario'],
            ['name' => 'veterinario', 'guard_name' => 'web']
        );
        $adminRole = Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'super-admin', 'guard_name' => 'web']
        );

        $this->user = User::factory()->create([
            'name' => 'Admin Teste',
            'branch_id' => $this->branch->id,
            'role_id' => $adminRole->id,
            'is_active' => true,
            'is_veterinarian' => true,
        ]);
        $this->user->assignRole('super-admin');

        $this->vet = User::factory()->create([
            'name' => 'Dr. Carlos Vet',
            'crmv' => 'PR-99887',
            'branch_id' => $this->branch->id,
            'role_id' => $vetRole->id,
            'is_active' => true,
            'is_veterinarian' => true,
        ]);
        $this->vet->assignRole('veterinario');

        $this->tutor = Tutor::create([
            'name' => 'Maria Tutora',
            'cpf' => '123.456.789-00',
            'phone' => '(44) 99988-7766',
            'whatsapp_opt_in' => true,
            'notify_whatsapp' => true,
        ]);

        $this->pet = Pet::create([
            'name' => 'Thor',
            'species' => 'canino',
            'breed' => 'Golden Retriever',
            'gender' => 'male',
            'birth_date' => now()->subMonths(12)->toDateString(),
            'weight' => 28.5,
            'is_active' => true,
        ]);
        $this->pet->tutors()->attach($this->tutor->id, ['is_primary' => true]);

        $this->actingAs($this->user);
    }

    public function test_unified_creation_requires_explicit_classification_and_saves_all_three_types(): void
    {
        // 1. Classificação obrigatória: recusar registro sem record_type
        $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'vaccine' => 'Drontal Plus',
            'date' => today()->toDateString(),
            'vet_id' => $this->vet->id,
        ])->assertSessionHasErrors('record_type');

        $product = Product::create([
            'name' => 'Simparic 40mg',
            'sku' => 'SIMP-40',
            'cost_price' => 40,
            'sale_price' => 85,
            'stock' => 10,
            'active_ingredient' => 'Sarolaner',
            'is_active' => true,
        ]);

        // 2. Vacina
        $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'record_type' => Vaccination::TYPE_VACCINE,
            'vaccine' => 'V10 Polivalente',
            'date' => today()->toDateString(),
            'next_date' => today()->addYear()->toDateString(),
            'laboratory' => 'ZOETIS',
            'batch' => 'LOTE-V10',
            'dose' => 'Reforço anual',
            'vet_id' => $this->vet->id,
        ])->assertRedirect(route('vaccinations.index'));

        // 3. Vermífugo
        $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'record_type' => Vaccination::TYPE_DEWORMER,
            'parasite_subtype' => 'intestinal',
            'vaccine' => 'Drontal Plus',
            'active_ingredient' => 'Praziquantel + Pirantel + Febantel',
            'date' => today()->toDateString(),
            'next_date' => today()->addDays(90)->toDateString(),
            'dose' => '1 comprimido',
            'batch' => 'DRONT-01',
            'vet_id' => $this->vet->id,
        ])->assertRedirect(route('vaccinations.index'));

        // 4. Antiparasitário vinculado a produto (com baixa de estoque em aplicação realizada)
        $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'record_type' => Vaccination::TYPE_ANTIPARASITIC,
            'parasite_subtype' => 'combination',
            'product_id' => $product->id,
            'vaccine' => 'Simparic 40mg',
            'active_ingredient' => 'Sarolaner',
            'date' => today()->toDateString(),
            'next_date' => today()->addDays(35)->toDateString(),
            'dose' => '1 comprimido mastigável',
            'batch' => 'SIMP-99',
            'vet_id' => $this->vet->id,
        ])->assertRedirect(route('vaccinations.index'));

        $this->assertEquals(3, Vaccination::where('pet_id', $this->pet->id)->count());

        // 5. Listagem unificada e filtros por classificação
        $all = $this->get(route('vaccinations.index'));
        $all->assertOk();
        $all->assertSee('V10 Polivalente');
        $all->assertSee('Drontal Plus');
        $all->assertSee('Simparic 40mg');

        $onlyDewormers = $this->get(route('vaccinations.index', ['record_type' => 'dewormer']));
        $onlyDewormers->assertOk();
        $onlyDewormers->assertSee('Drontal Plus');
        $onlyDewormers->assertDontSee('V10 Polivalente');
        $onlyDewormers->assertDontSee('SIMP-99');
        $filteredItems = $onlyDewormers->viewData('vaccinations');
        $this->assertCount(1, $filteredItems);
        $this->assertSame('Drontal Plus', $filteredItems->first()->vaccine);
        $this->assertSame(Vaccination::TYPE_DEWORMER, $filteredItems->first()->record_type);

        // 6. Carteira e Certificado de Vacinação exibem SOMENTE vacinas (nunca vermífugo nem antiparasitário!)
        $card = $this->get(route('pets.vaccinations.card.print', $this->pet));
        $card->assertOk();
        $card->assertSee('V10 Polivalente');
        $card->assertDontSee('Drontal Plus');
        $card->assertDontSee('Simparic 40mg');

        $certPdf = $this->get(route('vaccinations.certificate', $this->pet));
        $certPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $certPdf->headers->get('content-type'));

        // 7. Histórico Preventivo Unificado e Relatório Geral exibem todas as 3 categorias identificadas
        $historyPrint = $this->get(route('pets.preventive.print', $this->pet));
        $historyPrint->assertOk();
        $historyPrint->assertSee('V10 Polivalente');
        $historyPrint->assertSee('Drontal Plus');
        $historyPrint->assertSee('Simparic 40mg');
        $historyPrint->assertSee('Vermífugo');
        $historyPrint->assertSee('Antiparasitário');

        $reportPrint = $this->get(route('vaccinations.report.print'));
        $reportPrint->assertOk();
        $reportPrint->assertSee('V10 Polivalente');
        $reportPrint->assertSee('Drontal Plus');
        $reportPrint->assertSee('Simparic 40mg');

        // 8. Ficha do animal centralizada (sem card independente de controle parasitário)
        $petShow = $this->get(route('pets.show', $this->pet));
        $petShow->assertOk();
        $petShow->assertSee('Vacinas, Vermífugos e Antiparasitários');
        $petShow->assertSee('V10 Polivalente');
        $petShow->assertSee('Drontal Plus');
        $petShow->assertSee('Simparic 40mg');
    }

    public function test_unified_recurring_series_scheduling_confirmation_reschedule_cancel_and_anti_duplication(): void
    {
        // 1. Criar série: 1ª realizada + 3 planejadas a cada 90 dias
        $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'record_type' => Vaccination::TYPE_DEWORMER,
            'parasite_subtype' => 'intestinal',
            'vaccine' => 'Drontal Plus',
            'active_ingredient' => 'Praziquantel',
            'date' => '2026-12-01',
            'vet_id' => $this->vet->id,
            'schedule_future' => '1',
            'interval_value' => 90,
            'interval_unit' => 'days',
            'future_count' => 3,
            'first_already_applied' => '1',
            'return_to' => 'pet',
        ])->assertRedirect(route('pets.show', $this->pet) . '#card-vacinas');

        $applied = Vaccination::where('pet_id', $this->pet->id)->where('status', Vaccination::STATUS_APPLIED)->get();
        $scheduled = Vaccination::where('pet_id', $this->pet->id)
            ->where('status', Vaccination::STATUS_SCHEDULED)
            ->orderBy('sequence_number')
            ->get();

        $this->assertCount(1, $applied);
        $this->assertCount(3, $scheduled);
        $this->assertEquals(4, $scheduled[0]->sequence_total);
        $this->assertEquals('2027-03-01', $scheduled[0]->scheduled_date->format('Y-m-d'));
        $this->assertNull($scheduled[0]->date);

        // 2. Prevenção de duplicidade: tentar agendar exatamente a mesma data futura não duplica
        $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'record_type' => Vaccination::TYPE_DEWORMER,
            'vaccine' => 'Drontal Plus',
            'date' => '2027-03-01',
            'schedule_future' => '1',
            'interval_value' => 90,
            'interval_unit' => 'days',
            'future_count' => 1,
            'first_already_applied' => '0',
        ])->assertRedirect(route('vaccinations.index'));

        $this->assertEquals(3, Vaccination::where('pet_id', $this->pet->id)->where('status', Vaccination::STATUS_SCHEDULED)->count());

        // 3. Reagendar 1ª planejada deslocando as próximas (+10 dias) sem alterar a 1ª já realizada
        $this->post(route('vaccinations.reschedule', $scheduled[0]), [
            'scheduled_date' => '2027-03-11',
            'shift_subsequent' => '1',
        ])->assertRedirect();

        $scheduled[0]->refresh();
        $scheduled[1]->refresh();
        $applied[0]->refresh();
        $this->assertEquals('2027-03-11', $scheduled[0]->scheduled_date->format('Y-m-d'));
        $this->assertEquals('2027-06-09', $scheduled[1]->scheduled_date->format('Y-m-d'));
        $this->assertEquals('2026-12-01', $applied[0]->date->format('Y-m-d')); // anterior preservada!

        // 4. Confirmar aplicação da 1ª planejada
        $this->post(route('vaccinations.confirm', $scheduled[0]), [
            'application_date' => '2027-03-12',
            'vet_id' => $this->vet->id,
            'batch' => 'LOTE-CONF',
        ])->assertRedirect();

        $scheduled[0]->refresh();
        $this->assertEquals(Vaccination::STATUS_APPLIED, $scheduled[0]->status);
        $this->assertEquals('2027-03-12', $scheduled[0]->date->format('Y-m-d'));
        $this->assertNotNull($scheduled[0]->completed_at);

        // 5. Cancelar 3ª planejada preservando histórico
        $this->post(route('vaccinations.cancel', $scheduled[2]), [
            'cancellation_reason' => 'Troca de protocolo veterinário',
        ])->assertRedirect();

        $scheduled[2]->refresh();
        $this->assertEquals(Vaccination::STATUS_CANCELLED, $scheduled[2]->status);
        $this->assertEquals('Troca de protocolo veterinário', $scheduled[2]->cancellation_reason);

        // 6. Aplicação planejada/cancelada de vacina NÃO aparece em Carteira de Vacinação
        Vaccination::create([
            'pet_id' => $this->pet->id,
            'record_type' => Vaccination::TYPE_VACCINE,
            'vaccine' => 'Raiva Futura Planejada',
            'scheduled_date' => today()->addDays(15)->toDateString(),
            'status' => Vaccination::STATUS_SCHEDULED,
        ]);

        $card = $this->get(route('pets.vaccinations.card.print', $this->pet));
        $card->assertOk();
        $card->assertDontSee('Raiva Futura Planejada');
        $card->assertDontSee('Drontal Plus');
    }

    public function test_whatsapp_messages_respect_record_type_classification(): void
    {
        $service = app(VaccinationNotificationCenterService::class);

        $dewormer = Vaccination::create([
            'pet_id' => $this->pet->id,
            'record_type' => Vaccination::TYPE_DEWORMER,
            'vaccine' => 'Drontal Plus',
            'date' => today()->subDays(90)->toDateString(),
            'next_date' => today()->toDateString(),
            'status' => Vaccination::STATUS_APPLIED,
            'followup_status' => Vaccination::FOLLOWUP_PENDING,
        ]);

        $anti = Vaccination::create([
            'pet_id' => $this->pet->id,
            'record_type' => Vaccination::TYPE_ANTIPARASITIC,
            'vaccine' => 'NexGard',
            'date' => today()->subDays(30)->toDateString(),
            'next_date' => today()->toDateString(),
            'status' => Vaccination::STATUS_APPLIED,
            'followup_status' => Vaccination::FOLLOWUP_PENDING,
        ]);

        $msgDew = $service->renderMessage($dewormer, $this->tutor, 'due_today');
        $this->assertTrue($msgDew['ok']);
        $this->assertStringContainsString('Vermífugo: Drontal Plus', $msgDew['message']);
        $this->assertStringContainsString('vermifugação', $msgDew['message']);
        $this->assertStringNotContainsString('Vacina: Drontal Plus', $msgDew['message']);

        $msgAnti = $service->renderMessage($anti, $this->tutor, 'due_today');
        $this->assertTrue($msgAnti['ok']);
        $this->assertStringContainsString('Antiparasitário: NexGard', $msgAnti['message']);
        $this->assertStringNotContainsString('Vacina: NexGard', $msgAnti['message']);
    }

    public function test_idempotent_migration_and_legacy_classification_commands_preserve_all_data(): void
    {
        // Criar registro em parasite_controls com série e observações
        $pc = ParasiteControl::create([
            'pet_id' => $this->pet->id,
            'product_name' => 'Simparic 20mg',
            'active_ingredient' => 'Sarolaner',
            'type' => 'combination',
            'application_date' => '2026-11-17',
            'next_due_date' => '2026-12-22',
            'dose' => '1 comprimido',
            'batch' => 'SIM-01',
            'vet_id' => $this->vet->id,
            'notes' => 'Prevenção mensal',
            'status' => ParasiteControl::STATUS_APPLIED,
            'schedule_group_id' => 'grp-001',
            'sequence_number' => 1,
            'sequence_total' => 3,
            'interval_days' => 35,
        ]);

        // 1. Dry-run não altera nada
        $this->assertSame(0, Artisan::call('preventive:migrate-parasite-controls', ['--dry-run' => true]));
        $this->assertEquals(0, Vaccination::whereNotNull('legacy_parasite_control_id')->count());

        // 2. Execução real migra preservando todos os campos e mantendo parasite_controls intacta
        $this->assertSame(0, Artisan::call('preventive:migrate-parasite-controls'));
        $this->assertEquals(1, ParasiteControl::count()); // tabela antiga preservada!
        $migrated = Vaccination::where('legacy_parasite_control_id', $pc->id)->firstOrFail();
        $this->assertEquals(Vaccination::TYPE_ANTIPARASITIC, $migrated->record_type);
        $this->assertEquals('combination', $migrated->parasite_subtype);
        $this->assertEquals('Simparic 20mg', $migrated->vaccine);
        $this->assertEquals('Sarolaner', $migrated->active_ingredient);
        $this->assertEquals('2026-11-17', $migrated->date->format('Y-m-d'));
        $this->assertEquals('2026-12-22', $migrated->next_date->format('Y-m-d'));
        $this->assertEquals('grp-001', $migrated->schedule_group_id);
        $this->assertEquals(1, $migrated->sequence_number);
        $this->assertEquals(3, $migrated->sequence_total);
        $this->assertEquals(35, $migrated->interval_days);

        // 3. Reexecução é 100% idempotente (zero duplicatas)
        $this->assertSame(0, Artisan::call('preventive:migrate-parasite-controls'));
        $this->assertEquals(1, Vaccination::where('legacy_parasite_control_id', $pc->id)->count());

        // 4. Comando auditável de classificação do legado SisVetW
        $legDew = Vaccination::create([
            'pet_id' => $this->pet->id,
            'vaccine' => 'VERMIFUGO',
            'sisvetw_cod_vac' => '011',
            'date' => '2025-01-10',
        ]);
        $legAnti = Vaccination::create([
            'pet_id' => $this->pet->id,
            'vaccine' => 'SIMPARIC',
            'sisvetw_cod_vac' => '024',
            'date' => '2025-02-10',
        ]);
        $legVac = Vaccination::create([
            'pet_id' => $this->pet->id,
            'vaccine' => 'V10 ADULTO',
            'sisvetw_cod_vac' => '003',
            'date' => '2025-03-10',
        ]);

        // Dry-run não modifica
        $this->assertSame(0, Artisan::call('preventive:classify-legacy', ['--dry-run' => true]));
        $this->assertEquals(Vaccination::TYPE_VACCINE, $legDew->fresh()->record_type);

        // Execução real classifica corretamente
        $this->assertSame(0, Artisan::call('preventive:classify-legacy'));
        $this->assertEquals(Vaccination::TYPE_DEWORMER, $legDew->fresh()->record_type);
        $this->assertEquals(Vaccination::TYPE_ANTIPARASITIC, $legAnti->fresh()->record_type);
        $this->assertEquals(Vaccination::TYPE_VACCINE, $legVac->fresh()->record_type);

        // Reexecução é 100% idempotente
        $this->assertSame(0, Artisan::call('preventive:classify-legacy'));
        $this->assertEquals(Vaccination::TYPE_DEWORMER, $legDew->fresh()->record_type);
    }

    public function test_navigation_removes_independent_parasite_menu_and_legacy_urls_redirect_safely(): void
    {
        // 1. Sidebar não exibe mais item independente "Controle Parasitário"
        $dash = $this->get(route('dashboard'));
        $dash->assertOk();
        $dash->assertSee(route('vaccinations.index'));
        $dash->assertDontSee('<p>Controle Parasitário</p>', false);

        // 2. Rotas antigas /parasite-controls redirecionam de forma segura para /vaccinations preservando contexto
        $this->get(route('parasite-controls.index', ['pet_id' => $this->pet->id]))
            ->assertRedirect(route('vaccinations.index', ['pet_id' => $this->pet->id]));

        $this->get(route('parasite-controls.create', ['pet_id' => $this->pet->id, 'return_to' => 'pet']))
            ->assertRedirect(route('vaccinations.create', [
                'pet_id' => $this->pet->id,
                'record_type' => Vaccination::TYPE_DEWORMER,
                'return_to' => 'pet',
            ]));

        // 3. Registro migrado redireciona /parasite-controls/{id} -> /vaccinations/{migrated_id}
        $pc = ParasiteControl::create([
            'pet_id' => $this->pet->id,
            'product_name' => 'Bravecto',
            'type' => 'flea',
            'application_date' => today()->toDateString(),
            'status' => ParasiteControl::STATUS_APPLIED,
        ]);
        Artisan::call('preventive:migrate-parasite-controls');
        $migrated = Vaccination::where('legacy_parasite_control_id', $pc->id)->firstOrFail();

        $this->get(route('parasite-controls.show', $pc))
            ->assertRedirect(route('vaccinations.show', ['vaccination' => $migrated->id]));
    }
}
