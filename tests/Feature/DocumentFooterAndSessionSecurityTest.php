<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Pet;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DocumentFooterAndSessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $super;
    protected User $vet;
    protected Tutor $tutor;
    protected Pet $pet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Amigo Bicho - Clínica Veterinária e Pet Shop',
            'slug' => 'matriz',
            'is_active' => true,
            'is_main' => true,
        ]);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'super-admin', 'guard_name' => 'web']);
        $vetRole = Role::firstOrCreate(['slug' => 'veterinario'], ['name' => 'veterinario', 'guard_name' => 'web']);

        $this->super = User::factory()->create([
            'name' => 'Super Administrador',
            'email' => 'super@vet.com',
            'password' => Hash::make('Admin1234!'),
            'role_id' => $superRole->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
            'can_login' => true,
            'is_veterinarian' => false,
        ]);
        $this->super->assignRole('super-admin');

        $this->vet = User::factory()->create([
            'name' => 'Dra. Joelma Scarabelli Neves',
            'email' => 'joelma@vet.com',
            'role_id' => $vetRole->id,
            'branch_id' => $this->branch->id,
            'crmv' => 'CRMV-PR 08147',
            'is_active' => true,
            'can_login' => false,
            'is_veterinarian' => true,
        ]);
        $this->vet->assignRole('veterinario');

        $this->tutor = Tutor::create([
            'name' => 'Maria Silva',
            'phone' => '(44) 99999-1111',
        ]);

        $this->pet = Pet::create([
            'name' => 'Amendoim',
            'species' => 'Canino',
            'breed' => 'SRD',
            'gender' => 'male',
            'birth_date' => today()->subYears(4)->toDateString(),
            'is_active' => true,
        ]);
        $this->pet->tutors()->attach($this->tutor->id);
    }

    public function test_alteracao_1_no_report_print_or_pdf_displays_user_profile_super_administrador(): void
    {
        $this->actingAs($this->super);

        // Helper preserva nomes reais de profissionais e suprime perfis genéricos
        $this->assertEquals('-', document_display_person('Super Administrador', '-'));
        $this->assertEquals('-', document_display_person('Administrador', '-'));
        $this->assertEquals('Dra. Joelma Scarabelli Neves', document_display_person('Dra. Joelma Scarabelli Neves', '-'));

        $prescription = Prescription::create([
            'pet_id' => $this->pet->id,
            'vet_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'medication' => 'Amoxicilina 250mg',
            'dosage' => '1 comprimido',
            'frequency' => '12/12h',
            'duration' => '7 dias',
            'prescription_date' => today()->toDateString(),
            'is_controlled' => false,
        ]);

        $product = Product::create([
            'name' => 'Vacina V10',
            'stock' => 10,
            'is_active' => true,
        ]);

        StockMovement::create([
            'product_id' => $product->id,
            'user_id' => $this->super->id,
            'branch_id' => $this->branch->id,
            'type' => 'in',
            'quantity' => 5,
            'balance_after' => 10,
            'notes' => 'Entrada de teste',
        ]);

        Vaccination::create([
            'pet_id' => $this->pet->id,
            'vet_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'record_type' => Vaccination::TYPE_VACCINE,
            'status' => Vaccination::STATUS_APPLIED,
            'vaccine' => 'V10',
            'date' => today()->toDateString(),
        ]);

        // 1. Receituário (impressão web)
        $rxPrint = $this->get(route('prescriptions.print', $prescription));
        $rxPrint->assertOk();
        $rxPrint->assertSee('Documento emitido em');
        $rxPrint->assertDontSee('por Super Administrador');
        $rxPrint->assertDontSee('Super Administrador');

        // 2. Extrato de movimentações de estoque (impressão web — tanto rodapé quanto assinatura e tabela)
        $movPrint = $this->get(route('stock.movements.print'));
        $movPrint->assertOk();
        $movPrint->assertSee('Documento emitido em');
        $movPrint->assertDontSee('por Super Administrador');
        $movPrint->assertDontSee('Super Administrador');
        $movPrint->assertSee('Responsável pela Conferência');

        // 3. Ficha do Pet (impressão web)
        $petPrint = $this->get(route('pets.print', $this->pet));
        $petPrint->assertOk();
        $petPrint->assertSee('Documento emitido em');
        $petPrint->assertDontSee('Super Administrador');

        // 4. Carteira de Vacinação (impressão web)
        $cardPrint = $this->get(route('pets.vaccinations.card.print', $this->pet));
        $cardPrint->assertOk();
        $cardPrint->assertSee('Documento emitido em');
        $cardPrint->assertDontSee('Super Administrador');

        // 5. HTML renderizado para PDF (isPdf = true) não contém Super Administrador nem JS do tab guard
        $pdfHtml = view('prescriptions.print', [
            'prescription' => $prescription->load(['pet.tutors', 'vet', 'items']),
            'branch' => $this->branch,
            'isPdf' => true,
        ])->render();
        $this->assertStringContainsString('Documento emitido em', $pdfHtml);
        $this->assertStringNotContainsString('Super Administrador', $pdfHtml);
        $this->assertStringNotContainsString('ab_tab_auth_token', $pdfHtml);

        // 6. Download real de PDF do Receituário e Estoque funciona com sucesso
        $rxPdf = $this->get(route('prescriptions.pdf', $prescription));
        $rxPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $rxPdf->headers->get('content-type'));

        $movPdf = $this->get(route('stock.movements.pdf'));
        $movPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $movPdf->headers->get('content-type'));
    }

    public function test_alteracao_2_session_expires_on_close_disables_remember_me_and_enforces_tab_logout(): void
    {
        // 1. Configuração de sessão expira ao fechar o navegador
        $this->assertTrue((bool) config('session.expire_on_close'));

        // 2. Tela de login não oferece "Lembrar-me"
        $loginPage = $this->get(route('login'));
        $loginPage->assertOk();
        $loginPage->assertDontSee('Lembrar-me');
        $loginPage->assertDontSee('name="remember"', false);

        // 3. Login com remember=1 ignora remember-me, não gera cookie persistente e prepara token de aba
        $loginResp = $this->post(route('login'), [
            'email' => 'super@vet.com',
            'password' => 'Admin1234!',
            'remember' => '1',
        ]);
        $loginResp->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->super);
        $this->assertNull($this->super->fresh()->remember_token);
        $this->assertNotEmpty(session('tab_guard_token'));
        $this->assertTrue((bool) session('tab_guard_pending_seed'));

        // 4. Primeira renderização do Dashboard recebe justLoggedIn = true e consome tab_guard_pending_seed
        $firstDash = $this->get(route('dashboard'));
        $firstDash->assertOk();
        $firstDash->assertSee('ab_tab_auth_token', false);
        $firstDash->assertSee('var justLoggedIn = true;', false);
        $this->assertFalse((bool) session('tab_guard_pending_seed', false));

        // 5. Segunda requisição (simulando nova aba sem sessionStorage após fechar a aba anterior) tem justLoggedIn = false
        $secondDash = $this->get(route('dashboard'));
        $secondDash->assertOk();
        $secondDash->assertSee('var justLoggedIn = false;', false);

        // 6. Endpoint POST /session/tab-logout encerra a sessão completamente e exige novo login
        $tabLogout = $this->postJson(route('session.tab-logout'));
        $tabLogout->assertOk();
        $tabLogout->assertJsonPath('ok', true);
        $tabLogout->assertJsonPath('redirect', route('login'));
        $this->assertGuest();

        // 7. Próximo acesso ao sistema redireciona para /login exigindo credenciais
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
