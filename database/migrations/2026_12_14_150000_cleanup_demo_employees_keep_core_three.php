<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PROTECTED_EMAILS = [
        'danieli@amigobicho.com.br',
        'vet@vet.com',
        'super@vet.com',
    ];

    private const DEMO_EMPLOYEE_EMAILS = [
        'admin@vet.com',
        'vet2@vet.com',
        'recep@vet.com',
        'recep2@vet.com',
        'financeiro@vet.com',
        'superfin@vet.com',
        'estoque@vet.com',
        'rh@vet.com',
        'auditor@vet.com',
        'tutor@vet.com',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        $targets = DB::table('users')
            ->whereIn(DB::raw('LOWER(email)'), self::DEMO_EMPLOYEE_EMAILS)
            ->whereNotIn(DB::raw('LOWER(email)'), self::PROTECTED_EMAILS)
            ->pluck('id');

        foreach ($targets as $userId) {
            try {
                if (Schema::hasTable('personal_access_tokens')) {
                    DB::table('personal_access_tokens')
                        ->where('tokenable_type', 'App\\Models\\User')
                        ->where('tokenable_id', $userId)
                        ->delete();
                }

                if (Schema::hasTable('model_has_roles')) {
                    DB::table('model_has_roles')
                        ->where('model_type', 'App\\Models\\User')
                        ->where('model_id', $userId)
                        ->delete();
                }

                if (Schema::hasTable('model_has_permissions')) {
                    DB::table('model_has_permissions')
                        ->where('model_type', 'App\\Models\\User')
                        ->where('model_id', $userId)
                        ->delete();
                }

                DB::table('users')->where('id', $userId)->delete();
            } catch (QueryException $e) {
                // Preserva integridade referencial caso exista histórico vinculado em alguma base externa
                continue;
            }
        }
    }

    public function down(): void
    {
        // Limpeza de dados demonstrativos — não recria contas de demonstração removidas
    }
};
