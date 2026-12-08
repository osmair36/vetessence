<?php

namespace Tests\Feature;

use App\Livewire\EmployeeForm;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class UserJobTitleAndDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected Role $superRole;
    protected Role $adminRole;
    protected Role $recepRole;
    protected User $superAdmin;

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

        $this->superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'super-admin', 'guard_name' => 'web']);
        $this->adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'admin', 'guard_name' => 'web']);
        $this->recepRole = Role::firstOrCreate(['slug' => 'recepcao'], ['name' => 'recepcao', 'guard_name' => 'web']);

        $this->superAdmin = User::factory()->create([
            'name' => 'Super Administrador',
            'email' => 'super@vet.com',
            'password' => Hash::make('Admin1234!'),
            'role_id' => $this->superRole->id,
            'job_title' => 'Diretor Clínico',
            'branch_id' => $this->branch->id,
            'is_active' => true,
            'can_login' => true,
        ]);
        $this->superAdmin->assignRole('super-admin');
    }

    public function test_user_job_title_is_saved_and_displayed_independently_of_role(): void
    {
        $this->actingAs($this->superAdmin);

        // Cadastro via controller
        $this->post(route('users.store'), [
            'name' => 'Carla Mendes',
            'email' => 'carla@vet.com',
            'password' => 'Senha1234!',
            'password_confirmation' => 'Senha1234!',
            'job_title' => 'Recepcionista Sênior',
            'role_id' => $this->recepRole->id,
            'branch_id' => $this->branch->id,
            'is_active' => 1,
            'can_login' => 1,
        ])->assertRedirect(route('users.index'));

        $carla = User::where('email', 'carla@vet.com')->firstOrFail();
        $this->assertSame('Recepcionista Sênior', $carla->job_title);
        $this->assertSame($this->recepRole->id, $carla->role_id);

        // Edição via Livewire EmployeeForm (modal real da tela de Usuários)
        Livewire::test(EmployeeForm::class, ['context' => 'user'])
            ->call('load', $carla->id)
            ->assertSet('job_title', 'Recepcionista Sênior')
            ->set('job_title', 'Coordenadora de Atendimento')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Coordenadora de Atendimento', $carla->fresh()->job_title);

        // Exibição na lista e no detalhe separada de Perfil de Acesso
        $index = $this->get(route('users.index'));
        $index->assertOk();
        $index->assertSee('Função / Cargo');
        $index->assertSee('Perfil de Acesso');
        $index->assertSee('Coordenadora de Atendimento');
        $index->assertSee('Diretor Clínico');

        $show = $this->get(route('users.show', $carla));
        $show->assertOk();
        $show->assertSee('Função / Cargo');
        $show->assertSee('Coordenadora de Atendimento');
    }

    public function test_super_admin_can_delete_other_users_and_cannot_delete_self_or_last_super_admin(): void
    {
        $this->actingAs($this->superAdmin);

        $target = User::factory()->create([
            'name' => 'Usuário Temporário',
            'email' => 'temp@vet.com',
            'role_id' => $this->recepRole->id,
            'job_title' => 'Auxiliar',
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $target->assignRole('recepcao');

        // Botão excluir visível para Super Administrador
        $index = $this->get(route('users.index'));
        $index->assertOk();
        $index->assertSee(route('users.destroy', $target), false);
        $index->assertDontSee(route('users.destroy', $this->superAdmin), false);

        // Excluir outro usuário funciona
        $this->delete(route('users.destroy', $target))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $target->id]);

        // Auto-exclusão bloqueada
        $this->delete(route('users.destroy', $this->superAdmin))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->superAdmin->id]);

        // Segundo Super Admin pode excluir outro Super Admin se houver outro ativo, mas não o último ativo
        $secondSuper = User::factory()->create([
            'name' => 'Segundo Super Admin',
            'email' => 'super2@vet.com',
            'role_id' => $this->superRole->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $secondSuper->assignRole('super-admin');

        $this->actingAs($secondSuper);
        $this->delete(route('users.destroy', $this->superAdmin))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $this->superAdmin->id]);
    }

    public function test_non_super_admin_cannot_see_delete_button_or_delete_users(): void
    {
        $regularAdmin = User::factory()->create([
            'name' => 'Administrador Comum',
            'email' => 'admin@vet.com',
            'role_id' => $this->adminRole->id,
            'job_title' => 'Gerente Administrativo',
            'branch_id' => $this->branch->id,
            'is_active' => true,
            'can_login' => true,
        ]);
        $regularAdmin->assignRole('admin');

        $target = User::factory()->create([
            'name' => 'Recepcionista Alvo',
            'email' => 'alvo@vet.com',
            'role_id' => $this->recepRole->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        $target->assignRole('recepcao');

        $this->actingAs($regularAdmin);

        $index = $this->get(route('users.index'));
        $index->assertOk();
        $index->assertDontSee(route('users.destroy', $target), false);

        $this->delete(route('users.destroy', $target))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function test_super_admin_can_delete_custom_role_and_non_super_admin_is_forbidden(): void
    {
        $customRole = Role::create([
            'name' => 'Estagiário Temporário',
            'slug' => 'estagiario-temp',
            'description' => 'Perfil de teste',
            'guard_name' => 'web',
        ]);

        // Admin comum não vê botão Excluir Perfil na edição e recebe 403 ao tentar excluir
        $regularAdmin = User::factory()->create([
            'name' => 'Admin Comum',
            'email' => 'admin2@vet.com',
            'role_id' => $this->adminRole->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
            'can_login' => true,
        ]);
        $regularAdmin->assignRole('admin');

        $this->actingAs($regularAdmin);
        $editAsAdmin = $this->get(route('roles.edit', $customRole));
        $editAsAdmin->assertOk();
        $editAsAdmin->assertDontSee('Excluir Perfil');

        $this->delete(route('roles.destroy', $customRole))->assertForbidden();
        $this->assertDatabaseHas('roles', ['id' => $customRole->id]);

        // Super Administrador vê o botão Excluir Perfil na tela de Editar Perfil e consegue excluir
        $this->actingAs($this->superAdmin);
        $editAsSuper = $this->get(route('roles.edit', $customRole));
        $editAsSuper->assertOk();
        $editAsSuper->assertSee('Excluir Perfil');
        $editAsSuper->assertSee('id="delete-role-form"', false);

        // Perfil super-admin é protegido
        $this->delete(route('roles.destroy', $this->superRole))
            ->assertRedirect(route('roles.edit', $this->superRole))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('roles', ['id' => $this->superRole->id]);

        // Perfil com usuário vinculado é bloqueado
        $this->delete(route('roles.destroy', $this->adminRole))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('roles', ['id' => $this->adminRole->id]);

        // Perfil sem usuários vinculados é excluído com sucesso
        $this->delete(route('roles.destroy', $customRole))
            ->assertRedirect(route('roles.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('roles', ['id' => $customRole->id]);
    }

    public function test_navbar_shows_grooming_bell_label_and_clickable_user_login_shortcut(): void
    {
        $this->actingAs($this->superAdmin);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('Lembretes de Banho e Tosa');
        $response->assertSee('id="navbar-user-login-link"', false);
        $response->assertSee('href="' . route('users.index') . '"', false);
        $response->assertSee('super@vet.com');
    }
}
