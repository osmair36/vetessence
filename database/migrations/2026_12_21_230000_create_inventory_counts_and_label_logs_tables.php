<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('inventory_counts')) {
            Schema::create('inventory_counts', function (Blueprint $table) {
                $table->id();
                $table->string('count_number', 40)->unique();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
                $table->string('scope', 20)->default('full'); // full|partial|category
                $table->string('status', 30)->default('in_progress'); // in_progress|awaiting_approval|approved|cancelled
                $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('started_at');
                $table->dateTime('submitted_at')->nullable();
                $table->dateTime('approved_at')->nullable();
                $table->text('notes')->nullable();
                $table->text('approval_notes')->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'status'], 'inventory_counts_branch_status_idx');
            });
        }

        if (!Schema::hasTable('inventory_count_items')) {
            Schema::create('inventory_count_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('inventory_count_id')->constrained('inventory_counts')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
                $table->foreignId('inventory_batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
                $table->decimal('expected_quantity', 12, 4)->default(0);
                $table->decimal('counted_quantity', 12, 4)->nullable();
                $table->decimal('divergence', 12, 4)->default(0);
                $table->decimal('unit_cost', 12, 2)->default(0);
                $table->decimal('divergence_value', 12, 2)->default(0);
                $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('counted_at')->nullable();
                $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['inventory_count_id', 'product_id'], 'inv_count_items_count_prod_idx');
            });
        }

        if (!Schema::hasTable('label_print_logs')) {
            Schema::create('label_print_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->string('target_type', 30)->default('product'); // product|batch|container
                $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->foreignId('inventory_batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
                $table->foreignId('inventory_container_id')->nullable()->constrained('inventory_containers')->nullOnDelete();
                $table->string('code_value', 120);
                $table->string('format', 30)->default('a4_3x7'); // a4_3x7|a4_2x5|thermal_50x30|thermal_60x40
                $table->unsignedInteger('copies')->default(1);
                $table->boolean('include_price')->default(true);
                $table->boolean('include_expiry')->default(true);
                $table->boolean('is_reprint')->default(false);
                $table->dateTime('printed_at');
                $table->timestamps();

                $table->index(['branch_id', 'printed_at'], 'label_print_logs_branch_date_idx');
                $table->index(['product_id', 'printed_at'], 'label_print_logs_prod_date_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('label_print_logs');
        Schema::dropIfExists('inventory_count_items');
        Schema::dropIfExists('inventory_counts');
    }
};
