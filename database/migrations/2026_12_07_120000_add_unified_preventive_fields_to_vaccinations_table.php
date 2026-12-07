<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vaccinations', function (Blueprint $table) {
            if (!Schema::hasColumn('vaccinations', 'record_type')) {
                $table->string('record_type', 30)->default('vaccine')->after('pet_id');
            }
            if (!Schema::hasColumn('vaccinations', 'parasite_subtype')) {
                $table->string('parasite_subtype', 50)->nullable()->after('record_type');
            }
            if (!Schema::hasColumn('vaccinations', 'active_ingredient')) {
                $table->string('active_ingredient', 200)->nullable()->after('vaccine');
            }
            if (!Schema::hasColumn('vaccinations', 'scheduled_date')) {
                $table->date('scheduled_date')->nullable()->after('date');
            }
            if (!Schema::hasColumn('vaccinations', 'schedule_group_id')) {
                $table->string('schedule_group_id', 64)->nullable()->after('status');
            }
            if (!Schema::hasColumn('vaccinations', 'sequence_number')) {
                $table->unsignedSmallInteger('sequence_number')->nullable()->after('schedule_group_id');
            }
            if (!Schema::hasColumn('vaccinations', 'sequence_total')) {
                $table->unsignedSmallInteger('sequence_total')->nullable()->after('sequence_number');
            }
            if (!Schema::hasColumn('vaccinations', 'interval_days')) {
                $table->unsignedSmallInteger('interval_days')->nullable()->after('sequence_total');
            }
            if (!Schema::hasColumn('vaccinations', 'completed_at')) {
                $table->timestamp('completed_at')->nullable()->after('interval_days');
            }
            if (!Schema::hasColumn('vaccinations', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('completed_at');
            }
            if (!Schema::hasColumn('vaccinations', 'cancellation_reason')) {
                $table->string('cancellation_reason', 255)->nullable()->after('cancelled_at');
            }
            if (!Schema::hasColumn('vaccinations', 'legacy_parasite_control_id')) {
                $table->unsignedBigInteger('legacy_parasite_control_id')->nullable()->after('sisvetw_cod_vac');
            }
        });

        Schema::table('vaccinations', function (Blueprint $table) {
            $table->index(['record_type', 'status'], 'vaccinations_record_type_status_idx');
            $table->index(['pet_id', 'record_type', 'date'], 'vaccinations_pet_type_date_idx');
            $table->index('scheduled_date', 'vaccinations_scheduled_date_idx');
            $table->index('schedule_group_id', 'vaccinations_schedule_group_idx');
            $table->unique('legacy_parasite_control_id', 'vaccinations_legacy_pc_unique');
        });
    }

    public function down(): void
    {
        Schema::table('vaccinations', function (Blueprint $table) {
            foreach ([
                'vaccinations_record_type_status_idx',
                'vaccinations_pet_type_date_idx',
                'vaccinations_scheduled_date_idx',
                'vaccinations_schedule_group_idx',
            ] as $idx) {
                try {
                    $table->dropIndex($idx);
                } catch (\Throwable $e) {
                }
            }
            try {
                $table->dropUnique('vaccinations_legacy_pc_unique');
            } catch (\Throwable $e) {
            }
        });

        Schema::table('vaccinations', function (Blueprint $table) {
            $cols = array_values(array_filter([
                'record_type',
                'parasite_subtype',
                'active_ingredient',
                'scheduled_date',
                'schedule_group_id',
                'sequence_number',
                'sequence_total',
                'interval_days',
                'completed_at',
                'cancelled_at',
                'cancellation_reason',
                'legacy_parasite_control_id',
            ], fn ($c) => Schema::hasColumn('vaccinations', $c)));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
