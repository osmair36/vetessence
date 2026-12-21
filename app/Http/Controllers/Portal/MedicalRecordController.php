<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\MedicalRecord;
use App\Models\Pet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use App\Support\SchemaCache as Schema;

class MedicalRecordController extends Controller
{
    public function index(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();
        abort_unless($tutor, 403);

        $pets = $tutor->pets()->orderBy('pets.name')->get();
        $petIds = $pets->pluck('id');
        $selectedPetId = $request->filled('pet_id') ? (int) $request->input('pet_id') : null;

        if ($selectedPetId !== null) {
            $petIds = $petIds->filter(fn ($id) => (int) $id === $selectedPetId)->values();
        }

        $records = collect();
        if (Schema::hasColumn('medical_records', 'shared_with_tutor') && $petIds->isNotEmpty()) {
            $records = MedicalRecord::withoutBranch()
                ->with(['pet', 'vet'])
                ->whereIn('pet_id', $petIds)
                ->where('shared_with_tutor', true)
                ->orderByDesc('date')
                ->orderByDesc('created_at')
                ->paginate(20)
                ->withQueryString();
        }

        return view('portal.medical-records.index', compact('records', 'pets', 'selectedPetId'));
    }

    public function show($id)
    {
        $tutor = Auth::guard('tutor')->user();
        abort_unless($tutor, 403);

        $pet = Pet::findOrFail($id);
        abort_unless(Gate::forUser($tutor)->allows('view', $pet), 404);

        $records = collect();
        if (Schema::hasColumn('medical_records', 'shared_with_tutor')) {
            $records = MedicalRecord::withoutBranch()
                ->with('vet')
                ->where('pet_id', $pet->id)
                ->where('shared_with_tutor', true)
                ->orderByDesc('date')
                ->orderByDesc('created_at')
                ->get();
        }

        // Mantém compatibilidade com a view e testes que leem $pet->medicalRecords
        $pet->setRelation('medicalRecords', $records);

        return view('portal.medical-records.show', compact('pet', 'records'));
    }
}
