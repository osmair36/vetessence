<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tutor_account_entries')) {
            Schema::create('tutor_account_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tutor_id')->constrained('tutors')->restrictOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('pet_id')->nullable()->constrained('pets')->nullOnDelete();
                $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
                $table->foreignId('invoice_payment_id')->nullable()->constrained('invoice_payments')->nullOnDelete();
                $table->foreignId('invoice_refund_id')->nullable()->constrained('invoice_refunds')->nullOnDelete();
                $table->foreignId('cash_session_id')->nullable()->constrained('cash_sessions')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('type', 30);
                $table->string('direction', 10);
                $table->decimal('amount', 12, 2);
                $table->decimal('signed_amount', 12, 2);
                $table->decimal('balance_after', 12, 2);
                $table->string('payment_method', 40)->nullable();
                $table->string('description', 255);
                $table->text('justification')->nullable();
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->dateTime('occurred_at');
                $table->timestamps();

                $table->index(['tutor_id', 'occurred_at'], 'tutor_account_entries_tutor_occurred_idx');
                $table->index(['tutor_id', 'branch_id'], 'tutor_account_entries_tutor_branch_idx');
                $table->index(['tutor_id', 'type'], 'tutor_account_entries_tutor_type_idx');
            });
        }

        if (!Schema::hasTable('tutor_contacts')) {
            Schema::create('tutor_contacts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tutor_id')->constrained('tutors')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('channel', 30)->default('phone');
                $table->string('direction', 20)->default('outbound');
                $table->string('category', 40)->default('relationship');
                $table->string('subject', 160);
                $table->text('summary');
                $table->string('outcome', 40)->nullable();
                $table->dateTime('next_follow_up_at')->nullable();
                $table->dateTime('contacted_at');
                $table->timestamps();

                $table->index(['tutor_id', 'contacted_at'], 'tutor_contacts_tutor_date_idx');
                $table->index(['branch_id', 'next_follow_up_at'], 'tutor_contacts_branch_followup_idx');
            });
        }

        if (!Schema::hasTable('crm_segments')) {
            Schema::create('crm_segments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name', 120);
                $table->string('description', 255)->nullable();
                $table->json('filters');
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['branch_id', 'is_active'], 'crm_segments_branch_active_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_segments');
        Schema::dropIfExists('tutor_contacts');
        Schema::dropIfExists('tutor_account_entries');
    }
};
