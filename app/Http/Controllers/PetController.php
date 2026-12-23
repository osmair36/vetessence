<?php

namespace App\Http\Controllers;

use App\Models\Pet;
use App\Models\Tutor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PetController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:pets');
    }

    public function index(Request $request)
    {
        $query = Pet::with('tutors', 'breedRelation');

        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                  ->orWhere('breed', 'like', "%{$request->search}%");
            });
        }

        if ($request->species) {
            $query->where('species', $request->species);
        }

        if ($request->input('status') === 'active') {
            $query->where('is_active', true);
        } elseif ($request->input('status') === 'inactive') {
            $query->where('is_active', false);
        }

        if ($request->portal_review_status === Pet::PORTAL_REVIEW_PENDING) {
            $query->where('portal_review_status', Pet::PORTAL_REVIEW_PENDING);
        }

        $pendingPortalCount = Pet::where('portal_review_status', Pet::PORTAL_REVIEW_PENDING)->count();

        $pets = $query->orderByRaw("CASE WHEN portal_review_status = 'pending_review' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->paginate(20);

        return view('pets.index', compact('pets', 'pendingPortalCount'));
    }

    public function create()
    {
        return view('pets.create');
    }

    public function store(Request $request)
    {
        if ($request->filled('weight') && is_string($request->input('weight'))) {
            $request->merge(['weight' => str_replace(',', '.', trim($request->input('weight')))]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'species' => 'required|in:' . implode(',', array_keys(config('species'))),
            'breed' => 'nullable|string|max:100',
            'gender' => 'required|in:male,female',
            'birth_date' => 'nullable|date',
            'weight' => 'nullable|numeric|min:0|max:999.999',
            'color' => 'nullable|string|max:50',
            'microchip' => 'nullable|string|max:50',
            'size' => 'nullable|in:small,medium,large,giant',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,gif|max:2048',
            'tutor_id' => 'required|exists:tutors,id',
            'is_primary' => 'boolean',
        ]);

        DB::beginTransaction();
        try {
            $pet = Pet::create($validated);
            
            if ($request->hasFile('photo')) {
                $pet->savePhoto($request->file('photo'), 'pets');
            }
            
            $pet->tutors()->attach($validated['tutor_id'], [
                'is_primary' => $request->boolean('is_primary', true),
                'relationship' => 'proprietário',
            ]);

            DB::commit();
            return redirect()->route('pets.index')->with('success', 'Pet cadastrado com sucesso!');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Erro ao cadastrar pet.')->withInput();
        }
    }

    public function show(Request $request, Pet $pet)
    {
        $pet->load([
            'tutors',
            'appointments',
            'medicalRecords',
            'vaccinations',
            'parasiteControls',
            'laboratoryOrders.tests',
            'laboratoryOrders.vet',
            'laboratoryOrders.examResult.currentAttachments.uploader',
            'imagingExams.vet',
            'imagingExams.examResult.currentAttachments.uploader',
            'exams.vet',
            'exams.examResult.currentAttachments.uploader',
            'healthCertificates' => fn($q) => $q->with('issuerVet')->orderByDesc('issue_date')->orderByDesc('id'),
            'weightRecords',
            'deathRecords',
            'birthdayReminders' => fn($q) => $q->with('sentByUser')->orderByDesc('id'),
        ]);

        // Consulta filtrável, ordenável e paginada dos resultados/anexos de exames do paciente
        $examResults = collect();
        $examResultsTotal = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('pet_exam_results')) {
            $erQuery = \App\Models\PetExamResult::with([
                'currentAttachments.uploader',
                'requestingVet',
                'creator',
                'examable',
            ])->where('pet_id', $pet->id);

            if ($request->filled('exam_search')) {
                $term = trim((string) $request->input('exam_search'));
                $erQuery->where(function ($q) use ($term) {
                    $q->where('exam_name', 'like', "%{$term}%")
                      ->orWhere('laboratory_name', 'like', "%{$term}%")
                      ->orWhere('notes', 'like', "%{$term}%")
                      ->orWhereHas('currentAttachments', fn ($aq) => $aq->where('original_name', 'like', "%{$term}%"));
                });
            }

            if ($request->filled('exam_category') && array_key_exists($request->input('exam_category'), \App\Models\PetExamResult::CATEGORIES)) {
                $erQuery->where('category', $request->input('exam_category'));
            }

            if ($request->filled('exam_from')) {
                $erQuery->whereDate('exam_date', '>=', $request->input('exam_from'));
            }

            if ($request->filled('exam_to')) {
                $erQuery->whereDate('exam_date', '<=', $request->input('exam_to'));
            }

            if ($request->input('exam_has_pdf') === '1') {
                $erQuery->whereHas('currentAttachments');
            } elseif ($request->input('exam_has_pdf') === '0') {
                $erQuery->whereDoesntHave('currentAttachments');
            }

            $sortDir = $request->input('exam_sort') === 'asc' ? 'asc' : 'desc';
            $erQuery->orderBy('exam_date', $sortDir)->orderBy('id', $sortDir);

            $examResults = $erQuery->paginate(10, ['*'], 'exam_page')->withQueryString();
            $examResultsTotal = \App\Models\PetExamResult::where('pet_id', $pet->id)->count();
        }

        $veterinarians = \App\Models\User::where('is_active', true)
            ->where(fn ($q) => $q->whereHas('role', fn ($rq) => $rq->where('slug', 'veterinario'))->orWhere('is_veterinarian', true))
            ->orderBy('name')
            ->get();

        $examSubmissionToken = (string) \Illuminate\Support\Str::uuid();

        return view('pets.show', compact(
            'pet',
            'examResults',
            'examResultsTotal',
            'veterinarians',
            'examSubmissionToken'
        ));
    }

    public function print(Pet $pet)
    {
        $pet->load([
            'tutors.user',
            'weightRecords' => fn($q) => $q->latest('measurement_date')->take(10),
            'vaccinations' => fn($q) => $q->with('vet')->orderByRaw('COALESCE(date, scheduled_date) DESC'),
            'parasiteControls' => fn($q) => $q->latest('application_date'),
            'medicalRecords.veterinarian',
            'exams' => fn($q) => $q->latest()->take(10),
            'surgeries' => fn($q) => $q->latest('scheduled_date')->take(5),
            'hospitalizations' => fn($q) => $q->latest('admission_date')->take(5),
        ]);

        return view('pets.print', [
            'pet' => $pet,
            'title' => 'Ficha Cadastral e Clínica do Paciente',
            'subtitle' => 'Paciente: ' . $pet->name . ' | Espécie: ' . ($pet->species ?? '-') . ' | Raça: ' . ($pet->breed ?? 'SRD'),
            'pdfUrl' => route('pets.pdf', $pet),
        ]);
    }

    public function pdf(Pet $pet)
    {
        $pet->load([
            'tutors.user',
            'weightRecords' => fn($q) => $q->latest('measurement_date')->take(10),
            'vaccinations' => fn($q) => $q->with('vet')->orderByRaw('COALESCE(date, scheduled_date) DESC'),
            'parasiteControls' => fn($q) => $q->latest('application_date'),
            'medicalRecords.veterinarian',
            'exams' => fn($q) => $q->latest()->take(10),
            'surgeries' => fn($q) => $q->latest('scheduled_date')->take(5),
            'hospitalizations' => fn($q) => $q->latest('admission_date')->take(5),
        ]);

        $filename = 'ficha-animal-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '-', $pet->name)) . '-' . $pet->id;

        return \App\Services\DocumentPdfService::download('pets.print', [
            'pet' => $pet,
            'title' => 'Ficha Cadastral e Clínica do Paciente',
            'subtitle' => 'Paciente: ' . $pet->name . ' | Espécie: ' . ($pet->species ?? '-') . ' | Raça: ' . ($pet->breed ?? 'SRD'),
        ], $filename);
    }

    public function edit(Pet $pet)
    {
        return view('pets.edit', compact('pet'));
    }

    public function update(Request $request, Pet $pet)
    {
        if ($request->filled('weight') && is_string($request->input('weight'))) {
            $request->merge(['weight' => str_replace(',', '.', trim($request->input('weight')))]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'species' => 'required|in:' . implode(',', array_keys(config('species'))),
            'breed' => 'nullable|string|max:100',
            'gender' => 'required|in:male,female',
            'birth_date' => 'nullable|date',
            'weight' => 'nullable|numeric|min:0|max:999.999',
            'color' => 'nullable|string|max:50',
            'microchip' => 'nullable|string|max:50',
            'size' => 'nullable|in:small,medium,large,giant',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,gif|max:2048',
        ]);

        $pet->update($validated);

        if ($request->hasFile('photo')) {
            $pet->savePhoto($request->file('photo'), 'pets');
        }

        return redirect()->route('pets.index')->with('success', 'Pet atualizado com sucesso!');
    }

    public function destroy(Pet $pet)
    {
        if ($pet->appointments()->exists()) {
            return back()->with('error', 'Não é possível excluir o pet pois possui agendamentos/atendimentos vinculados.');
        }

        if ($pet->medicalRecords()->exists()) {
            return back()->with('error', 'Não é possível excluir o pet pois possui prontuários/histórico clínico vinculado.');
        }

        if ($pet->vaccinations()->exists()) {
            return back()->with('error', 'Não é possível excluir o pet pois possui histórico de vacinações.');
        }

        try {
            DB::transaction(function () use ($pet) {
                $pet->tutors()->detach();
                $pet->delete();
            });

            return redirect()->route('pets.index')->with('success', 'Pet excluído com sucesso!');
        } catch (\Throwable $e) {
            return back()->with('error', 'Não foi possível excluir o pet: ' . $e->getMessage());
        }
    }

    public function photo(Pet $pet, \App\Services\Portal\PortalPetPhotoService $photoService)
    {
        return $photoService->streamResponse($pet);
    }

    public function approvePortal(Pet $pet, \App\Services\Portal\PortalPetService $portalPetService)
    {
        $portalPetService->approveByStaff($pet, auth()->user());

        return back()->with('success', 'Cadastro do pet "' . $pet->name . '" validado com sucesso!');
    }

    public function deactivate(Request $request, Pet $pet)
    {
        $validated = $request->validate([
            'inactivation_reason' => 'required|in:' . implode(',', array_keys(Pet::INACTIVATION_REASONS)),
            'inactivation_notes' => 'nullable|string|max:1000',
            'disable_notifications' => 'nullable|boolean',
            'death_date' => 'nullable|date',
            'death_cause' => 'nullable|string|max:255',
        ]);

        $disableNotifications = $request->boolean('disable_notifications', true);
        $reason = $validated['inactivation_reason'];
        $notes = $validated['inactivation_notes'] ?? null;

        DB::transaction(function () use ($pet, $reason, $notes, $disableNotifications, $validated) {
            $pet->deactivate($reason, $notes, $disableNotifications);

            if ($reason === 'falecimento' && \Illuminate\Support\Facades\Schema::hasTable('pet_death_records')) {
                $alreadyHasDeathRecord = \App\Models\PetDeathRecord::where('pet_id', $pet->id)->exists();
                if (!$alreadyHasDeathRecord) {
                    \App\Models\PetDeathRecord::create([
                        'pet_id' => $pet->id,
                        'death_date' => $validated['death_date'] ?? today()->toDateString(),
                        'cause' => $validated['death_cause'] ?? null,
                        'notes' => $notes,
                        'registered_by' => auth()->id(),
                    ]);
                }
            }
        });

        return redirect()->route('pets.show', $pet)
            ->with('success', 'Baixa realizada na ficha de "' . $pet->name . '". Todos os avisos e lembretes futuros deste animal foram desativados.');
    }

    public function reactivate(Pet $pet)
    {
        $pet->reactivate();

        return redirect()->route('pets.show', $pet)
            ->with('success', 'Ficha de "' . $pet->name . '" reativada com sucesso.');
    }

    public function toggleNotifications(Pet $pet)
    {
        $newValue = !(bool) ($pet->notifications_disabled ?? false);
        $pet->update(['notifications_disabled' => $newValue]);

        $msg = $newValue
            ? 'Notificações e lembretes futuros desativados para "' . $pet->name . '".'
            : 'Notificações e lembretes reativados para "' . $pet->name . '".';

        return back()->with('success', $msg);
    }
}
