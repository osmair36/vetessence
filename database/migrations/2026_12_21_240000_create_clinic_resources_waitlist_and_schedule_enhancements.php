<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('clinic_resources')) {
            Schema::create('clinic_resources', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('name', 120);
                $table->string('code', 40)->nullable();
                $table->string('type', 40)->default('room'); // room, consultorio, surgery_center, equipment, grooming_table, kennel, other
                $table->unsignedSmallInteger('capacity')->default(1);
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['branch_id', 'type', 'is_active'], 'clinic_resources_branch_type_active_idx');
            });
        }

        if (!Schema::hasTable('resource_blocks')) {
            Schema::create('resource_blocks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_resource_id')->constrained('clinic_resources')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('start_at');
                $table->dateTime('end_at');
                $table->string('reason', 255);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['clinic_resource_id', 'start_at', 'end_at'], 'resource_blocks_window_idx');
            });
        }

        if (!Schema::hasTable('appointment_waitlists')) {
            Schema::create('appointment_waitlists', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('tutor_id')->nullable()->constrained('tutors')->nullOnDelete();
                $table->foreignId('pet_id')->nullable()->constrained('pets')->nullOnDelete();
                $table->foreignId('preferred_vet_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('preferred_resource_id')->nullable()->constrained('clinic_resources')->nullOnDelete();
                $table->string('appointment_type', 40)->default('consulta');
                $table->date('desired_date')->nullable();
                $table->string('desired_period', 20)->default('any'); // morning, afternoon, evening, any
                $table->string('priority', 20)->default('normal'); // urgent, high, normal, low
                $table->string('reason', 255)->nullable();
                $table->text('notes')->nullable();
                $table->string('status', 30)->default('waiting'); // waiting, notified, scheduled, cancelled, expired
                $table->dateTime('notified_at')->nullable();
                $table->foreignId('converted_appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['branch_id', 'status', 'priority', 'desired_date'], 'waitlist_branch_status_prio_date_idx');
            });
        }

        Schema::table('appointments', function (Blueprint $table) {
            if (!Schema::hasColumn('appointments', 'resource_id')) {
                $table->foreignId('resource_id')->nullable()->after('room')->constrained('clinic_resources')->nullOnDelete();
            }
            if (!Schema::hasColumn('appointments', 'resource_slot_lock_key')) {
                $table->string('resource_slot_lock_key', 120)->nullable()->unique()->after('slot_lock_key');
            }
            if (!Schema::hasColumn('appointments', 'checked_in_at')) {
                $table->dateTime('checked_in_at')->nullable()->after('rescheduled_at');
            }
            if (!Schema::hasColumn('appointments', 'started_at')) {
                $table->dateTime('started_at')->nullable()->after('checked_in_at');
            }
            if (!Schema::hasColumn('appointments', 'completed_at')) {
                $table->dateTime('completed_at')->nullable()->after('started_at');
            }
            if (!Schema::hasColumn('appointments', 'is_fit_in')) {
                $table->boolean('is_fit_in')->default(false)->after('completed_at');
            }
            if (!Schema::hasColumn('appointments', 'fit_in_reason')) {
                $table->string('fit_in_reason', 255)->nullable()->after('is_fit_in');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'specialties')) {
                $table->json('specialties')->nullable()->after('crmv');
            }
        });

        // Em MySQL/MariaDB, appointments.status era ENUM legado sem 'checked_in' e 'waiting';
        // promove para VARCHAR(30) para suportar todos os estados do Painel de Fluxo sem truncamento.
        $driver = DB::connection()->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true) && Schema::hasColumn('appointments', 'status')) {
            DB::statement("ALTER TABLE `appointments` MODIFY COLUMN `status` VARCHAR(30) NOT NULL DEFAULT 'scheduled'");
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'specialties')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('specialties');
            });
        }

        Schema::table('appointments', function (Blueprint $table) {
            if (Schema::hasColumn('appointments', 'resource_id')) {
                $table->dropForeign(['resource_id']);
            }
            if (Schema::hasColumn('appointments', 'resource_slot_lock_key')) {
                $table->dropUnique(['resource_slot_lock_key']);
            }
        });

        Schema::table('appointments', function (Blueprint $table) {
            $cols = array_values(array_filter([
                'resource_id',
                'resource_slot_lock_key',
                'checked_in_at',
                'started_at',
                'completed_at',
                'is_fit_in',
                'fit_in_reason',
            ], fn (string $c) => Schema::hasColumn('appointments', $c)));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::dropIfExists('appointment_waitlists');
        Schema::dropIfExists('resource_blocks');
        Schema::dropIfExists('clinic_resources');
    }
};
