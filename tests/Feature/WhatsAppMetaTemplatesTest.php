<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\NotificationLog;
use App\Models\Pet;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use App\Models\VaccinationReminder;
use App\Services\Notification\WhatsApp\CloudApiProvider;
use App\Services\Notification\WhatsApp\MetaWhatsAppTemplateService;
use App\Services\Notification\WhatsApp\WhatsAppPhoneNormalizer;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppMetaTemplatesTest extends TestCase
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
            'city' => 'Assis Chateaubriand',
            'state' => 'PR',
            'is_active' => true,
            'is_main' => true,
        ]);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'super-admin', 'guard_name' => 'web']);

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

        $this->tutor = Tutor::create([
            'name' => 'Maria Silva',
            'cpf' => '52998224725',
            'phone' => '(44) 99910-2641',
            'email' => 'maria@example.com',
            'whatsapp_opt_in' => true,
            'notify_whatsapp' => true,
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

    public function test_phone_normalizer_handles_parentheses_missing_ddi_leading_zero_ddd55_international_and_invalid(): void
    {
        $this->assertSame('5544999102641', WhatsAppPhoneNormalizer::normalize('(44) 99910-2641'));
        $this->assertSame('5544999102641', WhatsAppPhoneNormalizer::normalize('44 99910-2641'));
        $this->assertSame('5544999102641', WhatsAppPhoneNormalizer::normalize('44999102641'));
        $this->assertSame('554499102641', WhatsAppPhoneNormalizer::normalize('(44) 9910-2641'));
        $this->assertSame('554497219047', WhatsAppPhoneNormalizer::normalize('(044) 9721-9047'));
        $this->assertSame('555581529668', WhatsAppPhoneNormalizer::normalize('(55) 8152-9668'));
        $this->assertSame('5544999102641', WhatsAppPhoneNormalizer::normalize('+55 (44) 99910-2641'));
        $this->assertSame('5544999102641', WhatsAppPhoneNormalizer::normalize('5544999102641'));
        $this->assertSame('595999332379', WhatsAppPhoneNormalizer::normalize('(595) 999332379'));
        $this->assertSame('595999332379', WhatsAppPhoneNormalizer::normalize('+595 999 332379'));

        // Sem DDD ou texto inválido devem retornar null
        $this->assertNull(WhatsAppPhoneNormalizer::normalize('9917-3571'));
        $this->assertNull(WhatsAppPhoneNormalizer::normalize('Não informado'));
        $this->assertNull(WhatsAppPhoneNormalizer::normalize(''));

        // Model Tutor usa o mesmo normalizador
        $this->assertSame('5544999102641', $this->tutor->normalizedWhatsAppPhone());
    }

    public function test_cloud_api_provider_normalizes_parentheses_and_sends_official_template_payload(): void
    {
        Http::fake([
            'https://graph.facebook.com/v21.0/105948372615029/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.TEMPLATE123']],
            ], 200),
        ]);

        $provider = new CloudApiProvider([
            'access_token' => 'EAA_TEST_TOKEN',
            'phone_number_id' => '105948372615029',
            'use_templates' => '1',
            'template_language' => 'pt_BR',
        ]);

        $result = $provider->sendTemplate(
            '(44) 99910-2641',
            'amigo_bicho_vacina_7_dias',
            'pt_BR',
            ['Maria Silva', 'Thor', "Vacina\nV10", '15/12/2026']
        );

        $this->assertTrue($result->success);
        $this->assertSame('wamid.TEMPLATE123', $result->messageId);

        Http::assertSent(function (HttpClientRequest $request) {
            $data = $request->data();
            return $request->url() === 'https://graph.facebook.com/v21.0/105948372615029/messages'
                && $data['messaging_product'] === 'whatsapp'
                && $data['to'] === '5544999102641'
                && $data['type'] === 'template'
                && $data['template']['name'] === 'amigo_bicho_vacina_7_dias'
                && $data['template']['language']['code'] === 'pt_BR'
                && $data['template']['components'][0]['type'] === 'body'
                && $data['template']['components'][0]['parameters'][2]['text'] === 'Vacina V10';
        });
    }

    public function test_cloud_api_provider_rejects_phone_without_ddd_and_extracts_detailed_meta_errors(): void
    {
        Http::fake([
            'https://graph.facebook.com/v21.0/*' => Http::response([
                'error' => [
                    'message' => 'Template name does not exist in the translation',
                    'code' => 132001,
                ],
            ], 400),
        ]);

        $provider = new CloudApiProvider([
            'access_token' => 'EAA_TEST_TOKEN',
            'phone_number_id' => '105948372615029',
            'use_templates' => '1',
        ]);

        $invalidPhoneRes = $provider->sendTemplate('9917-3571', 'amigo_bicho_vacina_7_dias', 'pt_BR', ['Maria']);
        $this->assertFalse($invalidPhoneRes->success);
        $this->assertStringContainsString('DDD', (string) $invalidPhoneRes->error);
        Http::assertNothingSent();

        $metaErrRes = $provider->sendTemplate('(44) 99910-2641', 'modelo_inexistente', 'pt_BR', ['Maria']);
        $this->assertFalse($metaErrRes->success);
        $this->assertStringContainsString('#132001', (string) $metaErrRes->error);
        $this->assertStringContainsString('Template name does not exist', (string) $metaErrRes->error);
    }

    public function test_meta_template_converter_maps_placeholders_sequentially_and_detects_warnings(): void
    {
        $service = app(MetaWhatsAppTemplateService::class);

        $converted = $service->convertInternalTemplateToMeta(
            "Olá, {NOME_TUTOR}!\n\n\nLembrete para {NOME_ANIMAL}: {NOME_VACINA} em {DATA_VACINACAO}."
        );

        $this->assertSame(
            "Olá, {{1}}!\n\nLembrete para {{2}}: {{3}} em {{4}}.",
            $converted['body_text']
        );
        $this->assertSame(
            ['{NOME_TUTOR}', '{NOME_ANIMAL}', '{NOME_VACINA}', '{DATA_VACINACAO}'],
            $converted['parameter_order']
        );
        $this->assertCount(4, $converted['example_values']);
        $this->assertEmpty($converted['warnings']);

        // Valida alerta quando começa ou termina diretamente com variável
        $badConverted = $service->convertInternalTemplateToMeta('{NOME_TUTOR}, seu pet {NOME_ANIMAL}');
        $this->assertCount(2, $badConverted['warnings']);
    }

    public function test_admin_can_save_waba_id_and_export_and_sync_templates_with_meta_api(): void
    {
        $this->actingAs($this->super);

        // 1. Salva credenciais Cloud API + WABA ID + Modo Templates
        $this->put(route('configuracoes.notificacoes.update'), [
            'whatsapp_provider' => 'cloudapi',
            'whatsapp_cloudapi_access_token' => 'EAA_PERMANENT_TOKEN',
            'whatsapp_cloudapi_phone_number_id' => '105948372615029',
            'whatsapp_cloudapi_waba_id' => '998877665544332',
            'whatsapp_cloudapi_use_templates' => '1',
            'whatsapp_cloudapi_template_language' => 'pt_BR',
        ])->assertRedirect(route('configuracoes.notificacoes.index'));

        $this->assertSame('998877665544332', notification_config('whatsapp_cloudapi_waba_id'));
        $this->assertSame('1', notification_config('whatsapp_cloudapi_use_templates'));

        // 2. Exporta 1 modelo para a Meta e valida payload oficial com example.body_text
        Http::fake([
            'https://graph.facebook.com/v21.0/998877665544332/message_templates' => Http::response([
                'id' => 'tpl_meta_001',
                'status' => 'PENDING',
                'category' => 'UTILITY',
            ], 200),
            'https://graph.facebook.com/v21.0/998877665544332/message_templates?*' => Http::response([
                'data' => [
                    [
                        'id' => 'tpl_meta_001',
                        'name' => 'amigo_bicho_vacina_7_dias',
                        'language' => 'pt_BR',
                        'status' => 'APPROVED',
                        'category' => 'UTILITY',
                        'rejected_reason' => 'NONE',
                    ],
                ],
            ], 200),
        ]);

        $this->post(route('vaccination-center.meta-templates.export'), [
            'slot' => 'template_7_days',
        ])->assertRedirect();

        Http::assertSent(function (HttpClientRequest $request) {
            if ($request->method() !== 'POST') {
                return false;
            }
            $data = $request->data();
            return $request->url() === 'https://graph.facebook.com/v21.0/998877665544332/message_templates'
                && $data['name'] === 'amigo_bicho_vacina_7_dias'
                && $data['language'] === 'pt_BR'
                && $data['category'] === 'UTILITY'
                && !empty($data['components'][0]['example']['body_text'][0]);
        });

        // 3. Sincroniza status da Meta -> passa de PENDING para APPROVED
        $this->post(route('vaccination-center.meta-templates.sync'))->assertRedirect();

        $registry = app(MetaWhatsAppTemplateService::class)->getRegistry();
        $this->assertSame('APPROVED', $registry['template_7_days']['status']);
        $this->assertSame('tpl_meta_001', $registry['template_7_days']['meta_template_id']);
    }

    public function test_vaccination_center_dispatches_via_meta_template_when_enabled_and_text_when_disabled(): void
    {
        Setting::set('notification_whatsapp_provider', 'cloudapi');
        Setting::set('notification_whatsapp_cloudapi_access_token', 'EAA_PERMANENT_TOKEN');
        Setting::set('notification_whatsapp_cloudapi_phone_number_id', '105948372615029');
        Setting::set('notification_whatsapp_cloudapi_use_templates', '1');
        Setting::set('notification_whatsapp_cloudapi_template_language', 'pt_BR');

        $vaccination = Vaccination::create([
            'pet_id' => $this->pet->id,
            'vaccine' => 'Vacina Polivalente V10',
            'record_type' => Vaccination::TYPE_VACCINE,
            'date' => today()->subMonths(11)->toDateString(),
            'next_date' => today()->addDays(7)->toDateString(),
            'followup_status' => Vaccination::FOLLOWUP_PENDING,
            'status' => Vaccination::STATUS_APPLIED,
        ]);

        Http::fake([
            'https://graph.facebook.com/v21.0/105948372615029/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.CENTER_TPL_1']],
            ], 200),
        ]);

        $centerService = app(VaccinationNotificationCenterService::class);
        $reminder = $centerService->sendManualWhatsApp(
            $vaccination,
            $this->tutor,
            'Olá Maria Silva, lembrete de vacina V10 do Thor.',
            $this->super->id,
            VaccinationReminder::TYPE_BEFORE_7_DAYS
        );

        $this->assertSame(VaccinationReminder::STATUS_SENT_TO_API, $reminder->status);
        $this->assertSame('wamid.CENTER_TPL_1', $reminder->provider_message_id);

        Http::assertSent(function (HttpClientRequest $request) {
            $data = $request->data();
            return $data['to'] === '5544999102641'
                && $data['type'] === 'template'
                && $data['template']['name'] === 'amigo_bicho_vacina_7_dias'
                && $data['template']['components'][0]['parameters'][0]['text'] === 'Maria Silva'
                && $data['template']['components'][0]['parameters'][1]['text'] === 'Thor';
        });

        $log = NotificationLog::latest('id')->firstOrFail();
        $this->assertStringContainsString('[Template Meta: amigo_bicho_vacina_7_dias]', $log->message);

        // Agora desativa modo Templates -> deve enviar como texto livre mantendo telefone normalizado
        Setting::set('notification_whatsapp_cloudapi_use_templates', '0');

        Http::fake([
            'https://graph.facebook.com/v21.0/105948372615029/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.CENTER_TEXT_2']],
            ], 200),
        ]);

        $reminder2 = $centerService->sendManualWhatsApp(
            $vaccination,
            $this->tutor,
            'Mensagem em texto livre para Maria.',
            $this->super->id,
            VaccinationReminder::TYPE_BEFORE_7_DAYS
        );

        $this->assertSame(VaccinationReminder::STATUS_SENT_TO_API, $reminder2->status);
        Http::assertSent(function (HttpClientRequest $request) {
            $data = $request->data();
            return $data['to'] === '5544999102641'
                && $data['type'] === 'text'
                && $data['text']['body'] === 'Mensagem em texto livre para Maria.';
        });
    }

    public function test_vaccination_center_config_page_renders_meta_templates_manager(): void
    {
        $this->actingAs($this->super);

        $response = $this->get(route('vaccination-center.index', ['tab' => 'configuracoes']));
        $response->assertOk();
        $response->assertSee('Modelos Oficiais na Meta (WhatsApp Cloud API)');
        $response->assertSee('amigo_bicho_vacina_7_dias');
        $response->assertSee('amigo_bicho_banho_tosa');
        $response->assertSee('amigo_bicho_aniversario_pet');
        $response->assertSee('Exportar Todos para a Meta');
        $response->assertSee('Atualizar Status na Meta');
    }

    public function test_notification_config_page_fixes_button_visibility_and_serves_integrated_whatsapp_help_pdf(): void
    {
        $this->actingAs($this->super);

        $page = $this->get(route('configuracoes.notificacoes.index'));
        $page->assertOk();
        $page->assertSee('id="ajuda-tab"', false);
        $page->assertSee('Ajuda');
        $page->assertSee('Guia Passo a Passo: WhatsApp Cloud API + Modo Coexistência (Meta)');
        $page->assertSee('id="whatsapp-help-close-btn"', false);
        $page->assertSee('Voltar / Fechar Ajuda');
        $page->assertSee('id="whatsapp-help-pdf-frame"', false);
        $page->assertSee('class="btn btn-sm btn-success"', false);
        $page->assertSee('Gerenciar e Exportar Modelos para a Meta');

        $inlinePdf = $this->get(route('configuracoes.notificacoes.ajuda-whatsapp-pdf'));
        $inlinePdf->assertOk();
        $inlinePdf->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('inline;', (string) $inlinePdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', file_get_contents($inlinePdf->baseResponse->getFile()->getPathname()));

        $downloadPdf = $this->get(route('configuracoes.notificacoes.ajuda-whatsapp-pdf', ['download' => 1]));
        $downloadPdf->assertOk();
        $this->assertStringContainsString('attachment;', (string) $downloadPdf->headers->get('Content-Disposition'));
    }
}
