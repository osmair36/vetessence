<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('clinical_library_entries')) {
            Schema::create('clinical_library_entries', function (Blueprint $table) {
                $table->id();
                $table->string('title', 180);
                $table->string('slug', 200)->unique();
                $table->string('species', 60)->default('Cão e Gato');
                $table->string('specialty', 80)->default('Clínica Geral');
                $table->string('pathology_category', 80)->nullable();
                $table->text('clinical_signs')->nullable();
                $table->text('suggested_exams')->nullable();
                $table->text('protocols')->nullable();
                $table->text('treatment_guidelines')->nullable();
                $table->text('tutor_guidance')->nullable();
                $table->string('bibliographic_source', 255)->nullable();
                $table->string('editorial_status', 30)->default('draft'); // draft, in_review, approved, outdated, archived
                $table->unsignedInteger('version')->default(1);
                $table->foreignId('technical_responsible_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('reviewed_at')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('approved_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['editorial_status', 'species', 'specialty'], 'clinical_library_status_species_spec_idx');
            });
        }

        if (!Schema::hasTable('attendance_templates')) {
            Schema::create('attendance_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('specialty', 80)->default('Clínica Geral');
                $table->string('appointment_type', 40)->default('consulta');
                $table->string('species', 60)->nullable();
                $table->text('subjective_template')->nullable();
                $table->text('objective_template')->nullable();
                $table->text('assessment_template')->nullable();
                $table->text('plan_template')->nullable();
                $table->string('bibliographic_source', 255)->nullable();
                $table->string('editorial_status', 30)->default('draft');
                $table->unsignedInteger('version')->default(1);
                $table->foreignId('technical_responsible_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('reviewed_at')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('approved_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['editorial_status', 'appointment_type', 'specialty'], 'attendance_templates_status_type_spec_idx');
            });
        }

        if (!Schema::hasTable('clinical_content_revisions')) {
            Schema::create('clinical_content_revisions', function (Blueprint $table) {
                $table->id();
                $table->string('revisable_type', 120);
                $table->unsignedBigInteger('revisable_id');
                $table->unsignedInteger('version');
                $table->string('editorial_status', 30);
                $table->string('change_summary', 500)->nullable();
                $table->string('bibliographic_source', 255)->nullable();
                $table->json('snapshot');
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['revisable_type', 'revisable_id', 'version'], 'clinical_revisions_poly_ver_idx');
            });
        }

        Schema::table('drug_formulary', function (Blueprint $table) {
            if (!Schema::hasColumn('drug_formulary', 'min_dosage_mg_kg')) {
                $table->decimal('min_dosage_mg_kg', 10, 4)->nullable()->after('dosage_mg_kg');
            }
            if (!Schema::hasColumn('drug_formulary', 'max_dosage_mg_kg')) {
                $table->decimal('max_dosage_mg_kg', 10, 4)->nullable()->after('min_dosage_mg_kg');
            }
            if (!Schema::hasColumn('drug_formulary', 'dose_unit')) {
                $table->string('dose_unit', 30)->default('mg/kg')->after('max_dosage_mg_kg');
            }
            if (!Schema::hasColumn('drug_formulary', 'frequency')) {
                $table->string('frequency', 100)->nullable()->after('route');
            }
            if (!Schema::hasColumn('drug_formulary', 'default_duration')) {
                $table->string('default_duration', 100)->nullable()->after('frequency');
            }
            if (!Schema::hasColumn('drug_formulary', 'contraindications')) {
                $table->text('contraindications')->nullable()->after('notes');
            }
            if (!Schema::hasColumn('drug_formulary', 'species_warnings')) {
                $table->text('species_warnings')->nullable()->after('contraindications');
            }
            if (!Schema::hasColumn('drug_formulary', 'bibliographic_source')) {
                $table->string('bibliographic_source', 255)->nullable()->after('species_warnings');
            }
            if (!Schema::hasColumn('drug_formulary', 'editorial_status')) {
                $table->string('editorial_status', 30)->default('approved')->after('bibliographic_source');
            }
            if (!Schema::hasColumn('drug_formulary', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('editorial_status');
            }
            if (!Schema::hasColumn('drug_formulary', 'technical_responsible_id')) {
                $table->foreignId('technical_responsible_id')->nullable()->after('version')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('drug_formulary', 'reviewed_by')) {
                $table->foreignId('reviewed_by')->nullable()->after('technical_responsible_id')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('drug_formulary', 'reviewed_at')) {
                $table->dateTime('reviewed_at')->nullable()->after('reviewed_by');
            }
            if (!Schema::hasColumn('drug_formulary', 'approved_by')) {
                $table->foreignId('approved_by')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('drug_formulary', 'approved_at')) {
                $table->dateTime('approved_at')->nullable()->after('approved_by');
            }
        });

        Schema::table('weight_records', function (Blueprint $table) {
            if (!Schema::hasColumn('weight_records', 'context')) {
                $table->string('context', 40)->default('consulta')->after('measurement_date');
            }
            if (!Schema::hasColumn('weight_records', 'medical_record_id')) {
                $table->foreignId('medical_record_id')->nullable()->after('context')->constrained('medical_records')->nullOnDelete();
            }
            if (!Schema::hasColumn('weight_records', 'appointment_id')) {
                $table->foreignId('appointment_id')->nullable()->after('medical_record_id')->constrained('appointments')->nullOnDelete();
            }
            if (!Schema::hasColumn('weight_records', 'variation_kg')) {
                $table->decimal('variation_kg', 8, 2)->nullable()->after('weight');
            }
            if (!Schema::hasColumn('weight_records', 'variation_percent')) {
                $table->decimal('variation_percent', 6, 2)->nullable()->after('variation_kg');
            }
            if (!Schema::hasColumn('weight_records', 'alert_level')) {
                $table->string('alert_level', 20)->default('normal')->after('variation_percent'); // normal, attention, alert
            }
        });
    }

    public function down(): void
    {
        Schema::table('weight_records', function (Blueprint $table) {
            foreach (['medical_record_id', 'appointment_id'] as $fkCol) {
                if (Schema::hasColumn('weight_records', $fkCol)) {
                    $table->dropForeign([$fkCol]);
                }
            }
        });

        Schema::table('weight_records', function (Blueprint $table) {
            $cols = array_values(array_filter([
                'context', 'medical_record_id', 'appointment_id', 'variation_kg', 'variation_percent', 'alert_level',
            ], fn (string $c) => Schema::hasColumn('weight_records', $c)));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('drug_formulary', function (Blueprint $table) {
            foreach (['technical_responsible_id', 'reviewed_by', 'approved_by'] as $fkCol) {
                if (Schema::hasColumn('drug_formulary', $fkCol)) {
                    $table->dropForeign([$fkCol]);
                }
            }
        });

        Schema::table('drug_formulary', function (Blueprint $table) {
            $cols = array_values(array_filter([
                'min_dosage_mg_kg', 'max_dosage_mg_kg', 'dose_unit', 'frequency', 'default_duration',
                'contraindications', 'species_warnings', 'bibliographic_source', 'editorial_status',
                'version', 'technical_responsible_id', 'reviewed_by', 'reviewed_at', 'approved_by', 'approved_at',
            ], fn (string $c) => Schema::hasColumn('drug_formulary', $c)));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::dropIfExists('clinical_content_revisions');
        Schema::dropIfExists('attendance_templates');
        Schema::dropIfExists('clinical_library_entries');
    }
};
