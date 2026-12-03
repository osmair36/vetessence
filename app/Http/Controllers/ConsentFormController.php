<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\ConsentForm;
use App\Models\ConsentTemplate;
use App\Models\Pet;
use App\Models\Tutor;
use App\Models\User;
use App\Services\ConsentRenderService;
use App\Services\DocumentPdfService;
use Illuminate\Http\Request;

class ConsentFormController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:termo-consentimento');
    }

    public function index(Request $request)
    {
        $query = ConsentForm::with(['pet', 'tutor', 'template', 'veterinarian']);

        if ($request->pet_id) {
            $query->where('pet_id', $request->pet_id);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->date_from) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $consentForms = $query->orderBy('created_at', 'desc')->get();

        return view('consent-forms.index', compact('consentForms'));
    }

    public function create(Request $request)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $templates = ConsentTemplate::where('is_active', true)->orderBy('name')->get();
        $veterinarians = User::where('is_active', true)
            ->where(fn($q) => $q->whereHas('role', fn($q) => $q->where('slug', 'veterinario'))->orWhere('is_veterinarian', true))
            ->orderBy('name')
            ->get();
        $users = User::where('is_active', true)->orderBy('name')->get();
        $selectedPetId = $request->query('pet_id');
        $selectedPet = $selectedPetId ? Pet::with('tutors')->find($selectedPetId) : null;
        $returnTo = $request->query('return_to');

        return view('consent-forms.create', compact('pets', 'templates', 'veterinarians', 'users', 'selectedPetId', 'selectedPet', 'returnTo'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'appointment_id' => 'nullable|exists:appointments,id',
            'consent_template_id' => 'nullable|exists:consent_templates,id',
            'signed_content' => 'nullable|string',
            'client_name' => 'required|string|max:255',
            'client_document' => 'nullable|string|max:20',
            'veterinarian_id' => 'nullable|exists:users,id',
            'witness_id' => 'nullable|exists:users,id',
            'signed_at' => 'nullable|date',
            'signature_data' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $pet = Pet::with('tutors')->findOrFail($validated['pet_id']);
        $tutor = $pet->tutors()->first();
        $vet = !empty($validated['veterinarian_id']) ? User::find($validated['veterinarian_id']) : auth()->user();
        $render = app(ConsentRenderService::class);

        $rawContent = trim((string) ($validated['signed_content'] ?? ''));
        if ($rawContent === '' && !empty($validated['consent_template_id'])) {
            $template = ConsentTemplate::find($validated['consent_template_id']);
            $rawContent = $template?->content ?? '';
        }

        if ($rawContent !== '') {
            $validated['signed_content'] = $render->resolveVariables(
                $rawContent,
                $pet,
                $tutor,
                $vet,
                null,
                [
                    'client_name' => $validated['client_name'],
                    'client_document' => $validated['client_document'] ?? null,
                ]
            );
        }

        if (!empty($validated['notes'])) {
            $validated['notes'] = $render->sanitizeHtml($validated['notes']);
        }

        $markSigned = $request->boolean('mark_signed');
        $validated['status'] = $markSigned ? 'signed' : 'draft';
        if ($markSigned && empty($validated['signed_at'])) {
            $validated['signed_at'] = now();
        }

        $validated['consent_number'] = ConsentForm::generateNumber();
        $validated['tutor_id'] = $tutor?->id;

        $consentForm = ConsentForm::create($validated);

        if ($request->boolean('open_print')) {
            $printParams = ['consentForm' => $consentForm];
            if ($request->filled('return_to')) {
                $printParams['return_to'] = $request->input('return_to');
            }
            return redirect()->route('consent-forms.print', $printParams);
        }

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('consent-forms.index'),
            $consentForm->pet_id
        );

        return redirect()->to($targetUrl)->with('success', "Termo de consentimento {$consentForm->consent_number} gerado com sucesso!");
    }

    public function show(Request $request, ConsentForm $consentForm)
    {
        $consentForm->load(['pet.tutors', 'tutor', 'appointment', 'template', 'veterinarian', 'witness']);
        $returnTo = $request->query('return_to');

        return view('consent-forms.show', compact('consentForm', 'returnTo'));
    }

    public function edit(Request $request, ConsentForm $consentForm)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $templates = ConsentTemplate::where('is_active', true)->orderBy('name')->get();
        $veterinarians = User::where('is_active', true)
            ->where(fn($q) => $q->whereHas('role', fn($q) => $q->where('slug', 'veterinario'))->orWhere('is_veterinarian', true))
            ->orderBy('name')
            ->get();
        $users = User::where('is_active', true)->orderBy('name')->get();
        $returnTo = $request->query('return_to');

        return view('consent-forms.edit', compact('consentForm', 'pets', 'templates', 'veterinarians', 'users', 'returnTo'));
    }

    public function update(Request $request, ConsentForm $consentForm)
    {
        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'appointment_id' => 'nullable|exists:appointments,id',
            'consent_template_id' => 'nullable|exists:consent_templates,id',
            'signed_content' => 'nullable|string',
            'client_name' => 'required|string|max:255',
            'client_document' => 'nullable|string|max:20',
            'veterinarian_id' => 'nullable|exists:users,id',
            'witness_id' => 'nullable|exists:users,id',
            'signed_at' => 'nullable|date',
            'signature_data' => 'nullable|string',
            'status' => 'required|string|max:50',
            'notes' => 'nullable|string',
        ]);

        $render = app(ConsentRenderService::class);
        $pet = Pet::with('tutors')->findOrFail($validated['pet_id']);
        $tutor = $pet->tutors()->first();
        $validated['tutor_id'] = $tutor?->id;

        // Protege imutabilidade do texto de documentos já assinados
        if ($consentForm->status === 'signed') {
            unset($validated['signed_content'], $validated['consent_template_id'], $validated['pet_id'], $validated['tutor_id']);
        } elseif (!empty($validated['signed_content'])) {
            $vet = !empty($validated['veterinarian_id']) ? User::find($validated['veterinarian_id']) : $consentForm->veterinarian;
            $validated['signed_content'] = $render->resolveVariables(
                $validated['signed_content'],
                $pet,
                $tutor,
                $vet,
                null,
                [
                    'client_name' => $validated['client_name'],
                    'client_document' => $validated['client_document'] ?? null,
                ]
            );
        }

        if (!empty($validated['notes'])) {
            $validated['notes'] = $render->sanitizeHtml($validated['notes']);
        }

        if ($validated['status'] === 'signed' && empty($consentForm->signed_at) && empty($validated['signed_at'])) {
            $validated['signed_at'] = now();
        }

        $consentForm->update($validated);

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('consent-forms.index'),
            $consentForm->pet_id
        );

        return redirect()->to($targetUrl)->with('success', 'Termo de consentimento atualizado!');
    }

    public function destroy(ConsentForm $consentForm)
    {
        if ($consentForm->status === 'signed') {
            return back()->with('error', 'Termos já assinados não podem ser excluídos para preservação do histórico.');
        }

        $consentForm->delete();

        return redirect()->route('consent-forms.index')->with('success', 'Termo de consentimento excluído!');
    }

    public function preview(Request $request)
    {
        $request->validate([
            'template_id' => 'required|exists:consent_templates,id',
            'pet_id' => 'nullable|exists:pets,id',
            'tutor_id' => 'nullable|exists:tutors,id',
            'veterinarian_id' => 'nullable|exists:users,id',
            'client_name' => 'nullable|string|max:255',
            'client_document' => 'nullable|string|max:50',
        ]);

        $template = ConsentTemplate::findOrFail($request->template_id);
        $pet = $request->pet_id ? Pet::with('tutors')->find($request->pet_id) : null;
        $tutor = $request->tutor_id ? Tutor::find($request->tutor_id) : $pet?->tutors?->first();
        $vet = $request->veterinarian_id ? User::find($request->veterinarian_id) : auth()->user();

        $content = app(ConsentRenderService::class)->resolveVariables(
            $template->content,
            $pet,
            $tutor,
            $vet,
            null,
            array_filter([
                'client_name' => $request->input('client_name'),
                'client_document' => $request->input('client_document'),
            ])
        );

        return response()->json([
            'content' => $content,
            'template_name' => $template->name,
        ]);
    }

    public function print(Request $request, ConsentForm $consentForm)
    {
        $consentForm->load(['pet.tutors', 'tutor', 'template', 'veterinarian', 'witness']);
        $branch = Branch::where('id', $consentForm->branch_id)->first()
            ?? Branch::where('is_active', true)->first();
        $backUrl = safe_return_to(
            $request->query('return_to'),
            route('consent-forms.show', $consentForm),
            $consentForm->pet_id
        );

        return view('consent-forms.print', [
            'consentForm' => $consentForm,
            'branch' => $branch,
            'pdfUrl' => route('consent-forms.pdf', $consentForm),
            'backUrl' => $backUrl,
        ]);
    }

    public function pdf(ConsentForm $consentForm)
    {
        $consentForm->load(['pet.tutors', 'tutor', 'template', 'veterinarian', 'witness']);
        $branch = Branch::where('id', $consentForm->branch_id)->first()
            ?? Branch::where('is_active', true)->first();

        $filename = 'termo-consentimento-' . str_replace('/', '-', $consentForm->consent_number);

        return DocumentPdfService::download('consent-forms.print', [
            'consentForm' => $consentForm,
            'branch' => $branch,
        ], $filename);
    }
}
