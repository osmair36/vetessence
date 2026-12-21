<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_config_exposes_no_accounts_when_disabled_or_in_production(): void
    {
        $prevEnv = $_ENV['APP_ENV'] ?? null;
        $prevServerEnv = $_SERVER['APP_ENV'] ?? null;
        $prevDemo = $_ENV['DEMO_MODE'] ?? null;
        $prevServerDemo = $_SERVER['DEMO_MODE'] ?? null;

        try {
            putenv('APP_ENV=production');
            putenv('DEMO_MODE=true');
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'production';
            $_ENV['DEMO_MODE'] = $_SERVER['DEMO_MODE'] = 'true';

            $prodDemo = require base_path('config/demo.php');
            $this->assertFalse($prodDemo['enabled']);
            $this->assertSame([], $prodDemo['accounts']);

            putenv('APP_ENV=local');
            putenv('DEMO_MODE=false');
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'local';
            $_ENV['DEMO_MODE'] = $_SERVER['DEMO_MODE'] = 'false';

            $localOff = require base_path('config/demo.php');
            $this->assertFalse($localOff['enabled']);
            $this->assertSame([], $localOff['accounts']);
        } finally {
            $prevEnv === null ? putenv('APP_ENV') : putenv('APP_ENV=' . $prevEnv);
            $prevDemo === null ? putenv('DEMO_MODE') : putenv('DEMO_MODE=' . $prevDemo);
            if ($prevServerEnv === null) { unset($_SERVER['APP_ENV']); } else { $_SERVER['APP_ENV'] = $prevServerEnv; }
            if ($prevServerDemo === null) { unset($_SERVER['DEMO_MODE']); } else { $_SERVER['DEMO_MODE'] = $prevServerDemo; }
        }
    }

    public function test_production_seeding_never_creates_demo_users(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config()->set('demo.enabled', true);

        app(RoleSeeder::class)->run();
        app(UserSeeder::class)->run();
        app(DemoUserSeeder::class)->run();

        $this->assertSame(0, User::count());
        $this->assertDatabaseMissing('users', ['email' => 'super@vet.com']);
    }

    public function test_database_seeder_does_not_create_demo_users_when_demo_mode_is_disabled(): void
    {
        config()->set('demo.enabled', false);
        config()->set('demo.accounts', []);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseMissing('users', ['email' => 'super@vet.com']);
        $this->assertSame(0, User::count());
    }

    public function test_demo_seeder_creates_users_only_when_explicitly_enabled_and_never_resets_existing_password(): void
    {
        $this->app->detectEnvironment(fn () => 'testing');
        Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Administrador']);

        $existingPassword = 'StrongUniquePassword!2026';
        $super = User::create([
            'name' => 'Admin Real',
            'email' => 'super@vet.com',
            'password' => Hash::make($existingPassword),
            'role_id' => Role::where('slug', 'super-admin')->value('id'),
            'is_active' => true,
            'can_login' => true,
        ]);

        config()->set('demo.enabled', true);
        config()->set('demo.accounts', [
            ['profile' => 'Super Admin', 'email' => 'super@vet.com', 'password' => 'DifferentDemoPass123!', 'role' => 'super-admin'],
            ['profile' => 'Admin', 'email' => 'demo-admin@example.test', 'password' => '', 'role' => 'super-admin'],
        ]);

        // Executa seed repetidamente
        $this->seed(DemoUserSeeder::class);
        $this->seed(DemoUserSeeder::class);

        $super->refresh();
        $this->assertTrue(Hash::check($existingPassword, $super->password), 'Seed repetido jamais pode redefinir senha existente.');
        $this->assertFalse(Hash::check('DifferentDemoPass123!', $super->password));

        $demo = User::where('email', 'demo-admin@example.test')->first();
        $this->assertNotNull($demo);
        $this->assertFalse(Hash::check('password', $demo->password));
        $this->assertFalse(Hash::check('super123', $demo->password));
    }

    public function test_create_super_admin_command_creates_safe_account_and_refuses_overwrite(): void
    {
        $this->artisan('app:create-super-admin', [
            '--email' => 'primeiro.admin@example.test',
            '--name' => 'Primeiro Admin',
            '--generate' => true,
        ])->assertExitCode(0);

        $user = User::where('email', 'primeiro.admin@example.test')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->can_login);
        $this->assertFalse($user->is_veterinarian);
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertTrue($user->hasRole('super-admin'));

        $originalHash = $user->password;

        // Não sobrescreve conta existente
        $this->artisan('app:create-super-admin', [
            '--email' => 'primeiro.admin@example.test',
            '--generate' => true,
        ])->assertExitCode(1);

        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_non_admin_user_cannot_access_admin_user_management_to_elevate_privileges(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(\Database\Seeders\PermissionSeeder::class);

        $basicRole = Role::where('slug', 'recepcionista')->firstOrFail();
        $basicUser = User::factory()->create([
            'role_id' => $basicRole->id,
            'is_active' => true,
            'can_login' => true,
        ]);

        $response = $this->actingAs($basicUser)->get(route('users.index'));
        $this->assertTrue(in_array($response->status(), [302, 403], true), 'Expected 302/403, got HTTP ' . $response->status());
    }
}
