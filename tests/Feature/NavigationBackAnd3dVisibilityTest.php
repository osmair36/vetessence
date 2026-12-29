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

    public function test_subpages_keep_only_logout_on_top_right_while_dashboard_keeps_reminders_user_and_manual(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        // Dashboard (menu principal): exibe Lembretes, menu do usuário, Manual e Sair
        $dash = $this->get(route('dashboard'));
        $dash->assertOk();
        $dash->assertSee('Lembretes de Banho e Tosa', false);
        $dash->assertSee('id="navbar-user-login-link"', false);
        $dash->assertSee('id="navbar-manual-btn"', false);
        $dash->assertSee('id="logout-form"', false);

        // Sub-telas (/tutors, /pets): exibem APENAS o botão Sair no canto superior direito
        foreach ([route('tutors.index'), route('pets.index')] as $subUrl) {
            $resp = $this->get($subUrl);
            $resp->assertOk();
            $resp->assertDontSee('Lembretes de Banho e Tosa', false);
            $resp->assertDontSee('id="navbar-user-login-link"', false);
            $resp->assertDontSee('id="navbar-manual-btn"', false);
            $resp->assertDontSee('> Manual', false);
            $resp->assertSee('id="navbar-logout-btn"', false);
            $resp->assertSee('id="logout-form"', false);
        }
    }

    public function test_3d_defaults_on_per_session_collapsed_sidebar_hover_is_readable_and_notices_are_not_stretched(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $dash = $this->get(route('dashboard'));
        $dash->assertOk();
        // 3D sempre inicia ligado (sessionStorage + limpa localStorage legado)
        $dash->assertSee("localStorage.removeItem(KEY)", false);
        $dash->assertSee("sessionStorage.getItem(KEY)==='off'", false);
        $dash->assertSee('attachSidebarTooltips', false);

        // Login limpa estado de sessão do 3D para sempre entrar com 3D ligado
        $this->post(route('logout'));
        $login = $this->get(route('login'));
        $login->assertOk();
        $login->assertSee("sessionStorage.removeItem('vetessence:k3d')", false);

        // Sidebar recolhida carrega menu-recolhido.js após adminlte.min.js e usa painel lateral (#flyout-menu) sem alargar no hover em >= 992px
        $adminlteJsPos = strpos($dash->getContent(), 'adminlte.min.js');
        $flyoutJsPos = strpos($dash->getContent(), 'js/menu-recolhido.js');
        $this->assertNotFalse($adminlteJsPos);
        $this->assertNotFalse($flyoutJsPos);
        $this->assertGreaterThan($adminlteJsPos, $flyoutJsPos);

        $flyoutJs = (string) file_get_contents(public_path('js/menu-recolhido.js'));
        $this->assertStringContainsString("sidebar-no-expand", $flyoutJs);
        $this->assertStringContainsString("flyout-menu", $flyoutJs);

        $sidebarCss = (string) file_get_contents(public_path('css/sidebar-3d.css'));
        $this->assertStringContainsString('@media (min-width: 992px)', $sidebarCss);
        $this->assertStringContainsString('width: 4.6rem !important;', $sidebarCss);

        // Botões Validade dos produtos (esquerda) e Pedidos online (direita) em tamanho natural sem esticar
        $dashCss = (string) file_get_contents(public_path('css/dashboard-modernizado.css'));
        $relevoCss = (string) file_get_contents(public_path('css/relevo.css'));
        $this->assertStringContainsString('justify-content: space-between;', $dashCss);
        $this->assertStringContainsString('justify-content: space-between;', $relevoCss);
        $this->assertStringNotContainsString(".dm-notices {\n    grid-template-columns: 3fr 2fr;", $dashCss);
        $this->assertStringNotContainsString(".dm-notices {\n  grid-template-columns: 3fr 2fr;", $relevoCss);
    }

    public function test_clinic_phone_migration_and_seeders_use_9833_0660(): void
    {
        $this->seed(\Database\Seeders\AmigoBichoSettingsSeeder::class);
        $this->seed(\Database\Seeders\BranchSeeder::class);

        $this->assertSame('(44) 9833-0660', \App\Models\Setting::get('clinic.phone'));
        $matriz = \App\Models\Branch::where('slug', 'matriz')->first();
        $this->assertNotNull($matriz);
        $this->assertSame('(44) 9833-0660', $matriz->phone);

        // Simula banco legado com telefone antigo e executa a migration up()
        \Illuminate\Support\Facades\DB::table('settings')->where('key', 'clinic.phone')->update(['value' => '(44) 3528-2481']);
        \Illuminate\Support\Facades\DB::table('branches')->where('slug', 'matriz')->update(['phone' => '(44) 3528-2481']);

        $migration = require database_path('migrations/2026_12_24_090000_update_clinic_phone_to_9833_0660.php');
        $migration->up();

        $this->assertSame('(44) 9833-0660', \Illuminate\Support\Facades\DB::table('settings')->where('key', 'clinic.phone')->value('value'));
        $this->assertSame('(44) 9833-0660', \Illuminate\Support\Facades\DB::table('branches')->where('slug', 'matriz')->value('phone'));
    }

    public function test_dashboard_global_search_bar_and_quick_actions_work_end_to_end(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $tutor = Tutor::create([
            'name' => 'Fernanda Oliveira',
            'phone' => '(44) 99833-0660',
            'cpf' => '123.456.789-01',
            'is_active' => true,
        ]);

        $pet = \App\Models\Pet::create([
            'name' => 'Bento',
            'species' => 'canine',
            'breed' => 'Golden Retriever',
            'gender' => 'male',
            'is_active' => true,
        ]);
        $pet->tutors()->attach($tutor->id, ['is_primary' => true]);

        // Dashboard exibe campo de busca global e os 3 atalhos de balcão em pílula
        $dash = $this->get(route('dashboard'));
        $dash->assertOk()
            ->assertSee('id="dmGlobalSearchInput"', false)
            ->assertSee('Buscar pet, tutor, telefone ou CPF... (Ctrl+F)', false)
            ->assertSee('id="dmGlobalSearchResults"', false)
            ->assertSee('id="dmQuickActionNewPet"', false)
            ->assertSee('+ Novo Pet', false)
            ->assertSee('id="dmQuickActionPdv"', false)
            ->assertSee('Venda PDV', false)
            ->assertSee('id="dmQuickActionVaccine"', false)
            ->assertSee('Agendar Vacina', false);

        // Busca por nome do pet
        $this->getJson(route('dashboard.quick-search', ['q' => 'Bento']))
            ->assertOk()
            ->assertJsonPath('pets.0.name', 'Bento')
            ->assertJsonPath('pets.0.url', route('pets.show', $pet));

        // Busca por CPF apenas dígitos
        $this->getJson(route('dashboard.quick-search', ['q' => '12345678901']))
            ->assertOk()
            ->assertJsonPath('tutors.0.name', 'Fernanda Oliveira')
            ->assertJsonPath('tutors.0.url', route('tutors.show', $tutor))
            ->assertJsonPath('pets.0.name', 'Bento');

        // Busca por telefone apenas dígitos
        $this->getJson(route('dashboard.quick-search', ['q' => '44998330660']))
            ->assertOk()
            ->assertJsonPath('tutors.0.name', 'Fernanda Oliveira');
    }

    public function test_interactive_3d_mint_hover_and_ripple_wave_assets_and_classes_are_wired(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $dash = $this->get(route('dashboard'));
        $dash->assertOk()
            ->assertSee('css/interactive-3d.css', false)
            ->assertSee('js/interactive-3d.js', false)
            ->assertSee('ab-interactive-3d ab-sidebar-item', false)
            ->assertSee('ab-interactive-3d ab-dashboard-card', false);

        $this->assertFileExists(resource_path('css/interactive-3d.css'));
        $this->assertFileExists(resource_path('js/interactive-3d.js'));
        $this->assertFileExists(public_path('css/interactive-3d.css'));
        $this->assertFileExists(public_path('js/interactive-3d.js'));

        $css = (string) file_get_contents(public_path('css/interactive-3d.css'));
        $this->assertStringContainsString('--ab-mint-glow-80: rgba(16, 185, 129, 0.80);', $css);
        $this->assertStringContainsString('@keyframes abWave3DExpand', $css);
        $this->assertStringContainsString('html[data-k3d="on"]', $css);
        $this->assertStringContainsString('html[data-k3d="off"] .ab-ripple-wave', $css);

        $js = (string) file_get_contents(public_path('js/interactive-3d.js'));
        $this->assertStringContainsString('ab-ripple-wave', $js);
        $this->assertStringContainsString('ab-clicking', $js);
        $this->assertStringContainsString("dataset.k3d === 'off'", $js);
    }

    public function test_golden_bell_grooming_notifications_and_user_login_button_without_manual_inside_dropdown(): void
    {
        $role = Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Administrador', 'description' => 'Super Admin']
        );
        $admin = User::factory()->create([
            'name' => 'Super Administrador',
            'email' => 'super@vet.com',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
        $this->actingAs($admin);

        // Sem agendamentos não lidos: sino em estado neutro e botão do usuário exibe login completo sem "Manual do Sistema" dentro do dropdown
        $emptyDash = $this->get(route('dashboard'));
        $emptyDash->assertOk()
            ->assertSee('id="abGroomingNotifBtn"', false)
            ->assertSee('data-unread-count="0"', false)
            ->assertSee('id="navbar-user-menu-btn"', false)
            ->assertSee('<span>super@vet.com ▾</span>', false);

        $dashHtml = $emptyDash->getContent();
        $userDdStart = strpos($dashHtml, 'id="navbar-user-menu-dropdown"');
        $userDdEnd = strpos($dashHtml, '<form id="logout-form"', $userDdStart ?: 0);
        $this->assertNotFalse($userDdStart);
        $this->assertNotFalse($userDdEnd);
        $userDropdownBlock = substr($dashHtml, $userDdStart, $userDdEnd - $userDdStart);
        $this->assertStringNotContainsString('Manual do Sistema', $userDropdownBlock);
        $this->assertStringNotContainsString(route('docs.index'), $userDropdownBlock);
        $this->assertStringContainsString('Sair', $userDropdownBlock);

        // Cria 2 agendamentos de Banho & Tosa não lidos
        $tutor = Tutor::create([
            'name' => 'Mariana Costa',
            'phone' => '(44) 9833-0660',
            'is_active' => true,
        ]);
        $pet = \App\Models\Pet::create([
            'name' => 'Mel',
            'species' => 'canine',
            'breed' => 'Shih-Tzu',
            'gender' => 'female',
            'is_active' => true,
        ]);
        $pet->tutors()->attach($tutor->id, ['is_primary' => true]);

        $apt1 = \App\Models\Appointment::create([
            'pet_id' => $pet->id,
            'date' => today()->toDateString(),
            'time' => '14:00',
            'duration' => 60,
            'type' => 'grooming',
            'status' => 'scheduled',
            'reason' => 'Banho e Tosa Bebê',
        ]);
        $apt2 = \App\Models\Appointment::create([
            'pet_id' => $pet->id,
            'date' => today()->addDay()->toDateString(),
            'time' => '10:30',
            'duration' => 60,
            'type' => 'grooming',
            'status' => 'scheduled',
            'reason' => 'Hidratação',
        ]);

        // Com 2 não lidos: sino fica ativo (.is-unread), contador = 2 e dropdown lista Pet, Raça e Horário
        $activeDash = $this->get(route('dashboard'));
        $activeDash->assertOk()
            ->assertSee('data-unread-count="2"', false)
            ->assertSee('ab-bell-wrap is-unread', false)
            ->assertSee('Mel')
            ->assertSee('Shih-Tzu')
            ->assertSee('14:00');

        // Marca o primeiro como lido via POST assíncrono
        $this->postJson(route('notifications.grooming.read'), ['appointment_id' => $apt1->id])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unread_count', 1);

        $this->assertNotNull($apt1->fresh()->grooming_alert_read_at);
        $this->assertNull($apt2->fresh()->grooming_alert_read_at);

        // Marca todos os restantes como lidos
        $this->postJson(route('notifications.grooming.read'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unread_count', 0);

        $this->assertNotNull($apt2->fresh()->grooming_alert_read_at);

        // Após lidos: sino volta ao estado neutro (sem .is-unread) e contador = 0
        $afterRead = $this->get(route('dashboard'));
        $afterRead->assertOk()
            ->assertSee('data-unread-count="0"', false)
            ->assertDontSee('ab-bell-wrap is-unread', false);
    }

    public function test_dashboard_header_displays_centered_3d_logo_and_sidebar_displays_pets_banner(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $this->assertFileExists(public_path('img/logo-amigo-bicho-3d.png'));
        $this->assertFileExists(public_path('img/banner-pets-sidebar.jpg'));

        $dash = $this->get(route('dashboard'));
        $dash->assertOk();
        $html = $dash->getContent();

        // 1. Logo 3D centralizada na barra superior entre "Manual" e "Lembretes" (decorativa estática, sem link)
        $manualPos = strpos($html, 'id="navbar-manual-btn"');
        $logoCenterPos = strpos($html, 'id="navbar-brand-logo-center"');
        $remindersPos = strpos($html, 'id="abGroomingNotifBtn"');

        $this->assertNotFalse($manualPos);
        $this->assertNotFalse($logoCenterPos);
        $this->assertNotFalse($remindersPos);
        $this->assertGreaterThan($manualPos, $logoCenterPos);
        $this->assertGreaterThan($logoCenterPos, $remindersPos);

        $navbarRightPos = strpos($html, 'class="navbar-nav ab-navbar-right"');
        $this->assertNotFalse($navbarRightPos);
        $this->assertGreaterThan($logoCenterPos, $navbarRightPos);

        $logoBlock = substr($html, $logoCenterPos, $navbarRightPos - $logoCenterPos);
        $this->assertStringContainsString('img/logo-amigo-bicho-3d.png', $logoBlock);
        $this->assertStringContainsString('class="ab-navbar-brand-logo"', $logoBlock);
        $this->assertStringContainsString('draggable="false"', $logoBlock);
        $this->assertStringNotContainsString('<a ', $logoBlock);
        $this->assertStringNotContainsString('href=', $logoBlock);

        // 2. Banner decorativo dos pets no topo da sidebar (estático, sem link e substituindo a logo antiga)
        $bannerPos = strpos($html, 'id="sidebar-pets-banner"');
        $searchPos = strpos($html, 'id="sidebarQuickSearch"');
        $this->assertNotFalse($bannerPos);
        $this->assertNotFalse($searchPos);
        $bannerBlock = substr($html, $bannerPos, $searchPos - $bannerPos);

        $this->assertStringContainsString('img/banner-pets-sidebar.jpg', $bannerBlock);
        $this->assertStringContainsString('class="ab-sidebar-pets-img"', $bannerBlock);
        $this->assertStringContainsString('draggable="false"', $bannerBlock);
        $this->assertStringNotContainsString('<a ', $bannerBlock);
        $this->assertStringNotContainsString('href=', $bannerBlock);
        $dash->assertDontSee('img/logo-sidebar.png', false)
            ->assertDontSee('ab-navbar-brand-link', false)
            ->assertDontSee('sidebar-pets-banner-link', false);
    }

    public function test_keep_only_authorized_login_users_migration_deletes_other_users_and_enables_login(): void
    {
        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Administrador']);
        $vetRole = Role::firstOrCreate(['slug' => 'veterinario'], ['name' => 'Veterinário']);
        $recepRole = Role::firstOrCreate(['slug' => 'recepcionista'], ['name' => 'Recepcionista']);

        $super = User::factory()->create([
            'name' => 'Super Administrador',
            'email' => 'super@vet.com',
            'role_id' => $superRole->id,
            'is_active' => true,
            'can_login' => true,
        ]);
        $joelma = User::factory()->create([
            'name' => 'Dra. Joelma Scarabelli Neves',
            'email' => 'vet@vet.com',
            'role_id' => $vetRole->id,
            'is_active' => true,
            'is_veterinarian' => true,
            'can_login' => false,
        ]);
        $danieli = User::factory()->create([
            'name' => 'Danieli Cristiane Martins Hafemann',
            'email' => 'danieli@amigobicho.com.br',
            'role_id' => $vetRole->id,
            'is_active' => true,
            'is_veterinarian' => true,
            'can_login' => false,
        ]);

        // Usuários excedentes que devem ser deletados
        $extraAdmin = User::factory()->create(['name' => 'Administrador', 'email' => 'admin@vet.com', 'role_id' => $superRole->id]);
        $extraRecep = User::factory()->create(['name' => 'Paula Recepcionista', 'email' => 'recep@vet.com', 'role_id' => $recepRole->id]);
        $extraTutorUser = User::factory()->create(['name' => 'Maria Tutor', 'email' => 'tutor@vet.com', 'role_id' => $recepRole->id]);

        $tutor = Tutor::factory()->create(['user_id' => $extraTutorUser->id]);

        $migration = require database_path('migrations/2026_12_25_090000_keep_only_authorized_login_users.php');
        $migration->up();

        $this->assertSame(3, User::count());
        $this->assertDatabaseHas('users', ['id' => $super->id, 'is_active' => 1, 'can_login' => 1]);
        $this->assertDatabaseHas('users', ['id' => $joelma->id, 'is_active' => 1, 'can_login' => 1]);
        $this->assertDatabaseHas('users', ['id' => $danieli->id, 'is_active' => 1, 'can_login' => 1]);
        $this->assertDatabaseMissing('users', ['id' => $extraAdmin->id]);
        $this->assertDatabaseMissing('users', ['id' => $extraRecep->id]);
        $this->assertDatabaseMissing('users', ['id' => $extraTutorUser->id]);
        $this->assertNull($tutor->fresh()->user_id);
    }
}
