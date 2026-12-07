<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'dose_schedule_mode')) {
                $table->string('dose_schedule_mode', 30)->nullable()->after('reapplication_unit');
            }
            if (!Schema::hasColumn('products', 'total_doses')) {
                $table->unsignedSmallInteger('total_doses')->nullable()->after('dose_schedule_mode');
            }
            if (!Schema::hasColumn('products', 'booster_interval_value')) {
                $table->unsignedSmallInteger('booster_interval_value')->nullable()->after('total_doses');
            }
            if (!Schema::hasColumn('products', 'booster_interval_unit')) {
                $table->string('booster_interval_unit', 20)->nullable()->after('booster_interval_value');
            }
            if (!Schema::hasColumn('products', 'auto_schedule_remaining_doses')) {
                $table->boolean('auto_schedule_remaining_doses')->default(true)->after('booster_interval_unit');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $cols = [];
            foreach ([
                'dose_schedule_mode',
                'total_doses',
                'booster_interval_value',
                'booster_interval_unit',
                'auto_schedule_remaining_doses',
            ] as $col) {
                if (Schema::hasColumn('products', $col)) {
                    $cols[] = $col;
                }
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
