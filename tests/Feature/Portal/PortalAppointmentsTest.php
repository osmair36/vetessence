<?php

namespace Tests\Feature\Portal;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\OnlineOrder;
use App\Models\OnlineSlotReservation;
use App\Models\Pet;
use App\Models\Service;
use App\Models\StaffSchedule;
use App\Models\StaffTimeOff;
use App\Models\Tutor;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalAppointmentsTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $vet;
    protected Tutor $tutorA;
    protected Tutor $tutorB;
    protected Pet $petA;
    protected Pet $petB;
    protected string $targetDate;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 15, 9, 0, 0));

        $this->branch = Branch::factory()->create(['is_active' => true]);
        $this->vet = User::factory()->create([
            'name' => 'Dra. Danieli Hafemann',
            'crmv' => '10554',
            'is_active' => true,
            'is_veterinarian' => true,
            'branch_id' => $this->branch->id,
        ]);

        $this->tutorA = Tutor::factory()->create();
        $this->tutorB = Tutor::factory()->create();

        $this->petA = Pet::factory()->create(['name' => 'Thor', 'species' => 'canine', 'is_active' => true]);
        $this->petA->tutors()->attach($this->tutorA->id, ['is_primary' => true]);

        $this->petB = Pet::factory()->create(['name' => 'Luna', 'species' => 'feline', 'is_active' => true]);
        $this->petB->tutors()->attach($this->tutorB->id, ['is_primary' => true]);

        $this->targetDate = now()->addDays(2)->toDateString();

        StaffSchedule::create([
            'user_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'work_date' => $this->targetDate,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'is_vet_shift' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_availability_endpoints_respect_schedule_time_off_online_reservations_and_invalid_dates(): void
    {
        // Data parcial digitada pelo teclado retorna 422 JSON limpo (nunca 500)
        $this->actingAs($this->tutorA, 'tutor')
            ->getJson(route('portal.vet-availability.vet-slots', ['vet_id' => $this->vet->id, 'date' => '2026-12']))
            ->assertStatus(422)
            ->assertJsonStructure(['slots', 'message']);

        // Reserva online ativa no horário 10:00-10:30 bloqueia o slot no portal
        $order = OnlineOrder::create([
            'order_number' => OnlineOrder::generateOrderNumber(),
            'public_token' => OnlineOrder::generatePublicToken(),
            'tutor_id' => $this->tutorB->id,
            'branch_id' => $this->branch->id,
            'origin' => 'whatsapp',
            'status' => OnlineOrder::STATUS_AWAITING_PAYMENT,
            'fulfillment_type' => OnlineOrder::FULFILLMENT_PICKUP,
            'subtotal' => 100,
            'delivery_fee' => 0,
            'total' => 100,
            'reserved_until' => now()->addMinutes(30),
        ]);

        $service = Service::factory()->create(['is_active' => true]);

        OnlineSlotReservation::create([
            'online_order_id' => $order->id,
            'branch_id' => $this->branch->id,
            'service_id' => $service->id,
            'professional_id' => $this->vet->id,
            'resource_type' => 'vet',
            'date' => $this->targetDate,
            'start_time' => '10:00',
            'end_time' => '10:30',
            'status' => OnlineSlotReservation::STATUS_ACTIVE,
            'expires_at' => now()->addMinutes(25),
        ]);

        $slotsRes = $this->actingAs($this->tutorA, 'tutor')
            ->getJson(route('portal.vet-availability.vet-slots', [
                'vet_id' => $this->vet->id,
                'date' => $this->targetDate,
                'branch_id' => $this->branch->id,
            ]))
            ->assertOk();

        $times = collect($slotsRes->json('slots'))->pluck('time')->all();
        $this->assertContains('09:00', $times);
        $this->assertContains('09:30', $times);
        $this->assertNotContains('10:00', $times);

        // Folga aprovada bloqueia todos os horários da data
        StaffTimeOff::create([
            'user_id' => $this->vet->id,
            'type' => 'vacation',
            'start_date' => $this->targetDate,
            'end_date' => $this->targetDate,
            'status' => 'approved',
        ]);

        $this->actingAs($this->tutorA, 'tutor')
            ->getJson(route('portal.vet-availability.vet-slots', [
                'vet_id' => $this->vet->id,
                'date' => $this->targetDate,
                'branch_id' => $this->branch->id,
            ]))
            ->assertOk()
            ->assertExactJson(['slots' => []]);
    }

    public function test_tutor_can_book_appointment_and_double_booking_is_blocked(): void
    {
        $res = $this->actingAs($this->tutorA, 'tutor')->post(route('portal.appointments.store'), [
            'pet_id' => $this->petA->id,
            'vet_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'date' => $this->targetDate,
            'time' => '09:30',
            'type' => 'vacinacao',
            'reason' => 'Reforço anual V10',
        ]);

        $appointment = Appointment::where('pet_id', $this->petA->id)->firstOrFail();
        $res->assertRedirect(route('portal.appointments.show', $appointment->id));

        $this->assertTrue($appointment->booked_via_portal);
        $this->assertSame('scheduled', $appointment->status);
        $this->assertSame('vacinacao', $appointment->type);
        $this->assertDatabaseHas('audit_logs', ['action' => 'portal_appointment_booked', 'model_id' => $this->tutorA->id]);

        // Segundo tutor tentando agendar o EXATO mesmo veterinário/data/horário é bloqueado
        $conflict = $this->actingAs($this->tutorB, 'tutor')->postJson(route('portal.appointments.store'), [
            'pet_id' => $this->petB->id,
            'vet_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'date' => $this->targetDate,
            'time' => '09:30',
            'type' => 'consulta',
        ]);

        $conflict->assertStatus(422)->assertJsonValidationErrors('time');
        $this->assertSame(1, Appointment::count());
    }

    public function test_minimum_lead_time_is_enforced_when_booking(): void
    {
        $today = now()->toDateString();
        StaffSchedule::create([
            'user_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'work_date' => $today,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'is_vet_shift' => true,
        ]);

        // Agora é 09:00; com antecedência mínima de 60 min, 09:30 deve ser recusado
        $tooSoon = $this->actingAs($this->tutorA, 'tutor')->postJson(route('portal.appointments.store'), [
            'pet_id' => $this->petA->id,
            'vet_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'date' => $today,
            'time' => '09:30',
            'type' => 'consulta',
        ]);

        $tooSoon->assertStatus(422)->assertJsonValidationErrors('time');

        // 10:30 (90 minutos à frente) é aceito
        $ok = $this->actingAs($this->tutorA, 'tutor')->postJson(route('portal.appointments.store'), [
            'pet_id' => $this->petA->id,
            'vet_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'date' => $today,
            'time' => '10:30',
            'type' => 'consulta',
        ]);
        $ok->assertCreated();
    }

    public function test_tutor_can_confirm_reschedule_and_cancel_within_policy_window(): void
    {
        $appointment = Appointment::create([
            'pet_id' => $this->petA->id,
            'vet_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'date' => $this->targetDate,
            'time' => '09:00',
            'duration' => 30,
            'type' => 'consulta',
            'status' => 'scheduled',
            'booked_via_portal' => true,
        ]);

        // Confirmar presença
        $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.appointments.confirm', $appointment->id))
            ->assertRedirect(route('portal.appointments.show', $appointment->id));

        $appointment->refresh();
        $this->assertSame('confirmed', $appointment->status);
        $this->assertNotNull($appointment->portal_confirmed_at);

        // Reagendar dentro do prazo (libera 09:00 e ocupa 11:00)
        $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.appointments.reschedule', $appointment->id), [
                'date' => $this->targetDate,
                'time' => '11:00',
            ])
            ->assertRedirect(route('portal.appointments.show', $appointment->id));

        $appointment->refresh();
        $this->assertSame('11:00', $appointment->time->format('H:i'));
        $this->assertSame('scheduled', $appointment->status);
        $this->assertNotNull($appointment->rescheduled_at);

        // Cancelar dentro do prazo com motivo
        $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.appointments.cancel', $appointment->id), [
                'reason' => 'Precisei viajar a trabalho',
            ])
            ->assertRedirect(route('portal.appointments.show', $appointment->id));

        $appointment->refresh();
        $this->assertSame('cancelled', $appointment->status);
        $this->assertSame('Precisei viajar a trabalho', $appointment->cancellation_reason);
        $this->assertNotNull($appointment->cancelled_by_tutor_at);
    }

    public function test_cancellation_and_reschedule_are_blocked_outside_deadline(): void
    {
        // Consulta daqui a 2 horas (menor que o mínimo de 4 horas)
        $soonAppointment = Appointment::create([
            'pet_id' => $this->petA->id,
            'vet_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'date' => now()->toDateString(),
            'time' => '11:00',
            'duration' => 30,
            'type' => 'consulta',
            'status' => 'scheduled',
        ]);

        $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.appointments.cancel', $soonAppointment->id), ['reason' => 'Teste fora do prazo'])
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.appointments.reschedule', $soonAppointment->id), [
                'date' => $this->targetDate,
                'time' => '10:00',
            ])
            ->assertSessionHasErrors('date');

        $this->assertSame('scheduled', $soonAppointment->fresh()->status);
    }

    public function test_cross_tutor_cannot_book_view_confirm_reschedule_or_cancel_other_tutor_appointment(): void
    {
        $appointmentB = Appointment::create([
            'pet_id' => $this->petB->id,
            'vet_id' => $this->vet->id,
            'branch_id' => $this->branch->id,
            'date' => $this->targetDate,
            'time' => '10:30',
            'duration' => 30,
            'type' => 'consulta',
            'status' => 'scheduled',
        ]);

        // Tutor A não pode agendar usando pet de Tutor B
        $this->actingAs($this->tutorA, 'tutor')
            ->postJson(route('portal.appointments.store'), [
                'pet_id' => $this->petB->id,
                'vet_id' => $this->vet->id,
                'branch_id' => $this->branch->id,
                'date' => $this->targetDate,
                'time' => '09:00',
                'type' => 'consulta',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('pet_id');

        $this->actingAs($this->tutorA, 'tutor')->get(route('portal.appointments.show', $appointmentB->id))->assertNotFound();
        $this->actingAs($this->tutorA, 'tutor')->post(route('portal.appointments.confirm', $appointmentB->id))->assertNotFound();
        $this->actingAs($this->tutorA, 'tutor')->post(route('portal.appointments.reschedule', $appointmentB->id), [
            'date' => $this->targetDate,
            'time' => '11:30',
        ])->assertNotFound();
        $this->actingAs($this->tutorA, 'tutor')->post(route('portal.appointments.cancel', $appointmentB->id), [
            'reason' => 'Tentativa indevida',
        ])->assertNotFound();
    }
}
