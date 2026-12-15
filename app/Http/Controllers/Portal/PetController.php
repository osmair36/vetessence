<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\StorePortalPetRequest;
use App\Http\Requests\Portal\UpdatePortalPetRequest;
use App\Models\Pet;
use App\Services\Portal\PortalPetPhotoService;
use App\Services\Portal\PortalPetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class PetController extends Controller
{
    public function __construct(
        protected PortalPetService $petService,
        protected PortalPetPhotoService $photoService
    ) {}

    public function index(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();
        $showInactive = $request->boolean('inativos', false);

        $allPets = $tutor->pets()
            ->with(['weightRecords' => fn ($q) => $q->orderByDesc('measurement_date')->orderByDesc('id')])
            ->orderByDesc('pets.is_active')
            ->orderBy('pets.name')
            ->get();

        $inactiveCount = $allPets->where('is_active', false)->count();
        $pets = $showInactive ? $allPets : $allPets->where('is_active', true)->values();

        return view('portal.pets.index', compact('pets', 'showInactive', 'inactiveCount'));
    }

    public function create()
    {
        $speciesOptions = (array) config('species', []);

        return view('portal.pets.create', compact('speciesOptions'));
    }

    public function store(StorePortalPetRequest $request)
    {
        $tutor = Auth::guard('tutor')->user();

        $pet = $this->petService->createForTutor(
            $tutor,
            $request->validated(),
            $request->file('photo'),
            $request->ip()
        );

        return redirect()
            ->route('portal.pets.show', $pet->id)
            ->with('status', 'Pet cadastrado com sucesso! A clínica foi notificada para validar os dados do cadastro.');
    }

    public function show($id)
    {
        $tutor = Auth::guard('tutor')->user();
        $pet = Pet::with([
            'tutors',
            'weightRecords' => fn ($q) => $q->orderByDesc('measurement_date')->orderByDesc('id'),
        ])->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('view', $pet), 404);

        $canEdit = Gate::forUser($tutor)->allows('update', $pet);
        $canDeactivate = Gate::forUser($tutor)->allows('deactivate', $pet);

        $upcomingAppointments = $pet->appointments()->where('date', '>=', today())->orderBy('date')->orderBy('time')->get();
        $pastAppointments = $pet->appointments()->where('date', '<', today())->orderBy('date', 'desc')->orderBy('time', 'desc')->take(10)->get();
        $vaccinations = $pet->vaccinations()->orderBy('date', 'desc')->take(10)->get();

        return view('portal.pets.show', compact(
            'pet',
            'canEdit',
            'canDeactivate',
            'upcomingAppointments',
            'pastAppointments',
            'vaccinations'
        ));
    }

    public function edit($id)
    {
        $tutor = Auth::guard('tutor')->user();
        $pet = Pet::with('tutors')->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('view', $pet), 404);
        abort_unless(Gate::forUser($tutor)->allows('update', $pet), 403);

        $speciesOptions = (array) config('species', []);

        return view('portal.pets.edit', compact('pet', 'speciesOptions'));
    }

    public function update(UpdatePortalPetRequest $request, $id)
    {
        $tutor = Auth::guard('tutor')->user();
        $pet = Pet::with('tutors')->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('view', $pet), 404);
        abort_unless(Gate::forUser($tutor)->allows('update', $pet), 403);

        $this->petService->updateForTutor(
            $tutor,
            $pet,
            $request->validated(),
            $request->file('photo'),
            $request->boolean('remove_photo'),
            $request->ip()
        );

        return redirect()
            ->route('portal.pets.show', $pet->id)
            ->with('status', 'Informações do pet atualizadas com sucesso.');
    }

    public function deactivate(Request $request, $id)
    {
        $tutor = Auth::guard('tutor')->user();
        $pet = Pet::with('tutors')->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('view', $pet), 404);
        abort_unless(Gate::forUser($tutor)->allows('deactivate', $pet), 403);

        $this->petService->deactivateForTutor($tutor, $pet, $request->ip());

        return redirect()
            ->route('portal.pets.index')
            ->with('status', 'Pet marcado como inativo. O histórico clínico foi preservado.');
    }

    public function reactivate(Request $request, $id)
    {
        $tutor = Auth::guard('tutor')->user();
        $pet = Pet::with('tutors')->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('view', $pet), 404);
        abort_unless(Gate::forUser($tutor)->allows('deactivate', $pet), 403);

        $this->petService->reactivateForTutor($tutor, $pet, $request->ip());

        return redirect()
            ->route('portal.pets.show', $pet->id)
            ->with('status', 'Pet reativado com sucesso.');
    }

    public function photo($id)
    {
        $tutor = Auth::guard('tutor')->user();
        $pet = Pet::findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('view', $pet), 404);

        return $this->photoService->streamResponse($pet);
    }

    public function health(Request $request, $id, \App\Services\Portal\PortalHealthService $healthService)
    {
        $tutor = Auth::guard('tutor')->user();
        $pet = Pet::with([
            'weightRecords' => fn ($q) => $q->orderByDesc('measurement_date')->orderByDesc('id'),
        ])->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('view', $pet), 404);

        $selectedCategory = $request->filled('tipo') ? (string) $request->input('tipo') : null;
        $timeline = $healthService->timelineForPet($pet, $selectedCategory);
        $vacSummary = $healthService->vaccinationSummary($tutor, $pet->id);

        return view('portal.pets.health', compact('pet', 'timeline', 'selectedCategory', 'vacSummary'));
    }
}
