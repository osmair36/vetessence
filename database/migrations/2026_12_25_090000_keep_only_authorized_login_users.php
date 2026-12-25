<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mantém exclusivamente os 3 usuários autorizados com permissão de login ativa:
     * - Super Administrador (super@vet.com)
     * - Dra. Joelma Scarabelli Neves (Veterinário)
     * - Danieli Cristiane Martins Hafemann (Veterinário)
     *
     * Remove permanentemente todos os demais usuários do sistema.
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $users = DB::table('users')->select('id', 'name', 'email')->get();
        if ($users->isEmpty()) {
            return;
        }

        $keepIds = [];
        $superAdminId = null;

        foreach ($users as $user) {
            $name = mb_strtolower(trim((string) ($user->name ?? '')));
            $email = mb_strtolower(trim((string) ($user->email ?? '')));

            if ($email === 'super@vet.com') {
                $keepIds[] = (int) $user->id;
                $superAdminId = (int) $user->id;
            } elseif (
                str_contains($name, 'danieli cristiane martins hafemann')
                || $email === 'danieli@amigobicho.com.br'
            ) {
                $keepIds[] = (int) $user->id;
            } elseif (str_contains($name, 'joelma scarabelli neves')) {
                $keepIds[] = (int) $user->id;
            }
        }

        $keepIds = array_values(array_unique($keepIds));

        // Em bancos vazios ou ambientes de teste que não possuem os usuários da clínica, não remove nada.
        if (empty($keepIds)) {
            return;
        }

        $fallbackUserId = $superAdminId ?? $keepIds[0];

        // 1. Garante permissão de login ativada e status ativo nos 3 usuários mantidos
        $updatePayload = [
            'is_active' => true,
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('users', 'can_login')) {
            $updatePayload['can_login'] = true;
        }

        DB::table('users')
            ->whereIn('id', $keepIds)
            ->update($updatePayload);

        // 2. Identifica todos os demais usuários a serem deletados
        $deleteIds = DB::table('users')
            ->whereNotIn('id', $keepIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($deleteIds)) {
            return;
        }

        // 3. Limpa vínculos polimórficos e sessões de usuários removidos
        if (Schema::hasTable('model_has_roles')) {
            DB::table('model_has_roles')
                ->where('model_type', 'App\\Models\\User')
                ->whereIn('model_id', $deleteIds)
                ->delete();
        }
        if (Schema::hasTable('model_has_permissions')) {
            DB::table('model_has_permissions')
                ->where('model_type', 'App\\Models\\User')
                ->whereIn('model_id', $deleteIds)
                ->delete();
        }
        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
            DB::table('sessions')->whereIn('user_id', $deleteIds)->delete();
        }
        if (Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', 'App\\Models\\User')
                ->whereIn('tokenable_id', $deleteIds)
                ->delete();
        }
        if (Schema::hasTable('tutors') && Schema::hasColumn('tutors', 'user_id')) {
            DB::table('tutors')->whereIn('user_id', $deleteIds)->update(['user_id' => null]);
        }

        // 4. Preserva integridade referencial para quaisquer FKs apontando para users.id em instalações existentes
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            $tables = DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name != 'users'");
            foreach ($tables as $t) {
                $tableName = $t->name;
                $fks = DB::select("PRAGMA foreign_key_list('" . str_replace("'", "''", $tableName) . "')");
                if (empty($fks)) {
                    continue;
                }
                $colInfos = [];
                foreach (DB::select("PRAGMA table_info('" . str_replace("'", "''", $tableName) . "')") as $ci) {
                    $colInfos[$ci->name] = $ci;
                }
                foreach ($fks as $fk) {
                    if (($fk->table ?? '') !== 'users') {
                        continue;
                    }
                    $col = $fk->from;
                    $exists = DB::table($tableName)->whereIn($col, $deleteIds)->exists();
                    if (! $exists) {
                        continue;
                    }
                    $isNullable = isset($colInfos[$col]) && ((int) $colInfos[$col]->notnull === 0);
                    if ($isNullable) {
                        DB::table($tableName)->whereIn($col, $deleteIds)->update([$col => null]);
                    } elseif (strtoupper((string) ($fk->on_delete ?? '')) !== 'CASCADE') {
                        DB::table($tableName)->whereIn($col, $deleteIds)->update([$col => $fallbackUserId]);
                    }
                }
            }
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            $dbName = DB::getDatabaseName();
            $fks = DB::select(
                "SELECT kcu.TABLE_NAME, kcu.COLUMN_NAME, c.IS_NULLABLE, rc.DELETE_RULE
                 FROM information_schema.KEY_COLUMN_USAGE kcu
                 JOIN information_schema.COLUMNS c
                   ON c.TABLE_SCHEMA = kcu.TABLE_SCHEMA
                  AND c.TABLE_NAME = kcu.TABLE_NAME
                  AND c.COLUMN_NAME = kcu.COLUMN_NAME
                 JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
                   ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
                  AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
                 WHERE kcu.TABLE_SCHEMA = ?
                   AND kcu.REFERENCED_TABLE_NAME = 'users'
                   AND kcu.TABLE_NAME != 'users'",
                [$dbName]
            );
            foreach ($fks as $fk) {
                $tableName = $fk->TABLE_NAME;
                $col = $fk->COLUMN_NAME;
                $exists = DB::table($tableName)->whereIn($col, $deleteIds)->exists();
                if (! $exists) {
                    continue;
                }
                if (strtoupper((string) $fk->IS_NULLABLE) === 'YES') {
                    DB::table($tableName)->whereIn($col, $deleteIds)->update([$col => null]);
                } elseif (strtoupper((string) $fk->DELETE_RULE) !== 'CASCADE') {
                    DB::table($tableName)->whereIn($col, $deleteIds)->update([$col => $fallbackUserId]);
                }
            }
        }

        // 5. Remove permanentemente todos os demais usuários
        DB::table('users')->whereIn('id', $deleteIds)->delete();
    }

    /**
     * Remoção permanente de contas de usuário é intencionalmente irreversível.
     */
    public function down(): void
    {
        // Intencionalmente sem restauração de contas deletadas.
    }
};
