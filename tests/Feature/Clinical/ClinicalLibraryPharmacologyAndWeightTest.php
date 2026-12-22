<?php

namespace Tests\Feature\Clinical;

use App\Livewire\DosageCalculator;
use App\Livewire\MedicalRecordForm;
use App\Models\AttendanceTemplate;
use App\Models\Branch;
use App\Models\ClinicalContentRevision;
use App\Models\ClinicalLibraryEntry;
use App\Models\DrugFormulary;
use App\Models\DrugInteraction;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Role as AppRole;
use App\Models\Tutor;
use App\Models\User;
use App\Models\WeightRecord;
use App\Services\DrugInteractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ClinicalLibraryPharmacologyAndWeightTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $vetWithCrmv;
    private User $adminNoCrmv;
    private User $techUser;
    private Pet $pet;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->branch = Branch::factory()->create(['name' => 'Unidade Centro']);

        $superAppRole = AppRole::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Administrador', 'guard_name' => 'web']);
        $vetAppRole = AppRole::firstOrCreate(['slug' => 'veterinario'], ['name' => 'Veterinário', 'guard_name' => 'web']);
        $techAppRole = AppRole::firstOrCreate(['slug' => 'tecnico'], ['name' => 'Técnico', 'guard_name' => 'web']);

        $superRole = Role::find($superAppRole->id);
        $vetRole = Role::find($vetAppRole->id);
        $techRole = Role::find($techAppRole->id);

        $allPerms = [
            'clinical-library.view', 'clinical-library.manage', 'clinical-library.review',
            'clinical-library.approve', 'attendance-templates.manage', 'pharmacology.evaluate',
            'medical-records.view', 'prescriptions.view', 'weight-records.view',
        ];
        foreach ($allPerms as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        $vetRole->givePermissionTo($allPerms);
        $techRole->givePermissionTo(['clinical-library.view', 'pharmacology.evaluate']);

        $this->vetWithCrmv = User::factory()->create([
            'name' => 'Dra. Joelma RT',
            'branch_id' => $this->branch->id,
            'role_id' => $vetAppRole->id,
            'is_veterinarian' => true,
            'crmv' => 'CRMV-PR 12345',
            'is_active' => true,
        ]);
        $this->vetWithCrmv->assignRole($vetRole);

        $this->adminNoCrmv = User::factory()->create([
            'name' => 'Admin Sem CRMV',
            'branch_id' => $this->branch->id,
            'role_id' => $superAppRole->id,
            'crmv' => null,
            'is_active' => true,
        ]);
        $this->adminNoCrmv->assignRole($superRole);

        $this->techUser = User::factory()->create([
            'name' => 'Técnico Auxiliar',
            'branch_id' => $this->branch->id,
            'role_id' => $techAppRole->id,
            'crmv' => null,
            'is_active' => true,
        ]);
        $this->techUser->assignRole($techRole);

        $tutor = Tutor::factory()->create(['name' => 'Maria Tutora']);
        $this->pet = Pet::factory()->create([
            'name' => 'Bolinha',
            'species' => 'Cão',
            'is_active' => true,
        ]);
        $this->pet->tutors()->attach($tutor->id, ['is_primary' => true]);
    }

    public function test_editorial_governance_workflow_crmv_approval_versioning_and_immutable_revisions(): void
    {
        // 1. Create entry -> draft v1 + revision 1
        $resp = $this->actingAs($this->vetWithCrmv)
            ->postJson(route('clinical-library.entries.store'), [
                'title' => 'Dermatite Atópica Canina',
                'species' => 'Cão',
                'specialty' => 'Dermatologia',
                'clinical_signs' => 'Prurido intenso, eritema interdigital e otite recorrente.',
                'suggested_exams' => 'Citologia cutânea, raspado de pele.',
                'treatment_guidelines' => 'Controle de ectoparasitas, terapia tópica e imunomodulação.',
                'bibliographic_source' => 'ICADA Guidelines 2023',
            ])
            ->assertCreated();

        $entryId = $resp->json('entry.id');
        $entry = ClinicalLibraryEntry::findOrFail($entryId);
        $this->assertEquals('draft', $entry->editorial_status);
        $this->assertEquals(1, $entry->version);
        $this->assertCount(1, $entry->revisions);

        // Draft entry does NOT appear in approved quick-search
        $this->actingAs($this->vetWithCrmv)
            ->getJson(route('clinical-library.search', ['q' => 'Dermatite']))
            ->assertOk()
            ->assertJsonCount(0, 'entries');

        // 2. Submit for review
        $this->actingAs($this->vetWithCrmv)
            ->postJson(route('clinical-library.governance.review', ['library', $entry->id]))
            ->assertOk()
            ->assertJsonPath('editorial_status', 'in_review');

        // 3. Tech user without clinical-library.approve gets 403
        $this->actingAs($this->techUser)
            ->postJson(route('clinical-library.governance.approve', ['library', $entry->id]))
            ->assertForbidden();

        // 4. Super-admin WITHOUT CRMV gets 422 validation error (CRMV mandatory!)
        $this->actingAs($this->adminNoCrmv)
            ->postJson(route('clinical-library.governance.approve', ['library', $entry->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['crmv']);

        // 5. Vet WITH CRMV approves -> approved + appears in quick search
        $this->actingAs($this->vetWithCrmv)
            ->postJson(route('clinical-library.governance.approve', ['library', $entry->id]))
            ->assertOk()
            ->assertJsonPath('editorial_status', 'approved')
            ->assertJsonPath('approved_by', $this->vetWithCrmv->id);

        $this->actingAs($this->vetWithCrmv)
            ->getJson(route('clinical-library.search', ['q' => 'Dermatite']))
            ->assertOk()
            ->assertJsonCount(1, 'entries');

        // 6. Editing bumps version -> v2 & resets status to draft until re-approved
        $this->actingAs($this->vetWithCrmv)
            ->putJson(route('clinical-library.entries.update', $entry), [
                'title' => 'Dermatite Atópica Canina (Atualizado)',
                'species' => 'Cão',
                'specialty' => 'Dermatologia',
                'bibliographic_source' => 'ICADA Guidelines 2024',
                'change_summary' => 'Atualização de protocolo tópico.',
            ])
            ->assertOk()
            ->assertJsonPath('entry.version', 2)
            ->assertJsonPath('entry.editorial_status', 'draft');

        // 7. Revisions are immutable (cannot update or delete)
        $rev = ClinicalContentRevision::where('revisable_id', $entry->id)->firstOrFail();
        $this->expectException(\LogicException::class);
        $rev->update(['change_summary' => 'Adulteração']);
    }

    public function test_soap_template_integration_weight_sync_and_structured_prescription_preservation_in_medical_record(): void
    {
        $template = AttendanceTemplate::create([
            'name' => 'Consulta Clínica SOAP Padrão',
            'specialty' => 'Clínica Geral',
            'appointment_type' => 'consulta',
            'subjective_template' => 'Queixa principal, apetite, ingestão hídrica, vômito/diarreia.',
            'objective_template' => 'Mucosas, TPC, linfonodos, ausculta cardiopulmonar.',
            'assessment_template' => 'Lista de problemas e diagnósticos diferenciais.',
            'plan_template' => 'Exames complementares, prescrição e retorno.',
            'editorial_status' => 'approved',
            'approved_by' => $this->vetWithCrmv->id,
            'approved_at' => now(),
            'is_active' => true,
        ]);

        ClinicalLibraryEntry::create([
            'title' => 'Otite Externa Canina',
            'slug' => 'otite-externa-canina',
            'species' => 'Cão',
            'specialty' => 'Dermatologia',
            'clinical_signs' => 'Meneios cefálicos e secreção auricular.',
            'bibliographic_source' => 'WSAVA 2024',
            'editorial_status' => 'approved',
            'approved_by' => $this->vetWithCrmv->id,
            'approved_at' => now(),
            'is_active' => true,
        ]);

        // 1. Create MedicalRecord via Livewire: apply SOAP template + search library + vital_signs.weight
        $this->actingAs($this->vetWithCrmv);

        Livewire::test(MedicalRecordForm::class, ['petId' => $this->pet->id])
            ->set('vet_id', $this->vetWithCrmv->id)
            ->set('selectedTemplateId', $template->id)
            ->call('applyAttendanceTemplate')
            ->assertSet('anamnesis', $template->subjective_template)
            ->assertSet('physical_exam', $template->objective_template)
            ->set('libraryQuery', 'Otite')
            ->call('searchClinicalLibrary')
            ->assertCount('libraryResults', 1)
            ->set('vital_signs.weight', '14.5')
            ->call('save')
            ->assertHasNoErrors();

        $record = MedicalRecord::latest('id')->firstOrFail();

        // Weight automatically synced to weight_records linked to medical_record_id
        $this->assertDatabaseHas('weight_records', [
            'pet_id' => $this->pet->id,
            'medical_record_id' => $record->id,
            'weight' => 14.50,
            'context' => 'consulta',
        ]);

        // 2. Attach a structured Prescription with PrescriptionItem + digital signature
        $structuredRx = Prescription::create([
            'medical_record_id' => $record->id,
            'pet_id' => $this->pet->id,
            'vet_id' => $this->vetWithCrmv->id,
            'prescription_date' => today()->toDateString(),
            'prescription_type' => 'simple',
            'medication' => 'Amoxicilina + Clavulanato',
            'dosage' => '250 mg',
            'frequency' => 'q12h',
            'duration' => '7 dias',
            'digital_signature' => 'hash-assinatura-valida',
        ]);
        $rxItem = PrescriptionItem::create([
            'prescription_id' => $structuredRx->id,
            'medication_name' => 'Amoxicilina + Clavulanato',
            'dose' => '250',
            'unit' => 'mg',
            'route' => 'Oral (VO)',
            'frequency' => 'q12h',
            'duration' => '7 dias',
        ]);

        // 3. Edit and re-save MedicalRecord via MedicalRecordForm -> MUST preserve structured prescription & item!
        Livewire::test(MedicalRecordForm::class, ['recordId' => $record->id])
            ->set('notes', 'Evolução atualizada sem perder receita estruturada.')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('prescriptions', ['id' => $structuredRx->id]);
        $this->assertDatabaseHas('prescription_items', ['id' => $rxItem->id]);
    }

    public function test_pharmacology_interactions_case_insensitive_overdose_alerts_and_no_human_fallback(): void
    {
        $meloxicam = DrugFormulary::create([
            'drug' => 'Meloxicam',
            'species' => 'Cão',
            'dosage_mg_kg' => 0.10,
            'min_dosage_mg_kg' => 0.10,
            'max_dosage_mg_kg' => 0.20,
            'dose_unit' => 'mg/kg',
            'max_dose' => 3.00,
            'route' => 'Oral (VO)',
            'frequency' => 'q24h',
            'default_duration' => '5 dias',
            'contraindications' => 'Insuficiência renal aguda ou úlcera gástrica.',
            'bibliographic_source' => "Plumb's Veterinary Drug Handbook",
            'editorial_status' => 'approved',
            'is_active' => true,
        ]);

        DrugFormulary::create([
            'drug' => 'Prednisona',
            'species' => 'Cão',
            'dosage_mg_kg' => 0.50,
            'dose_unit' => 'mg/kg',
            'route' => 'Oral (VO)',
            'editorial_status' => 'draft', // intentionally draft to verify warning
            'is_active' => true,
        ]);

        DrugInteraction::create([
            'drug_a' => 'Meloxicam',
            'drug_b' => 'Prednisona',
            'severity' => 'contraindicated',
            'description' => 'Risco severo de ulceração e perfuração gastrointestinal.',
            'management' => 'Evitar associação de AINE com corticoide; respeitar washout.',
            'source' => "Plumb's",
            'is_active' => true,
        ]);

        // Case-insensitive DrugInteractionService::between() on SQLite & MySQL
        $pair = app(DrugInteractionService::class)->between('meloxicam', 'PREDNISONA');
        $this->assertNotNull($pair);
        $this->assertEquals('contraindicated', $pair->severity);

        // Real-time evaluation endpoint: interaction + overdose + draft warning + unknown drug (no invented dose)
        $eval = $this->actingAs($this->vetWithCrmv)
            ->postJson(route('pharmacology.evaluate'), [
                'species' => 'Cão',
                'weight_kg' => 10,
                'items' => [
                    ['name' => 'Meloxicam', 'drug_formulary_id' => $meloxicam->id, 'dose_mg' => 5.0], // exceeds max_dose 3.0
                    ['name' => 'Prednisona'],
                    ['name' => 'FarmacoInexistenteXYZ'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('has_critical_alerts', true)
            ->assertJsonCount(1, 'interactions')
            ->assertJsonPath('items.2.matched_formulary', false);

        $alertCodes = collect($eval->json('alerts'))->pluck('code')->all();
        $this->assertContains('overdose_max_absolute', $alertCodes);
        $this->assertContains('contraindication', $alertCodes);
        $this->assertContains('editorial_not_approved', $alertCodes);

        // Species mismatch (Cão drug used for Gato -> blocked, never extrapolated!)
        $mismatch = $this->actingAs($this->vetWithCrmv)
            ->postJson(route('pharmacology.evaluate'), [
                'species' => 'Gato',
                'weight_kg' => 4,
                'items' => [
                    ['name' => 'Meloxicam', 'drug_formulary_id' => $meloxicam->id],
                ],
            ])
            ->assertOk();
        $this->assertContains('species_mismatch', collect($mismatch->json('alerts'))->pluck('code')->all());

        // Livewire DosageCalculator calculates reactively
        Livewire::actingAs($this->vetWithCrmv)
            ->test(DosageCalculator::class)
            ->set('species', 'Cão')
            ->set('selectedDrugId', $meloxicam->id)
            ->set('weightKg', 40) // 40 * 0.1 = 4mg > max_dose 3mg -> capped
            ->call('calculate')
            ->assertSet('result.calculated_dose_mg', 3.0)
            ->assertSet('result.max_dose_exceeded', true);
    }

    public function test_weight_tracking_calculates_variation_alerts_chart_data_and_renders_all_etapa6_views(): void
    {
        // 1st weight: 20.0 kg
        $this->actingAs($this->vetWithCrmv)
            ->postJson(route('weight-records.store'), [
                'pet_id' => $this->pet->id,
                'weight' => 20.0,
                'measurement_date' => today()->subDays(30)->toDateString(),
                'context' => 'consulta',
            ])
            ->assertCreated()
            ->assertJsonPath('record.alert_level', 'normal');

        // 2nd weight: 17.0 kg (-3.0 kg / -15.0% -> alert!)
        $this->actingAs($this->vetWithCrmv)
            ->postJson(route('weight-records.store'), [
                'pet_id' => $this->pet->id,
                'weight' => 17.0,
                'measurement_date' => today()->toDateString(),
                'context' => 'triagem',
            ])
            ->assertCreated()
            ->assertJsonPath('record.variation_kg', '-3.000')
            ->assertJsonPath('record.variation_percent', '-15.00')
            ->assertJsonPath('record.alert_level', 'alert');

        // Chart data endpoint returns full summary & series
        $this->actingAs($this->vetWithCrmv)
            ->getJson(route('weight-records.chart', $this->pet))
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('alert_level', 'alert')
            ->assertJsonCount(2, 'series');

        // All Etapa 6 views render 200 OK
        $this->actingAs($this->vetWithCrmv)->get(route('clinical-library.index', ['tab' => 'library']))->assertOk()->assertSee('Biblioteca Clínica');
        $this->actingAs($this->vetWithCrmv)->get(route('clinical-library.index', ['tab' => 'templates']))->assertOk()->assertSee('Modelos SOAP');
        $this->actingAs($this->vetWithCrmv)->get(route('clinical-library.index', ['tab' => 'pharmacology']))->assertOk()->assertSee('Calculadora Posológica Veterinária');
        $this->actingAs($this->vetWithCrmv)->get(route('clinical-library.index', ['tab' => 'governance']))->assertOk()->assertSee('Histórico Imutável de Revisões');
        $this->actingAs($this->vetWithCrmv)->get(route('weight-records.index', ['pet_id' => $this->pet->id]))->assertOk()->assertSee('weightChart');
        $this->actingAs($this->vetWithCrmv)->get(route('prescriptions.create'))->assertOk()->assertSee('Verificar Interações e Posologia');
    }
}
