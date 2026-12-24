<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('appointments')) {
            return;
        }

        Schema::table('appointments', function (Blueprint $table) {
            if (!Schema::hasColumn('appointments', 'grooming_alert_read_at')) {
                $table->timestamp('grooming_alert_read_at')->nullable()->after('completed_at');
            }
            if (!Schema::hasColumn('appointments', 'grooming_alert_read_by')) {
                $table->unsignedBigInteger('grooming_alert_read_by')->nullable()->after('grooming_alert_read_at');
            }
            $table->index(['type', 'date', 'grooming_alert_read_at'], 'appointments_grooming_alert_idx');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('appointments')) {
            return;
        }

        Schema::table('appointments', function (Blueprint $table) {
            try {
                $table->dropIndex('appointments_grooming_alert_idx');
            } catch (\Throwable $e) {
                // Index may not exist
            }
            $cols = [];
            if (Schema::hasColumn('appointments', 'grooming_alert_read_by')) {
                $cols[] = 'grooming_alert_read_by';
            }
            if (Schema::hasColumn('appointments', 'grooming_alert_read_at')) {
                $cols[] = 'grooming_alert_read_at';
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
