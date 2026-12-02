<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prescriptions')) {
            Schema::table('prescriptions', function (Blueprint $table) {
                if (!Schema::hasColumn('prescriptions', 'prescription_number')) {
                    $table->string('prescription_number', 40)->nullable()->index();
                }
                if (!Schema::hasColumn('prescriptions', 'pet_id')) {
                    $table->unsignedBigInteger('pet_id')->nullable()->index();
                }
                if (!Schema::hasColumn('prescriptions', 'tutor_id')) {
                    $table->unsignedBigInteger('tutor_id')->nullable();
                }
                if (!Schema::hasColumn('prescriptions', 'vet_id')) {
                    $table->unsignedBigInteger('vet_id')->nullable();
                }
                if (!Schema::hasColumn('prescriptions', 'prescription_date')) {
                    $table->date('prescription_date')->nullable();
                }
                if (!Schema::hasColumn('prescriptions', 'prescription_type')) {
                    $table->string('prescription_type', 30)->default('simple')->index();
                }
                if (!Schema::hasColumn('prescriptions', 'general_instructions')) {
                    $table->text('general_instructions')->nullable();
                }
                if (!Schema::hasColumn('prescriptions', 'validity_days')) {
                    $table->unsignedSmallInteger('validity_days')->nullable();
                }
                if (!Schema::hasColumn('prescriptions', 'buyer_name')) {
                    $table->string('buyer_name', 200)->nullable();
                }
                if (!Schema::hasColumn('prescriptions', 'buyer_document')) {
                    $table->string('buyer_document', 60)->nullable();
                }
                if (!Schema::hasColumn('prescriptions', 'buyer_address')) {
                    $table->string('buyer_address', 255)->nullable();
                }
                if (!Schema::hasColumn('prescriptions', 'buyer_phone')) {
                    $table->string('buyer_phone', 40)->nullable();
                }
                if (!Schema::hasColumn('prescriptions', 'pet_snapshot')) {
                    $table->json('pet_snapshot')->nullable();
                }
                if (!Schema::hasColumn('prescriptions', 'tutor_snapshot')) {
                    $table->json('tutor_snapshot')->nullable();
                }
            });
        }

        if (!Schema::hasTable('prescription_items')) {
            Schema::create('prescription_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prescription_id')->constrained('prescriptions')->cascadeOnDelete();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->unsignedBigInteger('product_id')->nullable()->index();
                $table->unsignedBigInteger('drug_formulary_id')->nullable();
                $table->unsignedBigInteger('controlled_substance_id')->nullable();
                $table->string('medication_name', 255);
                $table->string('presentation', 150)->nullable();
                $table->string('concentration', 100)->nullable();
                $table->string('posology_mode', 20)->default('structured'); // structured | free_text
                $table->string('dosage', 100)->nullable();
                $table->string('unit', 50)->nullable();
                $table->string('frequency', 100)->nullable();
                $table->string('duration', 100)->nullable();
                $table->string('route', 80)->nullable();
                $table->string('quantity', 100)->nullable();
                $table->text('free_text_posology')->nullable();
                $table->text('generated_posology')->nullable();
                $table->text('instructions')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_items');

        if (Schema::hasTable('prescriptions')) {
            foreach (['prescriptions_prescription_number_index', 'prescriptions_pet_id_index', 'prescriptions_prescription_type_index'] as $idx) {
                try {
                    Schema::table('prescriptions', fn(Blueprint $table) => $table->dropIndex($idx));
                } catch (\Throwable $e) {
                }
            }

            Schema::table('prescriptions', function (Blueprint $table) {
                $cols = array_filter([
                    'prescription_number', 'pet_id', 'tutor_id', 'vet_id', 'prescription_date',
                    'prescription_type', 'general_instructions', 'validity_days',
                    'buyer_name', 'buyer_document', 'buyer_address', 'buyer_phone',
                    'pet_snapshot', 'tutor_snapshot',
                ], fn($c) => Schema::hasColumn('prescriptions', $c));

                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
