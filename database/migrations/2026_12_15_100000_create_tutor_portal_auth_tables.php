<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tutor_login_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutor_id')->constrained('tutors')->cascadeOnDelete();
            $table->char('phone_hash', 64);
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['tutor_id', 'phone_hash', 'consumed_at'], 'tutor_login_codes_lookup_idx');
        });

        Schema::create('tutor_portal_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutor_id')->constrained('tutors')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['tutor_id', 'revoked_at', 'expires_at'], 'tutor_portal_sessions_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tutor_portal_sessions');
        Schema::dropIfExists('tutor_login_codes');
    }
};
