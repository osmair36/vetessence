<?php

namespace Tests\Feature\Modules;

use App\Models\Tutor;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\ModuleTestCase;

class PortalAuthTest extends ModuleTestCase
{
    public function test_portal_login_displays_whatsapp_otp_form(): void
    {
        $response = $this->get('/portal/login');

        $response->assertOk();
        $response->assertSee('WhatsApp cadastrado');
        $response->assertSee('Código de 6 dígitos');
    }

    public function test_tutor_cannot_authenticate_with_email_and_password(): void
    {
        $tutorUser = User::factory()->create([
            'email' => 'tutor.login@test.com',
            'password' => Hash::make('password'),
            'role_id' => null,
        ]);
        $tutorUser->assignRole('tutor');

        Tutor::factory()->create([
            'user_id' => $tutorUser->id,
            'email' => 'tutor.login@test.com',
            'phone' => '44999999999',
            'password' => Hash::make('password'),
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'tutor.login@test.com',
            'password' => 'password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertGuest('tutor');
    }

    public function test_tutor_dashboard_requires_tutor_authentication(): void
    {
        $response = $this->get('/portal/dashboard');

        $response->assertRedirect(route('portal.login'));
    }
}
