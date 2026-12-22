<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('customer_groups')) {
            Schema::create('customer_groups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('name', 120);
                $table->string('code', 40)->nullable();
                $table->string('description', 255)->nullable();
                $table->decimal('default_discount_percent', 5, 2)->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['branch_id', 'is_active'], 'customer_groups_branch_active_idx');
            });
        }

        if (!Schema::hasTable('customer_group_tutor')) {
            Schema::create('customer_group_tutor', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_group_id')->constrained('customer_groups')->cascadeOnDelete();
                $table->foreignId('tutor_id')->constrained('tutors')->cascadeOnDelete();
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('assigned_at')->nullable();
                $table->timestamps();

                $table->unique(['customer_group_id', 'tutor_id'], 'customer_group_tutor_unique');
            });
        }

        if (!Schema::hasTable('price_tables')) {
            Schema::create('price_tables', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('convenio_id')->nullable()->constrained('convenios')->nullOnDelete();
                $table->foreignId('customer_group_id')->nullable()->constrained('customer_groups')->nullOnDelete();
                $table->string('name', 120);
                $table->string('code', 40)->nullable();
                $table->string('scope', 30)->default('general'); // general|branch|customer_group|convenio|channel
                $table->string('channel', 20)->default('all'); // all|pdv|portal|public|invoice
                $table->unsignedSmallInteger('priority')->default(100);
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('ends_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('description', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['is_active', 'scope', 'channel'], 'price_tables_active_scope_idx');
                $table->index(['branch_id', 'is_active'], 'price_tables_branch_active_idx');
            });
        }

        if (!Schema::hasTable('price_table_items')) {
            Schema::create('price_table_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('price_table_id')->constrained('price_tables')->cascadeOnDelete();
                $table->string('item_type', 20); // product|service
                $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
                $table->foreignId('service_id')->nullable()->constrained('services')->cascadeOnDelete();
                $table->string('pricing_mode', 20)->default('unit'); // unit|fractional
                $table->string('species', 30)->nullable();
                $table->string('size', 30)->nullable();
                $table->decimal('min_quantity', 10, 3)->default(1);
                $table->decimal('price', 12, 2);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['price_table_id', 'item_type', 'product_id'], 'pti_table_product_idx');
                $table->index(['price_table_id', 'item_type', 'service_id'], 'pti_table_service_idx');
            });
        }

        if (!Schema::hasTable('commercial_promotions')) {
            Schema::create('commercial_promotions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('customer_group_id')->nullable()->constrained('customer_groups')->nullOnDelete();
                $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
                $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
                $table->string('name', 120);
                $table->string('code', 40)->nullable();
                $table->string('rule_type', 30); // fixed_price|percent_discount|fixed_discount|quantity_tier
                $table->decimal('value', 12, 2);
                $table->decimal('min_quantity', 10, 3)->default(1);
                $table->string('channel', 20)->default('all'); // all|pdv|portal|public|invoice
                $table->boolean('stackable')->default(false);
                $table->unsignedSmallInteger('priority')->default(100);
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('ends_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['is_active', 'channel', 'priority'], 'promotions_active_channel_idx');
                $table->index(['branch_id', 'is_active'], 'promotions_branch_active_idx');
            });
        }

        if (!Schema::hasTable('price_histories')) {
            Schema::create('price_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('batch_uuid', 64)->nullable();
                $table->string('item_type', 30); // product|service|service_tier|price_table_item
                $table->unsignedBigInteger('item_id');
                $table->string('item_name', 200)->nullable();
                $table->string('field_changed', 40)->default('sale_price');
                $table->decimal('old_price', 12, 2);
                $table->decimal('new_price', 12, 2);
                $table->decimal('delta_percent', 8, 2)->nullable();
                $table->string('reason', 255);
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('changed_at');
                $table->timestamps();

                $table->index(['item_type', 'item_id', 'changed_at'], 'price_histories_item_date_idx');
                $table->index(['batch_uuid'], 'price_histories_batch_idx');
            });
        }

        if (!Schema::hasTable('discount_authorizations')) {
            Schema::create('discount_authorizations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
                $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
                $table->decimal('subtotal', 12, 2);
                $table->decimal('discount_amount', 12, 2);
                $table->decimal('discount_percent', 6, 2);
                $table->decimal('max_allowed_percent', 6, 2);
                $table->string('reason', 255);
                $table->string('status', 20)->default('approved');
                $table->dateTime('authorized_at');
                $table->timestamps();

                $table->index(['branch_id', 'authorized_at'], 'discount_auth_branch_date_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_authorizations');
        Schema::dropIfExists('price_histories');
        Schema::dropIfExists('commercial_promotions');
        Schema::dropIfExists('price_table_items');
        Schema::dropIfExists('price_tables');
        Schema::dropIfExists('customer_group_tutor');
        Schema::dropIfExists('customer_groups');
    }
};
