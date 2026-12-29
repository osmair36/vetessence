<?php

namespace Tests\Feature\OnlineOrders;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\CommunicationQueue;
use App\Models\OnlineAccessToken;
use App\Models\PaymentGateway;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Role;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use App\Models\VaccinationReminder;
use App\Services\Notification\NotificationService;
use App\Services\Notification\WhatsApp\MetaWhatsAppTemplateService;
use App\Services\OnlineOrders\OnlineStoreCtaService;
use App\Services\SetupWizardService;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EnhancementsAndSetupWizardTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $super;
    protected Tutor $tutor;
    protected Pet $pet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Amigo Bicho - Matriz',
            'slug' => 'matriz',
            'cnpj' => '',
            'is_active' => true,
            'is_main' => true,
        ]);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'super-admin', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'admin.view', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'invoices.view', 'guard_name' => 'web']);

        $this->super = User::factory()->create([
            'name' => 'Super Administrador',
            'email' => 'super@vet.com',
            'password' => Hash::make('Admin1234!'),
            'role_id' => $superRole->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
            'can_login' => true,
            'is_veterinarian' => true,
            'crmv' => '10554',
        ]);
        $this->super->assignRole('super-admin');

        $this->tutor = Tutor::create([
            'name' => 'Fernanda Oliveira Santos',
            'cpf' => '52998224725',
            'phone' => '(44) 99910-2641',
            'email' => 'fernanda@example.com',
            'whatsapp_opt_in' => true,
            'notify_whatsapp' => true,
            'created_at_branch_id' => $this->branch->id,
        ]);

        $this->pet = Pet::create([
            'name' => 'Thor',
            'species' => 'canine',
            'breed' => 'Labrador',
            'size' => 'large',
            'sex' => 'male',
            'birth_date' => now()->subYears(2)->toDateString(),
            'is_active' => true,
        ]);
        $this->tutor->pets()->attach($this->pet->id, ['is_primary' => true]);
    }

    public function test_alteracao_1_tutor_searchable_endpoint_finds_by_partial_name_and_phone(): void
    {
        Tutor::create([
            'name' => 'Carlos Alberto Pereira',
            'phone' => '(44) 98800-1234',
        ]);

        $this->actingAs($this->super);

        // Busca por parte do nome (iniciais / sobrenome)
        $this->getJson(route('online-orders.search-tutors', ['q' => 'Oliv']))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.id', $this->tutor->id);

        // Busca por parte do telefone
        $this->getJson(route('online-orders.search-tutors', ['q' => '98800']))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.name', 'Carlos Alberto Pereira');

        // Página de pedidos online renderiza o campo pesquisável no modal
        $this->get(route('online-orders.index'))
            ->assertOk()
            ->assertSee('generateLinkTutorSelect')
            ->assertSee('buscar-tutores');
    }

    public function test_alteracao_2_default_store_cta_button_included_in_all_whatsapp_notifications_and_meta_templates(): void
    {
        $ctaService = app(OnlineStoreCtaService::class);
        // Por padrão a opção de botão da Loja Online vem DESATIVADA (v1.40.0+)
        $this->assertFalse($ctaService->isEnabled());

        // Ao habilitar explicitamente, o comportamento de CTA permanece funcional
        $ctaService->saveSettings(true);
        $this->assertTrue($ctaService->isEnabled());

        // 1. Mensagens renderizadas na Central (vacina, aniversário, banho & tosa) já contêm o link individual da Loja por padrão
        $center = app(VaccinationNotificationCenterService::class);

        $vac = Vaccination::create([
            'pet_id' => $this->pet->id,
            'vaccine' => 'Vacina Polivalente V10',
            'date' => now()->subMonths(11)->toDateString(),
            'next_date' => now()->addDays(2)->toDateString(),
            'status' => Vaccination::STATUS_APPLIED,
            'followup_status' => Vaccination::FOLLOWUP_PENDING,
            'record_type' => Vaccination::TYPE_VACCINE,
        ]);

        $vacMsg = $center->renderMessage($vac, $this->tutor, VaccinationReminder::TYPE_BEFORE_2_DAYS);
        $this->assertTrue($vacMsg['ok']);
        $this->assertStringContainsString('/loja/', $vacMsg['message']);
        $this->assertStringContainsString($ctaService->buttonText(), $vacMsg['message']);

        $bdayMsg = $center->renderBirthdayMessage($this->pet, $this->tutor);
        $this->assertTrue($bdayMsg['ok']);
        $this->assertStringContainsString('/loja/', $bdayMsg['message']);

        $appt = Appointment::create([
            'branch_id' => $this->branch->id,
            'pet_id' => $this->pet->id,
            'date' => now()->addDay()->toDateString(),
            'time' => '14:00',
            'duration' => 60,
            'type' => 'grooming',
            'status' => 'scheduled',
            'reason' => 'Banho e Tosa',
        ]);
        $groomMsg = $center->renderGroomingMessage($appt, $this->tutor);
        $this->assertTrue($groomMsg['ok']);
        $this->assertStringContainsString('/loja/', $groomMsg['message']);

        // 2. Cloud API em modo Texto Livre envia botão interativo nativo cta_url!
        Setting::set('notification_whatsapp_provider', 'cloudapi');
        Setting::setEncrypted('notification_whatsapp_cloudapi_access_token', 'meta-token-test');
        Setting::set('notification_whatsapp_cloudapi_phone_number_id', '9988776655');
        Setting::set('notification_whatsapp_cloudapi_waba_id', '1122334455');
        Setting::set('notification_whatsapp_cloudapi_use_templates', '0');

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.cta.001']], 'id' => 'tpl_123', 'status' => 'PENDING'], 200),
        ]);

        CommunicationQueue::create([
            'tutor_id' => $this->tutor->id,
            'pet_id' => $this->pet->id,
            'channel' => 'whatsapp',
            'destination' => '5544999102641',
            'message_content' => 'Lembrete de consulta do Thor amanhã às 14:00!',
            'scheduled_at' => now()->subMinute(),
            'status' => 'pending',
            'branch_id' => $this->branch->id,
        ]);

        Artisan::call('queue:process');

        Http::assertSent(function ($request) {
            if (!str_contains($request->url(), '/messages')) {
                return false;
            }
            $data = $request->data();

            return ($data['type'] ?? '') === 'interactive'
                && ($data['interactive']['type'] ?? '') === 'cta_url'
                && str_contains((string) ($data['interactive']['action']['parameters']['url'] ?? ''), '/loja/');
        });

        // 3. Exportação de Templates para a Meta inclui botão URL dinâmico em destaque por padrão!
        $metaService = app(MetaWhatsAppTemplateService::class);
        $exportResult = $metaService->exportSlotToMeta('template_7_days');
        $this->assertTrue($exportResult['ok']);

        Http::assertSent(function ($request) {
            if (!str_contains($request->url(), '/message_templates')) {
                return false;
            }
            $components = $request->data()['components'] ?? [];
            foreach ($components as $comp) {
                if (($comp['type'] ?? '') === 'BUTTONS') {
                    $btn = $comp['buttons'][0] ?? [];

                    return ($btn['type'] ?? '') === 'URL'
                        && str_contains((string) ($btn['url'] ?? ''), '/loja/{{1}}');
                }
            }

            return false;
        });

        // 4. Modo Templates envia o componente button com o token dinâmico do tutor
        Setting::set('notification_whatsapp_cloudapi_use_templates', '1');
        $notifService = app(NotificationService::class);
        $token = OnlineAccessToken::generateForTutor($this->tutor, $this->pet, $this->branch->id);
        $res = $notifService->sendWhatsAppTemplate(
            '5544999102641',
            'amigo_bicho_vacina_7_dias',
            ['Fernanda', 'Thor', 'V10', '20/12/2026'],
            'Texto fallback',
            'pt_BR',
            $token->token
        );
        $this->assertTrue($res->success);

        Http::assertSent(function ($request) use ($token) {
            if (!str_contains($request->url(), '/messages')) {
                return false;
            }
            $data = $request->data();
            if (($data['type'] ?? '') !== 'template') {
                return false;
            }
            foreach ($data['template']['components'] ?? [] as $c) {
                if (($c['type'] ?? '') === 'button' && ($c['sub_type'] ?? '') === 'url') {
                    return ($c['parameters'][0]['text'] ?? '') === $token->token;
                }
            }

            return false;
        });
    }

    public function test_alteracao_3_setup_wizard_server_and_terminal_modes_progress_and_sidebar_indicator(): void
    {
        $prod = Product::create(['name' => 'Simparic 20kg', 'sale_price' => 120, 'stock' => 5, 'is_active' => true, 'available_online' => false]);
        $svc = Service::create(['name' => 'Banho', 'price' => 80, 'duration' => 60, 'is_active' => true, 'available_online' => false]);

        $this->actingAs($this->super);

        // Inicialmente incompleto -> exibe lembrete de pendências e badge amarelo (warning) no menu
        $wizard = app(SetupWizardService::class);
        $initial = $wizard->getProgress();
        $this->assertFalse($initial['is_complete']);
        $this->assertEquals('badge-warning', $initial['badge_class']);

        $this->get(route('setup-wizard.index'))
            ->assertOk()
            ->assertSee('Assistente de Configuração Inicial')
            ->assertSee('Lembrete — Ainda falta configurar')
            ->assertSee('Servidor Principal')
            ->assertSee('Terminal de Rede');

        // Passo 1: Servidor + Clínica + CNPJ
        $this->post(route('setup-wizard.save-environment'), [
            'environment_mode' => 'server',
            'clinic_name' => 'Amigo Bicho Clínica Veterinária',
            'branch_name' => 'Unidade Matriz',
            'branch_cnpj' => '14.961.720/0001-28',
            'branch_phone' => '(44) 99910-2641',
        ])->assertRedirect(route('setup-wizard.index', ['step' => 'team']));

        // Passo 3: Marca agendador como verificado (evita alterar agendador real da máquina durante teste)
        Setting::set('setup_wizard.scheduler_verified', '1');
        $wizard->forgetCache();

        // Passo 4: WhatsApp Meta + Botão Loja Online
        $this->post(route('setup-wizard.save-whatsapp'), [
            'whatsapp_provider' => 'cloudapi',
            'whatsapp_cloudapi_access_token' => 'EAAx_TEST_TOKEN',
            'whatsapp_cloudapi_phone_number_id' => '1234567890',
            'whatsapp_cloudapi_waba_id' => '9876543210',
            'whatsapp_cloudapi_use_templates' => '1',
            'whatsapp_cloudapi_template_language' => 'pt_BR',
            'append_store_cta_default' => '1',
            'store_cta_button_text' => 'Comprar / Agendar Online',
        ])->assertRedirect(route('setup-wizard.index', ['step' => 'pix_gateway']));

        // Passo 5: Gateway PIX Dinâmico (PSP Externo)
        $this->post(route('setup-wizard.save-pix-gateway'), [
            'gateway_name' => 'Sicredi PIX Clínica',
            'psp_name' => 'Sicredi',
            'api_base_url' => 'https://api.sicredi.test/v1',
            'secret_key' => 'token-psp-123',
            'webhook_secret' => 'hmac-secret-123',
            'pix_key' => '14961720000128',
        ])->assertRedirect(route('setup-wizard.index', ['step' => 'online_orders_config']));

        // Passo 6: Pedidos Online (Entrega, Retirada, Taxa Fixa e Unidades)
        $this->post(route('setup-wizard.save-online-orders'), [
            'pickup_enabled' => '1',
            'delivery_enabled' => '1',
            'delivery_fee' => '12.50',
            'pickup_branch_ids' => [$this->branch->id],
            'delivery_branch_ids' => [$this->branch->id],
            'reservation_ttl_minutes' => 30,
            'business_hours_start' => '08:00',
            'business_hours_end' => '18:00',
            'slot_interval_minutes' => 30,
            'grooming_capacity' => 2,
        ])->assertRedirect(route('setup-wizard.index', ['step' => 'online_catalog']));

        // Passo 7: Catálogo Online em lote (Produtos e Serviços)
        $this->post(route('setup-wizard.save-online-catalog'), [
            'visible_product_ids' => [$prod->id],
            'product_ids' => [$prod->id],
            'service_ids' => [$svc->id],
        ])->assertRedirect(route('setup-wizard.index', ['step' => 'online_catalog']));

        $this->assertTrue($prod->fresh()->available_online);
        $this->assertTrue($svc->fresh()->available_online);

        // Agora 100% completo -> badge VERDE (badge-success)!
        $done = $wizard->getProgress();
        $this->assertTrue($done['is_complete']);
        $this->assertEquals(100, $done['percent']);
        $this->assertEquals('badge-success', $done['badge_class']);

        $this->get(route('setup-wizard.index'))
            ->assertOk()
            ->assertSee('Sistema 100% Configurado!')
            ->assertSee('badge-success');

        // Testa também alternância para Modo Terminal de Rede
        $this->post(route('setup-wizard.save-environment'), [
            'environment_mode' => 'terminal',
        ])->assertRedirect(route('setup-wizard.index', ['step' => 'terminal_connection']));

        $this->assertFalse($wizard->getProgress()['is_complete']);

        Http::fake(['http://192.168.0.150:8080' => Http::response('OK', 200)]);

        $this->post(route('setup-wizard.save-terminal'), [
            'terminal_server_url' => 'http://192.168.0.150:8080',
            'test_now' => '1',
            'shortcut_created' => '1',
            'login_verified' => '1',
        ])->assertRedirect();

        $termDone = $wizard->getProgress();
        $this->assertEquals('terminal', $termDone['mode']);
        $this->assertTrue($termDone['is_complete']);
        $this->assertEquals(100, $termDone['percent']);
        $this->assertEquals('badge-success', $termDone['badge_class']);
    }

    public function test_catalog_search_picker_modal_and_silent_in_process_scheduler_command(): void
    {
        Product::create(['name' => 'Ração Teste 10kg', 'sale_price' => 145.00, 'stock' => 4, 'is_active' => true, 'available_online' => true]);
        Service::create(['name' => 'Consulta Geral', 'price' => 120.00, 'duration' => 30, 'is_active' => true, 'available_online' => true]);

        $token = OnlineAccessToken::generateForTutor($this->tutor, $this->pet, $this->branch->id);

        $this->get(route('online-store.show', ['token' => $token->token]))
            ->assertOk()
            ->assertSee('catalogPickerBackdrop')
            ->assertSee('openCatalogPicker()')
            ->assertSee('Catálogo Completo — Produtos e Serviços')
            ->assertSee('Teste 10kg')
            ->assertSee('Consulta Geral');

        // Comando in-process executa sem erro e sem disparar sub-processos cmd.exe/php.exe
        $this->assertSame(0, Artisan::call('scheduler:run-silent'));
        $this->assertFileExists(base_path('executar_scheduler_silencioso.vbs'));
        $this->assertStringContainsString('scheduler:run-silent', file_get_contents(base_path('executar_scheduler_silencioso.vbs')));

        // Endpoint de horários SEMPRE retorna JSON limpo (nunca 302 HTML) mesmo sem Accept: application/json
        // quando o usuário digita uma data intermediária pelo teclado (ex.: ano 0002 ou data passada)
        $svc = Service::where('name', 'Consulta Geral')->firstOrFail();

        $this->get(route('online-store.slots', [
            'token' => $token->token,
            'service_id' => $svc->id,
            'branch_id' => $this->branch->id,
            'date' => '0002-12-15',
        ]))->assertStatus(422)
            ->assertJson(['success' => false, 'slots' => []]);

        $this->get(route('online-store.slots', [
            'token' => $token->token,
            'service_id' => $svc->id,
            'branch_id' => $this->branch->id,
            'date' => now()->subDay()->format('Y-m-d'),
        ]))->assertStatus(422)
            ->assertJson(['success' => false, 'slots' => []]);

        $this->get(route('online-store.slots', [
            'token' => $token->token,
            'service_id' => $svc->id,
            'branch_id' => $this->branch->id,
            'date' => now()->addDays(2)->format('Y-m-d'),
        ]))->assertOk()
            ->assertJson(['success' => true]);
    }
}
