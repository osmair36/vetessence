<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Role;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Seeder exclusivamente demonstrativo.
 *
 * - Bloqueado em ambiente de produção (APP_ENV=production).
 * - Exige config('demo.enabled') === true explícito.
 * - Nunca redefine a senha de usuários já existentes (usa firstOrCreate).
 * - Nunca grava senhas em logs.
 */
class DemoUserSeeder extends Seeder
{
    protected array $namesByEmail = [
        'super@vet.com' => 'Super Administrador',
        'admin@vet.com' => 'Administrador',
        'vet@vet.com' => 'Dra. Joelma Scarabelli Neves',
        'vet2@vet.com' => 'Dra. Ana Costa',
        'recep@vet.com' => 'Paula Recepcionista',
        'recep2@vet.com' => 'Carlos Recepcionista',
        'financeiro@vet.com' => 'Carlos Financeiro',
        'superfin@vet.com' => 'Daniel Super Financeiro',
        'estoque@vet.com' => 'Ana Estoque',
        'rh@vet.com' => 'Paula RH',
        'auditor@vet.com' => 'Jorge Auditor',
        'tutor@vet.com' => 'Maria Tutor',
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('DemoUserSeeder bloqueado em ambiente de produção.');
            return;
        }

        if (!config('demo.enabled')) {
            $this->command?->warn('DemoUserSeeder ignorado: defina DEMO_MODE=true em ambiente não produtivo para criar contas demo.');
            return;
        }

        $accounts = config('demo.accounts', []);
        if (!is_array($accounts) || count($accounts) === 0) {
            return;
        }

        $defaultBranchId = Branch::where('is_main', true)->value('id');

        foreach ($accounts as $account) {
            $role = Role::where('slug', $account['role'])->first();
            if (!$role) {
                continue;
            }

            $email = $account['email'];
            $name = $account['name']
                ?? ($this->namesByEmail[$email] ?? ucfirst(explode('@', $email)[0]));
            $isVeterinarian = in_array($account['role'], ['veterinario', 'veterinarian'], true);
            $crmv = ($email === 'vet@vet.com') ? 'CRMV-PR 08147' : null;
            $rawPassword = (!empty($account['password']) && is_string($account['password']))
                ? $account['password']
                : Str::password(24);

            // Nunca altera senha de contas existentes
            $u = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => Hash::make($rawPassword),
                    'role_id' => $role->id,
                    'branch_id' => $defaultBranchId,
                    'is_active' => true,
                    'can_login' => true,
                    'is_veterinarian' => $isVeterinarian,
                    'crmv' => $crmv,
                ]
            );

            if ($account['role'] === 'tutor') {
                Tutor::firstOrCreate(
                    ['user_id' => $u->id],
                    [
                        'name' => $name,
                        'email' => $email,
                        'password' => Hash::make(Str::password(24)),
                        'cpf' => '111.222.333-44',
                        'phone' => '(11) 98765-0000',
                        'address' => 'Rua dos Tutores, 100',
                        'city' => 'São Paulo',
                        'state' => 'SP',
                    ]
                );
            }
        }
    }
}
