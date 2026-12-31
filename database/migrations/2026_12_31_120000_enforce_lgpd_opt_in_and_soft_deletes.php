<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $softDeleteTables = [
            'products',
            'medical_records',
            'services',
            'appointments',
            'prescriptions',
            'exams',
            'parasite_controls',
            'categories',
            'suppliers',
        ];

        foreach ($softDeleteTables as $tableName) {
            if (Schema::hasTable($tableName) && !Schema::hasColumn($tableName, 'deleted_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->softDeletes();
                });
            }
        }

        // Sincroniza flag legado notify_whatsapp com a autorização LGPD explícita (whatsapp_opt_in)
        if (Schema::hasTable('tutors') && Schema::hasColumn('tutors', 'whatsapp_opt_in') && Schema::hasColumn('tutors', 'notify_whatsapp')) {
            DB::table('tutors')
                ->where(function ($q) {
                    $q->whereNull('whatsapp_opt_in')
                        ->orWhere('whatsapp_opt_in', false);
                })
                ->update([
                    'notify_whatsapp' => false,
                ]);
        }
    }

    public function down(): void
    {
        $softDeleteTables = [
            'products',
            'medical_records',
            'services',
            'appointments',
            'prescriptions',
            'exams',
            'parasite_controls',
            'categories',
            'suppliers',
        ];

        foreach ($softDeleteTables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'deleted_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropSoftDeletes();
                });
            }
        }
    }
};
