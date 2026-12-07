<?php

namespace App\Http\Controllers;

use App\Models\HealthCertificate;
use App\Models\Pet;
use App\Models\User;
use App\Models\Role;
use App\Services\HealthCertificateValidityService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class HealthCertificateController extends Controller
{
    public function __construct(private readonly HealthCertificateValidityService $validityService)
    {
        $this->middleware('can:certificado-sanitario');
    }
    public function index(Request $request)
    {
        $query = HealthCertificate::with(['pet', 'issuerVet']);

        if ($request->status) $query->where('status', $request->status);
        if ($request->type) $query->where('type', $request->type);
        if ($request->pet_id) $query->where('pet_id', $request->pet_id);
        if ($request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('certificate_number', 'like', "%{$request->search}%")
                  ->orWhereHas('pet', fn($p) => $p->where('name', 'like', "%{$request->search}%"));
            });
        }

        $certificates = $query->orderBy('issue_date', 'desc')->get();
        $pets = Pet::where('is_active', true)->orderBy('name')->get();

        return view('health-certificates.index', compact('certificates', 'pets'));
    }

    public function create(Request $request)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();
        $selectedPetId = $request->query('pet_id');
        $selectedPet = $selectedPetId ? Pet::with('tutors')->find($selectedPetId) : null;
        $returnTo = $request->query('return_to');
        $defaultValidityDays = HealthCertificateValidityService::DEFAULT_DAYS;
        $validityPresets = HealthCertificateValidityService::PRESET_DAYS;
        $defaultIssueDate = today()->toDateString();
        $defaultExpirationDate = $this->validityService
            ->calculateExpirationDate($defaultIssueDate, $defaultValidityDays)
            ->toDateString();

        return view('health-certificates.create', compact(
            'pets',
            'veterinarians',
            'selectedPetId',
            'selectedPet',
            'returnTo',
            'defaultValidityDays',
            'validityPresets',
            'defaultIssueDate',
            'defaultExpirationDate'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'type' => 'required|string|max:50',
            'destination' => 'nullable|string|max:255',
            'issuer_vet_id' => 'required|exists:users,id',
            'issue_date' => 'required|date',
            'expiration_date' => 'nullable|date|after_or_equal:issue_date',
            'validity_days' => 'nullable|integer|in:10,30,60',
            'expiration_date_manual' => 'nullable|boolean',
            'clinical_notes' => 'nullable|string',
            'is_export' => 'boolean',
            'status' => 'required|string|max:20',
            'notes' => 'nullable|string',
        ], [
            'expiration_date.after_or_equal' => 'A data de validade deve ser igual ou posterior à data de emissão.',
        ]);

        $validated['expiration_date'] = $this->validityService->resolveExpirationDate(
            $validated['issue_date'],
            $validated['expiration_date'] ?? null,
            $request->boolean('expiration_date_manual'),
            $validated['validity_days'] ?? null,
            true
        );
        $validated['is_export'] = $request->boolean('is_export');
        unset($validated['validity_days'], $validated['expiration_date_manual']);

        $validated['certificate_number'] = HealthCertificate::generateNumber();

        $certificate = HealthCertificate::create($validated);

        if ($request->boolean('print_after_save')) {
            return redirect()->route('health-certificates.print', [
                'healthCertificate' => $certificate->id,
                'return_to' => $request->input('return_to'),
            ])->with('success', 'Certificado emitido com sucesso!');
        }

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('health-certificates.show', $certificate),
            $certificate->pet_id,
            '#card-certificados'
        );
        return redirect()->to($targetUrl)
            ->with('success', 'Certificado emitido com sucesso!');
    }

    public function show(HealthCertificate $healthCertificate)
    {
        $healthCertificate->load(['pet', 'issuerVet']);
        return view('health-certificates.show', compact('healthCertificate'));
    }

    public function edit(Request $request, HealthCertificate $healthCertificate)
    {
        $healthCertificate->load('pet.tutors');
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();
        $returnTo = $request->query('return_to');
        $defaultValidityDays = HealthCertificateValidityService::DEFAULT_DAYS;
        $validityPresets = HealthCertificateValidityService::PRESET_DAYS;

        return view('health-certificates.edit', compact(
            'healthCertificate',
            'pets',
            'veterinarians',
            'returnTo',
            'defaultValidityDays',
            'validityPresets'
        ));
    }

    public function update(Request $request, HealthCertificate $healthCertificate)
    {
        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'type' => 'required|string|max:50',
            'destination' => 'nullable|string|max:255',
            'issuer_vet_id' => 'required|exists:users,id',
            'issue_date' => 'required|date',
            'expiration_date' => 'nullable|date|after_or_equal:issue_date',
            'validity_days' => 'nullable|integer|in:10,30,60',
            'expiration_date_manual' => 'nullable|boolean',
            'clinical_notes' => 'nullable|string',
            'is_export' => 'boolean',
            'status' => 'required|string|max:20',
            'notes' => 'nullable|string',
        ], [
            'expiration_date.after_or_equal' => 'A data de validade deve ser igual ou posterior à data de emissão.',
        ]);

        $validated['expiration_date'] = $this->validityService->resolveExpirationDate(
            $validated['issue_date'],
            $validated['expiration_date'] ?? null,
            $request->boolean('expiration_date_manual'),
            $validated['validity_days'] ?? null,
            false
        );
        $validated['is_export'] = $request->boolean('is_export');
        unset($validated['validity_days'], $validated['expiration_date_manual']);

        $healthCertificate->update($validated);

        $targetUrl = safe_return_to($request->input('return_to'), route('health-certificates.index'), $healthCertificate->pet_id);
        return redirect()->to($targetUrl)
            ->with('success', 'Certificado atualizado!');
    }

    public function destroy(HealthCertificate $healthCertificate)
    {
        $healthCertificate->delete();
        return redirect()->route('health-certificates.index')
            ->with('success', 'Certificado excluído!');
    }

    public function print(Request $request, HealthCertificate $healthCertificate)
    {
        $healthCertificate->load(['pet.tutors', 'issuerVet']);
        $branch = \App\Models\Branch::where('id', $healthCertificate->branch_id)->first()
            ?? \App\Models\Branch::where('is_active', true)->first();

        $view = $healthCertificate->is_cvi ? 'health-certificates.cvi-pdf' : 'health-certificates.print';
        $pdfUrl = route('health-certificates.pdf', $healthCertificate);
        $backUrl = safe_return_to(
            $request->query('return_to'),
            route('health-certificates.show', $healthCertificate),
            $healthCertificate->pet_id,
            '#card-certificados'
        );

        return view($view, [
            'healthCertificate' => $healthCertificate,
            'branch' => $branch,
            'isPdf' => false,
            'pdfUrl' => $pdfUrl,
            'backUrl' => $backUrl,
        ]);
    }

    public function pdf(HealthCertificate $healthCertificate)
    {
        $healthCertificate->load(['pet.tutors', 'issuerVet']);
        $branch = \App\Models\Branch::where('id', $healthCertificate->branch_id)->first()
            ?? \App\Models\Branch::where('is_active', true)->first();

        $healthCertificate->update([
            'pdf_generated_at' => now(),
            'status' => 'issued',
        ]);

        $view = $healthCertificate->is_cvi ? 'health-certificates.cvi-pdf' : 'health-certificates.pdf';
        $filename = $healthCertificate->is_cvi
            ? "cvi-" . str_replace('/', '-', $healthCertificate->cvi_number ?? $healthCertificate->certificate_number) . ".pdf"
            : "certificado-" . str_replace('/', '-', $healthCertificate->certificate_number) . ".pdf";

        $pdf = Pdf::loadView($view, compact('healthCertificate', 'branch'));
        return $pdf->download($filename);
    }

    public function downloadCviPdf(HealthCertificate $healthCertificate)
    {
        $healthCertificate->load(['pet.tutors', 'issuerVet']);
        $branch = \App\Models\Branch::where('id', $healthCertificate->branch_id)->first()
            ?? \App\Models\Branch::where('is_active', true)->first();

        $healthCertificate->update([
            'pdf_generated_at' => now(),
            'status' => 'issued',
        ]);

        $filename = "cvi-" . str_replace('/', '-', $healthCertificate->cvi_number ?? $healthCertificate->certificate_number) . ".pdf";

        $pdf = Pdf::loadView('health-certificates.cvi-pdf', compact('healthCertificate', 'branch'));
        return $pdf->download($filename);
    }

    protected function getVeterinarians()
    {
        return User::where('is_active', true)
            ->where(fn($q) => $q->whereHas('role', fn($q) => $q->where('slug', 'veterinario'))->orWhere('is_veterinarian', true))
            ->orderBy('name')
            ->get();
    }
}
