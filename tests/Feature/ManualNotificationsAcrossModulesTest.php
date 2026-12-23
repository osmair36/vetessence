<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\NotificationLog;
use App\Models\Pet;
use App\Models\Role;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use App\Models\VaccinationReminder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualNotificationsAcrossModulesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Clínica Matriz',
            'slug' => 'clinica-matriz',
            'is_active' => true,
            'is_main' => true,
        ]);

        $role = Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Administrador']
        );

        $this->admin = User::factory()->create([
            'name' => 'Dra. Responsável',
            'role_id' => $role->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
            'is_veterinarian' => true,
        ]);
    }

    private function createPetWithTutor(array $petOverrides = []): array
    {
        $tutor = Tutor::create([
            'name' => 'Carlos Tutor',
            'phone' => '45999997777',
            'email' => 'carlos' . uniqid() . '@example.com',
            'whatsapp_opt_in' => true,
            'is_active' => true,
        ]);

        $pet = Pet::create(array_merge([
            'name' => 'Bolinha',
            'species' => 'canine',
            'breed' => 'Poodle',
            'gender' => 'male',
            'birth_date' => now()->subYears(3)->toDateString(),
            'is_active' => true,
            'notifications_disabled' => false,
            'created_at_branch_id' => $this->branch->id,
        ], $petOverrides));

        $pet->tutors()->attach($tutor->id, ['is_primary' => true]);

        return [$pet, $tutor];
    }

    public function test_birthday_manual_notification_persists_displays_across_modules_and_supports_undo(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 21, 45, 0, config('app.timezone')));

        try {
            [$pet, $tutor] = $this->createPetWithTutor([
                'name' => 'Laila',
                'birth_date' => '2021-12-22',
            ]);

            $postResp = $this->actingAs($this->admin)
                ->from(route('vaccination-center.index', ['tab' => 'aniversariantes']))
                ->post(route('vaccination-center.manual-notify.birthday', $pet), [
                    'contact_method' => 'WhatsApp (envio manual)',
                    'contact_notes' => 'Parabéns enviado manualmente pelo celular da clínica.',
                ]);

            $postResp->assertRedirect();
            $postResp->assertSessionHas('success', fn ($msg) => str_contains($msg, 'Notificado manualmente — 22/12/2026 às 21:45'));

            $reminder = VaccinationReminder::where('pet_id', $pet->id)
                ->where('category', VaccinationReminder::CATEGORY_BIRTHDAY)
                ->first();

            $this->assertNotNull($reminder);
            $this->assertSame(VaccinationReminder::STATUS_MANUAL_NOTIFIED, $reminder->status);
            $this->assertSame(VaccinationReminder::CHANNEL_MANUAL, $reminder->channel);
            $this->assertSame('WhatsApp (envio manual)', $reminder->destination);
            $this->assertSame($this->admin->id, $reminder->sent_by_user_id);
            $this->assertSame($this->branch->id, $reminder->branch_id);

            $this->assertDatabaseHas('notification_logs', [
                'pet_id' => $pet->id,
                'tutor_id' => $tutor->id,
                'type' => 'manual_notification',
                'channel' => 'manual',
                'status' => VaccinationReminder::STATUS_MANUAL_NOTIFIED,
            ]);

            $expectedText = 'Notificado manualmente — 22/12/2026 às 21:45';

            // 1. Central de Lembretes -> Aba Aniversariantes
            $this->actingAs($this->admin)
                ->get(route('vaccination-center.index', ['tab' => 'aniversariantes', 'bday_bucket' => 'today']))
                ->assertOk()
                ->assertSee('Laila')
                ->assertSee($expectedText)
                ->assertSee('Dra. Responsável');

            // 2. Central de Lembretes -> Aba Mensagens (filtro Manuais)
            $this->actingAs($this->admin)
                ->get(route('vaccination-center.index', ['tab' => 'mensagens', 'msg_status' => 'manual', 'msg_category' => 'birthday']))
                ->assertOk()
                ->assertSee('Laila')
                ->assertSee('Notificado manualmente');

            // 3. Dashboard -> Aba Aniversariantes
            $this->actingAs($this->admin)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Laila')
                ->assertSee($expectedText);

            // 4. Cadastro / Ficha do Pet
            $this->actingAs($this->admin)
                ->get(route('pets.show', $pet))
                ->assertOk()
                ->assertSee($expectedText)
                ->assertSee('Parabéns enviado manualmente pelo celular da clínica.');

            // 5. Desfazer preserva auditoria e remove status ativo
            $this->actingAs($this->admin)
                ->post(route('vaccination-center.manual-notify.undo', $reminder))
                ->assertRedirect();

            $reminder->refresh();
            $this->assertSame(VaccinationReminder::STATUS_CANCELLED, $reminder->status);
            $this->assertNotNull($reminder->cancelled_reason);

            $this->actingAs($this->admin)
                ->get(route('vaccination-center.index', ['tab' => 'aniversariantes', 'bday_bucket' => 'today']))
                ->assertOk()
                ->assertDontSee($expectedText)
                ->assertSee('Sem contato');

            $this->actingAs($this->admin)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertDontSee($expectedText);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_previous_year_birthday_manual_notification_does_not_mark_current_year(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 10, 0, 0, config('app.timezone')));

        try {
            [$pet, $tutor] = $this->createPetWithTutor([
                'name' => 'Luna',
                'birth_date' => '2020-12-22',
            ]);

            VaccinationReminder::create([
                'category' => VaccinationReminder::CATEGORY_BIRTHDAY,
                'pet_id' => $pet->id,
                'tutor_id' => $tutor->id,
                'reminder_type' => VaccinationReminder::TYPE_BIRTHDAY_MANUAL,
                'reference_date' => '2025-12-22',
                'attempt_number' => 1,
                'scheduled_date' => '2025-12-22',
                'sent_at' => Carbon::create(2025, 12, 22, 14, 30, 0, config('app.timezone')),
                'channel' => VaccinationReminder::CHANNEL_MANUAL,
                'destination' => 'Ligação telefônica',
                'message_body' => 'Parabéns do ano passado',
                'provider' => 'manual',
                'status' => VaccinationReminder::STATUS_MANUAL_NOTIFIED,
                'sent_by_user_id' => $this->admin->id,
                'branch_id' => $this->branch->id,
            ]);

            $oldSummary = 'Notificado manualmente — 22/12/2025 às 14:30';

            $this->actingAs($this->admin)
                ->get(route('vaccination-center.index', ['tab' => 'aniversariantes', 'bday_bucket' => 'today']))
                ->assertOk()
                ->assertSee('Luna')
                ->assertDontSee($oldSummary)
                ->assertSee('Sem contato');

            $this->actingAs($this->admin)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Luna')
                ->assertDontSee($oldSummary);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_grooming_manual_notification_persists_displays_across_all_modules_and_supports_undo(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 15, 20, 0, config('app.timezone')));

        try {
            [$pet] = $this->createPetWithTutor([
                'name' => 'Thor',
                'birth_date' => '2022-05-10',
            ]);

            $todayGrooming = Appointment::create([
                'pet_id' => $pet->id,
                'groomer_id' => $this->admin->id,
                'date' => '2026-12-22',
                'time' => '16:00',
                'duration' => 60,
                'type' => 'grooming',
                'status' => 'scheduled',
                'reason' => 'Banho completo e tosa higiênica',
                'branch_id' => $this->branch->id,
            ]);

            $tomorrowGrooming = Appointment::create([
                'pet_id' => $pet->id,
                'groomer_id' => $this->admin->id,
                'date' => '2026-12-23',
                'time' => '10:30',
                'duration' => 60,
                'type' => 'grooming',
                'status' => 'scheduled',
                'reason' => 'Tosa na tesoura',
                'branch_id' => $this->branch->id,
            ]);

            $this->actingAs($this->admin)
                ->post(route('vaccination-center.manual-notify.appointment', $todayGrooming), [
                    'contact_method' => 'WhatsApp (envio manual)',
                    'contact_notes' => 'Tutor confirmou horário do banho.',
                ])
                ->assertRedirect()
                ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'Notificado manualmente — 22/12/2026 às 15:20'));

            $this->actingAs($this->admin)
                ->post(route('vaccination-center.manual-notify.appointment', $tomorrowGrooming), [
                    'contact_method' => 'Ligação telefônica',
                    'contact_notes' => 'Confirmado para amanhã 10:30.',
                ])
                ->assertRedirect();

            $reminder = VaccinationReminder::where('appointment_id', $todayGrooming->id)->first();
            $this->assertNotNull($reminder);
            $this->assertSame(VaccinationReminder::CATEGORY_GROOMING, $reminder->category);
            $this->assertSame(VaccinationReminder::STATUS_MANUAL_NOTIFIED, $reminder->status);

            $expectedText = 'Notificado manualmente — 22/12/2026 às 15:20';

            // 1. Central de Lembretes -> Aba Banho e Tosa
            $this->actingAs($this->admin)
                ->get(route('vaccination-center.index', ['tab' => 'banho_tosa', 'groom_bucket' => 'today']))
                ->assertOk()
                ->assertSee('Thor')
                ->assertSee($expectedText)
                ->assertSee('Dra. Responsável');

            // 2. Dashboard -> Aba Banho e Tosa (Hoje e Amanhã/7 dias)
            $this->actingAs($this->admin)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Thor')
                ->assertSee($expectedText)
                ->assertSee('Confirmado para amanhã 10:30.');

            // 3. Quadro Operacional Banho & Tosa
            $this->actingAs($this->admin)
                ->get(route('grooming-board.index', ['date' => '2026-12-22']))
                ->assertOk()
                ->assertSee('Thor')
                ->assertSee($expectedText);

            // 4. Lista de Agendamentos (Tabela)
            $this->actingAs($this->admin)
                ->get(route('appointments.index', ['view' => 'table']))
                ->assertOk()
                ->assertSee('Thor')
                ->assertSee($expectedText);

            // 5. Detalhes do Agendamento
            $this->actingAs($this->admin)
                ->get(route('appointments.show', $todayGrooming))
                ->assertOk()
                ->assertSee($expectedText)
                ->assertSee('Tutor confirmou horário do banho.');

            // 6. Desfazer marcação manual no Banho & Tosa
            $this->actingAs($this->admin)
                ->post(route('vaccination-center.manual-notify.undo', $reminder))
                ->assertRedirect();

            $reminder->refresh();
            $this->assertSame(VaccinationReminder::STATUS_CANCELLED, $reminder->status);

            $this->actingAs($this->admin)
                ->get(route('grooming-board.index', ['date' => '2026-12-22']))
                ->assertOk()
                ->assertDontSee($expectedText)
                ->assertSee('Sem contato');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_vaccination_manual_notification_continues_working(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 18, 10, 0, config('app.timezone')));

        try {
            [$pet] = $this->createPetWithTutor(['name' => 'Rex']);

            $vaccination = Vaccination::create([
                'pet_id' => $pet->id,
                'vet_id' => $this->admin->id,
                'vaccine' => 'V10',
                'date' => '2025-12-22',
                'next_date' => '2026-12-22',
                'status' => 'applied',
                'followup_status' => 'pending',
                'record_type' => 'vaccine',
                'branch_id' => $this->branch->id,
            ]);

            $this->actingAs($this->admin)
                ->post(route('vaccination-center.manual-notify.vaccination', $vaccination), [
                    'contact_method' => 'WhatsApp (envio manual)',
                    'contact_notes' => 'Tutor avisado sobre reforço da V10.',
                ])
                ->assertRedirect()
                ->assertSessionHas('success', fn ($msg) => str_contains($msg, 'Notificado manualmente — 22/12/2026 às 18:10'));

            $this->actingAs($this->admin)
                ->get(route('vaccination-center.index', ['tab' => 'acompanhamento', 'bucket' => 'due_today']))
                ->assertOk()
                ->assertSee('Notificado manualmente — 22/12/2026 às 18:10');
        } finally {
            Carbon::setTestNow();
        }
    }
}
