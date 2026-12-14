<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('online_access_tokens')) {
            Schema::create('online_access_tokens', function (Blueprint $table) {
                $table->id();
                $table->string('token', 64)->unique();
                $table->foreignId('tutor_id')->constrained('tutors')->cascadeOnDelete();
                $table->foreignId('pet_id')->nullable()->constrained('pets')->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('source', 40)->default('whatsapp');
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('online_orders')) {
            Schema::create('online_orders', function (Blueprint $table) {
                $table->id();
                $table->string('order_number', 32)->unique();
                $table->string('public_token', 64)->unique();
                $table->foreignId('tutor_id')->constrained('tutors');
                $table->foreignId('pet_id')->nullable()->constrained('pets')->nullOnDelete();
                $table->foreignId('branch_id')->constrained('branches');
                $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
                $table->string('origin', 30)->default('whatsapp')->index();
                $table->string('status', 40)->default('awaiting_payment')->index();
                $table->string('fulfillment_type', 20)->default('pickup');
                $table->boolean('delivery_approved')->nullable();
                $table->foreignId('delivery_approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('delivery_approved_at')->nullable();
                $table->text('delivery_address')->nullable();
                $table->text('delivery_notes')->nullable();
                $table->text('notes')->nullable();
                $table->decimal('subtotal', 10, 2)->default(0);
                $table->decimal('delivery_fee', 10, 2)->default(0);
                $table->decimal('total', 10, 2)->default(0);
                $table->text('pix_qr_code')->nullable();
                $table->longText('pix_qr_code_base64')->nullable();
                $table->string('pix_txid', 120)->nullable()->index();
                $table->timestamp('pix_expires_at')->nullable();
                $table->timestamp('reserved_until')->nullable()->index();
                $table->timestamp('paid_at')->nullable();
                $table->boolean('late_payment_detected')->default(false);
                $table->text('late_payment_notes')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->text('cancellation_reason')->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'status']);
                $table->index(['tutor_id', 'created_at']);
            });
        }

        if (!Schema::hasTable('online_order_items')) {
            Schema::create('online_order_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('online_order_id')->constrained('online_orders')->cascadeOnDelete();
                $table->string('item_type', 20);
                $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
                $table->foreignId('pet_id')->nullable()->constrained('pets')->nullOnDelete();
                $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
                $table->string('description', 255);
                $table->string('unit', 30)->nullable();
                $table->string('pricing_mode', 30)->default('unit');
                $table->decimal('quantity', 10, 3)->default(1);
                $table->decimal('unit_price', 10, 2);
                $table->decimal('subtotal', 10, 2);
                $table->date('scheduled_date')->nullable();
                $table->string('scheduled_time', 10)->nullable();
                $table->integer('duration_minutes')->nullable();
                $table->foreignId('professional_id')->nullable()->constrained('users')->nullOnDelete();
                $table->json('pricing_snapshot')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('online_stock_reservations')) {
            Schema::create('online_stock_reservations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('online_order_id')->constrained('online_orders')->cascadeOnDelete();
                $table->foreignId('online_order_item_id')->nullable()->constrained('online_order_items')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->decimal('quantity', 10, 3);
                $table->string('status', 20)->default('active');
                $table->timestamp('expires_at')->index();
                $table->timestamp('released_at')->nullable();
                $table->timestamps();

                $table->index(['product_id', 'status', 'expires_at'], 'osr_product_status_exp_idx');
            });
        }

        if (!Schema::hasTable('online_slot_reservations')) {
            Schema::create('online_slot_reservations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('online_order_id')->constrained('online_orders')->cascadeOnDelete();
                $table->foreignId('online_order_item_id')->nullable()->constrained('online_order_items')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches');
                $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
                $table->foreignId('professional_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('resource_type', 20)->default('clinic');
                $table->date('date');
                $table->string('start_time', 10);
                $table->string('end_time', 10);
                $table->string('status', 20)->default('active');
                $table->timestamp('expires_at')->index();
                $table->timestamp('released_at')->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'date', 'status', 'expires_at'], 'oslr_branch_date_status_exp_idx');
            });
        }

        if (!Schema::hasTable('online_order_status_histories')) {
            Schema::create('online_order_status_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('online_order_id')->constrained('online_orders')->cascadeOnDelete();
                $table->string('from_status', 40)->nullable();
                $table->string('to_status', 40);
                $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('online_order_status_histories');
        Schema::dropIfExists('online_slot_reservations');
        Schema::dropIfExists('online_stock_reservations');
        Schema::dropIfExists('online_order_items');
        Schema::dropIfExists('online_orders');
        Schema::dropIfExists('online_access_tokens');
    }
};
