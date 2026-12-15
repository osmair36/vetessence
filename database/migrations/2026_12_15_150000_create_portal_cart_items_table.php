<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutor_id')->constrained('tutors')->cascadeOnDelete();
            $table->string('item_type', 20); // product | service
            $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->cascadeOnDelete();
            $table->foreignId('pet_id')->nullable()->constrained('pets')->nullOnDelete();
            $table->decimal('quantity', 10, 3)->default(1);
            $table->string('pricing_mode', 20)->default('unit'); // unit | fractional
            $table->date('scheduled_date')->nullable();
            $table->string('scheduled_time', 10)->nullable();
            $table->foreignId('professional_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tutor_id', 'item_type'], 'portal_cart_items_tutor_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_cart_items');
    }
};
