<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prescription_items')) {
            Schema::table('prescription_items', function (Blueprint $table) {
                if (!Schema::hasColumn('prescription_items', 'frequency_hours')) {
                    $table->unsignedSmallInteger('frequency_hours')->nullable()->after('frequency');
                }
                if (!Schema::hasColumn('prescription_items', 'duration_days')) {
                    $table->unsignedSmallInteger('duration_days')->nullable()->after('duration');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('prescription_items')) {
            Schema::table('prescription_items', function (Blueprint $table) {
                $cols = [];
                foreach (['frequency_hours', 'duration_days'] as $col) {
                    if (Schema::hasColumn('prescription_items', $col)) {
                        $cols[] = $col;
                    }
                }
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
