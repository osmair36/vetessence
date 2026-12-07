<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pet_exam_results')) {
            Schema::create('pet_exam_results', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pet_id')->constrained('pets')->cascadeOnDelete();

                // Vínculo polimórfico opcional com exame já cadastrado (LaboratoryOrder, ImagingExam ou Exam)
                $table->string('examable_type', 150)->nullable();
                $table->unsignedBigInteger('examable_id')->nullable();

                // 'external' (exame realizado fora da clínica) ou 'internal' (vinculado a exame interno)
                $table->string('origin', 20)->default('external');
                $table->string('exam_name', 255);
                $table->string('category', 40)->default('laboratory');
                $table->date('exam_date');
                $table->date('result_date')->nullable();
                $table->string('laboratory_name', 200)->nullable();
                $table->foreignId('requesting_vet_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();

                // Nunca liberar automaticamente ao Portal do Tutor
                $table->boolean('shared_with_tutor')->default(false);

                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['pet_id', 'exam_date', 'deleted_at'], 'idx_per_pet_date');
                $table->index(['pet_id', 'category'], 'idx_per_pet_cat');
                $table->index(['examable_type', 'examable_id'], 'idx_per_examable');
            });
        }

        if (!Schema::hasTable('pet_exam_attachments')) {
            Schema::create('pet_exam_attachments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pet_exam_result_id')->constrained('pet_exam_results')->cascadeOnDelete();
                $table->foreignId('pet_id')->constrained('pets')->cascadeOnDelete();

                $table->string('original_name', 255);
                $table->string('stored_disk', 50)->default('private_exams');
                $table->string('stored_path', 500);
                $table->string('mime_type', 100)->default('application/pdf');
                $table->unsignedBigInteger('file_size')->default(0);
                $table->string('sha256_hash', 64);
                $table->string('description', 255)->nullable();

                // Controle de versões e rastreabilidade de substituições/arquivamento
                $table->unsignedSmallInteger('version')->default(1);
                $table->boolean('is_current')->default(true);
                $table->unsignedBigInteger('replaced_by_id')->nullable();
                $table->string('replacement_reason', 255)->nullable();

                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('archived_reason', 255)->nullable();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['pet_id', 'is_current', 'deleted_at'], 'idx_pea_pet_current');
                $table->index(['pet_exam_result_id', 'is_current'], 'idx_pea_result_current');
                $table->index(['pet_exam_result_id', 'sha256_hash'], 'idx_pea_result_hash');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pet_exam_attachments');
        Schema::dropIfExists('pet_exam_results');
    }
};
