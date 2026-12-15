<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tutor_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutor_id')->constrained('tutors')->cascadeOnDelete();
            $table->foreignId('pet_id')->nullable()->constrained('pets')->nullOnDelete();
            $table->string('category', 40)->default('clinic')->index();
            $table->string('title', 180);
            $table->text('body');
            $table->string('action_url', 255)->nullable();
            $table->string('action_label', 80)->nullable();
            $table->string('channel_summary', 60)->default('portal');
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->timestamp('read_at')->nullable()->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['tutor_id', 'read_at', 'created_at'], 'tutor_notifications_inbox_idx');
        });

        if (Schema::hasTable('tutors')) {
            Schema::table('tutors', function (Blueprint $table) {
                if (!Schema::hasColumn('tutors', 'portal_notify_appointments')) {
                    $table->boolean('portal_notify_appointments')->default(true);
                }
                if (!Schema::hasColumn('tutors', 'portal_notify_vaccines')) {
                    $table->boolean('portal_notify_vaccines')->default(true);
                }
                if (!Schema::hasColumn('tutors', 'portal_notify_exams')) {
                    $table->boolean('portal_notify_exams')->default(true);
                }
                if (!Schema::hasColumn('tutors', 'portal_notify_orders')) {
                    $table->boolean('portal_notify_orders')->default(true);
                }
                if (!Schema::hasColumn('tutors', 'portal_notify_marketing')) {
                    $table->boolean('portal_notify_marketing')->default(false);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tutors')) {
            Schema::table('tutors', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'portal_notify_appointments',
                    'portal_notify_vaccines',
                    'portal_notify_exams',
                    'portal_notify_orders',
                    'portal_notify_marketing',
                ], fn (string $c) => Schema::hasColumn('tutors', $c)));

                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('tutor_notifications');
    }
};
