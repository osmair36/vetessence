<?php

namespace App\Http\Controllers;

use App\Models\ImagingExam;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Http\Request;

class ImagingExamController extends Controller
{
    use Traits\AutoInvoicesEntity;

    public function __construct()
    {
        $this->middleware('can:imagem');
    }

    public function index(Request $request)
    {
        $query = ImagingExam::with(['pet', 'vet', 'radiologist']);

        if ($request->pet_id) {
            $query->where('pet_id', $request->pet_id);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->exam_type) {
            $query->where('exam_type', $request->exam_type);
        }

        if ($request->search) {
            $query->where('exam_number', 'like', "%{$request->search}%");
        }

        $exams = $query->orderBy('exam_date', 'desc')->get();

        return view('imaging-exams.index', compact('exams'));
    }

    public function create(Request $request)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = User::where('is_active', true)->orderBy('name')->get();
        $selectedPetId = $request->query('pet_id');
        $selectedPet = $selectedPetId ? Pet::with('tutors')->find($selectedPetId) : null;
        $returnTo = $request->query('return_to');
        return view('imaging-exams.create', compact('pets', 'veterinarians', 'selectedPetId', 'selectedPet', 'returnTo'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'vet_id' => 'required|exists:users,id',
            'appointment_id' => 'nullable|exists:appointments,id',
            'exam_type' => 'required|string|max:100',
            'region' => 'nullable|string|max:255',
            'findings' => 'nullable|string',
            'impression' => 'nullable|string',
            'recommendations' => 'nullable|string',
            'images' => 'nullable|array',
            'status' => 'required|string|max:50',
            'radiologist_id' => 'nullable|exists:users,id',
            'exam_date' => 'required|date',
        ]);

        $validated['exam_number'] = ImagingExam::generateNumber();

        $exam = ImagingExam::create($validated);

        $targetUrl = safe_return_to($request->input('return_to'), route('imaging-exams.index'), $exam->pet_id);
        return redirect()->to($targetUrl)->with('success', 'Exame de imagem cadastrado!');
    }

    public function show(ImagingExam $imagingExam)
    {
        $relations = ['pet', 'vet', 'appointment', 'radiologist'];
        if (\Illuminate\Support\Facades\Schema::hasTable('pet_exam_results')) {
            $relations[] = 'examResult.currentAttachments.uploader';
        }
        $imagingExam->load($relations);
        $exam = $imagingExam;
        return view('imaging-exams.show', compact('exam'));
    }

    public function print(ImagingExam $imagingExam)
    {
        $imagingExam->load(['pet.tutors', 'vet', 'radiologist']);

        return view('imaging-exams.print', [
            'exam' => $imagingExam,
            'title' => 'Laudo de Exame por Imagem',
            'subtitle' => 'Exame ' . $imagingExam->exam_number . ' — Paciente: ' . ($imagingExam->pet->name ?? '-'),
            'pdfUrl' => route('imaging-exams.pdf', $imagingExam),
        ]);
    }

    public function pdf(ImagingExam $imagingExam)
    {
        $imagingExam->load(['pet.tutors', 'vet', 'radiologist']);

        $filename = 'laudo-imagem-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '-', $imagingExam->exam_number));

        return \App\Services\DocumentPdfService::download('imaging-exams.print', [
            'exam' => $imagingExam,
            'title' => 'Laudo de Exame por Imagem',
            'subtitle' => 'Exame ' . $imagingExam->exam_number . ' — Paciente: ' . ($imagingExam->pet->name ?? '-'),
        ], $filename);
    }

    public function edit(Request $request, ImagingExam $imagingExam)
    {
        $imagingExam->load(['pet.tutors', 'vet']);
        $exam = $imagingExam;
        $veterinarians = User::where('is_active', true)->orderBy('name')->get();
        $returnTo = $request->query('return_to');
        return view('imaging-exams.edit', compact('imagingExam', 'exam', 'veterinarians', 'returnTo'));
    }

    public function update(Request $request, ImagingExam $imagingExam)
    {
        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'vet_id' => 'required|exists:users,id',
            'appointment_id' => 'nullable|exists:appointments,id',
            'exam_type' => 'required|string|max:100',
            'region' => 'nullable|string|max:255',
            'findings' => 'nullable|string',
            'impression' => 'nullable|string',
            'recommendations' => 'nullable|string',
            'images' => 'nullable|array',
            'status' => 'required|string|max:50',
            'radiologist_id' => 'nullable|exists:users,id',
            'exam_date' => 'required|date',
        ]);

        $wasStatus = $imagingExam->status;
        $imagingExam->update($validated);

        if ($wasStatus !== 'completed' && $imagingExam->status === 'completed') {
            $imagingExam->load('pet');
            $this->autoInvoice(
                $imagingExam,
                'imagem',
                "Exame de imagem #{$imagingExam->exam_number}"
            );
        }

        $targetUrl = safe_return_to($request->input('return_to'), route('imaging-exams.index'), $imagingExam->pet_id);
        return redirect()->to($targetUrl)->with('success', 'Exame de imagem atualizado!');
    }

    public function destroy(ImagingExam $imagingExam)
    {
        $imagingExam->delete();

        return redirect()->route('imaging-exams.index')->with('success', 'Exame de imagem excluído!');
    }
}
