<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role as SpatieRole;

class CreateSuperAdminCommand extends Command
{
    protected $signature = 'app:create-super-admin
        {--email= : E-mail do primeiro Super Administrador}
        {--name=Super Administrador : Nome completo do administrador}
        {--generate : Gera uma senha aleatória segura de 24 caracteres}';

    protected $description = 'Cria com segurança o primeiro usuário Super Administrador sem senhas padrão no código.';

    public function handle(): int
    {
        $email = trim((string) ($this->option('email') ?: $this->ask('E-mail do Super Administrador')));
        $name = trim((string) ($this->option('name') ?: 'Super Administrador'));

        $validator = Validator::make(['email' => $email, 'name' => $name], [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }

        // Nunca sobrescreve senha ou dados de uma conta já existente
        if (User::where('email', $email)->exists()) {
            $this->error("A conta {$email} já existe. Nenhuma alteração foi realizada.");
            return self::FAILURE;
        }

        $generated = false;
        $password = (string) env('INITIAL_SUPER_ADMIN_PASSWORD', '');

        if ($this->option('generate')) {
            $password = Str::password(24);
            $generated = true;
        } elseif ($password === '') {
            $password = (string) $this->secret('Senha forte (mín. 12 caracteres, sem eco na tela)');
            $confirm = (string) $this->secret('Confirme a senha');
            if ($password !== $confirm) {
                $this->error('As senhas não conferem.');
                return self::FAILURE;
            }
        }

        if (strlen($password) < 12) {
            $this->error('A senha deve ter pelo menos 12 caracteres.');
            return self::FAILURE;
        }

        $spatieRole = SpatieRole::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'super-admin', 'guard_name' => 'web']
        );

        $branchId = Branch::where('is_main', true)->value('id') ?? Branch::value('id');

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role_id' => $spatieRole->id,
            'branch_id' => $branchId,
            'is_active' => true,
            'can_login' => true,
            'is_veterinarian' => false,
        ]);

        $user->assignRole($spatieRole);

        $this->info("Super Administrador {$email} criado com sucesso (ID #{$user->id}).");
        if ($generated) {
            $this->warn('Senha temporária gerada nesta execução (anote agora e altere após o primeiro login; ela não é gravada em logs):');
            $this->line($password);
        }

        return self::SUCCESS;
    }
}
