<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('parasite_controls')) {
            return;
        }

        Schema::table('parasite_controls', function (Blueprint $table) {
            if (!Schema::hasColumn('parasite_controls', 'status')) {
                $table->string('status', 20)->default('applied')->index();
            }
            if (!Schema::hasColumn('parasite_controls', 'scheduled_date')) {
                $table->date('scheduled_date')->nullable()->index();
            }
            if (!Schema::hasColumn('parasite_controls', 'schedule_group_id')) {
                $table->string('schedule_group_id', 36)->nullable()->index();
            }
            if (!Schema::hasColumn('parasite_controls', 'sequence_number')) {
                $table->unsignedSmallInteger('sequence_number')->nullable();
            }
            if (!Schema::hasColumn('parasite_controls', 'sequence_total')) {
                $table->unsignedSmallInteger('sequence_total')->nullable();
            }
            if (!Schema::hasColumn('parasite_controls', 'interval_days')) {
                $table->unsignedSmallInteger('interval_days')->nullable();
            }
            if (!Schema::hasColumn('parasite_controls', 'completed_at')) {
                $table->timestamp('completed_at')->nullable();
            }
            if (!Schema::hasColumn('parasite_controls', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable();
            }
            if (!Schema::hasColumn('parasite_controls', 'cancellation_reason')) {
                $table->string('cancellation_reason', 255)->nullable();
            }
        });

        // Permite application_date nulo para aplicações futuras ainda planejadas (status = scheduled)
        Schema::table('parasite_controls', function (Blueprint $table) {
            $table->date('application_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('parasite_controls')) {
            return;
        }

        foreach (['parasite_controls_status_index', 'parasite_controls_scheduled_date_index', 'parasite_controls_schedule_group_id_index'] as $idx) {
            try {
                Schema::table('parasite_controls', fn(Blueprint $table) => $table->dropIndex($idx));
            } catch (\Throwable $e) {
            }
        }

        Schema::table('parasite_controls', function (Blueprint $table) {
            $cols = array_filter([
                'status', 'scheduled_date', 'schedule_group_id', 'sequence_number',
                'sequence_total', 'interval_days', 'completed_at', 'cancelled_at', 'cancellation_reason',
            ], fn($c) => Schema::hasColumn('parasite_controls', $c));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
