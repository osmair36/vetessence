<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laboratory_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('laboratory_orders', 'urgency')) {
                $table->string('urgency', 20)->default('routine')->after('order_date');
            }
            if (!Schema::hasColumn('laboratory_orders', 'clinical_indication')) {
                $table->text('clinical_indication')->nullable()->after('urgency');
            }
            if (!Schema::hasColumn('laboratory_orders', 'fasting_instructions')) {
                $table->string('fasting_instructions', 255)->nullable()->after('clinical_indication');
            }
        });
    }

    public function down(): void
    {
        Schema::table('laboratory_orders', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['urgency', 'clinical_indication', 'fasting_instructions'],
                fn($col) => Schema::hasColumn('laboratory_orders', $col)
            ));
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
