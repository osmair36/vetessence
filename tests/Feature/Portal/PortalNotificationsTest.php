<?php

namespace Tests\Feature\Portal;

use App\Models\Branch;
use App\Models\Pet;
use App\Models\PetExamResult;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Tutor;
use App\Models\TutorNotification;
use App\Models\User;
use App\Services\Portal\PortalNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class PortalNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected Tutor $tutorA;
    protected Tutor $tutorB;
    protected Pet $petA;

    protected function setUp(): void
    {
        parent::setUp();

        if (!SpatieRole::where('name', 'super-admin')->where('guard_name', 'web')->exists()) {
            SpatieRole::create(['name' => 'super-admin', 'guard_name' => 'web', 'slug' => 'super-admin']);
        }
        if (!Permission::where('name', 'exam-results.edit')->where('guard_name', 'web')->exists()) {
            Permission::create(['name' => 'exam-results.edit', 'guard_name' => 'web']);
        }

        $this->tutorA = Tutor::factory()->create([
            'phone' => '(44) 99910-2641',
            'whatsapp_opt_in' => false,
            'notify_whatsapp' => false,
        ]);
        $this->tutorB = Tutor::factory()->create(['phone' => '(44) 98888-7777']);

        $this->petA = Pet::factory()->create(['name' => 'Thor', 'species' => 'canine']);
        $this->petA->tutors()->attach($this->tutorA->id, ['is_primary' => true]);
    }

    public function test_notification_creation_idempotency_and_read_management(): void
    {
        $service = app(PortalNotificationService::class);

        $n1 = $service->notify(
            $this->tutorA,
            TutorNotification::CATEGORY_VACCINATION,
            'Vacina próxima',
            'A vacina V10 de Thor vence em 5 dias.',
            ['pet_id' => $this->petA->id, 'idempotency_key' => 'vac:test:1']
        );

        // Repetição com mesma chave não duplica
        $n1Dup = $service->notify(
            $this->tutorA,
            TutorNotification::CATEGORY_VACCINATION,
            'Vacina próxima',
            'A vacina V10 de Thor vence em 5 dias.',
            ['pet_id' => $this->petA->id, 'idempotency_key' => 'vac:test:1']
        );

        $this->assertSame($n1->id, $n1Dup->id);
        $this->assertSame(1, TutorNotification::where('tutor_id', $this->tutorA->id)->count());

        $service->notify(
            $this->tutorA,
            TutorNotification::CATEGORY_CLINIC,
            'Aviso da clínica',
            'Horário especial neste sábado.'
        );

        $this->assertSame(2, $service->unreadCount($this->tutorA));

        // Listagem exibe ambas e filtro não lidas funciona
        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.notifications.index'))
            ->assertOk()
            ->assertSee('Vacina próxima')
            ->assertSee('Aviso da clínica');

        // Marcar 1 como lida
        $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.notifications.read', $n1->id))
            ->assertRedirect(route('portal.notifications.index'));

        $this->assertNotNull($n1->fresh()->read_at);
        $this->assertSame(1, $service->unreadCount($this->tutorA));

        // Marcar todas como lidas
        $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.notifications.read-all'))
            ->assertRedirect(route('portal.notifications.index'));

        $this->assertSame(0, $service->unreadCount($this->tutorA));
    }

    public function test_publishing_exam_in_admin_generates_in_portal_notification_for_tutor(): void
    {
        $branch = Branch::factory()->create(['is_active' => true]);
        $adminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $staff = User::factory()->create(['role_id' => $adminRole->id, 'is_active' => true, 'can_login' => true]);
        $staff->assignRole('super-admin');

        $exam = PetExamResult::create([
            'pet_id' => $this->petA->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Hemograma Completo',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => now()->toDateString(),
            'shared_with_tutor' => false,
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($staff, 'web')
            ->post(route('pets.exam-results.toggle-portal-share', [$this->petA->id, $exam->id]))
            ->assertRedirect();

        $this->assertDatabaseHas('tutor_notifications', [
            'tutor_id' => $this->tutorA->id,
            'pet_id' => $this->petA->id,
            'category' => TutorNotification::CATEGORY_EXAM,
            'title' => 'Novo resultado de exame disponível',
        ]);
    }

    public function test_preferences_update_records_lgpd_consent_and_respects_whatsapp_opt_out(): void
    {
        Setting::set('notification_whatsapp_provider', 'cloudapi');
        Setting::set('notification_whatsapp_cloudapi_access_token', 'test-token');
        Setting::set('notification_whatsapp_cloudapi_phone_number_id', '123456');
        Http::fake();

        // Sem opt-in: notify com send_whatsapp=true NÃO chama WhatsApp API
        app(PortalNotificationService::class)->notify(
            $this->tutorA,
            TutorNotification::CATEGORY_CLINIC,
            'Teste sem opt-in',
            'Corpo da mensagem',
            ['send_whatsapp' => true]
        );
        Http::assertNothingSent();

        // Tutor ativa opt-in pelo portal
        $this->actingAs($this->tutorA, 'tutor')
            ->put(route('portal.preferences.update'), [
                'whatsapp_opt_in' => '1',
                'notify_whatsapp' => '1',
                'notify_email' => '1',
                'portal_notify_appointments' => '1',
                'portal_notify_vaccines' => '1',
                'portal_notify_exams' => '1',
                'portal_notify_orders' => '1',
                'portal_notify_marketing' => '0',
            ])
            ->assertRedirect(route('portal.preferences.edit'));

        $this->tutorA->refresh();
        $this->assertTrue($this->tutorA->whatsapp_opt_in);
        $this->assertNotNull($this->tutorA->whatsapp_opt_in_at);
        $this->assertNull($this->tutorA->whatsapp_opt_out_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'portal_notification_preferences_updated',
            'model_id' => $this->tutorA->id,
        ]);

        // Tutor revoga opt-in pelo portal
        $this->actingAs($this->tutorA, 'tutor')
            ->put(route('portal.preferences.update'), [
                'whatsapp_opt_in' => '0',
                'notify_email' => '0',
            ])
            ->assertRedirect(route('portal.preferences.edit'));

        $this->tutorA->refresh();
        $this->assertFalse($this->tutorA->whatsapp_opt_in);
        $this->assertNotNull($this->tutorA->whatsapp_opt_out_at);
    }

    public function test_cross_tutor_cannot_mark_other_tutor_notification_as_read(): void
    {
        $notifA = app(PortalNotificationService::class)->notify(
            $this->tutorA,
            TutorNotification::CATEGORY_CLINIC,
            'Mensagem privada de Tutor A',
            'Conteúdo sigiloso'
        );

        $this->actingAs($this->tutorB, 'tutor')
            ->get(route('portal.notifications.index'))
            ->assertOk()
            ->assertDontSee('Mensagem privada de Tutor A');

        $this->actingAs($this->tutorB, 'tutor')
            ->post(route('portal.notifications.read', $notifA->id))
            ->assertNotFound();

        $this->assertNull($notifA->fresh()->read_at);
    }
}
