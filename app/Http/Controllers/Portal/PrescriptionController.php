<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;

class PrescriptionController extends Controller
{
    public function index()
    {
        $tutor = Auth::guard('tutor')->user();
        abort_unless($tutor, 403);

        $pets = $tutor->pets()->with('medicalRecords.prescriptions')->get();
        $prescriptions = $pets->flatMap->medicalRecords->flatMap->prescriptions->sortByDesc('created_at');

        return view('portal.prescriptions.index', compact('prescriptions'));
    }
}
