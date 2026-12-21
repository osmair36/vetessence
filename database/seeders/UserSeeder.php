<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Ponto de entrada seguro de usuários no seed.
 *
 * Em produção, NÃO cria usuários demonstrativos e NÃO redefine senhas.
 * Para criar o primeiro Super Administrador em produção, execute:
 *   php artisan app:create-super-admin
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->info('Produção detectada: nenhuma conta demonstrativa criada. Use `php artisan app:create-super-admin` para criar o primeiro Super Administrador.');
            return;
        }

        if (!config('demo.enabled')) {
            $this->command?->info('DEMO_MODE desativado: nenhum usuário demonstrativo criado. Use `php artisan app:create-super-admin` para criar um administrador.');
            return;
        }

        $this->call(DemoUserSeeder::class);
    }
}
