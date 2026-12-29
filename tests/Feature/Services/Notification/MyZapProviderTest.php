<?php

namespace Tests\Feature\Services\Notification;

use App\Models\CommunicationQueue;
use App\Models\OnlineOrder;
use App\Models\Pet;
use App\Models\Setting;
use App\Models\Tutor;
use App\Models\TutorNotification;
use App\Models\User;
use App\Services\Notification\NotificationService;
use App\Services\Notification\WhatsApp\MyZapClient;
use App\Services\Notification\WhatsApp\MyZapProvider;
use App\Services\OnlineOrders\OnlineOrderNotificationService;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MyZapProviderTest extends TestCase
{
    use RefreshDatabase;

    private string $pasta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pasta = sys_get_temp_dir().'/myzap-test-'.uniqid();
        File::makeDirectory($this->pasta.'/staging', 0755, true);
        File::put(
            $this->pasta.'/.env',
            "PORT=3999\r\nTOKEN=tok_sec_123\r\nSESSION_NAME=AmigoBicho_test\r\nSESSION_KEY=chave_sec_456\r\n"
        );
        config(['myzap.path' => $this->pasta, 'myzap.intervalo' => 5]);
        Cache::forget('myzap:ultimo_envio');
        Sleep::fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->pasta);
        parent::tearDown();
    }

    private function enviar(string $numero = '(44) 99999-8888', ?string $media = null)
    {
        return app(MyZapProvider::class)->send('Clinica', $numero, 'Ola tutor', $media);
    }

    private function administrador(): User
    {
        $permissao = Permission::firstOrCreate(['name' => 'configuracoes.view', 'guard_name' => 'web']);
        $papel = Role::firstOrCreate(['name' => 'myzap-admin-test', 'guard_name' => 'web'], ['slug' => 'myzap-admin-test']);
        $papel->givePermissionTo($permissao);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($papel);

        return $user;
    }

    public function test_resolve_myzap_por_padrao_quando_configuracao_vazia_e_preserva_escolha_explicita(): void
    {
        // Sem configuracao gravada -> resolve MyZap automaticamente
        Setting::where('key', 'notification_whatsapp_provider')->delete();
        Cache::flush();

        $this->assertInstanceOf(MyZapProvider::class, app(NotificationService::class)->resolveWhatsAppProvider());

        // Escolha explicita antiga e preservada
        Setting::set('notification_whatsapp_provider', 'zapi');
        $this->assertInstanceOf(
            \App\Services\Notification\WhatsApp\ZapiProvider::class,
            app(NotificationService::class)->resolveWhatsAppProvider()
        );

        // Escolha explicita MyZap
        Setting::set('notification_whatsapp_provider', 'myzap');
        $this->assertInstanceOf(MyZapProvider::class, app(NotificationService::class)->resolveWhatsAppProvider());
    }

    public function test_envia_texto_com_telefone_normalizado_e_ambos_cabecalhos_de_seguranca(): void
    {
        Http::fake(['127.0.0.1:3999/*' => Http::response(['messageId' => 'msg_abc_1'])]);

        $resultado = $this->enviar();

        $this->assertTrue($resultado->success);
        $this->assertSame('msg_abc_1', $resultado->messageId);
        Http::assertSent(fn ($r) => $r->url() === 'http://127.0.0.1:3999/sendText'
            && $r->hasHeader('apitoken', 'tok_sec_123')
            && $r->hasHeader('sessionkey', 'chave_sec_456')
            && $r['number'] === '5544999998888'
            && $r['session'] === 'AmigoBicho_test');
    }

    public function test_envia_imagem_e_documento_via_staging_controlado_e_limpa_arquivo_temporario(): void
    {
        Http::fake(['127.0.0.1:3999/*' => Http::response(['messageId' => 'media_ok'])]);

        $imgSrc = storage_path('app/test-myzap-'.uniqid().'.png');
        $pdfSrc = storage_path('app/test-myzap-'.uniqid().'.pdf');
        File::put($imgSrc, 'fake-png-content');
        File::put($pdfSrc, '%PDF-1.4 fake-pdf');

        try {
            $resImg = $this->enviar('(44) 99999-8888', $imgSrc);
            $this->assertTrue($resImg->success);

            $resPdf = $this->enviar('(44) 99999-8888', $pdfSrc);
            $this->assertTrue($resPdf->success);

            Http::assertSent(fn ($r) => $r->url() === 'http://127.0.0.1:3999/sendImage'
                && str_contains((string) $r['path'], 'staging'));
            Http::assertSent(fn ($r) => $r->url() === 'http://127.0.0.1:3999/sendFile'
                && str_contains((string) $r['path'], 'staging'));

            // Staging deve ficar limpo apos o envio
            $stagedFiles = collect(File::files($this->pasta.'/staging'))
                ->reject(fn ($f) => $f->getFilename() === '.gitkeep');
            $this->assertCount(0, $stagedFiles);
        } finally {
            @unlink($imgSrc);
            @unlink($pdfSrc);
        }
    }

    public function test_bloqueia_ssrf_url_remota_e_path_traversal_em_anexos(): void
    {
        Http::fake();

        $ssrf = $this->enviar('(44) 99999-8888', 'http://169.254.169.254/latest/meta-data/');
        $this->assertFalse($ssrf->success);
        $this->assertStringContainsString('SSRF', (string) $ssrf->error);

        $outside = $this->enviar('(44) 99999-8888', base_path('composer.json'));
        $this->assertFalse($outside->success);
        $this->assertStringContainsString('negado', (string) $outside->error);

        Http::assertNothingSent();
    }

    public function test_telefone_invalido_nao_chama_o_servico(): void
    {
        Http::fake();

        $this->assertFalse($this->enviar('123')->success);
        Http::assertNothingSent();
    }

    public function test_desconectado_e_fora_do_ar_retornam_falha_sem_confirmar_entrega(): void
    {
        Http::fake(['*' => Http::response(['message' => 'WhatsApp nao conectado.'], 503)]);
        $resOffline = $this->enviar();
        $this->assertFalse($resOffline->success);
        $this->assertStringContainsString('conectado', (string) $resOffline->error);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(fn () => throw new ConnectionException('recusada'));
        $resConn = $this->enviar();
        $this->assertFalse($resConn->success);
        $this->assertStringContainsString('Sem resposta', (string) $resConn->error);
    }

    public function test_sem_env_informa_que_o_servico_nao_foi_iniciado(): void
    {
        File::delete($this->pasta.'/.env');

        $res = $this->enviar();
        $this->assertFalse($res->success);
        $this->assertStringContainsString('não foi iniciado', (string) $res->error);
    }

    public function test_espaca_envios_no_console_com_throttling(): void
    {
        Http::fake(['*' => Http::response(['messageId' => 'm1'])]);

        $this->enviar();
        $this->enviar();

        Sleep::assertSleptTimes(1);
    }

    public function test_vinculado_depende_do_arquivo_de_pareamento(): void
    {
        $this->assertFalse(app(MyZapClient::class)->vinculado());

        File::makeDirectory($this->pasta.'/tokens', 0755, true);
        File::put($this->pasta.'/tokens/AmigoBicho_test.paired', '1');

        $this->assertTrue(app(MyZapClient::class)->vinculado());
    }

    public function test_fila_nao_roda_em_paralelo(): void
    {
        $lock = Cache::lock('notificacoes:fila', 60);
        $this->assertTrue($lock->get());

        $this->artisan('queue:process')
            ->expectsOutput('A fila já está sendo processada.')
            ->assertSuccessful();

        $lock->release();
    }

    public function test_disparo_de_lembretes_nao_roda_em_paralelo(): void
    {
        $lock = Cache::lock('notificacoes:lembretes', 60);
        $this->assertTrue($lock->get());

        $resultado = app(VaccinationNotificationCenterService::class)
            ->dispatchPendingReminders(10, false);

        $this->assertSame(0, $resultado['processed']);
        $lock->release();
    }

    public function test_desconectado_mantem_a_fila_de_whatsapp_pendente(): void
    {
        Setting::set('notification_whatsapp_provider', 'myzap');
        Http::fake(['*' => Http::response(['connected' => false, 'status' => 'qrcode'])]);
        $item = CommunicationQueue::factory()->create([
            'channel' => 'whatsapp',
            'destination' => '44999998888',
            'scheduled_at' => now()->subMinute(),
            'status' => 'pending',
        ]);

        $this->artisan('queue:process')->assertSuccessful();

        $this->assertSame('pending', $item->fresh()->status);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/sendText'));
    }

    public function test_aguardando_conexao_vale_para_myzap_default_e_nao_afeta_zapi(): void
    {
        Http::fake(fn () => throw new ConnectionException('recusada'));

        Setting::set('notification_whatsapp_provider', 'zapi');
        $this->assertFalse(MyZapClient::aguardandoConexao());

        Setting::set('notification_whatsapp_provider', '');
        $this->assertTrue(MyZapClient::aguardandoConexao());

        Setting::set('notification_whatsapp_provider', 'myzap');
        $this->assertTrue(MyZapClient::aguardandoConexao());
    }

    public function test_tela_notificacoes_pre_seleciona_myzap_e_suporta_aba_whatsapp(): void
    {
        $admin = $this->administrador();
        Setting::where('key', 'notification_whatsapp_provider')->delete();
        Cache::flush();

        $this->actingAs($admin)
            ->get(route('configuracoes.notificacoes.index', ['tab' => 'whatsapp']))
            ->assertOk()
            ->assertSee('id="myzap-painel"', false)
            ->assertSee('Conectar WhatsApp')
            ->assertSee('<option value="myzap" selected>', false);

        $this->actingAs($admin)
            ->put(route('configuracoes.notificacoes.update'), ['whatsapp_provider' => 'myzap'])
            ->assertSessionHasNoErrors();
        $this->assertSame('myzap', Setting::get('notification_whatsapp_provider'));
    }

    public function test_status_configuracoes_repassa_somente_campos_seguros_e_bloqueia_sem_permissao(): void
    {
        Http::fake([
            '127.0.0.1:3999/session/status' => Http::response([
                'status' => 'qrcode',
                'connected' => false,
                'qrCode' => 'data:image/png;base64,AAA',
                'session' => 'AmigoBicho_test',
                'apitoken' => 'segredo-nunca-expor',
            ]),
        ]);

        $this->actingAs($this->administrador())
            ->getJson(route('configuracoes.notificacoes.myzap.status'))
            ->assertOk()
            ->assertExactJson([
                'status' => 'qrcode',
                'connected' => false,
                'qrCode' => 'data:image/png;base64,AAA',
            ]);

        Http::fake();
        $semPermissao = User::factory()->create(['is_active' => true]);
        $resposta = $this->actingAs($semPermissao)
            ->getJson(route('configuracoes.notificacoes.myzap.status'));

        $this->assertNotSame(200, $resposta->status());
    }

    public function test_endpoint_global_topbar_nunca_expoe_qr_nem_segredos_e_botao_fica_a_esquerda_do_sino(): void
    {
        $superRole = \App\Models\Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Administrador', 'description' => 'Super Admin']
        );
        $admin = User::factory()->create(['role_id' => $superRole->id, 'is_active' => true]);

        Http::fake([
            '127.0.0.1:3999/session/status' => Http::response([
                'status' => 'connected',
                'connected' => true,
                'phone' => '5544998330660',
                'pushname' => 'Clínica Amigo Bicho',
                'qrCode' => 'data:image/png;base64,SEGREDO',
            ]),
        ]);

        $this->actingAs($admin)
            ->getJson(route('myzap.global-status'))
            ->assertOk()
            ->assertJsonPath('connected', true)
            ->assertJsonPath('status', 'connected')
            ->assertJsonPath('phone', '5544998330660')
            ->assertJsonPath('pushname', 'Clínica Amigo Bicho')
            ->assertJsonPath('can_manage', true)
            ->assertJsonMissingPath('qrCode');

        $dash = $this->actingAs($admin)->get(route('dashboard'));
        $dash->assertOk();
        $html = $dash->getContent();

        $waBtnPos = strpos($html, 'id="abWaStatusBtn"');
        $bellPos = strpos($html, 'id="abGroomingNotifBtn"');

        $this->assertNotFalse($waBtnPos);
        $this->assertNotFalse($bellPos);
        $this->assertLessThan($bellPos, $waBtnPos, 'O botão Status da Conexão deve ficar imediatamente à esquerda do sino.');
        $this->assertStringContainsString('Status da Conexão', $html);
        $this->assertStringNotContainsString('127.0.0.1:3333', $html);
    }

    public function test_notificacao_portal_e_pedido_online_usam_myzap_por_padrao(): void
    {
        Setting::where('key', 'notification_whatsapp_provider')->delete();
        Cache::flush();

        Http::fake(['127.0.0.1:3999/sendText' => Http::response(['messageId' => 'portal_ok'])]);

        $tutor = Tutor::factory()->create([
            'phone' => '(44) 99833-0660',
            'notify_whatsapp' => true,
            'whatsapp_opt_in' => true,
        ]);

        $notif = TutorNotification::create([
            'tutor_id' => $tutor->id,
            'category' => 'appointment',
            'title' => 'Consulta confirmada',
            'body' => 'Seu agendamento foi confirmado.',
            'channel_summary' => 'portal',
            'idempotency_key' => 'myzap-portal-test-'.uniqid(),
        ]);

        $job = new \App\Jobs\DispatchPortalExternalNotificationJob($notif->id, true, false);
        $job->handle(app(NotificationService::class));

        Http::assertSent(fn ($r) => $r->url() === 'http://127.0.0.1:3999/sendText'
            && $r['number'] === '5544998330660');
        $this->assertStringContainsString('whatsapp', (string) $notif->fresh()->channel_summary);
    }
}
