<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\PetExamResult;
use App\Models\Tutor;
use App\Models\User;
use App\Services\Portal\TutorSessionService;
use App\Support\SchemaCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase7FinalValidationTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $vet;
    protected Tutor $tutor;
    protected Pet $pet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Clínica Matriz Phase 7',
            'slug' => 'matriz-phase7',
            'phone' => '(44) 3528-0000',
            'city' => 'Assis Chateaubriand',
            'state' => 'PR',
            'is_active' => true,
            'is_main' => true,
        ]);

        $this->vet = User::factory()->create([
            'is_veterinarian' => true,
            'branch_id' => $this->branch->id,
        ]);

        $this->tutor = Tutor::create([
            'name' => 'Mariana Homologação',
            'phone' => '(44) 99777-1122',
            'email' => 'mariana.p7@example.com',
            'created_at_branch_id' => $this->branch->id,
        ]);

        $this->pet = Pet::create([
            'name' => 'BentoHomolog',
            'species' => 'canine',
            'breed' => 'Vira-lata',
            'gender' => 'male',
            'is_active' => true,
        ]);
        $this->tutor->pets()->attach($this->pet->id, [
            'is_primary' => true,
            'relationship' => 'owner',
            'can_edit' => true,
        ]);
    }

    protected function actingAsTutor(): self
    {
        $session = app(TutorSessionService::class)->issue(
            $this->tutor,
            Request::create('/portal/login', 'POST')
        );

        return $this->withCookie($session['cookie']->getName(), $session['plain_token']);
    }

    public function test_portal_invoices_medical_records_and_exams_lists_are_paginated(): void
    {
        for ($i = 1; $i <= 22; $i++) {
            Invoice::create([
                'invoice_number' => sprintf('FAT-P7-%03d', $i),
                'tutor_id' => $this->tutor->id,
                'pet_id' => $this->pet->id,
                'subtotal' => 100.00,
                'discount' => 0,
                'total' => 100.00,
                'status' => 'pending',
                'origin' => 'manual',
                'due_date' => now()->addDays(5)->toDateString(),
                'user_id' => $this->vet->id,
                'branch_id' => $this->branch->id,
            ]);

            MedicalRecord::create([
                'version' => 1,
                'pet_id' => $this->pet->id,
                'user_id' => $this->vet->id,
                'date' => now()->subDays($i)->toDateString(),
                'time' => '10:00',
                'type' => 'consultation',
                'chief_complaint' => 'Revisão clínica #' . $i,
                'branch_id' => $this->branch->id,
                'shared_with_tutor' => true,
                'shared_at' => now(),
                'shared_by' => $this->vet->id,
            ]);
        }

        for ($i = 1; $i <= 17; $i++) {
            PetExamResult::create([
                'pet_id' => $this->pet->id,
                'branch_id' => $this->branch->id,
                'uploaded_by' => $this->vet->id,
                'origin' => PetExamResult::ORIGIN_INTERNAL,
                'exam_name' => 'Exame Laboratorial #' . $i,
                'category' => PetExamResult::CATEGORY_LABORATORY,
                'exam_date' => now()->subDays($i)->toDateString(),
                'shared_with_tutor' => true,
                'shared_at' => now(),
                'shared_by' => $this->vet->id,
            ]);
        }

        $client = $this->actingAsTutor();

        $invoicesResp = $client->get('/portal/invoices?page=2');
        $invoicesResp->assertOk();
        $invoices = $invoicesResp->viewData('invoices');
        $this->assertSame(20, $invoices->perPage());
        $this->assertSame(22, $invoices->total());
        $this->assertCount(2, $invoices);

        $recordsResp = $client->get('/portal/medical-records?page=2');
        $recordsResp->assertOk();
        $records = $recordsResp->viewData('records');
        $this->assertSame(20, $records->perPage());
        $this->assertSame(22, $records->total());
        $this->assertCount(2, $records);

        $examsResp = $client->get('/portal/exams?page=2');
        $examsResp->assertOk();
        $exams = $examsResp->viewData('examResults');
        $this->assertSame(15, $exams->perPage());
        $this->assertSame(17, $exams->total());
        $this->assertCount(2, $exams);
    }

    public function test_online_store_identify_view_renders_wcag_accessible_phone_controls(): void
    {
        $response = $this->get('/loja/identificar');
        $response->assertOk();
        $response->assertSee('autocomplete="tel"', false);
        $response->assertSee('for="phone"', false);
        $response->assertSee('for="pet_or_name"', false);
        $response->assertSee('--ab-muted: #4b5563', false);
    }

    public function test_schema_cache_avoids_repeat_database_schema_queries_after_warm_lookup(): void
    {
        SchemaCache::flush();

        // Warm call populates in-memory cache
        $this->assertTrue(SchemaCache::hasColumn('tutors', 'phone_normalized'));
        $this->assertTrue(SchemaCache::hasTable('audit_logs'));
        $this->assertTrue(SchemaCache::hasColumn('prescriptions', 'shared_with_tutor'));

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->assertTrue(SchemaCache::hasColumn('tutors', 'phone_normalized'));
        $this->assertTrue(SchemaCache::hasTable('audit_logs'));
        $this->assertTrue(SchemaCache::hasColumn('prescriptions', 'shared_with_tutor'));

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'Subsequent SchemaCache lookups must hit in-memory cache with zero SQL queries.');
    }

    public function test_public_home_and_pwa_script_include_phase7_reflow_and_no_spurious_reload_guard(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('href="' . route('login') . '"', false)
            ->assertSee('Área da Equipe')
            ->assertDontSee('farmácia confiável');

        $this->get(route('public.contact'))
            ->assertOk()
            ->assertSee('contact-panel-card', false);

        $pwaJs = (string) file_get_contents(public_path('js/pwa.js'));
        $this->assertStringContainsString('hadControllerAtBoot', $pwaJs);
        $this->assertStringContainsString('updateRequestedByUser', $pwaJs);
    }
}
