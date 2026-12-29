<?php

namespace Tests\Feature;

use App\Console\Commands\RunInternalSchedulerDaemonCommand;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Pet;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use App\Models\VaccinationReminder;
use App\Services\Notification\WhatsApp\WhatsAppFooterService;
use App\Services\OnlineOrders\OnlineStoreCtaService;
use App\Services\SetupWizardService;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class WhatsAppFooterAndSchedulerUxTest extends TestCase
{
    use RefreshDatabase;

    protected User $super;
    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Amigo Bicho — Unidade Matriz',
            'slug' => 'amigo-bicho-matriz',
            'cnpj' => '14.961.720/0001-28',
            'phone' => '(44) 9833-0660',
            'email' => 'amigobicho665@gmail.com',
            'is_main' => true,
            'is_active' => true,
        ]);

        $role = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Administrador']);

        $this->super = User::factory()->create([
            'name' => 'Super Administrador',
            'email' => 'super@vet.com',
            'role_id' => $role->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
    }

    public function test_whatsapp_footer_strips_legacy_online_store_block_and_appends_institutional_contacts(): void
    {
        $ctaService = app(OnlineStoreCtaService::class);
        $this->assertFalse($ctaService->isEnabled());

        $footerService = app(WhatsAppFooterService::class);

        $legacyMessage = "Olá, Maria! 🐾\n\nVacina do Thor amanhã.\n\n"
            . "━━━━━━━━━━━━━━━━━━\n"
            . "🛒 *Comprar / Agendar Online*\n"
            . "Compre produtos e agende serviços direto pelo WhatsApp:\n"
            . "👉 http://localhost:8181/loja/d8641a3f24e28261385a13b3abf03555bd4d77eb17246454b607dc7dc8f753b9";

        $result = $footerService->appendFooter($legacyMessage, false);

        $this->assertStringNotContainsString('Comprar / Agendar Online', $result);
        $this->assertStringNotContainsString('/loja/', $result);
        $this->assertStringContainsString('Amigo Bicho', $result);
        $this->assertStringContainsString('(44) 9833-0660', $result);
        $this->assertStringContainsString('amigobicho665@gmail.com', $result);
        $this->assertStringContainsString('Assis Chateaubriand', $result);

        // Idempotente: chamar novamente não duplica o rodapé
        $secondPass = $footerService->appendFooter($result, false);
        $this->assertSame($result, $secondPass);
    }

    public function test_vaccination_center_rendered_messages_use_institutional_footer_without_store_link_by_default(): void
    {
        $tutor = Tutor::create([
            'name' => 'Fernanda Lima',
            'phone' => '44998330660',
            'whatsapp' => '44998330660',
            'branch_id' => $this->branch->id,
        ]);

        $pet = Pet::create([
            'tutor_id' => $tutor->id,
            'name' => 'Thor',
            'species' => 'Canina',
            'breed' => 'Golden',
            'created_at_branch_id' => $this->branch->id,
        ]);

        $vac = Vaccination::create([
            'pet_id' => $pet->id,
            'vaccine' => 'V10',
            'date' => now()->subMonths(11)->toDateString(),
            'next_date' => now()->addDays(2)->toDateString(),
            'status' => Vaccination::STATUS_APPLIED,
            'followup_status' => Vaccination::FOLLOWUP_PENDING,
            'record_type' => Vaccination::TYPE_VACCINE,
        ]);

        $appt = Appointment::create([
            'branch_id' => $this->branch->id,
            'pet_id' => $pet->id,
            'date' => now()->addDay()->toDateString(),
            'time' => '10:00',
            'duration' => 60,
            'type' => 'grooming',
            'status' => 'scheduled',
            'reason' => 'Banho e Tosa',
        ]);

        $center = app(VaccinationNotificationCenterService::class);

        foreach ([
            $center->renderMessage($vac, $tutor, VaccinationReminder::TYPE_BEFORE_2_DAYS),
            $center->renderBirthdayMessage($pet, $tutor),
            $center->renderGroomingMessage($appt, $tutor),
        ] as $rendered) {
            $this->assertTrue($rendered['ok']);
            $this->assertStringNotContainsString('/loja/', $rendered['message']);
            $this->assertStringNotContainsString('Comprar / Agendar Online', $rendered['message']);
            $this->assertStringContainsString('amigobicho665@gmail.com', $rendered['message']);
            $this->assertStringContainsString('(44) 9833-0660', $rendered['message']);
        }
    }

    public function test_vaccination_center_hides_meta_templates_card_unless_cloudapi_is_selected(): void
    {
        $this->actingAs($this->super);

        // Com MyZap (padrão): card Meta NÃO aparece
        Setting::set('notification_whatsapp_provider', 'myzap');
        $this->get(route('vaccination-center.index', ['tab' => 'configuracoes']))
            ->assertOk()
            ->assertSee('Rodapé Padrão das Mensagens WhatsApp')
            ->assertSee('amigobicho665@gmail.com')
            ->assertDontSee('id="meta-templates-card"', false);

        // Com Meta Cloud API: card Meta APARECE
        Setting::set('notification_whatsapp_provider', 'cloudapi');
        $this->get(route('vaccination-center.index', ['tab' => 'configuracoes']))
            ->assertOk()
            ->assertSee('id="meta-templates-card"', false);
    }

    public function test_setup_wizard_step3_uses_internal_scheduler_and_step4_is_whatsapp_api_hiding_meta_fields_when_myzap(): void
    {
        $this->actingAs($this->super);

        Setting::set('setup_wizard.environment_mode', SetupWizardService::MODE_SERVER);
        Setting::set('notification_whatsapp_provider', 'myzap');
        app(SetupWizardService::class)->forgetCache();

        // Step 3: Automação Interna (sem Rotina Windows)
        $this->get(route('setup-wizard.index', ['step' => 'windows_scheduler']))
            ->assertOk()
            ->assertSee('Automação Interna')
            ->assertSee('Agendador Interno Integrado')
            ->assertSee('WhatsApp API')
            ->assertDontSee('4. WhatsApp Meta')
            ->assertDontSee('3. Rotina Windows');

        // Step 4 com MyZap: campos Meta ocultos inicialmente
        $responseMyzap = $this->get(route('setup-wizard.index', ['step' => 'whatsapp_meta']))
            ->assertOk()
            ->assertSee('Passo 4 — WhatsApp API')
            ->assertSee('id="wizard-meta-only-fields" style="display:none;"', false)
            ->assertSee('id="wizard-meta-actions" style="display:none;"', false);

        // Step 4 com Meta Cloud API: campos Meta visíveis
        Setting::set('notification_whatsapp_provider', 'cloudapi');
        $this->get(route('setup-wizard.index', ['step' => 'whatsapp_meta']))
            ->assertOk()
            ->assertSee('Passo 4 — WhatsApp API')
            ->assertSee('id="wizard-meta-only-fields" style=""', false)
            ->assertSee('id="wizard-meta-actions" style=""', false);
    }

    public function test_internal_scheduler_daemon_once_runs_silently_and_writes_heartbeat(): void
    {
        $heartbeatPath = RunInternalSchedulerDaemonCommand::heartbeatFilePath();
        @unlink($heartbeatPath);

        $exitCode = Artisan::call('scheduler:daemon', ['--once' => true]);
        $this->assertSame(0, $exitCode);
        $this->assertFileExists($heartbeatPath);

        $data = json_decode((string) file_get_contents($heartbeatPath), true);
        $this->assertIsArray($data);
        $this->assertSame('running', $data['status'] ?? null);
        $this->assertSame(1, $data['ticks'] ?? null);

        @unlink($heartbeatPath);
    }

    public function test_dashboard_topbar_renders_3d_whatsapp_svg_on_status_button(): void
    {
        $this->actingAs($this->super);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="abWaStatusBtn"', false)
            ->assertSee('class="ab-wa-3d-svg"', false)
            ->assertSee('id="abWa3dFill"', false);
    }
}
