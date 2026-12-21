<?php

namespace Tests\Feature\Portal;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\Pet;
use App\Models\PetExamResult;
use App\Models\Product;
use App\Models\Tutor;
use App\Models\TutorNotification;
use App\Models\Vaccination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalPhase4RedesignTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected Tutor $tutorA;
    protected Tutor $tutorB;
    protected Pet $petA;
    protected Pet $petB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Clínica Matriz Amigo Bicho',
            'slug' => 'matriz-fase4',
            'is_active' => true,
            'is_main' => true,
        ]);

        $this->tutorA = Tutor::create([
            'name' => 'Helena Cardoso',
            'phone' => '(44) 99922-1100',
            'email' => 'helena@example.com',
            'created_at_branch_id' => $this->branch->id,
        ]);

        $this->tutorB = Tutor::create([
            'name' => 'Ricardo Outro',
            'phone' => '(44) 98833-4455',
            'email' => 'ricardo@example.com',
            'created_at_branch_id' => $this->branch->id,
        ]);

        $this->petA = Pet::create([
            'name' => 'Luna',
            'species' => 'canine',
            'breed' => 'Golden Retriever',
            'gender' => 'female',
            'is_active' => true,
        ]);
        $this->tutorA->pets()->attach($this->petA->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);

        $this->petB = Pet::create([
            'name' => 'SecretoB',
            'species' => 'feline',
            'breed' => 'Persa',
            'gender' => 'male',
            'is_active' => true,
        ]);
        $this->tutorB->pets()->attach($this->petB->id, ['is_primary' => true, 'relationship' => 'owner', 'can_edit' => true]);
    }

    public function test_pwa_manifest_exists_with_valid_phase2_tokens_and_real_icon_assets(): void
    {
        $path = public_path('manifest.webmanifest');
        $this->assertFileExists($path);

        $manifest = json_decode((string) file_get_contents($path), true);
        $this->assertIsArray($manifest);
        $this->assertSame('Amigo Bicho', $manifest['short_name'] ?? null);
        $this->assertStringStartsWith('/portal/dashboard', (string) ($manifest['start_url'] ?? ''));
        $this->assertSame('standalone', $manifest['display'] ?? null);
        $this->assertSame('#163026', $manifest['theme_color'] ?? null);
        $this->assertSame('#FAF8F4', $manifest['background_color'] ?? null);
        $this->assertNotEmpty($manifest['icons'] ?? []);

        foreach ($manifest['icons'] as $icon) {
            $iconFile = public_path(ltrim((string) $icon['src'], '/'));
            $this->assertFileExists($iconFile);
        }
    }

    public function test_otp_login_and_public_home_share_design_system_pwa_and_keep_otp_only_flow(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('manifest.webmanifest', false)
            ->assertSee('amigobicho-design-system.css', false)
            ->assertSee('#163026', false);

        $this->get(route('portal.login'))
            ->assertOk()
            ->assertSee('amigobicho-design-system.css', false)
            ->assertSee('portal.css', false)
            ->assertSee('manifest.webmanifest', false)
            ->assertSee('Fraunces', false)
            ->assertSee('Plus+Jakarta+Sans', false)
            ->assertSee('Pular para o conteúdo principal')
            ->assertSee('id="otp-request-section"', false)
            ->assertSee('id="otp-verify-section"', false)
            ->assertDontSee('type="password"', false);
    }

    public function test_all_modernized_portal_pages_render_with_phase2_design_system_and_mobile_pwa_navigation(): void
    {
        $category = Category::create(['name' => 'Cuidados', 'type' => 'product']);
        Product::create([
            'name' => 'Shampoo Botânico 500ml',
            'sku' => 'SHAMP-BOT-01',
            'category_id' => $category->id,
            'sale_price' => 64.90,
            'stock' => 10,
            'is_active' => true,
            'available_online' => true,
        ]);

        Appointment::create([
            'pet_id' => $this->petA->id,
            'branch_id' => $this->branch->id,
            'type' => 'consultation',
            'date' => today()->addDays(3)->toDateString(),
            'time' => '14:00',
            'status' => 'confirmed',
            'reason' => 'Revisão anual',
        ]);

        Vaccination::create([
            'pet_id' => $this->petA->id,
            'vaccine' => 'V10 Polivalente',
            'date' => today()->subMonths(11)->toDateString(),
            'next_date' => today()->addDays(15)->toDateString(),
            'status' => 'applied',
        ]);

        OnlineOrder::create([
            'order_number' => 'PED-FASE4-001',
            'public_token' => bin2hex(random_bytes(16)),
            'tutor_id' => $this->tutorA->id,
            'pet_id' => $this->petA->id,
            'branch_id' => $this->branch->id,
            'origin' => 'portal',
            'status' => OnlineOrder::STATUS_PREPARING,
            'fulfillment_type' => OnlineOrder::FULFILLMENT_PICKUP,
            'subtotal' => 64.90,
            'delivery_fee' => 0,
            'total' => 64.90,
        ]);

        Invoice::create([
            'branch_id' => $this->branch->id,
            'tutor_id' => $this->tutorA->id,
            'invoice_number' => 'FAT-F4-0001',
            'subtotal' => 120.00,
            'discount' => 0,
            'total' => 120.00,
            'status' => 'pending',
            'due_date' => today()->addDays(5)->toDateString(),
        ]);

        TutorNotification::create([
            'tutor_id' => $this->tutorA->id,
            'category' => TutorNotification::CATEGORY_APPOINTMENT,
            'title' => 'Consulta confirmada',
            'body' => 'Sua consulta para Luna está confirmada.',
        ]);

        $routes = [
            route('portal.dashboard'),
            route('portal.pets.index'),
            route('portal.pets.create'),
            route('portal.pets.show', $this->petA->id),
            route('portal.pets.health', $this->petA->id),
            route('portal.appointments.index'),
            route('portal.appointments.create'),
            route('portal.vaccinations.index'),
            route('portal.exams.index'),
            route('portal.documents.index'),
            route('portal.store.index'),
            route('portal.cart.index'),
            route('portal.orders.index'),
            route('portal.invoices.index'),
            route('portal.notifications.index'),
            route('portal.preferences.edit'),
            route('portal.account.show'),
            route('portal.docs.index'),
        ];

        foreach ($routes as $url) {
            $response = $this->actingAs($this->tutorA, 'tutor')->get($url);
            $response->assertOk();
            $response->assertSee('amigobicho-design-system.css', false);
            $response->assertSee('portal.css', false);
            $response->assertSee('manifest.webmanifest', false);
            $response->assertSee('viewport-fit=cover', false);
            $response->assertSee('portal-bottom-nav', false);
            $response->assertSee('Pular para o conteúdo principal');
        }
    }

    public function test_redesigned_portal_preserves_clinical_privacy_and_cross_tutor_isolation(): void
    {
        PetExamResult::withoutBranch()->create([
            'pet_id' => $this->petA->id,
            'branch_id' => $this->branch->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Exame Privado Interno Luna',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => today()->toDateString(),
            'shared_with_tutor' => false,
        ]);

        PetExamResult::withoutBranch()->create([
            'pet_id' => $this->petA->id,
            'branch_id' => $this->branch->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Hemograma Publicado Luna',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => today()->toDateString(),
            'shared_with_tutor' => true,
        ]);

        PetExamResult::withoutBranch()->create([
            'pet_id' => $this->petB->id,
            'branch_id' => $this->branch->id,
            'origin' => PetExamResult::ORIGIN_EXTERNAL,
            'exam_name' => 'Exame Confidencial Tutor B',
            'category' => PetExamResult::CATEGORY_LABORATORY,
            'exam_date' => today()->toDateString(),
            'shared_with_tutor' => true,
        ]);

        // Tutor A vê apenas o exame publicado da Luna, nunca o privado nem o do Tutor B
        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.dashboard'))
            ->assertOk()
            ->assertSee('Hemograma Publicado Luna')
            ->assertDontSee('Exame Privado Interno Luna')
            ->assertDontSee('Exame Confidencial Tutor B')
            ->assertDontSee('SecretoB');

        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.exams.index'))
            ->assertOk()
            ->assertSee('Hemograma Publicado Luna')
            ->assertDontSee('Exame Privado Interno Luna')
            ->assertDontSee('Exame Confidencial Tutor B');

        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.pets.health', $this->petA->id))
            ->assertOk()
            ->assertSee('Hemograma Publicado Luna')
            ->assertDontSee('Exame Privado Interno Luna');

        // Tutor B não acessa ficha ou saúde do pet de Tutor A
        $this->actingAs($this->tutorB, 'tutor')
            ->get(route('portal.pets.show', $this->petA->id))
            ->assertNotFound();

        $this->actingAs($this->tutorB, 'tutor')
            ->get(route('portal.pets.health', $this->petA->id))
            ->assertNotFound();
    }
}
