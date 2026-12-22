<?php

namespace App\Http\Controllers;

use App\Models\Pet;
use App\Models\WeightRecord;
use App\Services\Clinical\WeightTrackingService;
use Illuminate\Http\Request;

class WeightRecordController extends Controller
{
    public function __construct(
        private readonly WeightTrackingService $weightService
    ) {
        $this->middleware('can:controle-peso');
    }

    public function index(Request $request)
    {
        $query = WeightRecord::with(['pet', 'measuredBy']);

        $pet = null;
        $weightSummary = null;
        if ($request->filled('pet_id')) {
            $pet = Pet::with('tutors:id,name')->find((int) $request->pet_id);
            if ($pet) {
                $query->where('pet_id', $pet->id);
                $weightSummary = $this->weightService->getPetWeightSummary($pet);
            }
        }

        $weightRecords = $query->orderByDesc('measurement_date')->orderByDesc('id')->get();
        $pets = Pet::where('is_active', true)->orderBy('name')->limit(400)->get(['id', 'name', 'species']);

        return view('weight-records.index', compact('weightRecords', 'pet', 'pets', 'weightSummary'));
    }

    public function create()
    {
        return redirect()->route('weight-records.index');
    }

    public function store(Request $request)
    {
        if ($request->filled('weight') && is_string($request->input('weight'))) {
            $request->merge(['weight' => str_replace(',', '.', trim($request->input('weight')))]);
        }

        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'weight' => 'required|numeric|gt:0|max:500',
            'bcs' => 'nullable|numeric|min:1|max:9',
            'measurement_date' => 'required|date',
            'context' => 'nullable|in:' . implode(',', array_keys(WeightRecord::CONTEXTS)),
            'medical_record_id' => 'nullable|exists:medical_records,id',
            'appointment_id' => 'nullable|exists:appointments,id',
            'notes' => 'nullable|string',
        ]);

        $record = $this->weightService->recordWeight($validated, auth()->user());

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'record' => $record], 201);
        }

        return redirect()->route('weight-records.index', ['pet_id' => $record->pet_id])
            ->with('success', 'Peso registrado com cálculo automático de variação!');
    }

    public function show(WeightRecord $weightRecord)
    {
        $weightRecord->load(['pet', 'measuredBy', 'medicalRecord', 'appointment']);
        return view('weight-records.show', compact('weightRecord'));
    }

    public function edit($weightRecord)
    {
        return redirect()->route('weight-records.index');
    }

    public function update(Request $request, WeightRecord $weightRecord)
    {
        if ($request->filled('weight') && is_string($request->input('weight'))) {
            $request->merge(['weight' => str_replace(',', '.', trim($request->input('weight')))]);
        }

        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'weight' => 'required|numeric|gt:0|max:500',
            'bcs' => 'nullable|numeric|min:1|max:9',
            'measurement_date' => 'required|date',
            'context' => 'nullable|in:' . implode(',', array_keys(WeightRecord::CONTEXTS)),
            'notes' => 'nullable|string',
        ]);

        $weightRecord->update($validated);

        return redirect()->route('weight-records.index', ['pet_id' => $weightRecord->pet_id])
            ->with('success', 'Peso atualizado com sucesso!');
    }

    public function destroy(WeightRecord $weightRecord)
    {
        $petId = $weightRecord->pet_id;
        $weightRecord->delete();

        return redirect()->route('weight-records.index', $petId ? ['pet_id' => $petId] : [])
            ->with('success', 'Registro de peso excluído!');
    }

    public function chartData(Request $request, Pet $pet)
    {
        return response()->json($this->weightService->getPetWeightSummary($pet));
    }
}
