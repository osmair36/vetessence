<?php

/**
 * Worker isolado para testes de concorrência real com múltiplos processos PHP paralelos (proc_open).
 * Compartilha um banco SQLite físico e o driver de cache `file` (driver padrão de produção).
 */

require __DIR__ . '/../../vendor/autoload.php';

$app = require __DIR__ . '/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

if ($cacheDir = getenv('CONCURRENCY_CACHE_DIR')) {
    config([
        'cache.default' => 'file',
        'cache.stores.file.path' => $cacheDir,
    ]);
}

Illuminate\Support\Facades\DB::statement('PRAGMA journal_mode = WAL');
Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout = 5000');

$action = $argv[1] ?? '';

try {
    if ($action === 'migrate') {
        Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        echo 'MIGRATED';
        exit(0);
    }

    if ($action === 'setup') {
        $branch = App\Models\Branch::create([
            'name' => 'Clínica Concorrência',
            'slug' => 'clinica-conc',
            'is_active' => true,
        ]);
        $vet = App\Models\User::factory()->create([
            'is_veterinarian' => true,
            'is_active' => true,
            'branch_id' => $branch->id,
        ]);
        $date = today()->addDays(5)->toDateString();

        App\Models\StaffSchedule::create([
            'user_id' => $vet->id,
            'branch_id' => $branch->id,
            'work_date' => $date,
            'start_time' => '08:00:00',
            'end_time' => '18:00:00',
            'is_vet_shift' => true,
        ]);

        $tutorA = App\Models\Tutor::create(['name' => 'Tutor Conc A', 'phone' => '(44) 99981-0001']);
        $tutorB = App\Models\Tutor::create(['name' => 'Tutor Conc B', 'phone' => '(44) 99981-0002']);
        $petA = App\Models\Pet::create(['name' => 'PetConcA', 'species' => 'dog', 'gender' => 'male', 'is_active' => true]);
        $petB = App\Models\Pet::create(['name' => 'PetConcB', 'species' => 'dog', 'gender' => 'female', 'is_active' => true]);
        $tutorA->pets()->attach($petA->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);
        $tutorB->pets()->attach($petB->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);

        echo json_encode([
            'branch' => $branch->id,
            'vet' => $vet->id,
            'date' => $date,
            'tutorA' => $tutorA->id,
            'petA' => $petA->id,
            'tutorB' => $tutorB->id,
            'petB' => $petB->id,
        ]);
        exit(0);
    }

    if ($action === 'book') {
        $tutor = App\Models\Tutor::findOrFail((int) $argv[2]);
        $petId = (int) $argv[3];
        $vetId = (int) $argv[4];
        $branchId = (int) $argv[5];
        $date = (string) $argv[6];
        $time = (string) $argv[7];

        $appt = app(App\Services\Portal\PortalAppointmentService::class)->book($tutor, [
            'pet_id' => $petId,
            'vet_id' => $vetId,
            'branch_id' => $branchId,
            'date' => $date,
            'time' => $time,
            'type' => 'consulta',
        ]);

        echo 'OK:' . $appt->id;
        exit(0);
    }

    if ($action === 'setup_reschedule') {
        $tutorA = App\Models\Tutor::findOrFail((int) $argv[2]);
        $petAId = (int) $argv[3];
        $tutorB = App\Models\Tutor::findOrFail((int) $argv[4]);
        $petBId = (int) $argv[5];
        $vetId = (int) $argv[6];
        $branchId = (int) $argv[7];
        $date = (string) $argv[8];

        $svc = app(App\Services\Portal\PortalAppointmentService::class);
        $apptA = $svc->book($tutorA, [
            'pet_id' => $petAId, 'vet_id' => $vetId, 'branch_id' => $branchId, 'date' => $date, 'time' => '08:00', 'type' => 'consulta',
        ]);
        $apptB = $svc->book($tutorB, [
            'pet_id' => $petBId, 'vet_id' => $vetId, 'branch_id' => $branchId, 'date' => $date, 'time' => '09:00', 'type' => 'consulta',
        ]);

        echo json_encode(['apptA' => $apptA->id, 'apptB' => $apptB->id]);
        exit(0);
    }

    if ($action === 'reschedule') {
        $tutor = App\Models\Tutor::findOrFail((int) $argv[2]);
        $appt = App\Models\Appointment::withoutBranch()->findOrFail((int) $argv[3]);
        $vetId = (int) $argv[4];
        $branchId = (int) $argv[5];
        $date = (string) $argv[6];
        $time = (string) $argv[7];

        $updated = app(App\Services\Portal\PortalAppointmentService::class)->reschedule($tutor, $appt, [
            'vet_id' => $vetId,
            'branch_id' => $branchId,
            'date' => $date,
            'time' => $time,
        ]);

        echo 'OK:' . $updated->id;
        exit(0);
    }

    fwrite(STDERR, "Unknown action: {$action}");
    exit(2);
} catch (Illuminate\Validation\ValidationException $e) {
    echo 'CONFLICT:' . json_encode($e->errors());
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage());
    exit(1);
}
