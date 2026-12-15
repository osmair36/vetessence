<?php

namespace Tests\Feature\Portal;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\Pet;
use App\Models\PetExamResult;
use App\Models\Setting;
use App\Models\Tutor;
use App\Models\TutorNotification;
use App\Models\TutorPortalSession;
use App\Models\Vaccination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PortalConsolidationTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Clínica Matriz Amigo Bicho',
            'slug' => 'matriz',
            'is_active' => true,
        ]);
    }

    public function test_unified_dashboard_displays_all_modules_and_isolates_other_tutors(): void
    {
        $tutorA = Tutor::create([
            'name' => 'Maria Consolidada',
            'phone' => '(44) 99911-2233',
            'email' => 'maria@example.com',
        ]);
        $tutorB = Tutor::create([
            'name' => 'João Outro',
            'phone' => '(44) 98822-3344',
            'email' => 'joao@example.com',
        ]);

        $petA = Pet::create(['name' => 'Thor', 'species' => 'dog', 'breed' => 'Golden', 'gender' => 'male', 'is_active' => true]);
        $petB = Pet::create(['name' => 'SecretoB', 'species' => 'cat', 'breed' => 'Siamês', 'gender' => 'female', 'is_active' => true]);
        $tutorA->pets()->attach($petA->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);
        $tutorB->pets()->attach($petB->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);

        Appointment::create([
            'pet_id' => $petA->id,
            'branch_id' => $this->branch->id,
            'type' => 'consultation',
            'date' => today()->addDays(2)->toDateString(),
            'time' => '10:30:00',
            'status' => 'confirmed',
            'reason' => 'Consulta de rotina',
        ]);

        Vaccination::create([
            'pet_id' => $petA->id,
            'vaccine' => 'V10 Polivalente',
            'date' => today()->subYear()->toDateString(),
            'next_date' => today()->subDays(5)->toDateString(),
            'status' => 'applied',
        ]);

        PetExamResult::withoutBranch()->create([
            'pet_id' => $petA->id,
            'branch_id' => $this->branch->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Hemograma Thor',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => today()->subDay()->toDateString(),
            'result_date' => today()->toDateString(),
            'shared_with_tutor' => true,
        ]);

        PetExamResult::withoutBranch()->create([
            'pet_id' => $petB->id,
            'branch_id' => $this->branch->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Exame Confidencial Tutor B',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => today()->toDateString(),
            'shared_with_tutor' => true,
        ]);

        OnlineOrder::create([
            'order_number' => 'PED-CONSOL-001',
            'public_token' => bin2hex(random_bytes(16)),
            'tutor_id' => $tutorA->id,
            'pet_id' => $petA->id,
            'branch_id' => $this->branch->id,
            'origin' => 'portal',
            'status' => OnlineOrder::STATUS_PREPARING,
            'fulfillment_type' => OnlineOrder::FULFILLMENT_PICKUP,
            'subtotal' => 89.90,
            'delivery_fee' => 0,
            'total' => 89.90,
        ]);

        OnlineOrder::create([
            'order_number' => 'PED-SECRETO-B',
            'public_token' => bin2hex(random_bytes(16)),
            'tutor_id' => $tutorB->id,
            'pet_id' => $petB->id,
            'branch_id' => $this->branch->id,
            'origin' => 'portal',
            'status' => OnlineOrder::STATUS_PREPARING,
            'fulfillment_type' => OnlineOrder::FULFILLMENT_PICKUP,
            'subtotal' => 50.00,
            'delivery_fee' => 0,
            'total' => 50.00,
        ]);

        Invoice::create([
            'tutor_id' => $tutorA->id,
            'branch_id' => $this->branch->id,
            'invoice_number' => 'FAT-CONS-1',
            'date' => today()->toDateString(),
            'due_date' => today()->addDays(5)->toDateString(),
            'subtotal' => 120.00,
            'total' => 120.00,
            'status' => 'pending',
        ]);

        TutorNotification::create([
            'tutor_id' => $tutorA->id,
            'category' => 'exam',
            'title' => 'Resultado liberado para Thor',
            'body' => 'Hemograma disponível em PDF.',
        ]);

        TutorNotification::create([
            'tutor_id' => $tutorB->id,
            'category' => 'exam',
            'title' => 'Notificação Privada B',
            'body' => 'Não deve aparecer para Maria.',
        ]);

        $response = $this->actingAs($tutorA, 'tutor')
            ->get(route('portal.dashboard'));

        $response->assertOk()
            ->assertSee('Olá, Maria!')
            ->assertSee('Thor')
            ->assertSee('V10 Polivalente')
            ->assertSee('Hemograma Thor')
            ->assertSee('PED-CONSOL-001')
            ->assertSee('Resultado liberado para Thor')
            ->assertDontSee('SecretoB')
            ->assertDontSee('Exame Confidencial Tutor B')
            ->assertDontSee('PED-SECRETO-B')
            ->assertDontSee('Notificação Privada B');
    }

    public function test_account_profile_update_modifies_allowed_fields_and_blocks_sensitive_fields(): void
    {
        $tutor = Tutor::create([
            'name' => 'Ana Original',
            'cpf' => '12345678901',
            'phone' => '(44) 99933-4455',
            'email' => 'antigo@example.com',
            'city' => 'Curitiba',
            'state' => 'PR',
        ]);

        $response = $this->actingAs($tutor, 'tutor')
            ->put(route('portal.account.update'), [
                'name' => 'Tentativa Injeção Nome',
                'cpf' => '99999999999',
                'email' => 'novo@example.com',
                'profession' => 'Professora',
                'zipcode' => '85935-000',
                'address' => 'Rua das Flores',
                'number' => '120',
                'neighborhood' => 'Centro',
                'city' => 'Jesuítas',
                'state' => 'pr',
            ]);

        $response->assertRedirect(route('portal.account.show'));
        $tutor->refresh();

        $this->assertSame('Ana Original', $tutor->name);
        $this->assertSame('12345678901', $tutor->cpf);
        $this->assertSame('novo@example.com', $tutor->email);
        $this->assertSame('Professora', $tutor->profession);
        $this->assertSame('Rua das Flores', $tutor->address);
        $this->assertSame('PR', $tutor->state);

        $this->assertTrue(
            AuditLog::where('action', 'portal_account_updated')->exists()
        );
    }

    public function test_active_sessions_management_and_cross_tutor_protection(): void
    {
        $tutorA = Tutor::create(['name' => 'Tutor A', 'phone' => '(44) 99944-1111']);
        $tutorB = Tutor::create(['name' => 'Tutor B', 'phone' => '(44) 99944-2222']);

        $currentPlain = bin2hex(random_bytes(32));
        $sessionCurrent = TutorPortalSession::create([
            'tutor_id' => $tutorA->id,
            'token_hash' => hash('sha256', $currentPlain),
            'ip_address' => '10.0.0.1',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0',
            'expires_at' => now()->addDays(25),
            'last_used_at' => now(),
        ]);

        $sessionOther1 = TutorPortalSession::create([
            'tutor_id' => $tutorA->id,
            'token_hash' => hash('sha256', bin2hex(random_bytes(32))),
            'ip_address' => '10.0.0.2',
            'user_agent' => 'Mozilla/5.0 (iPhone) Safari/605.1',
            'expires_at' => now()->addDays(20),
            'last_used_at' => now()->subHour(),
        ]);

        $sessionOther2 = TutorPortalSession::create([
            'tutor_id' => $tutorA->id,
            'token_hash' => hash('sha256', bin2hex(random_bytes(32))),
            'ip_address' => '10.0.0.3',
            'user_agent' => 'Mozilla/5.0 (Android) Chrome/121.0',
            'expires_at' => now()->addDays(15),
            'last_used_at' => now()->subHours(2),
        ]);

        $sessionTutorB = TutorPortalSession::create([
            'tutor_id' => $tutorB->id,
            'token_hash' => hash('sha256', bin2hex(random_bytes(32))),
            'ip_address' => '192.168.1.99',
            'user_agent' => 'Firefox/120.0',
            'expires_at' => now()->addDays(20),
            'last_used_at' => now(),
        ]);

        $cookieName = (string) config('portal.session.cookie_name', 'tutor_portal_session');

        // Visualiza apenas as próprias sessões
        $this->actingAs($tutorA, 'tutor')
            ->withCookie($cookieName, $currentPlain)
            ->get(route('portal.account.show'))
            ->assertOk()
            ->assertSee('10.0.0.1')
            ->assertSee('10.0.0.2')
            ->assertSee('Este dispositivo')
            ->assertDontSee('192.168.1.99');

        // Bloqueia tentativa de encerrar sessão de outro tutor
        $this->actingAs($tutorA, 'tutor')
            ->delete(route('portal.account.sessions.revoke', $sessionTutorB->id))
            ->assertForbidden();

        $this->assertNull($sessionTutorB->fresh()->revoked_at);

        // Encerra uma sessão individual própria
        $this->actingAs($tutorA, 'tutor')
            ->withCookie($cookieName, $currentPlain)
            ->delete(route('portal.account.sessions.revoke', $sessionOther1->id))
            ->assertRedirect(route('portal.account.show'));

        $this->assertNotNull($sessionOther1->fresh()->revoked_at);
        $this->assertNull($sessionCurrent->fresh()->revoked_at);

        // Encerra todas as outras sessões mantendo apenas a atual
        $this->actingAs($tutorA, 'tutor')
            ->withCookie($cookieName, $currentPlain)
            ->post(route('portal.account.sessions.revoke-others'))
            ->assertRedirect(route('portal.account.show'));

        $this->assertNotNull($sessionOther2->fresh()->revoked_at);
        $this->assertNull($sessionCurrent->fresh()->revoked_at);
    }

    public function test_secure_whatsapp_phone_change_with_otp_revokes_old_sessions_and_blocks_duplicates(): void
    {
        Setting::set('notification_whatsapp_provider', 'cloudapi');
        Setting::set('notification_whatsapp_cloudapi_access_token', 'test-token-meta');
        Setting::set('notification_whatsapp_cloudapi_phone_number_id', '1234567890');
        Setting::set('notification_whatsapp_cloudapi_use_templates', '1');
        Setting::set('notification_whatsapp_cloudapi_template_language', 'pt_BR');
        Setting::set('notification_whatsapp_otp_template', 'tutor_login_otp');

        $tutorA = Tutor::create(['name' => 'Carlos Seguro', 'phone' => '(44) 99955-0001']);
        $tutorB = Tutor::create(['name' => 'Outro Tutor', 'phone' => '(44) 99955-0002']);

        $oldSession = TutorPortalSession::create([
            'tutor_id' => $tutorA->id,
            'token_hash' => hash('sha256', bin2hex(random_bytes(32))),
            'ip_address' => '10.0.0.10',
            'expires_at' => now()->addDays(30),
            'last_used_at' => now(),
        ]);

        $capturedOtp = null;
        Http::fake(function ($request) use (&$capturedOtp) {
            $body = $request->data();
            $capturedOtp = $body['template']['components'][0]['parameters'][0]['text'] ?? null;

            return Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.TESTPHONECHANGE']],
            ], 200);
        });

        // 1. Deve bloquear número que pertence a outro tutor
        $this->actingAs($tutorA, 'tutor')
            ->post(route('portal.account.phone.request'), [
                'new_phone' => '(44) 99955-0002',
            ])
            ->assertSessionHasErrors('new_phone');

        $this->assertNull($capturedOtp);

        // 2. Solicita código para novo número livre
        $this->actingAs($tutorA, 'tutor')
            ->post(route('portal.account.phone.request'), [
                'new_phone' => '(44) 99955-9999',
            ])
            ->assertRedirect(route('portal.account.show'))
            ->assertSessionHas('portal_phone_change_phone');

        $this->assertNotNull($capturedOtp);
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $capturedOtp);

        // 3. Rejeita código errado sem alterar o telefone
        $wrongOtp = $capturedOtp === '000000' ? '111111' : '000000';
        $this->actingAs($tutorA, 'tutor')
            ->post(route('portal.account.phone.confirm'), [
                'new_phone' => '(44) 99955-9999',
                'code' => $wrongOtp,
            ])
            ->assertSessionHasErrors('code');

        $this->assertSame('5544999550001', $tutorA->fresh()->phone_normalized);

        // 4. Confirma com código válido -> atualiza telefone, revoga sessões antigas, emite nova sessão e notifica
        $confirmResponse = $this->actingAs($tutorA, 'tutor')
            ->post(route('portal.account.phone.confirm'), [
                'new_phone' => '(44) 99955-9999',
                'code' => $capturedOtp,
            ]);

        $confirmResponse->assertRedirect(route('portal.account.show'));
        $confirmResponse->assertCookie((string) config('portal.session.cookie_name', 'tutor_portal_session'));

        $tutorA->refresh();
        $this->assertSame('5544999559999', $tutorA->phone_normalized);
        $this->assertSame('(44) 99955-9999', $tutorA->phone);

        // Sessão antiga revogada; exatamente 1 nova sessão ativa criada
        $this->assertNotNull($oldSession->fresh()->revoked_at);
        $this->assertSame(1, TutorPortalSession::where('tutor_id', $tutorA->id)->active()->count());

        // Auditoria e notificação de segurança registradas
        $this->assertTrue(AuditLog::where('action', 'portal_phone_changed')->exists());
        $this->assertTrue(
            TutorNotification::where('tutor_id', $tutorA->id)
                ->where('category', 'security')
                ->exists()
        );
    }

    public function test_legacy_password_routes_redirect_and_dead_controllers_removed(): void
    {
        $this->get('/portal/register')->assertRedirect('/portal/login');
        $this->get('/portal/forgot-password')->assertRedirect('/portal/login');
        $this->get('/portal/reset-password')->assertRedirect('/portal/login');

        $this->assertFileDoesNotExist(app_path('Http/Controllers/Portal/Auth/LoginController.php'));
        $this->assertFileDoesNotExist(app_path('Http/Controllers/Portal/Auth/RegisterController.php'));
        $this->assertFileDoesNotExist(app_path('Http/Controllers/Portal/Auth/ForgotPasswordController.php'));
        $this->assertFileDoesNotExist(app_path('Http/Controllers/Portal/Auth/ResetPasswordController.php'));
        $this->assertFileDoesNotExist(resource_path('views/portal/auth/register.blade.php'));
        $this->assertFileDoesNotExist(resource_path('views/portal/auth/forgot-password.blade.php'));
        $this->assertFileDoesNotExist(resource_path('views/portal/auth/reset-password.blade.php'));
    }

    public function test_unauthenticated_access_to_consolidated_portal_routes_redirects_to_login(): void
    {
        $routes = [
            route('portal.dashboard'),
            route('portal.account.show'),
            route('portal.pets.index'),
            route('portal.appointments.index'),
            route('portal.documents.index'),
            route('portal.store.index'),
            route('portal.orders.index'),
            route('portal.notifications.index'),
            route('portal.preferences.edit'),
        ];

        foreach ($routes as $url) {
            $this->get($url)->assertRedirect(route('portal.login'));
        }
    }
}
