<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Pet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class MedicalRecordController extends Controller
{
    public function index(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();
        abort_unless($tutor, 403);

        $pets = $tutor->pets()->with('medicalRecords.vet')->get();
        $records = $pets->flatMap->medicalRecords->sortByDesc('created_at');

        return view('portal.medical-records.index', compact('records'));
    }

    public function show($id)
    {
        $tutor = Auth::guard('tutor')->user();
        abort_unless($tutor, 403);

        $pet = Pet::with('medicalRecords.vet')->findOrFail($id);
        abort_unless(Gate::forUser($tutor)->allows('view', $pet), 404);

        return view('portal.medical-records.show', compact('pet'));
    }
}
