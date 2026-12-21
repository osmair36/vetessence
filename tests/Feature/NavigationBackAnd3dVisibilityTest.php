<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavigationBackAnd3dVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function createSuperAdmin(): User
    {
        $role = Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Administrador', 'description' => 'Super Admin']
        );

        return User::factory()->create([
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    public function test_3d_toggle_only_appears_on_dashboard_and_back_button_appears_on_admin_subpages(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        // Dashboard (tela principal): tem botão 3D, NÃO tem botão Voltar
        $dash = $this->get(route('dashboard'));
        $dash->assertOk();
        $dash->assertSee('id="k3dToggleBtn"', false);
        $dash->assertDontSee('id="navbar-back-btn"', false);

        // Sub-tela de listagem (/tutors): NÃO tem botão 3D, TEM botão Voltar com fallback para dashboard
        $tutors = $this->get(route('tutors.index'));
        $tutors->assertOk();
        $tutors->assertDontSee('id="k3dToggleBtn"', false);
        $tutors->assertSee('id="navbar-back-btn"', false);
        $tutors->assertSee('data-fallback-url="' . route('dashboard') . '"', false);
        $tutors->assertSee('Voltar');

        // Sub-tela de criação (/medical-records/create): NÃO tem botão 3D, TEM botão Voltar com fallback para listagem do módulo
        $mrCreate = $this->get(route('medical-records.create'));
        $mrCreate->assertOk();
        $mrCreate->assertDontSee('id="k3dToggleBtn"', false);
        $mrCreate->assertSee('id="navbar-back-btn"', false);
        $mrCreate->assertSee('data-fallback-url="' . route('medical-records.index') . '"', false);
    }

    public function test_public_pages_show_back_button_only_on_subpages(): void
    {
        $home = $this->get(route('home'));
        $home->assertOk();
        $home->assertDontSee('id="public-back-btn"', false);

        $store = $this->get(route('public.store.index'));
        $store->assertOk();
        $store->assertSee('id="public-back-btn"', false);
        $store->assertSee('data-fallback-url="' . route('home') . '"', false);
    }

    public function test_portal_pages_show_back_button_only_on_subpages(): void
    {
        $tutor = Tutor::factory()->create();
        $this->actingAs($tutor, 'tutor');

        $portalDash = $this->get(route('portal.dashboard'));
        $portalDash->assertOk();
        $portalDash->assertDontSee('id="portal-back-btn"', false);

        $portalPets = $this->get(route('portal.pets.index'));
        $portalPets->assertOk();
        $portalPets->assertSee('id="portal-back-btn"', false);
        $portalPets->assertSee('data-fallback-url="' . route('portal.dashboard') . '"', false);
    }
}
