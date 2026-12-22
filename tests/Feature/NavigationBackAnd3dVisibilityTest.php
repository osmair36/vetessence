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

    public function test_staff_login_never_redirects_to_tutor_portal_even_with_portal_intended_url(): void
    {
        $admin = $this->createSuperAdmin();
        $admin->forceFill(['password' => bcrypt('Secret123!')])->save();

        // 1. Simula visitante que antes tentou acessar uma rota do Portal do Tutor (gravando url.intended=/portal/appointments/create)
        $this->get(route('portal.appointments.create'))->assertRedirect(route('portal.login'));
        $this->assertStringContainsString('/portal/appointments/create', (string) session('url.intended'));

        // 2. Ao abrir /login (Área da Equipe), o destino pendente do Portal do Tutor é limpo
        $this->get(route('login'))->assertOk();
        $this->assertNull(session('url.intended'));

        // 3. Mesmo se url.intended apontar para /portal/dashboard diretamente no POST /login, redireciona para /dashboard (admin)
        $response = $this->withSession(['url.intended' => url('/portal/dashboard')])
            ->post(route('login'), [
                'email' => $admin->email,
                'password' => 'Secret123!',
            ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($admin, 'web');

        // 4. Ao clicar em Sair (POST /logout), redireciona para a tela inicial (/)
        $logoutResponse = $this->post(route('logout'));
        $logoutResponse->assertRedirect(route('home'));
        $this->assertGuest('web');
    }

    public function test_staff_login_preserves_valid_admin_intended_url(): void
    {
        $admin = $this->createSuperAdmin();
        $admin->forceFill(['password' => bcrypt('Secret123!')])->save();

        $response = $this->withSession(['url.intended' => route('tutors.index')])
            ->post(route('login'), [
                'email' => $admin->email,
                'password' => 'Secret123!',
            ]);

        $response->assertRedirect('/tutors');
        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_public_contact_icon_is_crisp_outline_envelope_and_smart_back_anchors_dashboard(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<rect x="2.5" y="4.5" width="19" height="15" rx="2.2"/>', false)
            ->assertSee('<path d="m3.5 6.5 8.5 6 8.5-6"/>', false);

        $smartBackJs = (string) file_get_contents(public_path('js/smart-back.js'));
        $this->assertStringContainsString("admin: '/dashboard'", $smartBackJs);
        $this->assertStringContainsString("pathname === '/contato'", $smartBackJs);
    }

    public function test_sidebar_reorganization_manual_top_button_and_unified_agenda_hub(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $dash = $this->get(route('dashboard'));
        $dash->assertOk();
        $html = $dash->getContent();

        // 1. CRM / Carteira dentro de Financeiro e fora de Cadastros
        $cadStart = strpos($html, '<!-- CADASTROS -->');
        $atdStart = strpos($html, '<!-- ATENDIMENTO -->');
        $finStart = strpos($html, '<!-- FINANCEIRO -->');
        $estStart = strpos($html, '<!-- ESTOQUE -->');

        $this->assertNotFalse($cadStart);
        $this->assertNotFalse($atdStart);
        $this->assertNotFalse($finStart);
        $this->assertNotFalse($estStart);

        $cadBlock = substr($html, $cadStart, $atdStart - $cadStart);
        $finBlock = substr($html, $finStart, $estStart - $finStart);
        $atdBlock = substr($html, $atdStart, $finStart - $atdStart);

        $this->assertStringNotContainsString('CRM / Carteira', $cadBlock);
        $this->assertStringContainsString('CRM / Carteira', $finBlock);

        // 2. DOCUMENTAÇÃO removida do menu lateral e botão Manual presente no topo logo após 3D ligado
        $this->assertStringNotContainsString('DOCUMENTAÇÃO', $html);
        $k3dPos = strpos($html, 'id="k3dToggleBtn"');
        $manualTopPos = strpos($html, 'id="navbar-manual-btn"');
        $this->assertNotFalse($k3dPos);
        $this->assertNotFalse($manualTopPos);
        $this->assertGreaterThan($k3dPos, $manualTopPos);

        // 3. Atendimento possui um único item unificado de agenda priorizando Banho & Tosa
        $this->assertStringContainsString('Agenda &amp; Banho/Tosa', $atdBlock);
        $this->assertStringNotContainsString('<p>Agenda Consolidada</p>', $atdBlock);
        $this->assertStringNotContainsString('<p>Agendamentos</p>', $atdBlock);
        $this->assertStringNotContainsString('<p>Agenda Banho & Tosa</p>', $atdBlock);

        // Todas as 3 visões da Central de Agenda respondem 200 OK com o hub unificado de abas
        foreach ([route('grooming-board.index'), route('appointments.index'), route('schedule.consolidated')] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('id="unified-agenda-hub"', false)
                ->assertSee('Banho &amp; Tosa', false)
                ->assertSee('Consultas &amp; Agendamentos', false)
                ->assertSee('Agenda Consolidada (Equipe &amp; Recursos)', false);
        }
    }

    public function test_dashboard_loads_relevo_3d_stylesheet_and_syncs_tema_relevo_toggle(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $dash = $this->get(route('dashboard'));
        $dash->assertOk();
        $dash->assertSee('css/relevo.css', false);
        $dash->assertSee("classList.toggle('tema-relevo'", false);
        $dash->assertSee('id="k3dToggleBtn"', false);

        $this->assertFileExists(public_path('css/relevo.css'));
        $css = (string) file_get_contents(public_path('css/relevo.css'));
        $this->assertStringContainsString('.tema-relevo', $css);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $css);
    }
}
