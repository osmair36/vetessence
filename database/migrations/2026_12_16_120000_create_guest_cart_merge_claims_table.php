<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_cart_merge_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutor_id')->constrained('tutors')->cascadeOnDelete();
            $table->string('idempotency_key', 64);
            $table->unsignedBigInteger('product_id');
            $table->string('pricing_mode', 20)->default('unit');
            $table->decimal('quantity', 10, 3);
            $table->timestamp('merged_at');
            $table->timestamps();

            $table->unique(['tutor_id', 'idempotency_key'], 'guest_cart_merge_claims_tutor_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_cart_merge_claims');
    }
};
