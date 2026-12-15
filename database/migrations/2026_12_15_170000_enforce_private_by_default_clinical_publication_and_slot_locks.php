<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Endurece privacidade clínica (privado por padrão) e cria travas únicas de concorrência para horários.
 *
 * POLÍTICA DE REVERSIBILIDADE (IMPORTANTE):
 * - Alterações estruturais aditivas (colunas/índices `slot_lock_key`, `shared_at`, `shared_by` e
 *   `exams.shared_with_tutor`) são removidas em `down()` sem erro SQL.
 * - A alteração de privacidade de dados (`shared_with_tutor = false` em registros sem `shared_by`
 *   e manutenção do default seguro `false`) é INTENCIONALMENTE IRREVERSÍVEL em `down()`:
 *   um rollback jamais deve re-expor registros clínicos privados ou restaurar `default(true)`.
 * - Para restaurar o estado anterior de dados (se necessário), utilize o backup pré-migração do banco.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Prontuários, Receitas e Certificados Sanitários: privado por padrão (false) + auditoria de publicação
        foreach (['medical_records', 'prescriptions', 'health_certificates'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'shared_with_tutor')) {
                    $table->boolean('shared_with_tutor')->default(false)->change();
                } else {
                    $table->boolean('shared_with_tutor')->default(false)->index("{$tableName}_shared_tutor_idx");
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

        // 2. Exames legados (exams): exigir publicação explícita (privado por padrão)
        if (Schema::hasTable('exams')) {
            Schema::table('exams', function (Blueprint $table) {
                if (!Schema::hasColumn('exams', 'shared_with_tutor')) {
                    $table->boolean('shared_with_tutor')->default(false)->index('exams_shared_tutor_idx');
                }
                if (!Schema::hasColumn('exams', 'shared_at')) {
                    $table->timestamp('shared_at')->nullable();
                }
                if (!Schema::hasColumn('exams', 'shared_by')) {
                    $table->unsignedBigInteger('shared_by')->nullable()->index('exams_shared_by_idx');
                }
            });
        }

        // 3. Resultados de exames novos (pet_exam_results): completar auditoria de publicação
        if (Schema::hasTable('pet_exam_results')) {
            Schema::table('pet_exam_results', function (Blueprint $table) {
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
