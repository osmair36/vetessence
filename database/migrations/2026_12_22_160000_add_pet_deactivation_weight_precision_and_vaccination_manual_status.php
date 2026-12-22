<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pets')) {
            Schema::table('pets', function (Blueprint $table) {
                if (!Schema::hasColumn('pets', 'notifications_disabled')) {
                    $table->boolean('notifications_disabled')->default(false)->after('is_active');
                }
                if (!Schema::hasColumn('pets', 'inactivated_at')) {
                    $table->timestamp('inactivated_at')->nullable()->after('notifications_disabled');
                }
                if (!Schema::hasColumn('pets', 'inactivation_reason')) {
                    $table->string('inactivation_reason', 50)->nullable()->after('inactivated_at');
                }
                if (!Schema::hasColumn('pets', 'inactivation_notes')) {
                    $table->text('inactivation_notes')->nullable()->after('inactivation_reason');
                }
            });

            if (Schema::hasColumn('pets', 'weight')) {
                Schema::table('pets', function (Blueprint $table) {
                    $table->decimal('weight', 8, 3)->nullable()->change();
                });
            }
        }

        if (Schema::hasTable('weight_records')) {
            Schema::table('weight_records', function (Blueprint $table) {
                if (Schema::hasColumn('weight_records', 'weight')) {
                    $table->decimal('weight', 8, 3)->change();
                }
                if (Schema::hasColumn('weight_records', 'variation_kg')) {
                    $table->decimal('variation_kg', 8, 3)->nullable()->change();
                }
            });
        }

        if (Schema::hasTable('vaccinations')) {
            Schema::table('vaccinations', function (Blueprint $table) {
                if (!Schema::hasColumn('vaccinations', 'manual_status')) {
                    $table->string('manual_status', 30)->nullable()->index()->after('status');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('vaccinations') && Schema::hasColumn('vaccinations', 'manual_status')) {
            Schema::table('vaccinations', function (Blueprint $table) {
                $table->dropIndex(['manual_status']);
                $table->dropColumn('manual_status');
            });
        }

        if (Schema::hasTable('weight_records')) {
            Schema::table('weight_records', function (Blueprint $table) {
                if (Schema::hasColumn('weight_records', 'weight')) {
                    $table->decimal('weight', 6, 2)->change();
                }
                if (Schema::hasColumn('weight_records', 'variation_kg')) {
                    $table->decimal('variation_kg', 8, 2)->nullable()->change();
                }
            });
        }

        if (Schema::hasTable('pets')) {
            if (Schema::hasColumn('pets', 'weight')) {
                Schema::table('pets', function (Blueprint $table) {
                    $table->decimal('weight', 8, 2)->nullable()->change();
                });
            }

            $cols = array_values(array_filter([
                'inactivation_notes',
                'inactivation_reason',
                'inactivated_at',
                'notifications_disabled',
            ], fn (string $col) => Schema::hasColumn('pets', $col)));

            if (!empty($cols)) {
                Schema::table('pets', function (Blueprint $table) use ($cols) {
                    $table->dropColumn($cols);
                });
            }
        }
    }
};
