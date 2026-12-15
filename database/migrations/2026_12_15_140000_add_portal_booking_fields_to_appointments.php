<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appointments')) {
            Schema::table('appointments', function (Blueprint $table) {
                if (!Schema::hasColumn('appointments', 'booked_via_portal')) {
                    $table->boolean('booked_via_portal')->default(false)->index('appointments_booked_portal_idx');
                }
                if (!Schema::hasColumn('appointments', 'portal_confirmed_at')) {
                    $table->timestamp('portal_confirmed_at')->nullable();
                }
                if (!Schema::hasColumn('appointments', 'cancelled_by_tutor_at')) {
                    $table->timestamp('cancelled_by_tutor_at')->nullable();
                }
                if (!Schema::hasColumn('appointments', 'cancellation_reason')) {
                    $table->string('cancellation_reason', 255)->nullable();
                }
                if (!Schema::hasColumn('appointments', 'rescheduled_at')) {
                    $table->timestamp('rescheduled_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('appointments')) {
            Schema::table('appointments', function (Blueprint $table) {
                if (Schema::hasColumn('appointments', 'booked_via_portal')) {
                    $table->dropIndex('appointments_booked_portal_idx');
                }
                $cols = array_values(array_filter(
                    ['booked_via_portal', 'portal_confirmed_at', 'cancelled_by_tutor_at', 'cancellation_reason', 'rescheduled_at'],
                    fn (string $c) => Schema::hasColumn('appointments', $c)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
