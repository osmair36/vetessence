<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ConsentForm;
use App\Models\ConsentTemplate;
use App\Models\LaboratoryOrder;
use App\Models\ParasiteControl;
use App\Models\Pet;
use App\Models\PetShopConsumption;
use App\Models\PetShopPackage;
use App\Models\PetShopSubscription;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\Service;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use App\Services\ConsentRenderService;
use App\Services\VetAvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VetEssenceEvolutionTest extends TestCase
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
            'name' => 'Clínica Amigo Bicho Matriz',
            'slug' => 'clinica-amigo-bicho-matriz',
            'address' => 'Rua das Flores',
            'number' => '123',
            'city' => 'Assis',
            'state' => 'SP',
            'phone' => '(18) 3322-1100',
            'cnpj' => '12.345.678/0001-99',
            'is_active' => true,
        ]);

        $superRole = \App\Models\Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'super-admin', 'guard_name' => 'web']
        );
        $vetRole = \App\Models\Role::firstOrCreate(
            ['slug' => 'veterinario'],
            ['name' => 'veterinario', 'guard_name' => 'web']
        );

        $this->admin = User::factory()->create([
            'name' => 'Admin Teste',
            'email' => 'admin.evo@vet.com',
            'branch_id' => $this->branch->id,
            'role_id' => $superRole->id,
            'is_active' => true,
            'is_veterinarian' => true,
            'crmv' => 'SP-99999',
        ]);
        $this->admin->assignRole('super-admin');

        $this->vet = User::factory()->create([
            'name' => 'Dr. Carlos Vet',
            'email' => 'vet.evo@vet.com',
            'branch_id' => $this->branch->id,
            'role_id' => $vetRole->id,
            'is_active' => true,
            'is_veterinarian' => true,
            'crmv' => 'SP-12345',
        ]);
        $this->vet->assignRole('veterinario');

        $this->tutor = Tutor::create([
            'name' => 'Maria Tutora',
            'cpf' => '52998224725',
            'phone' => '18999998888',
            'email' => 'maria@example.com',
            'whatsapp_opt_in' => true,
            'notify_whatsapp' => true,
        ]);

        $this->pet = Pet::create([
            'name' => 'Thor',
            'species' => 'canino',
            'breed' => 'Golden Retriever',
            'gender' => 'male',
            'birth_date' => now()->subMonths(8)->subDays(14)->toDateString(),
            'weight' => 24.5,
            'is_active' => true,
        ]);
        $this->pet->tutors()->attach($this->tutor->id, ['is_primary' => true]);

        $this->actingAs($this->admin);
    }

    // ===== ITEM 4.1: Desativação segura das 6 funcionalidades =====
    public function test_4_1_disabled_features_redirect_and_preserve_data(): void
    {
        $disabledRoutes = [
            route('pet-transports.index'),
            route('boardings.index'),
            route('pre-anesthetic-evaluations.index'),
            route('convenios.index'),
            route('convenio-claims.index'),
            route('staff-schedules.index'),
            route('staff-schedules.on-call-calendar'),
        ];

        foreach ($disabledRoutes as $url) {
            $this->get($url)->assertRedirect(route('dashboard'));
        }

        // Folgas continua acessível (movida para Configurações)
        $this->get(route('staff-schedules.time-off'))->assertOk();

        // Banho & Tosa real (grooming-board) continua 100% ativo
        $this->get(route('grooming-board.index'))->assertOk();

        // Fallback do Portal do Tutor (VetAvailabilityService) funciona mesmo sem staff_schedules
        $availability = app(VetAvailabilityService::class);
        $nextWeekday = now()->next('Wednesday')->toDateString();
        $this->assertTrue($availability->hasShiftOnDate($this->vet->id, $nextWeekday));
        $this->assertNotEmpty($availability->getSlotsForVet($this->vet->id, $nextWeekday));
    }

    // ===== ITEM 4.2: Permanecer na ficha do animal após lançamentos + anti-duplicação =====
    public function test_4_2_vaccination_from_pet_sheet_returns_to_pet_and_prevents_duplicates(): void
    {
        $token = 'tok-unique-12345';

        $resp1 = $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'record_type' => 'vaccine',
            'vaccine' => 'V10',
            'date' => today()->toDateString(),
            'vet_id' => $this->vet->id,
            'return_to' => 'pet',
            'submission_token' => $token,
        ]);

        $resp1->assertRedirect(route('pets.show', $this->pet) . '#card-vacinas');
        $this->assertEquals(1, Vaccination::where('pet_id', $this->pet->id)->where('vaccine', 'V10')->count());

        // Reenvio com mesmo token (duplo clique) não duplica registro
        $respDup = $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'record_type' => 'vaccine',
            'vaccine' => 'V10',
            'date' => today()->toDateString(),
            'vet_id' => $this->vet->id,
            'return_to' => 'pet',
            'submission_token' => $token,
        ]);
        $respDup->assertRedirect(route('pets.show', $this->pet) . '#card-vacinas');
        $this->assertEquals(1, Vaccination::where('pet_id', $this->pet->id)->where('vaccine', 'V10')->count());

        // Sem return_to mantém comportamento clássico (vaccinations.index)
        $respClassic = $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'record_type' => 'vaccine',
            'vaccine' => 'Antirrábica',
            'date' => today()->toDateString(),
            'vet_id' => $this->vet->id,
        ]);
        $respClassic->assertRedirect(route('vaccinations.index'));
    }

    // ===== ITEM 4.3: Idade simplificada sem casas decimais na ficha do animal =====
    public function test_4_3_pet_sheet_displays_clean_age_without_decimals(): void
    {
        $response = $this->get(route('pets.show', $this->pet));
        $response->assertOk();
        $response->assertSee('8 meses');
        $response->assertDontSee('8.0 meses');
        $response->assertDontSee('mes(es)');
    }

    // ===== ITEM 4.4: Controle Parasitário — edição e série de 3 aplicações a cada 90 dias =====
    public function test_4_4_parasite_control_edit_and_recurring_schedule_flow(): void
    {
        // 1. Criar esquema de 3 aplicações futuras a cada 90 dias (todas planejadas)
        $startDate = '2026-12-10';
        $resp = $this->post(route('parasite-controls.store'), [
            'pet_id' => $this->pet->id,
            'product_name' => 'Drontal Plus',
            'type' => 'intestinal',
            'application_date' => $startDate,
            'vet_id' => $this->vet->id,
            'schedule_future' => '1',
            'first_already_applied' => '0',
            'interval_value' => 90,
            'interval_unit' => 'days',
            'future_count' => 3,
            'return_to' => 'pet',
        ]);

        $resp->assertRedirect(route('pets.show', $this->pet) . '#card-parasitario');

        $scheduled = ParasiteControl::where('pet_id', $this->pet->id)
            ->where('status', ParasiteControl::STATUS_SCHEDULED)
            ->orderBy('scheduled_date')
            ->get();

        $this->assertCount(3, $scheduled);
        $this->assertEquals('2026-12-10', $scheduled[0]->scheduled_date->format('Y-m-d'));
        $this->assertEquals('2027-03-10', $scheduled[1]->scheduled_date->format('Y-m-d'));
        $this->assertEquals('2027-06-08', $scheduled[2]->scheduled_date->format('Y-m-d'));
        $this->assertNull($scheduled[0]->application_date);

        // 2. Reenvio com mesmas datas não gera duplicatas
        $this->post(route('parasite-controls.store'), [
            'pet_id' => $this->pet->id,
            'product_name' => 'Drontal Plus',
            'type' => 'intestinal',
            'application_date' => $startDate,
            'vet_id' => $this->vet->id,
            'schedule_future' => '1',
            'first_already_applied' => '0',
            'interval_value' => 90,
            'interval_unit' => 'days',
            'future_count' => 3,
        ]);
        $this->assertEquals(3, ParasiteControl::where('pet_id', $this->pet->id)->where('status', 'scheduled')->count());

        // 3. Editar nome do produto e data prevista
        $first = $scheduled[0];
        $this->put(route('parasite-controls.update', $first), [
            'pet_id' => $this->pet->id,
            'product_name' => 'Milbemax Cães',
            'type' => 'intestinal',
            'scheduled_date' => '2026-12-15',
            'vet_id' => $this->vet->id,
        ])->assertRedirect(route('parasite-controls.index'));

        $first->refresh();
        $this->assertEquals('Milbemax Cães', $first->product_name);
        $this->assertEquals('2026-12-15', $first->scheduled_date->format('Y-m-d'));

        // 4. Confirmar aplicação como realizada (operação separada)
        $this->post(route('parasite-controls.confirm', $first), [
            'application_date' => '2026-12-15',
            'vet_id' => $this->vet->id,
            'batch' => 'LOTE-99',
        ])->assertRedirect();

        $first->refresh();
        $this->assertEquals(ParasiteControl::STATUS_APPLIED, $first->status);
        $this->assertEquals('2026-12-15', $first->application_date->format('Y-m-d'));
        $this->assertNotNull($first->completed_at);

        // 5. Cancelar 3ª aplicação preservando o histórico
        $third = $scheduled[2];
        $this->post(route('parasite-controls.cancel', $third), [
            'cancellation_reason' => 'Troca de protocolo',
        ])->assertRedirect();

        $third->refresh();
        $this->assertEquals(ParasiteControl::STATUS_CANCELLED, $third->status);
        $this->assertEquals('Troca de protocolo', $third->cancellation_reason);
    }

    // ===== ITEM 4.5: Solicitação de Exames Veterinários para impressão e entrega em mãos (sem laboratórios vinculados) =====
    public function test_4_5_laboratory_order_request_print_and_pdf(): void
    {
        // Valida que exige ao menos 1 exame
        $this->post(route('laboratory-orders.store'), [
            'pet_id' => $this->pet->id,
            'vet_id' => $this->vet->id,
            'order_date' => today()->toDateString(),
            'tests' => [],
        ])->assertSessionHasErrors('tests');

        // Emissão com "Salvar e Imprimir Pedido" a partir da ficha do animal
        $resp = $this->post(route('laboratory-orders.store'), [
            'pet_id' => $this->pet->id,
            'vet_id' => $this->vet->id,
            'order_date' => today()->toDateString(),
            'urgency' => 'urgent',
            'clinical_indication' => 'Suspeita de hemoparasitose e avaliação pré-operatória',
            'fasting_instructions' => 'Jejum alimentar de 8 a 12 horas (água à vontade)',
            'notes' => '<p>Paciente em uso de dipirona há 2 dias.</p>',
            'return_to' => 'pet',
            'open_print' => '1',
            'tests' => [
                ['test_name' => 'Hemograma Completo', 'observations' => 'Sangue total EDTA'],
                ['test_name' => 'Ureia e Creatinina', 'observations' => 'Soro'],
            ],
        ]);

        $order = LaboratoryOrder::with('tests')->firstOrFail();
        $resp->assertRedirect(route('laboratory-orders.print', ['laboratoryOrder' => $order, 'return_to' => 'pet']));
        $this->assertCount(2, $order->tests);
        $this->assertEquals('urgent', $order->urgency);

        // Impressão oficial em padrão pedido de exame veterinário para entrega em mãos
        $printResp = $this->get(route('laboratory-orders.print', ['laboratoryOrder' => $order, 'return_to' => 'pet']));
        $printResp->assertOk();
        $printResp->assertSee('Solicitação de Exames Veterinários');
        $printResp->assertSee('SOLICITAÇÃO DE CARÁTER URGENTE');
        $printResp->assertSee('Suspeita de hemoparasitose e avaliação pré-operatória');
        $printResp->assertSee('Jejum alimentar de 8 a 12 horas (água à vontade)');
        $printResp->assertSee('Hemograma Completo');
        $printResp->assertSee('Ureia e Creatinina');
        $printResp->assertSee('Dr. Carlos Vet');
        $printResp->assertSee('SP-12345');
        $printResp->assertSee('Documento emitido para entrega em mãos ao tutor');
        $printResp->assertSee(route('pets.show', $this->pet->id) . '#card-exames');
        $printResp->assertDontSee('Laboratório de Destino');
        $printResp->assertDontSee('Responsável Técnico Laboratorial');
        $printResp->assertDontSee('Laboratório Próprio Amigo Bicho');

        // PDF oficial
        $pdfResp = $this->get(route('laboratory-orders.pdf', $order));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));

        // Ficha do animal lista a solicitação com atalho de impressão direta
        $petShow = $this->get(route('pets.show', $this->pet));
        $petShow->assertOk();
        $petShow->assertSee('Solicitações de Exames');
        $petShow->assertSee($order->order_number);
        $petShow->assertSee('Hemograma Completo');
    }

    // ===== ITEM 4.6: Receituário multi-item (simples + controle especial) + imutabilidade =====
    public function test_4_6_prescription_simple_and_controlled_multi_item_and_snapshot(): void
    {
        $product = Product::create([
            'name' => 'Amoxicilina Vet 250mg',
            'sku' => 'AMOX-250',
            'cost_price' => 10,
            'sale_price' => 25,
            'stock' => 20,
            'is_active' => true,
        ]);

        // Receita de Controle Especial com 2 itens (estruturada + texto livre)
        $resp = $this->post(route('prescriptions.store'), [
            'pet_id' => $this->pet->id,
            'vet_id' => $this->vet->id,
            'prescription_date' => today()->toDateString(),
            'prescription_type' => 'controlled',
            'validity_days' => 30,
            'general_instructions' => '<p>Retornar em 7 dias para reavaliação.</p>',
            'items' => [
                [
                    'product_id' => $product->id,
                    'medication_name' => 'Amoxicilina Vet 250mg',
                    'presentation' => 'Comprimido',
                    'concentration' => '250 mg',
                    'posology_mode' => 'structured',
                    'dosage' => '1',
                    'unit' => 'comprimido(s)',
                    'frequency' => 'a cada 12 horas',
                    'duration' => '7 dias',
                    'route' => 'Oral (VO)',
                    'quantity' => '14 comprimidos',
                ],
                [
                    'medication_name' => 'Tramadol Manipulado',
                    'presentation' => 'Cápsula',
                    'concentration' => '50 mg',
                    'posology_mode' => 'free_text',
                    'free_text_posology' => 'Dar 1 cápsula em caso de dor, respeitando intervalo mínimo de 8 horas.',
                    'quantity' => '10 cápsulas',
                ],
            ],
        ]);
        $resp->assertRedirect(route('prescriptions.index'));

        $rx = Prescription::with('items')->firstOrFail();
        $this->assertTrue($rx->is_controlled);
        $this->assertCount(2, $rx->items);

        // Alterar o nome do produto no catálogo NÃO altera a receita já emitida
        $product->update(['name' => 'Produto Renomeado no Catálogo']);
        $rx->refresh();
        $this->assertEquals('Amoxicilina Vet 250mg', $rx->items->first()->medication_name);

        // Impressão em 2 vias com dados reais do Tutor e CRMV real (sem hardcode nem bug de tutor=vet)
        $printResp = $this->get(route('prescriptions.print', ['prescription' => $rx, 'return_to' => 'pet']));
        $printResp->assertOk();
        $printResp->assertSee('closePrintDocument()', false);
        $printResp->assertDontSee('onclick="window.close()"', false);
        $printResp->assertSee(route('pets.show', $this->pet->id));
        $printResp->assertSee('1ª VIA — RETENÇÃO DA FARMÁCIA');
        $printResp->assertSee('2ª VIA — ORIENTAÇÃO AO TUTOR');
        $printResp->assertSee('Maria Tutora');
        $printResp->assertSee('Dr. Carlos Vet');
        $printResp->assertSee('SP-12345');
        $printResp->assertDontSee('Dra. Joelma');
        $printResp->assertDontSee('carrimbo');

        $pdfResp = $this->get(route('prescriptions.pdf', $rx));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));
    }

    // ===== ITEM 4.7: Termos de Consentimento — variáveis, zero duplicação e imutabilidade =====
    public function test_4_7_consent_template_variables_immutability_and_no_duplication(): void
    {
        $template = ConsentTemplate::create([
            'name' => 'Termo Cirúrgico Teste',
            'slug' => 'termo-cirurgico-teste',
            'category' => 'cirurgia',
            'content' => '<p>Eu, <strong>{tutor_name}</strong> (CPF {tutor_cpf}), autorizo procedimento em <strong>{pet_name}</strong> ({pet_age}) pelo(a) {vet_name}.</p>',
            'is_active' => true,
        ]);

        // Emitir termo assinado a partir do modelo
        $this->post(route('consent-forms.store'), [
            'pet_id' => $this->pet->id,
            'consent_template_id' => $template->id,
            'veterinarian_id' => $this->vet->id,
            'client_name' => $this->tutor->name,
            'client_document' => $this->tutor->cpf,
            'mark_signed' => '1',
        ])->assertRedirect(route('consent-forms.index'));

        $form = ConsentForm::firstOrFail();
        $this->assertEquals('signed', $form->status);
        $this->assertNotNull($form->signed_at);
        $this->assertStringContainsString('Maria Tutora', $form->signed_content);
        $this->assertStringContainsString('Thor', $form->signed_content);
        $this->assertStringContainsString('Dr. Carlos Vet', $form->signed_content);
        $this->assertStringNotContainsString('{tutor_name}', $form->signed_content);

        // Alterar o modelo posteriormente NÃO altera o documento já emitido/assinado
        $template->update(['content' => '<p>TEXTO COMPLETAMENTE NOVO DO MODELO</p>']);

        $printResp = $this->get(route('consent-forms.print', ['consentForm' => $form, 'return_to' => 'pet']));
        $printResp->assertOk();
        $printResp->assertSee('closePrintDocument()', false);
        $printResp->assertDontSee('onclick="window.close()"', false);
        $printResp->assertSee(route('pets.show', $this->pet->id));
        $printResp->assertSee('Maria Tutora');
        $printResp->assertDontSee('TEXTO COMPLETAMENTE NOVO DO MODELO');
        $printResp->assertDontSee('Dra. Joelma');
        // Garante ausência de duplicação do texto do termo
        $this->assertEquals(1, substr_count($printResp->getContent(), 'autorizo procedimento em'));
    }

    // ===== ITEM 4.8: Pacote Banho & Tosa + Agenda + Consumo Idempotente + Zero Duplicidade Lembretes =====
    public function test_4_8_grooming_package_scheduling_idempotent_consumption_and_reminders(): void
    {
        $service = Service::create([
            'name' => 'Banho e Tosa Higiênica',
            'price' => 80.00,
            'duration' => 60,
            'is_active' => true,
        ]);

        // 1. Criar pacote via controller (verifica que não há double JSON encode!)
        $this->post(route('pet-shop-packages.store'), [
            'name' => 'Pacote Mensal 4 Banhos',
            'type' => 'grooming',
            'branch_id' => $this->branch->id,
            'total_price' => 260.00,
            'original_price' => 320.00,
            'validity_days' => 35,
            'max_uses' => 4,
            'default_frequency' => 'weekly',
            'service_ids' => [$service->id],
            'is_active' => '1',
        ])->assertRedirect(route('pet-shop-packages.index'));

        $package = PetShopPackage::firstOrFail();
        $this->assertIsArray($package->services);
        $this->assertCount(1, $package->normalized_services);
        $this->assertEquals($service->id, $package->normalized_services[0]['service_id']);

        // 2. Criar assinatura e agendar 3 sessões semanais na Agenda
        $sub = PetShopSubscription::create([
            'pet_id' => $this->pet->id,
            'package_id' => $package->id,
            'branch_id' => $this->branch->id,
            'start_date' => today()->toDateString(),
            'end_date' => today()->addDays(35)->toDateString(),
            'remaining_uses' => 4,
            'total_uses' => 4,
            'total_savings' => 0,
            'status' => 'active',
            'auto_renew' => false,
        ]);

        $tomorrow = today()->addDay()->toDateString();
        $this->post(route('pet-shop-subscriptions.schedule-sessions', $sub), [
            'start_date' => $tomorrow,
            'time' => '10:00',
            'sessions_count' => 3,
            'frequency' => 'weekly',
            'groomer_id' => $this->vet->id,
        ])->assertRedirect(route('pet-shop-subscriptions.show', $sub));

        $appointments = Appointment::where('pet_shop_subscription_id', $sub->id)->orderBy('date')->get();
        $this->assertCount(3, $appointments);
        $this->assertEquals('grooming', $appointments[0]->type);

        // 3. Concluir 1ª sessão no Quadro Banho & Tosa duas vezes → consome APENAS 1 vez (idempotente)
        $this->postJson(route('grooming-board.update-status', $appointments[0]), ['status' => 'completed'])->assertOk();
        $this->postJson(route('grooming-board.update-status', $appointments[0]), ['status' => 'delivered'])->assertOk();

        $sub->refresh();
        $this->assertEquals(3, $sub->remaining_uses);
        $this->assertEquals(1, PetShopConsumption::where('appointment_id', $appointments[0]->id)->count());

        // 4. Comando legado appointments:remind NÃO envia lembrete duplicado para type='grooming'
        Artisan::call('appointments:remind', ['--days' => 1]);
        $this->assertDatabaseCount('communication_queue', 0);
    }

    // ===== VERIFICAÇÃO DE ROLLBACK DAS 5 MIGRATIONS ADITIVAS =====
    public function test_additive_migrations_rollback_and_remigrate_cleanly(): void
    {
        $this->assertTrue(Schema::hasColumn('parasite_controls', 'schedule_group_id'));
        $this->assertTrue(Schema::hasTable('prescription_items'));
        $this->assertTrue(Schema::hasColumn('appointments', 'pet_shop_subscription_id'));
        $this->assertTrue(Schema::hasColumn('laboratory_orders', 'urgency'));
        $this->assertTrue(Schema::hasColumn('laboratory_orders', 'clinical_indication'));
        $this->assertTrue(Schema::hasColumn('laboratory_orders', 'fasting_instructions'));
        $this->assertTrue(Schema::hasColumn('vaccinations', 'record_type'));
        $this->assertTrue(Schema::hasColumn('vaccinations', 'legacy_parasite_control_id'));

        $this->assertTrue(Schema::hasColumn('users', 'can_login'));
        $this->assertTrue(Schema::hasColumn('products', 'manufacturer'));
        $this->assertTrue(Schema::hasTable('product_expiry_alerts'));
        $this->assertTrue(Schema::hasColumn('prescription_items', 'frequency_hours'));
        $this->assertTrue(Schema::hasColumn('products', 'dose_schedule_mode'));
        $this->assertTrue(Schema::hasTable('pet_exam_results'));
        $this->assertTrue(Schema::hasTable('pet_exam_attachments'));
        $this->assertTrue(Schema::hasColumn('products', 'available_online'));
        $this->assertTrue(Schema::hasTable('online_orders'));

        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 16]));
        $this->assertFalse(Schema::hasTable('online_orders'));
        $this->assertFalse(Schema::hasColumn('products', 'available_online'));
        $this->assertFalse(Schema::hasTable('pet_exam_attachments'));
        $this->assertFalse(Schema::hasTable('pet_exam_results'));
        $this->assertFalse(Schema::hasColumn('products', 'dose_schedule_mode'));
        $this->assertFalse(Schema::hasTable('product_expiry_alerts'));
        $this->assertFalse(Schema::hasColumn('users', 'can_login'));
        $this->assertFalse(Schema::hasColumn('vaccinations', 'record_type'));
        $this->assertFalse(Schema::hasColumn('laboratory_orders', 'urgency'));
        $this->assertFalse(Schema::hasTable('prescription_items'));
        $this->assertFalse(Schema::hasColumn('parasite_controls', 'schedule_group_id'));
        $this->assertFalse(Schema::hasColumn('appointments', 'pet_shop_subscription_id'));

        $this->assertSame(0, Artisan::call('migrate'));
        $this->assertTrue(Schema::hasTable('online_orders'));
        $this->assertTrue(Schema::hasColumn('products', 'available_online'));
        $this->assertTrue(Schema::hasTable('pet_exam_results'));
        $this->assertTrue(Schema::hasTable('pet_exam_attachments'));
        $this->assertTrue(Schema::hasColumn('products', 'dose_schedule_mode'));
        $this->assertTrue(Schema::hasTable('prescription_items'));
        $this->assertTrue(Schema::hasColumn('prescription_items', 'frequency_hours'));
        $this->assertTrue(Schema::hasTable('product_expiry_alerts'));
        $this->assertTrue(Schema::hasColumn('users', 'can_login'));
        $this->assertTrue(Schema::hasColumn('parasite_controls', 'schedule_group_id'));
        $this->assertTrue(Schema::hasColumn('appointments', 'pet_shop_subscription_id'));
        $this->assertTrue(Schema::hasColumn('laboratory_orders', 'urgency'));
        $this->assertTrue(Schema::hasColumn('laboratory_orders', 'clinical_indication'));
        $this->assertTrue(Schema::hasColumn('laboratory_orders', 'fasting_instructions'));
        $this->assertTrue(Schema::hasColumn('vaccinations', 'record_type'));
        $this->assertTrue(Schema::hasColumn('vaccinations', 'legacy_parasite_control_id'));
    }

    // ===== HERANÇA INTELIGENTE DE CADASTRO EM FOCO + RETORNO À FICHA =====
    public function test_context_inheritance_shows_focused_card_when_opened_from_pet_or_tutor_and_search_when_standalone(): void
    {
        $petRoutes = [
            'vaccinations.create',
            'prescriptions.create',
            'laboratory-orders.create',
            'imaging-exams.create',
            'consent-forms.create',
            'health-certificates.create',
            'appointments.create',
        ];

        foreach ($petRoutes as $routeName) {
            // 1. Abrindo a partir da ficha do animal → herda automaticamente sem exigir busca
            $fromPet = $this->get(route($routeName, ['pet_id' => $this->pet->id, 'return_to' => 'pet']));
            $fromPet->assertOk();
            $fromPet->assertSee('Cadastro em foco');
            $fromPet->assertSee('Thor');
            $fromPet->assertSee('Trocar animal');
            $fromPet->assertSee('data-locked-pet="1"', false);
            $fromPet->assertSee('value="' . $this->pet->id . '"', false);

            // 2. Abrindo de forma avulsa pelo menu lateral → exibe busca normal
            $standalone = $this->get(route($routeName));
            $standalone->assertOk();
            $standalone->assertDontSee('Cadastro em foco');
            $standalone->assertSee('name="pet_id"', false);
        }

        // Fatura a partir da ficha do tutor
        $fromTutor = $this->get(route('invoices.create', ['tutor_id' => $this->tutor->id, 'return_to' => 'tutor']));
        $fromTutor->assertOk();
        $fromTutor->assertSee('Cadastro em foco');
        $fromTutor->assertSee('Maria Tutora');
        $fromTutor->assertSee('Trocar tutor');
        $fromTutor->assertSee('data-locked-tutor="1"', false);

        $standaloneInvoice = $this->get(route('invoices.create'));
        $standaloneInvoice->assertOk();
        $standaloneInvoice->assertDontSee('Cadastro em foco');
    }

    public function test_return_to_sheet_and_consecutive_launch_across_modules(): void
    {
        // 1. Vacina: Salvar e lançar outra mantém o animal em foco; Salvar normal volta à ficha
        $this->post(route('vaccinations.store'), [
            'pet_id' => $this->pet->id,
            'record_type' => 'vaccine',
            'vaccine' => 'V10',
            'date' => today()->toDateString(),
            'vet_id' => $this->vet->id,
            'return_to' => 'pet',
            'save_and_new' => '1',
        ])->assertRedirect(route('vaccinations.create', [
            'pet_id' => $this->pet->id,
            'record_type' => 'vaccine',
            'return_to' => 'pet',
        ]));

        // 2. Controle parasitário: Salvar e lançar outro mantém pet_id + return_to=pet; Salvar normal volta à ficha
        $this->post(route('parasite-controls.store'), [
            'pet_id' => $this->pet->id,
            'product_name' => 'Drontal Plus',
            'type' => 'dewormer',
            'application_date' => today()->toDateString(),
            'vet_id' => $this->vet->id,
            'return_to' => 'pet',
            'save_and_new' => '1',
        ])->assertRedirect(route('parasite-controls.create', [
            'pet_id' => $this->pet->id,
            'return_to' => 'pet',
        ]));

        $this->post(route('parasite-controls.store'), [
            'pet_id' => $this->pet->id,
            'product_name' => 'Bravecto',
            'type' => 'flea',
            'application_date' => today()->toDateString(),
            'vet_id' => $this->vet->id,
            'return_to' => 'pet',
        ])->assertRedirect(route('pets.show', $this->pet->id) . '#card-parasitario');

        // 3. Agendamento a partir da ficha volta à ficha do animal
        $this->post(route('appointments.store'), [
            'pet_id' => $this->pet->id,
            'vet_id' => $this->vet->id,
            'date' => today()->addDays(2)->toDateString(),
            'time' => '14:30',
            'type' => 'consulta',
            'return_to' => 'pet',
        ])->assertRedirect(route('pets.show', $this->pet->id));

        // 4. Exame de imagem: criação e edição com return_to=pet voltam à ficha (e edição não quebra com $exam)
        $this->post(route('imaging-exams.store'), [
            'pet_id' => $this->pet->id,
            'vet_id' => $this->vet->id,
            'exam_type' => 'xray',
            'exam_date' => today()->toDateString(),
            'region' => 'Tórax',
            'status' => 'scheduled',
            'return_to' => 'pet',
        ])->assertRedirect(route('pets.show', $this->pet->id));

        $exam = \App\Models\ImagingExam::firstOrFail();
        $this->get(route('imaging-exams.edit', ['imaging_exam' => $exam->id, 'return_to' => 'pet']))
            ->assertOk()
            ->assertSee('Cadastro em foco')
            ->assertSee('Thor');

        $this->put(route('imaging-exams.update', $exam), [
            'pet_id' => $this->pet->id,
            'vet_id' => $this->vet->id,
            'exam_type' => 'xray',
            'exam_date' => today()->toDateString(),
            'region' => 'Tórax lateral',
            'status' => 'performed',
            'return_to' => 'pet',
        ])->assertRedirect(route('pets.show', $this->pet->id));

        // 5. Fatura aberta pela ficha do tutor volta à ficha do tutor
        $this->post(route('invoices.store'), [
            'tutor_id' => $this->tutor->id,
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(7)->toDateString(),
            'return_to' => 'tutor',
            'items' => [
                [
                    'description' => 'Consulta Clínica',
                    'quantity' => 1,
                    'unit_price' => 120.00,
                    'item_type' => 'avulso',
                ],
            ],
        ])->assertRedirect(route('tutors.show', $this->tutor->id));

        // 6. Prontuário Livewire aberto pela ficha do animal trava o pet em foco e volta à ficha ao salvar
        \Livewire\Livewire::test(\App\Livewire\MedicalRecordForm::class, [
            'petId' => $this->pet->id,
            'returnTo' => 'pet',
        ])
            ->assertSet('pet_id', $this->pet->id)
            ->assertSet('petLocked', true)
            ->assertSee('Em foco')
            ->assertSee('Thor')
            ->set('vet_id', $this->vet->id)
            ->set('type', 'consulta')
            ->set('chief_complaint', 'Check-up anual')
            ->call('save')
            ->assertRedirect(route('pets.show', $this->pet->id) . '#card-atendimentos');
    }

    // ===== LEMBRETES E NOTIFICAÇÕES DE BANHO & TOSA / PACOTES NO DASHBOARD + WHATSAPP =====
    public function test_grooming_package_dashboard_notifications_and_whatsapp_integration(): void
    {
        $service = Service::create([
            'name' => 'Banho e Tosa Completo',
            'price' => 90.00,
            'duration' => 60,
            'is_active' => true,
        ]);

        $package = PetShopPackage::create([
            'name' => 'Pacote Mensal VIP',
            'type' => 'grooming',
            'branch_id' => $this->branch->id,
            'total_price' => 280.00,
            'original_price' => 360.00,
            'validity_days' => 35,
            'max_uses' => 4,
            'default_frequency' => 'weekly',
            'services' => [['service_id' => $service->id, 'quantity' => 1]],
            'is_active' => true,
        ]);

        // Assinatura 1: COM horário agendado para hoje e amanhã
        $subScheduled = PetShopSubscription::create([
            'pet_id' => $this->pet->id,
            'package_id' => $package->id,
            'branch_id' => $this->branch->id,
            'start_date' => today()->toDateString(),
            'end_date' => today()->addDays(35)->toDateString(),
            'remaining_uses' => 4,
            'total_uses' => 4,
            'total_savings' => 0,
            'status' => 'active',
            'auto_renew' => false,
        ]);

        $aptToday = Appointment::create([
            'pet_id' => $this->pet->id,
            'vet_id' => $this->vet->id,
            'groomer_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'date' => today()->toDateString(),
            'time' => '15:00',
            'type' => 'grooming',
            'status' => 'scheduled',
            'reason' => 'Pacote Mensal VIP — Sessão 1/4',
            'pet_shop_subscription_id' => $subScheduled->id,
            'package_session_number' => 1,
        ]);

        Appointment::create([
            'pet_id' => $this->pet->id,
            'vet_id' => $this->vet->id,
            'groomer_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'date' => today()->addDay()->toDateString(),
            'time' => '10:30',
            'type' => 'grooming',
            'status' => 'scheduled',
            'reason' => 'Pacote Mensal VIP — Sessão 2/4',
            'pet_shop_subscription_id' => $subScheduled->id,
            'package_session_number' => 2,
        ]);

        // Assinatura 2: ATIVA mas SEM nenhum horário futuro agendado
        $pet2 = Pet::create([
            'name' => 'Luna',
            'species' => 'felino',
            'breed' => 'Persa',
            'is_active' => true,
        ]);
        $pet2->tutors()->attach($this->tutor->id, ['is_primary' => true]);

        PetShopSubscription::create([
            'pet_id' => $pet2->id,
            'package_id' => $package->id,
            'branch_id' => $this->branch->id,
            'start_date' => today()->toDateString(),
            'end_date' => today()->addDays(30)->toDateString(),
            'remaining_uses' => 3,
            'total_uses' => 4,
            'total_savings' => 0,
            'status' => 'active',
            'auto_renew' => false,
        ]);

        // 1. Dashboard exibe faixa de alerta, painel dedicado, badge do pacote e pacote sem horário
        $dash = $this->get(route('dashboard'));
        $dash->assertOk();
        $dash->assertSee('Lembrete de Banho &amp; Tosa / Pacotes', false);
        $dash->assertSee('Lembretes e Notificações — Banho &amp; Tosa e Pacotes', false);
        $dash->assertSee('Pacote Mensal VIP');
        $dash->assertSee('Luna');
        $dash->assertSee('Pacotes Sem Horário');

        // 2. Pré-visualização WhatsApp inclui os dados do Pacote e da Sessão automaticamente
        $this->tutor->update(['phone' => '(44) 99988-7766', 'whatsapp_opt_in' => true, 'notify_whatsapp' => true]);
        $preview = $this->getJson(route('vaccination-center.preview-grooming', $aptToday));
        $preview->assertOk();
        $preview->assertJsonPath('ok', true);
        $this->assertStringContainsString('Pacote Mensal VIP', (string) $preview->json('message'));
        $this->assertStringContainsString('15:00', (string) $preview->json('message'));

        // 3. Rotina automática da Central WhatsApp prepara lembretes para hoje e amanhã (1 dia antes)
        $center = app(\App\Services\Vaccination\VaccinationNotificationCenterService::class);
        $prep = $center->prepareReminders(false);
        $this->assertGreaterThanOrEqual(1, $prep['checked_grooming_today']);
        $this->assertGreaterThanOrEqual(1, $prep['checked_grooming_1_day']);
        $this->assertGreaterThanOrEqual(2, $prep['prepared']);

        // 4. Quadro Banho & Tosa exibe o badge do pacote e o botão WhatsApp
        $board = $this->get(route('grooming-board.index', ['date' => today()->toDateString()]));
        $board->assertOk();
        $board->assertSee('Pacote Mensal VIP');
        $board->assertSee('openGroomingWhatsAppModal');
    }
}
