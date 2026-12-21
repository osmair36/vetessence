<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cash_registers')) {
            Schema::create('cash_registers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('name', 100);
                $table->string('code', 40);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['branch_id', 'code'], 'cash_registers_branch_code_unique');
                $table->index(['branch_id', 'is_active'], 'cash_registers_branch_active_idx');
            });
        }

        if (!Schema::hasTable('cash_sessions')) {
            Schema::create('cash_sessions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('cash_register_id')->constrained('cash_registers')->restrictOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
                $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('opened_at');
                $table->dateTime('closed_at')->nullable();
                $table->decimal('opening_balance', 12, 2)->default(0);
                $table->decimal('expected_balance', 12, 2)->default(0);
                $table->decimal('counted_balance', 12, 2)->nullable();
                $table->decimal('divergence_amount', 12, 2)->default(0);
                $table->text('divergence_justification')->nullable();
                $table->string('status', 20)->default('open');
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'status'], 'cash_sessions_branch_status_idx');
                $table->index(['opened_by', 'status'], 'cash_sessions_operator_status_idx');
                $table->index(['cash_register_id', 'status'], 'cash_sessions_register_status_idx');
            });
        }

        if (!Schema::hasTable('invoice_payments')) {
            Schema::create('invoice_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('cash_session_id')->nullable()->constrained('cash_sessions')->nullOnDelete();
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('payment_gateway_id')->nullable()->constrained('payment_gateways')->nullOnDelete();
                $table->string('method', 40);
                $table->decimal('amount', 12, 2);
                $table->decimal('amount_received', 12, 2)->nullable();
                $table->decimal('change_amount', 12, 2)->default(0);
                $table->unsignedSmallInteger('installments')->default(1);
                $table->string('status', 30)->default('confirmed');
                $table->string('gateway_reference', 120)->nullable();
                $table->string('nsu', 60)->nullable();
                $table->string('card_brand', 40)->nullable();
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->dateTime('paid_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['invoice_id', 'status'], 'invoice_payments_invoice_status_idx');
                $table->index(['cash_session_id', 'method'], 'invoice_payments_session_method_idx');
                $table->index(['branch_id', 'paid_at'], 'invoice_payments_branch_paid_idx');
            });
        }

        if (!Schema::hasTable('invoice_refunds')) {
            Schema::create('invoice_refunds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('cash_session_id')->nullable()->constrained('cash_sessions')->nullOnDelete();
                $table->foreignId('processed_by')->constrained('users')->restrictOnDelete();
                $table->string('type', 20)->default('refund');
                $table->decimal('total_refunded', 12, 2)->default(0);
                $table->text('reason');
                $table->boolean('restock_items')->default(true);
                $table->boolean('commission_reversed')->default(false);
                $table->string('fiscal_action_status', 40)->default('not_required');
                $table->text('fiscal_notes')->nullable();
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->dateTime('refunded_at');
                $table->timestamps();

                $table->index(['invoice_id', 'type'], 'invoice_refunds_invoice_type_idx');
                $table->index(['branch_id', 'refunded_at'], 'invoice_refunds_branch_date_idx');
            });
        }

        if (!Schema::hasTable('invoice_refund_items')) {
            Schema::create('invoice_refund_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_refund_id')->constrained('invoice_refunds')->cascadeOnDelete();
                $table->foreignId('invoice_item_id')->constrained('invoice_items')->restrictOnDelete();
                $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->decimal('quantity', 10, 4);
                $table->decimal('unit_price', 12, 2);
                $table->decimal('total', 12, 2);
                $table->boolean('restocked')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('cash_movements')) {
            Schema::create('cash_movements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('cash_session_id')->constrained('cash_sessions')->restrictOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
                $table->foreignId('invoice_payment_id')->nullable()->constrained('invoice_payments')->nullOnDelete();
                $table->foreignId('invoice_refund_id')->nullable()->constrained('invoice_refunds')->nullOnDelete();
                $table->string('type', 30);
                $table->string('payment_method', 40)->default('dinheiro');
                $table->decimal('amount', 12, 2);
                $table->string('description', 255);
                $table->text('justification')->nullable();
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->dateTime('occurred_at');
                $table->timestamps();

                $table->index(['cash_session_id', 'type'], 'cash_movements_session_type_idx');
                $table->index(['branch_id', 'occurred_at'], 'cash_movements_branch_date_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('invoice_refund_items');
        Schema::dropIfExists('invoice_refunds');
        Schema::dropIfExists('invoice_payments');
        Schema::dropIfExists('cash_sessions');
        Schema::dropIfExists('cash_registers');
    }
};
