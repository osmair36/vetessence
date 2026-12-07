<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'manufacturer')) {
                $table->string('manufacturer', 150)->nullable()->after('name');
            }
            if (!Schema::hasColumn('products', 'product_type')) {
                $table->string('product_type', 40)->nullable()->after('category_id');
            }
            if (!Schema::hasColumn('products', 'presentation')) {
                $table->string('presentation', 120)->nullable()->after('active_ingredient');
            }
            if (!Schema::hasColumn('products', 'usage_instructions')) {
                $table->text('usage_instructions')->nullable()->after('presentation');
            }
        });

        // Torna SKU e Preço de Venda opcionais no banco (múltiplos NULL permitidos em índice UNIQUE)
        Schema::table('products', function (Blueprint $table) {
            $table->string('sku', 50)->nullable()->change();
            $table->decimal('sale_price', 10, 2)->nullable()->change();
        });

        if (!Schema::hasTable('product_expiry_alerts')) {
            Schema::create('product_expiry_alerts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->date('expiration_date');
                $table->string('alert_stage', 20); // stage_1, stage_2, stage_3, expired
                $table->integer('days_before')->nullable();
                $table->timestamp('triggered_at');
                $table->string('status', 30)->default('active'); // active, acknowledged, resolved
                $table->timestamp('acknowledged_at')->nullable();
                $table->foreignId('acknowledged_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->timestamps();

                $table->unique(['product_id', 'expiration_date', 'alert_stage'], 'uq_product_expiry_stage');
                $table->index(['status', 'alert_stage'], 'idx_product_expiry_status_stage');
                $table->index('expiration_date', 'idx_product_expiry_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_expiry_alerts');

        Schema::table('products', function (Blueprint $table) {
            $cols = [];
            foreach (['manufacturer', 'product_type', 'presentation', 'usage_instructions'] as $col) {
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
