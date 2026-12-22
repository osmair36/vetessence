<?php

namespace Tests\Feature\Scheduling;

use App\Models\Appointment;
use App\Models\AppointmentWaitlist;
use App\Models\Branch;
use App\Models\ClinicResource;
use App\Models\NotificationLog;
use App\Models\Pet;
use App\Models\ResourceBlock;
use App\Models\Role as AppRole;
use App\Models\StaffSchedule;
use App\Models\Tutor;
use App\Models\User;
use App\Services\Portal\PortalAppointmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ConsolidatedScheduleAndResourcesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private User $admin;
    private User $vetA;
    private User $vetB;
    private Tutor $tutor;
    private Pet $petA;
    private Pet $petB;
    private ClinicResource $room1;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->branchA = Branch::factory()->create(['name' => 'Unidade Centro']);
        $this->branchB = Branch::factory()->create(['name' => 'Unidade Sul']);

        $superAppRole = AppRole::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Administrador', 'guard_name' => 'web']);
        $vetAppRole = AppRole::firstOrCreate(['slug' => 'veterinario'], ['name' => 'Veterinário', 'guard_name' => 'web']);

        $superRole = Role::find($superAppRole->id);
        $this->admin = User::factory()->create([
            'branch_id' => $this->branchA->id,
            'role_id' => $superAppRole->id,
            'is_active' => true,
        ]);
        $this->admin->assignRole($superRole);

        $this->vetA = User::factory()->create([
            'name' => 'Dra. Ana Clínica',
            'branch_id' => $this->branchA->id,
            'role_id' => $vetAppRole->id,
            'is_veterinarian' => true,
            'is_active' => true,
            'specialties' => ['Clínica Geral', 'Dermatologia'],
        ]);

        $this->vetB = User::factory()->create([
            'name' => 'Dr. Bruno Cirurgião',
            'branch_id' => $this->branchA->id,
            'role_id' => $vetAppRole->id,
            'is_veterinarian' => true,
            'is_active' => true,
            'specialties' => ['Cirurgia'],
        ]);

        $this->tutor = Tutor::factory()->create([
            'name' => 'Carlos Tutor',
            'phone' => '45999990001',
            'whatsapp_opt_in' => true,
        ]);

        $this->petA = Pet::factory()->create(['name' => 'Thor', 'is_active' => true]);
        $this->petA->tutors()->attach($this->tutor->id, ['is_primary' => true]);

        $this->petB = Pet::factory()->create(['name' => 'Luna', 'is_active' => true]);
        $this->petB->tutors()->attach($this->tutor->id, ['is_primary' => true]);

        $this->room1 = ClinicResource::create([
            'branch_id' => $this->branchA->id,
            'name' => 'Consultório 01',
            'code' => 'CONS-01',
            'type' => 'consultorio',
            'capacity' => 1,
            'is_active' => true,
        ]);
    }

    public function test_joint_professional_and_resource_locks_partial_overlap_portal_interop_and_release_on_cancel(): void
    {
        $date = today()->addDays(2)->toDateString();

        StaffSchedule::create([
            'user_id' => $this->vetA->id,
            'branch_id' => $this->branchA->id,
            'work_date' => $date,
            'start_time' => '08:00',
            'end_time' => '18:00',
            'is_vet_shift' => true,
        ]);

        // 1. First booking locks BOTH vetA and room1
        $resp = $this->actingAs($this->admin)
            ->postJson(route('appointments.store'), [
                'pet_id' => $this->petA->id,
                'vet_id' => $this->vetA->id,
                'resource_id' => $this->room1->id,
                'branch_id' => $this->branchA->id,
                'date' => $date,
                'time' => '10:00',
                'duration' => 30,
                'type' => 'consulta',
                'reason' => 'Consulta rotina',
            ])
            ->assertCreated();

        $aptId = $resp->json('appointment.id');
        $apt = Appointment::findOrFail($aptId);
        $this->assertEquals("vet:{$this->vetA->id}:{$date}:10:00", $apt->slot_lock_key);
        $this->assertEquals("res:{$this->room1->id}:{$date}:10:00", $apt->resource_slot_lock_key);

        // 2. Partial overlap (10:15) for same vet is REJECTED
        $this->actingAs($this->admin)
            ->postJson(route('appointments.store'), [
                'pet_id' => $this->petB->id,
                'vet_id' => $this->vetA->id,
                'branch_id' => $this->branchA->id,
                'date' => $date,
                'time' => '10:15',
                'duration' => 30,
                'type' => 'consulta',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['time']);

        // 3. Different vet (vetB) at 10:00 requesting SAME room1 (capacity=1) is REJECTED
        $this->actingAs($this->admin)
            ->postJson(route('appointments.store'), [
                'pet_id' => $this->petB->id,
                'vet_id' => $this->vetB->id,
                'resource_id' => $this->room1->id,
                'branch_id' => $this->branchA->id,
                'date' => $date,
                'time' => '10:00',
                'duration' => 30,
                'type' => 'consulta',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['resource_id']);

        // 4. Portal booking at same vet/slot is also blocked by shared lock
        $portalBlocked = false;
        try {
            app(PortalAppointmentService::class)->book($this->tutor, [
                'pet_id' => $this->petB->id,
                'vet_id' => $this->vetA->id,
                'branch_id' => $this->branchA->id,
                'date' => $date,
                'time' => '10:00',
                'type' => 'consulta',
            ]);
        } catch (ValidationException $e) {
            $portalBlocked = true;
        }
        $this->assertTrue($portalBlocked, 'Portal deve ser bloqueado quando a recepção já reservou o horário.');

        // 5. Cancelling frees BOTH slot_lock_key and resource_slot_lock_key -> slot can be rebooked
        $this->actingAs($this->admin)
            ->patchJson(route('appointments.update-status', $apt), [
                'status' => 'cancelled',
                'reason' => 'Tutor remarcou',
            ])
            ->assertOk();

        $apt->refresh();
        $this->assertNull($apt->slot_lock_key);
        $this->assertNull($apt->resource_slot_lock_key);

        $this->actingAs($this->admin)
            ->postJson(route('appointments.store'), [
                'pet_id' => $this->petB->id,
                'vet_id' => $this->vetA->id,
                'resource_id' => $this->room1->id,
                'branch_id' => $this->branchA->id,
                'date' => $date,
                'time' => '10:00',
                'duration' => 30,
                'type' => 'consulta',
            ])
            ->assertCreated();
    }

    public function test_resource_maintenance_block_and_authorized_fit_in_permissions(): void
    {
        $date = today()->addDays(3)->toDateString();

        // Add maintenance block 14:00 - 16:00 on room1
        $this->actingAs($this->admin)
            ->postJson(route('clinic-resources.blocks.store', $this->room1), [
                'start_at' => "{$date} 14:00:00",
                'end_at' => "{$date} 16:00:00",
                'reason' => 'Esterilização programada',
            ])
            ->assertCreated();

        // Booking inside block is rejected EVEN with is_fit_in=true
        $this->actingAs($this->admin)
            ->postJson(route('appointments.store'), [
                'pet_id' => $this->petA->id,
                'vet_id' => $this->vetA->id,
                'resource_id' => $this->room1->id,
                'branch_id' => $this->branchA->id,
                'date' => $date,
                'time' => '14:30',
                'duration' => 30,
                'type' => 'consulta',
                'is_fit_in' => true,
                'fit_in_reason' => 'Emergência leve',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['resource_id']);

        // Regular booking at 11:00 on vetA
        $this->actingAs($this->admin)
            ->postJson(route('appointments.store'), [
                'pet_id' => $this->petA->id,
                'vet_id' => $this->vetA->id,
                'branch_id' => $this->branchA->id,
                'date' => $date,
                'time' => '11:00',
                'duration' => 30,
                'type' => 'consulta',
            ])
            ->assertCreated();

        // User WITHOUT schedule.fit-in permission gets 403 when attempting fit-in
        $noFitAppRole = AppRole::firstOrCreate(['slug' => 'sem-encaixe'], ['name' => 'Sem Encaixe', 'guard_name' => 'web']);
        $noFitRole = Role::find($noFitAppRole->id);
        Permission::firstOrCreate(['name' => 'appointments.view', 'guard_name' => 'web']);
        $noFitRole->givePermissionTo('appointments.view');
        $noFitUser = User::factory()->create([
            'branch_id' => $this->branchA->id,
            'role_id' => $noFitAppRole->id,
            'is_active' => true,
        ]);
        $noFitUser->assignRole($noFitRole);

        $this->actingAs($noFitUser)
            ->postJson(route('appointments.store'), [
                'pet_id' => $this->petB->id,
                'vet_id' => $this->vetA->id,
                'branch_id' => $this->branchA->id,
                'date' => $date,
                'time' => '11:00',
                'duration' => 30,
                'type' => 'consulta',
                'is_fit_in' => true,
                'fit_in_reason' => 'Tentativa sem alçada',
            ])
            ->assertForbidden();

        // Authorized admin succeeds with fit-in + reason
        $this->actingAs($this->admin)
            ->postJson(route('appointments.store'), [
                'pet_id' => $this->petB->id,
                'vet_id' => $this->vetA->id,
                'branch_id' => $this->branchA->id,
                'date' => $date,
                'time' => '11:00',
                'duration' => 30,
                'type' => 'emergencia',
                'is_fit_in' => true,
                'fit_in_reason' => 'Retorno pós-cirúrgico urgente',
            ])
            ->assertCreated()
            ->assertJsonPath('appointment.is_fit_in', true);
    }

    public function test_waitlist_lifecycle_lgpd_notification_conversion_and_branch_isolation(): void
    {
        $date = today()->addDays(4)->toDateString();

        // 1. Add urgent waitlist entry
        $createResp = $this->actingAs($this->admin)
            ->postJson(route('waitlist.store'), [
                'pet_id' => $this->petA->id,
                'tutor_id' => $this->tutor->id,
                'branch_id' => $this->branchA->id,
                'preferred_vet_id' => $this->vetA->id,
                'preferred_resource_id' => $this->room1->id,
                'appointment_type' => 'consulta',
                'desired_date' => $date,
                'desired_period' => 'morning',
                'priority' => 'urgent',
                'reason' => 'Aguardando encaixe de dermatologia',
            ])
            ->assertCreated();

        $entryId = $createResp->json('entry.id');
        $entry = AppointmentWaitlist::findOrFail($entryId);

        // 2. Branch isolation: manager in branch B cannot touch branch A waitlist
        $branchBAppRole = AppRole::firstOrCreate(['slug' => 'waitlist-filial-b'], ['name' => 'Waitlist Filial B', 'guard_name' => 'web']);
        $branchBRole = Role::find($branchBAppRole->id);
        foreach (['waitlist.view', 'waitlist.manage'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $branchBRole->givePermissionTo($p);
        }
        $branchBUser = User::factory()->create([
            'branch_id' => $this->branchB->id,
            'role_id' => $branchBAppRole->id,
            'is_active' => true,
        ]);
        $branchBUser->assignRole($branchBRole);

        $this->actingAs($branchBUser)
            ->postJson(route('waitlist.notify', $entry))
            ->assertForbidden();

        // 3. Notify respects LGPD opt-in (records NotificationLog without real external dispatch)
        $this->actingAs($this->admin)
            ->postJson(route('waitlist.notify', $entry), [
                'message' => 'Surgiu vaga às 09:30 com a Dra. Ana.',
            ])
            ->assertOk()
            ->assertJsonPath('channel', 'whatsapp');

        $this->assertDatabaseHas('notification_logs', [
            'tutor_id' => $this->tutor->id,
            'type' => 'waitlist_slot_available',
            'channel' => 'whatsapp',
        ]);

        // 4. Convert to real appointment -> marks waitlist 'scheduled' and removes from active queue
        $convResp = $this->actingAs($this->admin)
            ->postJson(route('waitlist.convert', $entry), [
                'date' => $date,
                'time' => '09:30',
                'vet_id' => $this->vetA->id,
                'resource_id' => $this->room1->id,
            ])
            ->assertCreated()
            ->assertJsonPath('waitlist_status', 'scheduled');

        $entry->refresh();
        $this->assertEquals('scheduled', $entry->status);
        $this->assertEquals($convResp->json('appointment.id'), $entry->converted_appointment_id);
    }

    public function test_staff_schedule_observer_preserves_valid_appointments_when_shift_edited_and_releases_lock_when_out_of_range(): void
    {
        $date = today()->addDays(5)->toDateString();

        $shift = StaffSchedule::create([
            'user_id' => $this->vetA->id,
            'branch_id' => $this->branchA->id,
            'work_date' => $date,
            'start_time' => '08:00',
            'end_time' => '17:00',
            'is_vet_shift' => true,
        ]);

        $resp = $this->actingAs($this->admin)
            ->postJson(route('appointments.store'), [
                'pet_id' => $this->petA->id,
                'vet_id' => $this->vetA->id,
                'branch_id' => $this->branchA->id,
                'date' => $date,
                'time' => '15:00',
                'duration' => 30,
                'type' => 'consulta',
            ])
            ->assertCreated();

        $apt = Appointment::findOrFail($resp->json('appointment.id'));

        // Extending shift end_time from 17:00 -> 18:00 MUST keep 15:00 appointment active (fixes observer bug!)
        $shift->update(['end_time' => '18:00']);
        $this->assertEquals('scheduled', $apt->fresh()->status);

        // Shrinking shift end_time to 12:00 places 15:00 outside shift -> cancels AND clears slot_lock_key
        $shift->update(['end_time' => '12:00']);
        $apt->refresh();
        $this->assertEquals('cancelled', $apt->status);
        $this->assertNull($apt->slot_lock_key);
    }

    public function test_operational_timestamps_consolidated_board_metrics_table_mode_and_views_render(): void
    {
        $today = today()->toDateString();

        $resp = $this->actingAs($this->admin)
            ->postJson(route('appointments.store'), [
                'pet_id' => $this->petA->id,
                'vet_id' => $this->vetA->id,
                'resource_id' => $this->room1->id,
                'branch_id' => $this->branchA->id,
                'date' => $today,
                'time' => '09:00',
                'duration' => 30,
                'type' => 'consulta',
            ])
            ->assertCreated();

        $apt = Appointment::findOrFail($resp->json('appointment.id'));

        // Status transitions record checked_in_at -> started_at -> completed_at
        $this->actingAs($this->admin)->patchJson(route('appointments.update-status', $apt), ['status' => 'checked_in'])->assertOk();
        $this->assertNotNull($apt->fresh()->checked_in_at);

        $this->actingAs($this->admin)->patchJson(route('appointments.update-status', $apt), ['status' => 'in_progress'])->assertOk();
        $this->assertNotNull($apt->fresh()->started_at);

        $this->actingAs($this->admin)->patchJson(route('appointments.update-status', $apt), ['status' => 'completed'])->assertOk();
        $this->assertNotNull($apt->fresh()->completed_at);

        // Consolidated board JSON + HTML + specialty filter
        $this->actingAs($this->admin)
            ->getJson(route('schedule.consolidated', ['date' => $today, 'specialty' => 'Dermatologia']))
            ->assertOk()
            ->assertJsonPath('professionals_count', 1)
            ->assertJsonPath('metrics.completed', 1);

        // Calendar JSON filters
        $this->actingAs($this->admin)
            ->getJson(route('appointments.calendar-json', [
                'start' => $today,
                'end' => $today,
                'resource_id' => $this->room1->id,
            ]))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.extendedProps.resource_name', 'Consultório 01');

        // Views render 200 OK
        $this->actingAs($this->admin)->get(route('schedule.consolidated', ['date' => $today]))->assertOk()->assertSee('Agenda Consolidada');
        $this->actingAs($this->admin)->get(route('clinic-resources.index'))->assertOk()->assertSee('Consultório 01');
        $this->actingAs($this->admin)->get(route('waitlist.index'))->assertOk()->assertSee('Lista de Espera');
        $this->actingAs($this->admin)->get(route('appointments.index', ['view' => 'table']))->assertOk()->assertSee('Consultório 01');
        $this->actingAs($this->admin)->get(route('appointments.flow-board', ['date' => $today]))->assertOk()->assertSee('09:00');
        $this->actingAs($this->admin)->get(route('appointments.create', ['date' => $today, 'time' => '11:30']))->assertOk()->assertSee('11:30');
    }
}
