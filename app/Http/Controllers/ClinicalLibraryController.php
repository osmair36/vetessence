<?php

namespace App\Http\Controllers;

use App\Models\AttendanceTemplate;
use App\Models\ClinicalContentRevision;
use App\Models\ClinicalLibraryEntry;
use App\Models\DrugFormulary;
use App\Models\DrugInteraction;
use App\Services\Clinical\ClinicalGovernanceService;
use App\Services\Clinical\PharmacologyService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ClinicalLibraryController extends Controller
{
    public function __construct(
        private readonly ClinicalGovernanceService $governance,
        private readonly PharmacologyService $pharmacology,
    ) {
        $this->middleware('can:clinical-library.view')->only(['index', 'search']);
        $this->middleware('can:clinical-library.manage')->only(['storeEntry', 'updateEntry', 'storeDrug']);
        $this->middleware('can:attendance-templates.manage')->only(['storeTemplate']);
        $this->middleware('can:clinical-library.review')->only(['submitReview', 'transitionStatus']);
        $this->middleware('can:clinical-library.approve')->only(['approve']);
        $this->middleware('can:pharmacology.evaluate')->only(['evaluatePrescription']);
    }

    public function index(Request $request)
    {
        $tab = $request->query('tab', 'library');
        $search = trim((string) $request->query('q', ''));
        $species = trim((string) $request->query('species', ''));
        $specialty = trim((string) $request->query('specialty', ''));
        $statusFilter = trim((string) $request->query('editorial_status', ''));

        $entries = ClinicalLibraryEntry::with(['technicalResponsible:id,name,crmv', 'approver:id,name,crmv', 'revisions.author:id,name'])
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(fn ($s) => $s->where('title', 'like', $like)
                    ->orWhere('clinical_signs', 'like', $like)
                    ->orWhere('protocols', 'like', $like)
                    ->orWhere('pathology_category', 'like', $like));
            })
            ->when($species !== '', fn ($q) => $q->where('species', 'like', '%' . $species . '%'))
            ->when($specialty !== '', fn ($q) => $q->where('specialty', 'like', '%' . $specialty . '%'))
            ->when($statusFilter !== '', fn ($q) => $q->where('editorial_status', $statusFilter))
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get();

        $templates = AttendanceTemplate::with(['approver:id,name,crmv', 'revisions.author:id,name'])
            ->when($statusFilter !== '', fn ($q) => $q->where('editorial_status', $statusFilter))
            ->orderBy('specialty')
            ->orderBy('name')
            ->get();

        $drugs = DrugFormulary::with(['approver:id,name,crmv'])
            ->when($search !== '', fn ($q) => $q->where('drug', 'like', '%' . $search . '%'))
            ->when($species !== '', fn ($q) => $q->whereRaw('LOWER(species) = ?', [mb_strtolower($species)]))
            ->orderBy('drug')
            ->orderBy('species')
            ->limit(150)
            ->get();

        $interactionsCount = DrugInteraction::active()->count();

        $recentRevisions = ClinicalContentRevision::with('author:id,name,crmv')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $pendingReviewCount = ClinicalLibraryEntry::whereIn('editorial_status', ['draft', 'in_review'])->count()
            + AttendanceTemplate::whereIn('editorial_status', ['draft', 'in_review'])->count()
            + DrugFormulary::whereIn('editorial_status', ['draft', 'in_review'])->count();

        return view('clinical-library.index', compact(
            'tab',
            'search',
            'species',
            'specialty',
            'statusFilter',
            'entries',
            'templates',
            'drugs',
            'interactionsCount',
            'recentRevisions',
            'pendingReviewCount'
        ));
    }

    /**
     * Pesquisa rápida (JSON) integrada ao Prontuário / Prescrição.
     */
    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $species = trim((string) $request->query('species', ''));

        $entries = ClinicalLibraryEntry::approved()
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . $q . '%';
                $query->where(fn ($s) => $s->where('title', 'like', $like)
                    ->orWhere('clinical_signs', 'like', $like)
                    ->orWhere('specialty', 'like', $like)
                    ->orWhere('treatment_guidelines', 'like', $like));
            })
            ->when($species !== '', fn ($query) => $query->where('species', 'like', '%' . $species . '%'))
            ->orderBy('title')
            ->limit(15)
            ->get(['id', 'title', 'species', 'specialty', 'clinical_signs', 'suggested_exams', 'protocols', 'treatment_guidelines', 'tutor_guidance', 'bibliographic_source', 'version']);

        return response()->json(['entries' => $entries]);
    }

    public function storeEntry(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:180',
            'species' => 'required|string|max:60',
            'specialty' => 'required|string|max:80',
            'pathology_category' => 'nullable|string|max:80',
            'clinical_signs' => 'nullable|string',
            'suggested_exams' => 'nullable|string',
            'protocols' => 'nullable|string',
            'treatment_guidelines' => 'nullable|string',
            'tutor_guidance' => 'nullable|string',
            'bibliographic_source' => 'required|string|max:255',
        ]);

        $baseSlug = Str::slug($validated['title']);
        $slug = $baseSlug;
        $counter = 1;
        while (ClinicalLibraryEntry::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . (++$counter);
        }

        $entry = ClinicalLibraryEntry::create(array_merge($validated, [
            'slug' => $slug,
            'editorial_status' => ClinicalLibraryEntry::STATUS_DRAFT,
            'version' => 1,
            'created_by' => auth()->id(),
            'is_active' => true,
        ]));

        $this->governance->recordRevision($entry, auth()->user(), 'Criação inicial em rascunho.');

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'entry' => $entry], 201);
        }

        return redirect()->route('clinical-library.index', ['tab' => 'library'])
            ->with('success', "Conteúdo \"{$entry->title}\" criado em rascunho (v1). Submeta para revisão e aprovação técnica (CRMV).");
    }

    public function updateEntry(Request $request, ClinicalLibraryEntry $entry)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:180',
            'species' => 'required|string|max:60',
            'specialty' => 'required|string|max:80',
            'pathology_category' => 'nullable|string|max:80',
            'clinical_signs' => 'nullable|string',
            'suggested_exams' => 'nullable|string',
            'protocols' => 'nullable|string',
            'treatment_guidelines' => 'nullable|string',
            'tutor_guidance' => 'nullable|string',
            'bibliographic_source' => 'required|string|max:255',
            'change_summary' => 'required|string|max:500',
        ]);

        $summary = $validated['change_summary'];
        unset($validated['change_summary']);

        $updated = $this->governance->updateContent($entry, $validated, auth()->user(), $summary);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'entry' => $updated]);
        }

        return redirect()->route('clinical-library.index', ['tab' => 'library'])
            ->with('success', "Conteúdo atualizado para versão v{$updated->version} (retornou para rascunho até nova aprovação).");
    }

    public function storeTemplate(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:160',
            'specialty' => 'required|string|max:80',
            'appointment_type' => 'required|string|max:40',
            'species' => 'nullable|string|max:60',
            'subjective_template' => 'nullable|string',
            'objective_template' => 'nullable|string',
            'assessment_template' => 'nullable|string',
            'plan_template' => 'nullable|string',
            'bibliographic_source' => 'nullable|string|max:255',
        ]);

        $template = AttendanceTemplate::create(array_merge($validated, [
            'editorial_status' => ClinicalLibraryEntry::STATUS_DRAFT,
            'version' => 1,
            'created_by' => auth()->id(),
            'is_active' => true,
        ]));

        $this->governance->recordRevision($template, auth()->user(), 'Modelo SOAP criado em rascunho.');

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'template' => $template], 201);
        }

        return redirect()->route('clinical-library.index', ['tab' => 'templates'])
            ->with('success', "Modelo SOAP \"{$template->name}\" criado em rascunho.");
    }

    public function storeDrug(Request $request)
    {
        $validated = $request->validate([
            'drug' => 'required|string|max:150',
            'species' => 'required|string|max:60',
            'dosage_mg_kg' => 'required|numeric|gt:0',
            'min_dosage_mg_kg' => 'nullable|numeric|gt:0',
            'max_dosage_mg_kg' => 'nullable|numeric|gte:dosage_mg_kg',
            'dose_unit' => 'required|string|max:30',
            'max_dose' => 'nullable|numeric|gt:0',
            'route' => 'required|string|max:60',
            'frequency' => 'nullable|string|max:100',
            'default_duration' => 'nullable|string|max:100',
            'contraindications' => 'nullable|string',
            'species_warnings' => 'nullable|string',
            'bibliographic_source' => 'required|string|max:255',
            'notes' => 'nullable|string',
        ]);

        $drug = DrugFormulary::create(array_merge($validated, [
            'editorial_status' => ClinicalLibraryEntry::STATUS_DRAFT,
            'version' => 1,
            'is_active' => true,
        ]));

        $this->governance->recordRevision($drug, auth()->user(), 'Entrada farmacológica criada em rascunho.');

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'drug' => $drug], 201);
        }

        return redirect()->route('clinical-library.index', ['tab' => 'pharmacology'])
            ->with('success', "Fármaco \"{$drug->drug}\" ({$drug->species}) cadastrado em rascunho.");
    }

    public function submitReview(Request $request, string $type, int $id)
    {
        $model = $this->governance->resolveModel($type, $id);
        $updated = $this->governance->submitForReview($model, auth()->user(), $request->input('summary'));

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'editorial_status' => $updated->editorial_status]);
        }

        return back()->with('success', 'Conteúdo enviado para revisão técnica.');
    }

    public function approve(Request $request, string $type, int $id)
    {
        $model = $this->governance->resolveModel($type, $id);
        $updated = $this->governance->approve($model, auth()->user(), $request->input('summary'));

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'editorial_status' => $updated->editorial_status,
                'approved_by' => $updated->approved_by,
            ]);
        }

        return back()->with('success', 'Conteúdo clínico aprovado oficialmente com registro de RT/CRMV.');
    }

    public function transitionStatus(Request $request, string $type, int $id)
    {
        $validated = $request->validate([
            'editorial_status' => 'required|in:draft,in_review,outdated,archived',
            'reason' => 'required|string|max:400',
        ]);

        $model = $this->governance->resolveModel($type, $id);
        $updated = $this->governance->transitionStatus($model, $validated['editorial_status'], auth()->user(), $validated['reason']);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'editorial_status' => $updated->editorial_status]);
        }

        return back()->with('success', 'Status editorial atualizado com registro no histórico imutável.');
    }

    /**
     * Avalia interações medicamentosas, faixa posológica veterinária, dose máxima e contraindicações em tempo real.
     */
    public function evaluatePrescription(Request $request)
    {
        $validated = $request->validate([
            'species' => 'nullable|string|max:60',
            'weight_kg' => 'nullable|numeric|gt:0|max:500',
            'items' => 'required|array|min:1',
            'items.*.name' => 'nullable|string|max:255',
            'items.*.medication_name' => 'nullable|string|max:255',
            'items.*.drug_formulary_id' => 'nullable|integer',
            'items.*.dose_mg' => 'nullable|numeric|gte:0',
        ]);

        $result = $this->pharmacology->evaluatePrescription(
            $validated['items'],
            $validated['species'] ?? null,
            isset($validated['weight_kg']) ? (float) $validated['weight_kg'] : null
        );

        return response()->json($result);
    }
}
