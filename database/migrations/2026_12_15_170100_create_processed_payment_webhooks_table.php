<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registra de forma persistente e atômica eventos de webhooks de pagamento já autenticados e aceitos,
 * impedindo ataques de replay mesmo dentro da janela de tolerância do timestamp.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('processed_payment_webhooks')) {
            Schema::create('processed_payment_webhooks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('payment_gateway_id');
                $table->string('event_key', 128);
                $table->string('transaction_id', 120)->nullable();
                $table->unsignedBigInteger('webhook_timestamp')->nullable();
                $table->timestamp('processed_at');

                $table->unique(['payment_gateway_id', 'event_key'], 'ppw_gateway_event_unique');
                $table->index('processed_at', 'ppw_processed_at_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('processed_payment_webhooks');
    }
};
