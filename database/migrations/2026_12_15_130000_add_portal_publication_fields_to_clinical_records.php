<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('medical_records')) {
            Schema::table('medical_records', function (Blueprint $table) {
                if (!Schema::hasColumn('medical_records', 'shared_with_tutor')) {
                    $table->boolean('shared_with_tutor')->default(true)->index('medical_records_shared_tutor_idx');
                }
                if (!Schema::hasColumn('medical_records', 'portal_summary')) {
                    $table->text('portal_summary')->nullable();
                }
                if (!Schema::hasColumn('medical_records', 'return_date')) {
                    $table->date('return_date')->nullable();
                }
            });
        }

        if (Schema::hasTable('prescriptions')) {
            Schema::table('prescriptions', function (Blueprint $table) {
                if (!Schema::hasColumn('prescriptions', 'shared_with_tutor')) {
                    $table->boolean('shared_with_tutor')->default(true)->index('prescriptions_shared_tutor_idx');
                }
            });
        }

        if (Schema::hasTable('health_certificates')) {
            Schema::table('health_certificates', function (Blueprint $table) {
                if (!Schema::hasColumn('health_certificates', 'shared_with_tutor')) {
                    $table->boolean('shared_with_tutor')->default(true)->index('health_certificates_shared_tutor_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('health_certificates') && Schema::hasColumn('health_certificates', 'shared_with_tutor')) {
            Schema::table('health_certificates', function (Blueprint $table) {
                $table->dropIndex('health_certificates_shared_tutor_idx');
                $table->dropColumn('shared_with_tutor');
            });
        }

        if (Schema::hasTable('prescriptions') && Schema::hasColumn('prescriptions', 'shared_with_tutor')) {
            Schema::table('prescriptions', function (Blueprint $table) {
                $table->dropIndex('prescriptions_shared_tutor_idx');
                $table->dropColumn('shared_with_tutor');
            });
        }

        if (Schema::hasTable('medical_records')) {
            Schema::table('medical_records', function (Blueprint $table) {
                if (Schema::hasColumn('medical_records', 'shared_with_tutor')) {
                    $table->dropIndex('medical_records_shared_tutor_idx');
                }
                $cols = array_values(array_filter(
                    ['shared_with_tutor', 'portal_summary', 'return_date'],
                    fn (string $c) => Schema::hasColumn('medical_records', $c)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
