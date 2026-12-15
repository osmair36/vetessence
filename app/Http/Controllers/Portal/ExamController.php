<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;

class ExamController extends Controller
{
    public function index()
    {
        $tutor = Auth::guard('tutor')->user();
        abort_unless($tutor, 403);

        $pets = $tutor->pets()->with('exams')->get();
        $exams = $pets->flatMap->exams->sortByDesc('date');

        return view('portal.exams.index', compact('exams'));
    }
}
