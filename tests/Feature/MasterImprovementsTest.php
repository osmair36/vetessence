<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\HealthCertificate;
use App\Models\NotificationLog;
use App\Models\Pet;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Product;
use App\Models\ProductExpiryAlert;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use App\Models\VaccinationReminder;
use App\Models\VaccineProtocol;
use App\Services\ProductExpiryAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MasterImprovementsTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $super;
    protected User $joelma;
    protected User $danieli;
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
            'neighborhood' => 'Jardim América',
            'city' => 'Assis Chateaubriand',
            'state' => 'PR',
            'phone' => '(44) 3528-2481',
            'cnpj' => '00.000.000/0001-00',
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

        $this->joelma = User::factory()->create([
            'name' => 'Dra. Joelma Scarabelli Neves',
            'email' => 'vet@vet.com',
            'password' => Hash::make('Vet12345!'),
            'role_id' => $vetRole->id,
            'branch_id' => $this->branch->id,
            'crmv' => 'CRMV-PR 08147',
            'is_active' => true,
            'can_login' => true,
            'is_veterinarian' => true,
        ]);
        $this->joelma->assignRole('veterinario');

        $this->danieli = User::factory()->create([
            'name' => 'Danieli Cristiane Martins Hafemann',
            'email' => 'danieli@amigobicho.com.br',
            'password' => Hash::make('Dan12345!'),
            'role_id' => $vetRole->id,
            'branch_id' => $this->branch->id,
            'crmv' => 'CRMV-PR 10554',
            'is_active' => true,
            'can_login' => false,
            'is_veterinarian' => true,
        ]);
        $this->danieli->assignRole('veterinario');

        $this->tutor = Tutor::create([
            'name' => 'Juliana Prado',
            'cpf' => '52998224725',
            'phone' => '(44) 99114-1369',
            'email' => 'juliana@example.com',
            'whatsapp_opt_in' => true,
            'notify_whatsapp' => true,
        ]);

        $this->pet = Pet::create([
            'name' => 'Dara',
            'species' => 'canine',
            'breed' => 'Golden Retriever',
            'gender' => 'female',
            'birth_date' => now()->subYears(4)->toDateString(),
            'weight' => 24.5,
            'microchip_number' => '985121012345678',
            'is_active' => true,
        ]);
        $this->pet->tutors()->attach($this->tutor->id, ['is_primary' => true]);
    }

    public function test_14_1_master_setup_vets_crmv_and_strict_login_restriction(): void
    {
        $demoUser = User::factory()->create([
            'name' => 'Paula Recepcionista',
            'email' => 'recep@vet.com',
            'password' => Hash::make('Recep1234!'),
            'is_active' => true,
            'can_login' => true,
        ]);

        // Simula histórico associado ao usuário que será desativado
        $histVac = Vaccination::create([
            'pet_id' => $this->pet->id,
            'vet_id' => $demoUser->id,
            'vaccine' => 'V10 Histórica',
            'record_type' => Vaccination::TYPE_VACCINE,
            'status' => Vaccination::STATUS_APPLIED,
            'date' => today()->subMonth()->toDateString(),
        ]);

        // Executa comando auditável em dry-run e depois real + idempotente
        Artisan::call('clinic:apply-master-setup', ['--dry-run' => true]);
        $this->assertTrue($demoUser->fresh()->is_active);

        Artisan::call('clinic:apply-master-setup');
        Artisan::call('clinic:apply-master-setup');

        $this->branch->refresh();
        $this->assertSame('14.961.720/0001-28', $this->branch->cnpj);
        $this->assertSame('14.961.720/0001-28', Setting::get('clinic.cnpj'));

        $this->super->refresh();
        $this->joelma->refresh();
        $this->danieli->refresh();
        $demoUser->refresh();

        $this->assertTrue($this->super->canAuthenticate());
        $this->assertTrue($this->joelma->is_active);
        $this->assertTrue($this->joelma->is_veterinarian);
        $this->assertFalse($this->joelma->canAuthenticate());
        $this->assertSame('CRMV-PR 08147', $this->joelma->formatted_crmv);

        $this->assertTrue($this->danieli->is_active);
        $this->assertTrue($this->danieli->is_veterinarian);
        $this->assertFalse($this->danieli->canAuthenticate());
        $this->assertSame('CRMV-PR 10554', $this->danieli->formatted_crmv);

        $this->assertFalse($demoUser->is_active);
        $this->assertFalse($demoUser->canAuthenticate());

        // Histórico preservado integralmente
        $this->assertDatabaseHas('vaccinations', ['id' => $histVac->id, 'vet_id' => $demoUser->id]);

        // Login web bloqueado para conta inativa e para vet sem can_login
        $this->post('/login', ['email' => 'recep@vet.com', 'password' => 'Recep1234!'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'vet@vet.com', 'password' => 'Vet12345!'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Recuperação de senha também bloqueada para conta desativada
        $this->post('/forgot-password', ['email' => 'recep@vet.com'])
            ->assertSessionHasErrors('email');

        // Middleware derruba sessão ativa caso usuário autenticado seja desativado
        $this->actingAs($demoUser)
            ->get('/dashboard')
            ->assertRedirect(route('login'));
        $this->assertGuest();

        // super@vet.com acessa normalmente
        $this->post('/login', ['email' => 'super@vet.com', 'password' => 'Admin1234!'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->super);
    }

    public function test_14_2_manual_tutor_notification_tracks_datetime_user_history_and_undo(): void
    {
        $this->actingAs($this->super);

        $vac = Vaccination::create([
            'branch_id' => $this->branch->id,
            'pet_id' => $this->pet->id,
            'vet_id' => $this->danieli->id,
            'vaccine' => 'V10 Polivalente',
            'record_type' => Vaccination::TYPE_VACCINE,
            'status' => Vaccination::STATUS_APPLIED,
            'date' => today()->subYear()->toDateString(),
            'next_date' => today()->toDateString(),
            'followup_status' => Vaccination::FOLLOWUP_PENDING,
        ]);

        // 1ª notificação manual (sem WhatsApp!)
        $this->post(route('vaccination-center.manual-notify.vaccination', $vac), [
            'contact_method' => 'Ligação telefônica',
            'contact_notes' => 'Tutor confirmou vinda hoje às 15h',
        ])->assertRedirect();

        $rem1 = VaccinationReminder::where('vaccination_id', $vac->id)->firstOrFail();
        $this->assertSame(VaccinationReminder::CHANNEL_MANUAL, $rem1->channel);
        $this->assertSame(VaccinationReminder::STATUS_MANUAL_NOTIFIED, $rem1->status);
        $this->assertFalse($rem1->is_whatsapp_sent);
        $this->assertTrue($rem1->is_manual_notification);
        $this->assertSame($this->super->id, $rem1->sent_by_user_id);
        $this->assertNotNull($rem1->sent_at);
        $this->assertStringStartsWith('Notificado manualmente — ', $rem1->manual_summary);

        // Log gravado como manual (nunca whatsapp)
        $this->assertDatabaseHas('notification_logs', [
            'pet_id' => $this->pet->id,
            'channel' => 'manual',
            'status' => VaccinationReminder::STATUS_MANUAL_NOTIFIED,
        ]);

        // 2ª notificação manual preserva o histórico anterior
        $this->post(route('vaccination-center.manual-notify.vaccination', $vac), [
            'contact_method' => 'Pessoalmente (balcão / consulta)',
            'contact_notes' => 'Reforço presencial no balcão',
        ])->assertRedirect();

        $this->assertEquals(2, VaccinationReminder::where('vaccination_id', $vac->id)->where('channel', 'manual')->count());

        // Exibe etiqueta correta na tela de detalhes da vacina
        $this->get(route('vaccinations.show', $vac))
            ->assertOk()
            ->assertSee('Notificado manualmente — ')
            ->assertSee('Super Administrador');

        // Desfazer marcação manual preserva histórico de auditoria (não exclui linha)
        $this->post(route('vaccination-center.manual-notify.undo', $rem1))
            ->assertRedirect();
        $rem1->refresh();
        $this->assertSame(VaccinationReminder::STATUS_CANCELLED, $rem1->status);
        $this->assertNotNull($rem1->cancelled_at);
        $this->assertDatabaseHas('vaccination_reminders', ['id' => $rem1->id]);

        // Também funciona para agendamento de Banho & Tosa
        $appt = Appointment::create([
            'branch_id' => $this->branch->id,
            'pet_id' => $this->pet->id,
            'vet_id' => $this->super->id,
            'user_id' => $this->super->id,
            'date' => today()->toDateString(),
            'time' => '14:00',
            'type' => 'grooming',
            'status' => 'scheduled',
        ]);
        $this->post(route('vaccination-center.manual-notify.appointment', $appt), [
            'contact_method' => 'Ligação telefônica',
        ])->assertRedirect();

        $this->assertDatabaseHas('vaccination_reminders', [
            'appointment_id' => $appt->id,
            'channel' => 'manual',
            'status' => VaccinationReminder::STATUS_MANUAL_NOTIFIED,
        ]);
    }

    public function test_14_3_health_certificate_print_pet_sheet_and_portuguese_translations(): void
    {
        $this->actingAs($this->super);
        $this->branch->update(['cnpj' => '14.961.720/0001-28']);

        // Emissão com botão "Emitir e Imprimir" redireciona direto para tela de impressão
        $resp = $this->post(route('health-certificates.store'), [
            'pet_id' => $this->pet->id,
            'type' => 'domestic',
            'destination' => 'brazil',
            'issuer_vet_id' => $this->danieli->id,
            'issue_date' => today()->toDateString(),
            'expiration_date' => today()->addDays(15)->toDateString(),
            'status' => 'issued',
            'clinical_notes' => 'Animal hígido ao exame clínico.',
            'return_to' => 'pet',
            'print_after_save' => '1',
        ]);

        $cert = HealthCertificate::latest('id')->firstOrFail();
        $resp->assertRedirect(route('health-certificates.print', [
            'healthCertificate' => $cert->id,
            'return_to' => 'pet',
        ]));

        // Tela de impressão tem barra de impressão funcional, português perfeito, microchip e CRMV-PR 10554
        $print = $this->get(route('health-certificates.print', ['healthCertificate' => $cert->id, 'return_to' => 'pet']));
        $print->assertOk();
        $print->assertSee('Imprimir');
        $print->assertSee('Baixar PDF');
        $print->assertSee('Canino');
        $print->assertSee('Fêmea');
        $print->assertSee('Nacional');
        $print->assertSee('Brasil');
        $print->assertSee('985121012345678');
        $print->assertSee('Danieli Cristiane Martins Hafemann');
        $print->assertSee('CRMV-PR 10554');
        $print->assertSee('14.961.720/0001-28');
        $print->assertDontSee('canine');
        $print->assertDontSee('female');
        $print->assertDontSee('domestic');
        $print->assertDontSee('(CRMV: -)');

        // PDF funciona
        $pdf = $this->get(route('health-certificates.pdf', $cert));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));

        // Ficha do animal exibe a seção "Certificados Sanitários" com os dados e ações
        $petShow = $this->get(route('pets.show', $this->pet));
        $petShow->assertOk();
        $petShow->assertSee('Certificados Sanitários');
        $petShow->assertSee($cert->certificate_number);
        $petShow->assertSee('Nacional');
        $petShow->assertSee('Brasil');
    }

    public function test_14_4_products_optional_fields_and_three_configurable_expiry_alerts(): void
    {
        $this->actingAs($this->super);

        // Cadastro mínimo: apenas Nome (sem SKU, sem preços, sem estoque) — 2 produtos sem SKU sem colisão!
        $this->post(route('products.store'), ['name' => 'Coleira Antipulgas Seresto'])
            ->assertRedirect(route('products.index'));
        $this->post(route('products.store'), [
            'name' => 'Simparic 20mg',
            'manufacturer' => 'Zoetis',
            'product_type' => 'antiparasitic',
            'active_ingredient' => 'Sarolaner',
            'presentation' => 'Comprimido mastigável',
            'usage_instructions' => 'Via oral a cada 35 dias',
            'expiration_date' => today()->addDays(10)->toDateString(),
            'batch_number' => 'LOTE-SIMP-01',
        ])->assertRedirect(route('products.index'));

        $this->assertEquals(2, Product::whereNull('sku')->count());
        $simparic = Product::where('name', 'Simparic 20mg')->firstOrFail();
        $this->assertNull($simparic->sku);
        $this->assertNull($simparic->sale_price);
        $this->assertSame('Zoetis', $simparic->manufacturer);

        // Produto já vencido
        $expiredProd = Product::create([
            'name' => 'Antiparasitário Vencido',
            'expiration_date' => today()->subDays(3)->toDateString(),
            'is_active' => true,
        ]);

        // Configurar 3 avisos personalizados (45, 20 e 5 dias antes)
        $this->post(route('stock.expiring.settings'), [
            'alert_1_days' => 45,
            'alert_2_days' => 20,
            'alert_3_days' => 5,
        ])->assertRedirect(route('stock.expiring'));

        $service = app(ProductExpiryAlertService::class);
        $this->assertSame(['stage_1' => 45, 'stage_2' => 20, 'stage_3' => 5], $service->getAlertDays());

        // Simparic vence em 10 dias -> deve disparar stage_1 (45d) e stage_2 (20d), mas NÃO stage_3 (5d)
        $this->assertDatabaseHas('product_expiry_alerts', [
            'product_id' => $simparic->id,
            'alert_stage' => ProductExpiryAlert::STAGE_1,
        ]);
        $this->assertDatabaseHas('product_expiry_alerts', [
            'product_id' => $simparic->id,
            'alert_stage' => ProductExpiryAlert::STAGE_2,
        ]);
        $this->assertDatabaseMissing('product_expiry_alerts', [
            'product_id' => $simparic->id,
            'alert_stage' => ProductExpiryAlert::STAGE_3,
        ]);
        // Produto vencido gera alerta 'expired'
        $this->assertDatabaseHas('product_expiry_alerts', [
            'product_id' => $expiredProd->id,
            'alert_stage' => ProductExpiryAlert::STAGE_EXPIRED,
        ]);

        // Anti-duplicidade ao reexecutar sincronização
        $secondRun = $service->syncAllAlerts();
        $this->assertSame(0, $secondRun['created']);

        // Tela de vencimentos + impressão funcionam sem erro
        $this->get(route('stock.expiring'))
            ->assertOk()
            ->assertSee('Simparic 20mg')
            ->assertSee('Antiparasitário Vencido');

        $this->get(route('stock.expiring.print', ['days' => 30]))
            ->assertOk()
            ->assertSee('Simparic 20mg');
    }

    public function test_14_5_tutor_optional_email_and_cpf_preserve_validation_when_filled(): void
    {
        $this->actingAs($this->super);

        // 2 tutores sem CPF e sem e-mail (sem colisão de unique e sem valores fictícios)
        $this->post(route('tutors.store'), [
            'name' => 'Tutor Sem Email 1',
            'phone' => '(44) 99999-1111',
            'cpf' => '',
            'email' => '',
        ])->assertRedirect(route('tutors.index'));

        $this->post(route('tutors.store'), [
            'name' => 'Tutor Sem Email 2',
            'phone' => '(44) 99999-2222',
        ])->assertRedirect(route('tutors.index'));

        $t1 = Tutor::where('name', 'Tutor Sem Email 1')->firstOrFail();
        $t2 = Tutor::where('name', 'Tutor Sem Email 2')->firstOrFail();
        $this->assertNull($t1->cpf);
        $this->assertNull($t1->email);
        $this->assertNull($t2->cpf);
        $this->assertNull($t2->email);

        // Edição mantendo CPF e e-mail vazios funciona
        $this->put(route('tutors.update', $t1), [
            'name' => 'Tutor Sem Email 1 Atualizado',
            'phone' => '(44) 99999-1112',
            'cpf' => '',
            'email' => '',
        ])->assertRedirect(route('tutors.index'));

        // E-mail inválido quando informado continua bloqueado
        $this->post(route('tutors.store'), [
            'name' => 'Tutor Email Invalido',
            'phone' => '(44) 99999-3333',
            'email' => 'email-invalido',
        ])->assertSessionHasErrors('email');
    }

    public function test_14_6_species_and_protocols_deactivation_preserves_history(): void
    {
        $this->actingAs($this->super);

        $leish = VaccineProtocol::create([
            'species' => 'canine',
            'vaccine_name' => 'Leishmaniose',
            'age_start_weeks' => 16,
            'is_initial' => true,
            'dose_number' => 1,
            'booster_interval_months' => 12,
            'is_core' => false,
            'is_active' => true,
        ]);
        $equine = VaccineProtocol::create([
            'species' => 'equine',
            'vaccine_name' => 'Influenza Equina',
            'age_start_weeks' => 24,
            'is_initial' => true,
            'dose_number' => 1,
            'booster_interval_months' => 6,
            'is_core' => false,
            'is_active' => true,
        ]);
        $v10 = VaccineProtocol::create([
            'species' => 'canine',
            'vaccine_name' => 'V10 (Polivalente)',
            'age_start_weeks' => 6,
            'is_initial' => true,
            'dose_number' => 1,
            'is_core' => true,
            'is_active' => true,
        ]);

        // Pet histórico Ave preservado com tradução correta
        $bird = Pet::create([
            'name' => 'Louro',
            'species' => 'bird',
            'gender' => 'male',
            'is_active' => true,
        ]);
        $this->assertSame('Ave', $bird->species_label);
        $this->assertSame(['canine' => 'Canino', 'feline' => 'Felino'], config('species_active'));

        Artisan::call('clinic:apply-master-setup');

        $this->assertFalse($leish->fresh()->is_active);
        $this->assertFalse($equine->fresh()->is_active);
        $this->assertTrue($v10->fresh()->is_active);

        // Listagem padrão exibe apenas ativos
        $this->get(route('vaccine-protocols.index'))
            ->assertOk()
            ->assertSee('V10 (Polivalente)')
            ->assertDontSee('Leishmaniose')
            ->assertDontSee('Influenza Equina');
    }

    public function test_14_7_prescription_reforms_cnpj_spacing_no_codes_and_full_posology(): void
    {
        $this->actingAs($this->super);
        $this->branch->update(['cnpj' => '14.961.720/0001-28']);

        $this->post(route('prescriptions.store'), [
            'pet_id' => $this->pet->id,
            'vet_id' => $this->danieli->id,
            'prescription_date' => today()->toDateString(),
            'prescription_type' => 'simple',
            'items' => [
                [
                    'medication_name' => 'AZITROMICINA 500 MG',
                    'presentation' => 'comprimido',
                    'posology_mode' => 'structured',
                    'dosage' => '1',
                    'unit' => 'comprimido(s)',
                    'frequency' => '24',
                    'duration' => '5',
                    'route' => 'Oral (VO)',
                    'quantity' => '1 CAIXA',
                ],
                [
                    'medication_name' => 'AMOXICILINA 250 MG',
                    'presentation' => 'comprimido',
                    'posology_mode' => 'structured',
                    'dosage' => '1',
                    'unit' => 'comprimido',
                    'frequency' => '12',
                    'duration' => '7',
                    'route' => 'Oral (VO)',
                ],
                [
                    'medication_name' => 'DIPIRONA GOTAS',
                    'posology_mode' => 'structured',
                    'dosage' => '2',
                    'unit' => 'ml',
                    'frequency' => '8',
                    'duration' => '3',
                    'route' => 'Oral (VO)',
                ],
            ],
        ])->assertRedirect();

        $rx = Prescription::with('items')->latest('id')->firstOrFail();
        $this->assertNotNull($rx->prescription_number); // preservado internamente no banco
        $this->assertCount(3, $rx->items);

        $this->assertSame(
            'Administrar 1 comprimido por via oral a cada 24 horas durante 5 dias.',
            $rx->items[0]->buildPosologyText()
        );
        $this->assertSame(
            'Administrar 1 comprimido por via oral a cada 12 horas durante 7 dias.',
            $rx->items[1]->buildPosologyText()
        );
        $this->assertSame(
            'Administrar 2 ml por via oral a cada 8 horas durante 3 dias.',
            $rx->items[2]->buildPosologyText()
        );

        // Impressão: sem REC, com CNPJ 14.961.720/0001-28, sem cidade/data na assinatura, sem Cód., espaço maior, CRMV-PR 10554, Canino em PT-BR
        $print = $this->get(route('prescriptions.print', $rx));
        $print->assertOk();
        $print->assertDontSee($rx->prescription_number);
        $print->assertDontSee('00.000.000/0001-00');
        $print->assertSee('14.961.720/0001-28');
        $print->assertDontSee('Assis Chateaubriand/PR, ' . today()->format('d/m/Y'));
        $print->assertDontSee('Cód.:');
        $print->assertSee('margin-top: 95px;');
        $print->assertSee('Canino / Golden Retriever');
        $print->assertDontSee('Canine / Golden Retriever');
        $print->assertSee('Danieli Cristiane Martins Hafemann');
        $print->assertSee('CRMV-PR 10554');
        $print->assertDontSee('CRMV CRMV-PR');
        $print->assertSee('Administrar 1 comprimido por via oral a cada 24 horas durante 5 dias.');
        $print->assertSee('Administrar 1 comprimido por via oral a cada 12 horas durante 7 dias.');
        $print->assertSee('Administrar 2 ml por via oral a cada 8 horas durante 3 dias.');

        // PDF funciona
        $pdf = $this->get(route('prescriptions.pdf', $rx));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
    }
}
