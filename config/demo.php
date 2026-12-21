<?php

$isProduction = env('APP_ENV', 'production') === 'production';
$demoEnabled = !$isProduction && filter_var(env('DEMO_MODE', false), FILTER_VALIDATE_BOOLEAN);
$demoSeedPassword = (string) env('DEMO_USER_PASSWORD', '');

return [

    /*
    |--------------------------------------------------------------------------
    | Modo Demonstração
    |--------------------------------------------------------------------------
    |
    | Nunca é habilitado em APP_ENV=production. Em ambientes não produtivos,
    | exige DEMO_MODE=true explícito. Nenhuma senha previsível deve ser
    | publicada no código ou usada em produção.
    |
    */

    'enabled' => $demoEnabled,

    /*
    |--------------------------------------------------------------------------
    | Contas de demonstração (somente quando DEMO_MODE=true fora de produção)
    |--------------------------------------------------------------------------
    |
    | A senha de seed é lida exclusivamente de DEMO_USER_PASSWORD; caso não
    | seja fornecida, o DemoUserSeeder gera uma senha aleatória segura por
    | conta sem registrá-la em logs.
    |
    */

    'accounts' => $demoEnabled ? [
        ['profile' => 'Super Admin',      'email' => 'super@vet.com',      'password' => $demoSeedPassword, 'role' => 'super-admin'],
        ['profile' => 'Admin',            'email' => 'admin@vet.com',      'password' => $demoSeedPassword, 'role' => 'admin'],
        ['profile' => 'Veterinário',      'email' => 'vet@vet.com',        'password' => $demoSeedPassword, 'role' => 'veterinario'],
        ['profile' => 'Veterinário',      'email' => 'vet2@vet.com',       'password' => $demoSeedPassword, 'role' => 'veterinario'],
        ['profile' => 'Recepcionista',    'email' => 'recep@vet.com',      'password' => $demoSeedPassword, 'role' => 'recepcionista'],
        ['profile' => 'Recepcionista',    'email' => 'recep2@vet.com',     'password' => $demoSeedPassword, 'role' => 'recepcionista'],
        ['profile' => 'Financeiro',       'email' => 'financeiro@vet.com', 'password' => $demoSeedPassword, 'role' => 'financeiro'],
        ['profile' => 'Super Financeiro', 'email' => 'superfin@vet.com',   'password' => $demoSeedPassword, 'role' => 'super-financial'],
        ['profile' => 'Estoque',          'email' => 'estoque@vet.com',    'password' => $demoSeedPassword, 'role' => 'estoque'],
        ['profile' => 'RH',               'email' => 'rh@vet.com',         'password' => $demoSeedPassword, 'role' => 'human-resources'],
        ['profile' => 'Auditor',          'email' => 'auditor@vet.com',    'password' => $demoSeedPassword, 'role' => 'auditor'],
        ['profile' => 'Tutor',            'email' => 'tutor@vet.com',      'password' => $demoSeedPassword, 'role' => 'tutor'],
    ] : [],

];
