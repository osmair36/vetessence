<?php

namespace Tests\Feature\Modules;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Tutor;
use App\Models\TutorLoginCode;
use App\Models\TutorPortalSession;
use App\Models\User;
use App\Services\Portal\TutorOtpService;
use App\Services\Portal\TutorSessionService;
use Carbon\Carbon;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class PortalAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('tutor-otp-req-ip:' . hash('sha256', '127.0.0.1'));

        foreach (['super-admin', 'veterinario', 'tutor'] as $roleName) {
            if (!SpatieRole::where('name', $roleName)->where('guard_name', 'web')->exists()) {
                SpatieRole::create([
                    'name' => $roleName,
                    'guard_name' => 'web',
                    'slug' => $roleName,
                ]);
            }
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function configureCloudApiWithTemplates(string $templateName = 'tutor_login_otp'): void
    {
        Setting::set('notification_whatsapp_provider', 'cloudapi');
        Setting::set('notification_whatsapp_cloudapi_access_token', 'EAA-test-token');
        Setting::set('notification_whatsapp_cloudapi_phone_number_id', '105948372615029');
        Setting::set('notification_whatsapp_cloudapi_use_templates', '1');
        Setting::set('notification_whatsapp_cloudapi_template_language', 'pt_BR');
        Setting::set('notification_whatsapp_otp_template', $templateName);
    }

    /**
     * Solicita um OTP via HTTP com Cloud API fake e retorna o código de 6 dígitos enviado à Meta.
     *
     * @return array{code: ?string, response: \Illuminate\Testing\TestResponse}
     */
    protected function requestOtpAndCaptureCode(string $phone, string $ip = '127.0.0.1'): array
    {
        $capturedCode = null;

        Http::fake([
            'https://graph.facebook.com/*' => function (HttpClientRequest $request) use (&$capturedCode) {
                $body = $request->data();
                $capturedCode = $body['template']['components'][0]['parameters'][0]['text'] ?? null;

                return Http::response([
                    'messaging_product' => 'whatsapp',
                    'messages' => [['id' => 'wamid.test-' . uniqid()]],
                ], 200);
            },
        ]);

        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post(route('portal.login.code'), ['phone' => $phone]);

        return [
            'code' => $capturedCode,
            'response' => $response,
        ];
    }

    protected function decryptPortalCookie(\Illuminate\Testing\TestResponse $response): string
    {
        $cookieName = config('portal.session.cookie_name', 'tutor_portal_session');
        $cookie = collect($response->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === $cookieName);
        $this->assertNotNull($cookie, "Cookie {$cookieName} não encontrado na resposta.");

        $raw = (string) $cookie->getValue();
        try {
            $decrypted = Crypt::decryptString($raw);
            return CookieValuePrefix::remove($decrypted);
        } catch (\Throwable $e) {
            return $raw;
        }
    }

    public function test_portal_login_displays_whatsapp_otp_form_and_redirects_legacy_auth_routes(): void
    {
        $response = $this->get('/portal/login');

        $response->assertOk();
        $response->assertSee('WhatsApp cadastrado');
        $response->assertSee('Código de 6 dígitos');

        $this->get('/portal/register')->assertRedirect('/portal/login');
        $this->get('/portal/forgot-password')->assertRedirect('/portal/login');
        $this->get('/portal/reset-password')->assertRedirect('/portal/login');
    }

    public function test_otp_request_matches_formatted_brazilian_phone_and_sends_meta_template(): void
    {
        $this->configureCloudApiWithTemplates('tutor_login_otp');

        $tutor = Tutor::factory()->create([
            'phone' => '(44) 99910-2641',
            'phone_secondary' => null,
        ]);

        $this->assertSame('5544999102641', $tutor->fresh()->phone_normalized);

        $result = $this->requestOtpAndCaptureCode('(44) 99910-2641');

        $result['response']->assertRedirect();
        $result['response']->assertSessionHas('otp_sent');
        $result['response']->assertSessionHas('otp_masked_phone', '(44) *****-2641');

        $this->assertNotNull($result['code']);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $result['code']);

        $loginCode = TutorLoginCode::where('tutor_id', $tutor->id)->first();
        $this->assertNotNull($loginCode);
        $this->assertNotSame($result['code'], $loginCode->code_hash);
        $this->assertTrue(Hash::check($result['code'], $loginCode->code_hash));

        // Auditoria registrada sem expor o código OTP em texto claro.
        $audit = AuditLog::where('action', 'portal_otp_sent')
            ->where('model_id', $tutor->id)
            ->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($result['code'], json_encode($audit->new_values));
    }

    public function test_otp_request_supports_unique_secondary_phone(): void
    {
        $this->configureCloudApiWithTemplates();

        $tutor = Tutor::factory()->create([
            'phone' => '(44) 99111-2222',
            'phone_secondary' => '(44) 98888-7777',
        ]);

        $result = $this->requestOtpAndCaptureCode('44988887777');
        $this->assertNotNull($result['code']);

        $verify = $this->post(route('portal.login.verify'), [
            'phone' => '(44) 98888-7777',
            'code' => $result['code'],
        ]);

        $verify->assertRedirect(route('portal.dashboard'));
        $this->assertAuthenticatedAs($tutor, 'tutor');
    }

    public function test_otp_validation_authenticates_tutor_and_issues_30_day_persistent_session(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0));
        $this->configureCloudApiWithTemplates();

        $tutor = Tutor::factory()->create(['phone' => '(44) 99910-2641']);
        $requested = $this->requestOtpAndCaptureCode('(44) 99910-2641');

        $response = $this->post(route('portal.login.verify'), [
            'phone' => '44999102641',
            'code' => $requested['code'],
        ]);

        $response->assertRedirect(route('portal.dashboard'));
        $this->assertAuthenticatedAs($tutor, 'tutor');
        $this->assertGuest('web');

        $cookieName = config('portal.session.cookie_name', 'tutor_portal_session');
        $cookie = collect($response->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === $cookieName);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));

        $plainToken = $this->decryptPortalCookie($response);

        $session = TutorPortalSession::where('tutor_id', $tutor->id)->first();
        $this->assertNotNull($session);
        $this->assertSame(hash('sha256', $plainToken), $session->token_hash);
        $this->assertNotSame($plainToken, $session->token_hash);
        $this->assertTrue($session->expires_at->equalTo(Carbon::create(2026, 12, 15, 10, 0, 0)->addDays(30)));
        $this->assertDatabaseHas('audit_logs', ['action' => 'portal_otp_verified', 'model_id' => $tutor->id]);
    }

    public function test_expired_otp_is_rejected(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0));
        $this->configureCloudApiWithTemplates();

        Tutor::factory()->create(['phone' => '(44) 99910-2641']);
        $requested = $this->requestOtpAndCaptureCode('(44) 99910-2641');

        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 6, 0));

        $response = $this->from('/portal/login')->post(route('portal.login.verify'), [
            'phone' => '(44) 99910-2641',
            'code' => $requested['code'],
        ]);

        $response->assertRedirect('/portal/login');
        $response->assertSessionHasErrors('code');
        $this->assertGuest('tutor');
    }

    public function test_incorrect_otp_is_rejected_and_increments_attempts(): void
    {
        $this->configureCloudApiWithTemplates();

        $tutor = Tutor::factory()->create(['phone' => '(44) 99910-2641']);
        $requested = $this->requestOtpAndCaptureCode('(44) 99910-2641');
        $wrongCode = $requested['code'] === '000000' ? '111111' : '000000';

        $response = $this->from('/portal/login')->post(route('portal.login.verify'), [
            'phone' => '(44) 99910-2641',
            'code' => $wrongCode,
        ]);

        $response->assertRedirect('/portal/login');
        $response->assertSessionHasErrors('code');
        $this->assertGuest('tutor');

        $loginCode = TutorLoginCode::where('tutor_id', $tutor->id)->first();
        $this->assertSame(1, (int) $loginCode->attempts);
        $this->assertNull($loginCode->consumed_at);
    }

    public function test_reused_otp_cannot_authenticate_twice(): void
    {
        $this->configureCloudApiWithTemplates();

        Tutor::factory()->create(['phone' => '(44) 99910-2641']);
        $requested = $this->requestOtpAndCaptureCode('(44) 99910-2641');

        // 1ª validação bem-sucedida
        $first = $this->post(route('portal.login.verify'), [
            'phone' => '(44) 99910-2641',
            'code' => $requested['code'],
        ]);
        $first->assertRedirect(route('portal.dashboard'));

        // Logout e tentativa de reutilizar o mesmo código
        Auth::guard('tutor')->logout();
        $this->flushSession();

        $second = $this->from('/portal/login')->post(route('portal.login.verify'), [
            'phone' => '(44) 99910-2641',
            'code' => $requested['code'],
        ]);
        $second->assertRedirect('/portal/login');
        $second->assertSessionHasErrors('code');
        $this->assertGuest('tutor');
    }

    public function test_excessive_validation_attempts_invalidate_code_and_trigger_lockout(): void
    {
        $this->configureCloudApiWithTemplates();

        $tutor = Tutor::factory()->create(['phone' => '(44) 99910-2641']);
        $requested = $this->requestOtpAndCaptureCode('(44) 99910-2641');
        $wrongCode = $requested['code'] === '999999' ? '888888' : '999999';

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('portal.login.verify'), [
                'phone' => '(44) 99910-2641',
                'code' => $wrongCode,
            ])->assertSessionHasErrors('code');
        }

        $loginCode = TutorLoginCode::where('tutor_id', $tutor->id)->first();
        $this->assertNotNull($loginCode->consumed_at);

        // Mesmo tentando o código correto após o bloqueio, deve falhar.
        $this->post(route('portal.login.verify'), [
            'phone' => '(44) 99910-2641',
            'code' => $requested['code'],
        ])->assertSessionHasErrors('code');

        $this->assertGuest('tutor');
    }

    public function test_excessive_otp_requests_are_rate_limited_by_phone_and_ip(): void
    {
        $this->configureCloudApiWithTemplates();
        config(['portal.otp.rate_limit_phone_max' => 3, 'portal.otp.rate_limit_ip_max' => 5]);

        Tutor::factory()->create(['phone' => '(44) 99910-2641']);

        // 3 solicitações dentro do limite para o mesmo telefone
        for ($i = 0; $i < 3; $i++) {
            $res = $this->requestOtpAndCaptureCode('(44) 99910-2641', '10.0.0.1');
            $res['response']->assertSessionHas('otp_sent');
        }

        // 4ª solicitação para o mesmo telefone excede o limite
        $blockedPhone = $this->requestOtpAndCaptureCode('(44) 99910-2641', '10.0.0.2');
        $blockedPhone['response']->assertSessionHasErrors('phone');

        // Limite por IP independente com telefones distintos
        for ($i = 0; $i < 5; $i++) {
            $this->requestOtpAndCaptureCode('(44) 99000-000' . $i, '10.0.0.99')['response']->assertSessionHas('otp_sent');
        }

        $blockedIp = $this->requestOtpAndCaptureCode('(44) 99000-9999', '10.0.0.99');
        $blockedIp['response']->assertSessionHasErrors('phone');
    }

    public function test_nonexistent_phone_returns_generic_message_without_enumeration(): void
    {
        $this->configureCloudApiWithTemplates();
        Http::fake();

        $response = $this->post(route('portal.login.code'), [
            'phone' => '(44) 91234-5678',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('otp_sent', TutorOtpService::GENERIC_SENT_MESSAGE);
        $this->assertSame(0, TutorLoginCode::count());
        Http::assertNothingSent();
    }

    public function test_duplicate_phone_across_tutors_never_sends_or_authenticates(): void
    {
        $this->configureCloudApiWithTemplates();
        Http::fake();

        Tutor::factory()->create(['phone' => '(44) 99910-2641']);
        Tutor::factory()->create(['phone' => '44999102641']);

        $response = $this->post(route('portal.login.code'), [
            'phone' => '(44) 99910-2641',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('otp_sent', TutorOtpService::GENERIC_SENT_MESSAGE);
        $this->assertSame(0, TutorLoginCode::count());
        Http::assertNothingSent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'portal_otp_ambiguous_phone']);
    }

    public function test_whatsapp_provider_failure_invalidates_code_and_returns_safe_error(): void
    {
        $this->configureCloudApiWithTemplates();

        $tutor = Tutor::factory()->create(['phone' => '(44) 99910-2641']);

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'error' => ['code' => 132001, 'message' => 'Template name does not exist in the translation'],
            ], 400),
        ]);

        $response = $this->from('/portal/login')->post(route('portal.login.code'), [
            'phone' => '(44) 99910-2641',
        ]);

        $response->assertRedirect('/portal/login');
        $response->assertSessionHasErrors('phone');

        $loginCode = TutorLoginCode::where('tutor_id', $tutor->id)->first();
        $this->assertNotNull($loginCode);
        $this->assertNotNull($loginCode->consumed_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'portal_otp_send_failed', 'model_id' => $tutor->id]);
    }

    public function test_persistent_session_restores_authentication_and_expires_absolutely_after_30_days(): void
    {
        $start = Carbon::create(2026, 12, 15, 12, 0, 0);
        Carbon::setTestNow($start);
        $this->configureCloudApiWithTemplates();

        $tutor = Tutor::factory()->create(['phone' => '(44) 99910-2641']);
        $requested = $this->requestOtpAndCaptureCode('(44) 99910-2641');

        $loginRes = $this->post(route('portal.login.verify'), [
            'phone' => '(44) 99910-2641',
            'code' => $requested['code'],
        ]);
        $loginRes->assertRedirect(route('portal.dashboard'));

        $cookieName = config('portal.session.cookie_name', 'tutor_portal_session');
        $plainToken = $this->decryptPortalCookie($loginRes);

        $sessionRecord = TutorPortalSession::where('tutor_id', $tutor->id)->firstOrFail();
        $originalExpiry = $sessionRecord->expires_at->copy();

        // Simula fechamento do navegador (sessão PHP perdida), mantendo apenas o cookie persistente no dia 15.
        Auth::guard('tutor')->logout();
        $this->flushSession();
        Carbon::setTestNow($start->copy()->addDays(15));

        $day15 = $this->withCookie($cookieName, $plainToken)->get(route('portal.dashboard'));
        $day15->assertOk();
        $this->assertAuthenticatedAs($tutor, 'tutor');

        // A expiração absoluta NÃO pode ter sido prorrogada pela atividade do dia 15.
        $this->assertTrue($sessionRecord->fresh()->expires_at->equalTo($originalExpiry));

        // Dia 29 ainda válido.
        Auth::guard('tutor')->logout();
        $this->flushSession();
        Carbon::setTestNow($start->copy()->addDays(29));
        $this->withCookie($cookieName, $plainToken)->get(route('portal.dashboard'))->assertOk();

        // Após 30 dias + 1 minuto: expirado, exige novo OTP.
        Carbon::setTestNow($start->copy()->addDays(30)->addMinute());
        $expiredRes = $this->withCookie($cookieName, $plainToken)->get(route('portal.dashboard'));
        $expiredRes->assertRedirect(route('portal.login'));
        $this->assertGuest('tutor');
    }

    public function test_session_revocation_and_logout_invalidate_persistent_token(): void
    {
        $this->configureCloudApiWithTemplates();

        $tutor = Tutor::factory()->create(['phone' => '(44) 99910-2641']);
        $requested = $this->requestOtpAndCaptureCode('(44) 99910-2641');

        $loginRes = $this->post(route('portal.login.verify'), [
            'phone' => '(44) 99910-2641',
            'code' => $requested['code'],
        ]);

        $cookieName = config('portal.session.cookie_name', 'tutor_portal_session');
        $plainToken = $this->decryptPortalCookie($loginRes);

        // Logout revoga o token no banco e limpa o cookie.
        $logoutRes = $this->withCookie($cookieName, $plainToken)->post(route('portal.logout'));
        $logoutRes->assertRedirect(route('portal.login'));
        $this->assertGuest('tutor');

        $session = TutorPortalSession::where('tutor_id', $tutor->id)->firstOrFail();
        $this->assertNotNull($session->revoked_at);

        // Reutilização do cookie antigo é recusada.
        $this->flushSession();
        $this->withCookie($cookieName, $plainToken)
            ->get(route('portal.dashboard'))
            ->assertRedirect(route('portal.login'));

        // Teste de revogação global (revokeAllForTutor).
        $session2 = TutorPortalSession::create([
            'tutor_id' => $tutor->id,
            'token_hash' => hash('sha256', str_repeat('a', 64)),
            'expires_at' => now()->addDays(30),
            'last_used_at' => now(),
        ]);
        $revokedCount = app(TutorSessionService::class)->revokeAllForTutor($tutor, null, 'security_test');
        $this->assertSame(1, $revokedCount);
        $this->assertNotNull($session2->fresh()->revoked_at);
    }

    public function test_strict_separation_between_tutor_and_staff_authentication(): void
    {
        $this->configureCloudApiWithTemplates();

        // 1. Conta com perfil tutor não pode logar em /login com e-mail e senha.
        $tutorUser = User::factory()->create([
            'email' => 'tutor.login@test.com',
            'password' => Hash::make('password'),
            'role_id' => null,
            'is_active' => true,
            'can_login' => true,
        ]);
        $tutorUser->assignRole('tutor');

        $tutor = Tutor::factory()->create([
            'user_id' => $tutorUser->id,
            'email' => 'tutor.login@test.com',
            'phone' => '(44) 99910-2641',
            'password' => Hash::make('password'),
        ]);

        $this->from('/login')->post('/login', [
            'email' => 'tutor.login@test.com',
            'password' => 'password',
        ])->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertGuest('web');
        $this->assertGuest('tutor');

        // 2. Tutor autenticado no portal não acessa o ambiente administrativo (/dashboard).
        $requested = $this->requestOtpAndCaptureCode('(44) 99910-2641');
        $loginRes = $this->post(route('portal.login.verify'), [
            'phone' => '(44) 99910-2641',
            'code' => $requested['code'],
        ]);
        $loginRes->assertRedirect(route('portal.dashboard'));

        $cookieName = config('portal.session.cookie_name', 'tutor_portal_session');
        $plainToken = $this->decryptPortalCookie($loginRes);

        $this->withCookie($cookieName, $plainToken)
            ->get('/dashboard')
            ->assertRedirect(route('login'));

        // 3. Funcionário continua autenticando por e-mail/senha e revoga eventual sessão do portal.
        $adminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $staff = User::factory()->create([
            'email' => 'staff@amigobicho.com.br',
            'password' => Hash::make('secret123'),
            'role_id' => $adminRole->id,
            'is_active' => true,
            'can_login' => true,
        ]);
        $staff->assignRole('super-admin');

        $staffLogin = $this->withCookie($cookieName, $plainToken)->post('/login', [
            'email' => 'staff@amigobicho.com.br',
            'password' => 'secret123',
        ]);
        $staffLogin->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($staff, 'web');
        $this->assertGuest('tutor');

        // Sessão persistente do tutor foi revogada na troca para equipe.
        $this->assertNotNull(TutorPortalSession::where('tutor_id', $tutor->id)->first()->revoked_at);

        // Equipe autenticada em web NÃO acessa /portal/dashboard como tutor.
        $this->get('/portal/dashboard')->assertRedirect(route('portal.login'));
    }

    public function test_cross_tutor_access_is_blocked_on_portal_resources(): void
    {
        $branch = Branch::factory()->create(['is_active' => true]);

        $tutorA = Tutor::factory()->create(['phone' => '(44) 99111-0001']);
        $tutorB = Tutor::factory()->create(['phone' => '(44) 99222-0002']);

        $petB = Pet::factory()->create(['created_at_branch_id' => $branch->id]);
        $petB->tutors()->attach($tutorB->id, ['is_primary' => true]);

        $vet = User::factory()->create(['is_active' => true, 'is_veterinarian' => true]);
        $appointmentB = Appointment::factory()->create([
            'pet_id' => $petB->id,
            'vet_id' => $vet->id,
            'branch_id' => $branch->id,
        ]);
        $invoiceB = Invoice::factory()->create([
            'tutor_id' => $tutorB->id,
            'pet_id' => $petB->id,
            'branch_id' => $branch->id,
            'status' => 'pending',
        ]);
        MedicalRecord::factory()->create([
            'pet_id' => $petB->id,
            'user_id' => $vet->id,
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($tutorA, 'tutor')
            ->get(route('portal.pets.show', $petB->id))
            ->assertNotFound();

        $this->actingAs($tutorA, 'tutor')
            ->get(route('portal.appointments.show', $appointmentB->id))
            ->assertNotFound();

        $this->actingAs($tutorA, 'tutor')
            ->get(route('portal.invoices.show', $invoiceB->id))
            ->assertNotFound();

        $this->actingAs($tutorA, 'tutor')
            ->get(route('portal.invoices.download', $invoiceB->id))
            ->assertNotFound();

        $this->actingAs($tutorA, 'tutor')
            ->post(route('portal.invoices.checkout', $invoiceB->id))
            ->assertNotFound();

        $this->actingAs($tutorA, 'tutor')
            ->get(route('portal.medical-records.show', $petB->id))
            ->assertNotFound();
    }

    public function test_tutor_dashboard_requires_tutor_authentication(): void
    {
        $response = $this->get('/portal/dashboard');

        $response->assertRedirect(route('portal.login'));
    }

    public function test_prune_command_removes_old_expired_records_and_preserves_active_sessions(): void
    {
        $tutor = Tutor::factory()->create(['phone' => '(44) 99910-2641']);

        $oldCode = TutorLoginCode::create([
            'tutor_id' => $tutor->id,
            'phone_hash' => hash('sha256', '5544999102641'),
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->subDays(10),
        ]);

        $oldSession = TutorPortalSession::create([
            'tutor_id' => $tutor->id,
            'token_hash' => hash('sha256', str_repeat('b', 64)),
            'expires_at' => now()->subDays(10),
            'last_used_at' => now()->subDays(11),
        ]);

        $activeSession = TutorPortalSession::create([
            'tutor_id' => $tutor->id,
            'token_hash' => hash('sha256', str_repeat('c', 64)),
            'expires_at' => now()->addDays(20),
            'last_used_at' => now(),
        ]);

        Artisan::call('portal:prune-auth', ['--days' => 7]);

        $this->assertDatabaseMissing('tutor_login_codes', ['id' => $oldCode->id]);
        $this->assertDatabaseMissing('tutor_portal_sessions', ['id' => $oldSession->id]);
        $this->assertDatabaseHas('tutor_portal_sessions', ['id' => $activeSession->id]);
    }
}
