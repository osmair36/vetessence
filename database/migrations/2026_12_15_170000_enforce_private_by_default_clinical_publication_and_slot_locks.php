<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Endurece privacidade clínica (privado por padrão com NOT NULL DEFAULT 0 em todas as tabelas
 * clínicas publicáveis) e cria travas únicas de concorrência para horários.
 *
 * POLÍTICA DE INTEGRIDADE E REVERSIBILIDADE (IMPORTANTE):
 * - Em `medical_records`, `prescriptions`, `health_certificates`, `exams` e `pet_exam_results`:
 *   1. Eventuais registros com `shared_with_tutor IS NULL` são normalizados para `false` (0)
 *      ANTES da alteração de schema.
 *   2. A coluna `shared_with_tutor` é explicitamente definida como `BOOLEAN NOT NULL DEFAULT 0`
 *      (`->default(false)->nullable(false)`), via `change()` quando já existente ou na criação.
 *   3. Em `medical_records`, `prescriptions` e `health_certificates` (que antes possuíam
 *      `default(true)`), registros legados sem autoria explícita (`shared_by IS NULL`) são
 *      revertidos para `shared_with_tutor = false`.
 *   4. Em `pet_exam_results` (criada originalmente com `default(false)`), eventuais valores
 *      `NULL` são normalizados para `false`, preservando compartilhamentos explícitos anteriores.
 * - Compatibilidade de bancos:
 *   - SQLite (banco padrão do projeto): o Schema Builder do Laravel 13 reconstrói a tabela de
 *     forma segura para aplicar `NOT NULL DEFAULT 0` (verificado por teste automatizado com
 *     `PRAGMA table_info` e tentativa direta de `UPDATE ... SET shared_with_tutor = NULL`).
 *   - MySQL/MariaDB: gera `MODIFY shared_with_tutor TINYINT(1) NOT NULL DEFAULT '0'` após
 *     normalização prévia de `NULL -> 0`. (Validação em ambiente MySQL de homologação recomendada
 *     antes de produção, pois a suíte local executa em SQLite.)
 * - Reversibilidade em `down()`:
 *   - Colunas/índices aditivos criados EXCLUSIVAMENTE por esta migration (`slot_lock_key`,
 *     `shared_at`, `shared_by` e `exams.shared_with_tutor`) são removidos de forma limpa.
 *   - Origem verificada de `exams.shared_with_tutor`: confirmada ausência dessa coluna em
 *     `2026_04_09_200000_create_application_tables.php` e em `2026_12_15_130000_add_portal_publication_fields_to_clinical_records.php`
 *     (que adicionou `shared_with_tutor` apenas em `medical_records`, `prescriptions` e `health_certificates`).
 *     Logo, `exams.shared_with_tutor` é de criação exclusiva desta migration e sua remoção em `down()`
 *     retorna `exams` ao schema anterior (com `ExamPolicy` mantendo bloqueio fail-closed `!== true`).
 *   - A política de privacidade nas demais tabelas clínicas (`medical_records`, `prescriptions`,
 *     `health_certificates` e `pet_exam_results`: `shared_with_tutor NOT NULL DEFAULT 0` e a reversão
 *     de registros legados para privado) é INTENCIONALMENTE IRREVERSÍVEL em `down()`: um rollback
 *     jamais deve re-expor registros clínicos privados nem restaurar `default(true)`.
 *   - Para restaurar dados anteriores a esta migração, utilize exclusivamente o backup pré-migração.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Prontuários, Receitas e Certificados Sanitários: NOT NULL DEFAULT 0 + auditoria de publicação
        foreach (['medical_records', 'prescriptions', 'health_certificates'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            if (Schema::hasColumn($tableName, 'shared_with_tutor')) {
                DB::table($tableName)
                    ->whereNull('shared_with_tutor')
                    ->update(['shared_with_tutor' => false]);
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'shared_with_tutor')) {
                    $table->boolean('shared_with_tutor')->default(false)->nullable(false)->change();
                } else {
                    $table->boolean('shared_with_tutor')->default(false)->nullable(false)->index("{$tableName}_shared_tutor_idx");
                }

                if (!Schema::hasColumn($tableName, 'shared_at')) {
                    $table->timestamp('shared_at')->nullable();
                }
                if (!Schema::hasColumn($tableName, 'shared_by')) {
                    $table->unsignedBigInteger('shared_by')->nullable()->index("{$tableName}_shared_by_idx");
                }
            });

            // Registros legados/automáticos sem autoria explícita de publicação voltam a ser privados (false).
            DB::table($tableName)
                ->whereNull('shared_by')
                ->update(['shared_with_tutor' => false]);
        }

        // 2. Exames legados (exams): exigir publicação explícita (NOT NULL DEFAULT 0)
        if (Schema::hasTable('exams')) {
            if (Schema::hasColumn('exams', 'shared_with_tutor')) {
                DB::table('exams')
                    ->whereNull('shared_with_tutor')
                    ->update(['shared_with_tutor' => false]);
            }

            Schema::table('exams', function (Blueprint $table) {
                if (Schema::hasColumn('exams', 'shared_with_tutor')) {
                    $table->boolean('shared_with_tutor')->default(false)->nullable(false)->change();
                } else {
                    $table->boolean('shared_with_tutor')->default(false)->nullable(false)->index('exams_shared_tutor_idx');
                }
                if (!Schema::hasColumn('exams', 'shared_at')) {
                    $table->timestamp('shared_at')->nullable();
                }
                if (!Schema::hasColumn('exams', 'shared_by')) {
                    $table->unsignedBigInteger('shared_by')->nullable()->index('exams_shared_by_idx');
                }
            });

            DB::table('exams')
                ->whereNull('shared_by')
                ->update(['shared_with_tutor' => false]);
        }

        // 3. Resultados de exames novos (pet_exam_results): garantir NOT NULL DEFAULT 0 + auditoria de publicação
        if (Schema::hasTable('pet_exam_results')) {
            if (Schema::hasColumn('pet_exam_results', 'shared_with_tutor')) {
                DB::table('pet_exam_results')
                    ->whereNull('shared_with_tutor')
                    ->update(['shared_with_tutor' => false]);
            }

            Schema::table('pet_exam_results', function (Blueprint $table) {
                if (Schema::hasColumn('pet_exam_results', 'shared_with_tutor')) {
                    $table->boolean('shared_with_tutor')->default(false)->nullable(false)->change();
                } else {
                    $table->boolean('shared_with_tutor')->default(false)->nullable(false)->index('pet_exam_results_shared_tutor_idx');
                }
                if (!Schema::hasColumn('pet_exam_results', 'shared_at')) {
                    $table->timestamp('shared_at')->nullable();
                }
                if (!Schema::hasColumn('pet_exam_results', 'shared_by')) {
                    $table->unsignedBigInteger('shared_by')->nullable()->index('pet_exam_results_shared_by_idx');
                }
            });
        }

        // 4. Proteção de integridade no banco contra dupla reserva concorrente de horários
        if (Schema::hasTable('appointments') && !Schema::hasColumn('appointments', 'slot_lock_key')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->string('slot_lock_key', 120)->nullable()->unique('appointments_slot_lock_key_unique');
            });
        }

        if (Schema::hasTable('online_slot_reservations') && !Schema::hasColumn('online_slot_reservations', 'slot_lock_key')) {
            Schema::table('online_slot_reservations', function (Blueprint $table) {
                $table->string('slot_lock_key', 120)->nullable()->unique('online_slot_reservations_lock_key_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('online_slot_reservations') && Schema::hasColumn('online_slot_reservations', 'slot_lock_key')) {
            Schema::table('online_slot_reservations', function (Blueprint $table) {
                $table->dropUnique('online_slot_reservations_lock_key_unique');
                $table->dropColumn('slot_lock_key');
            });
        }

        if (Schema::hasTable('appointments') && Schema::hasColumn('appointments', 'slot_lock_key')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->dropUnique('appointments_slot_lock_key_unique');
                $table->dropColumn('slot_lock_key');
            });
        }

        if (Schema::hasTable('pet_exam_results')) {
            Schema::table('pet_exam_results', function (Blueprint $table) {
                if (Schema::hasColumn('pet_exam_results', 'shared_by')) {
                    $table->dropIndex('pet_exam_results_shared_by_idx');
                }
                $cols = array_values(array_filter(
                    ['shared_at', 'shared_by'],
                    fn (string $c) => Schema::hasColumn('pet_exam_results', $c)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('exams')) {
            Schema::table('exams', function (Blueprint $table) {
                if (Schema::hasColumn('exams', 'shared_with_tutor')) {
                    $table->dropIndex('exams_shared_tutor_idx');
                }
                if (Schema::hasColumn('exams', 'shared_by')) {
                    $table->dropIndex('exams_shared_by_idx');
                }
                $cols = array_values(array_filter(
                    ['shared_with_tutor', 'shared_at', 'shared_by'],
                    fn (string $c) => Schema::hasColumn('exams', $c)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        foreach (['health_certificates', 'prescriptions', 'medical_records'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'shared_by')) {
                    $table->dropIndex("{$tableName}_shared_by_idx");
                }
                $cols = array_values(array_filter(
                    ['shared_at', 'shared_by'],
                    fn (string $c) => Schema::hasColumn($tableName, $c)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
