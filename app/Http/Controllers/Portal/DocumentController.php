<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\HealthCertificate;
use App\Services\Portal\PortalHealthService;
use App\Services\Portal\TutorPortalAuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class DocumentController extends Controller
{
    public function __construct(
        protected PortalHealthService $health,
        protected TutorPortalAuditLogger $audit
    ) {}

    public function index(Request $request)
    {
        $tutor = Auth::guard('tutor')->user();
        $pets = $tutor->pets()->orderBy('pets.name')->get();

        $selectedPetId = $request->filled('pet_id') ? (int) $request->input('pet_id') : null;
        $selectedType = $request->filled('tipo') ? (string) $request->input('tipo') : null;

        $documents = $this->health->documentsForTutor($tutor, $selectedPetId, $selectedType);

        return view('portal.documents.index', compact(
            'documents',
            'pets',
            'selectedPetId',
            'selectedType'
        ));
    }

    public function downloadCertificate(Request $request, $id)
    {
        $tutor = Auth::guard('tutor')->user();
        $certificate = HealthCertificate::withoutGlobalScopes()
            ->with(['pet.tutors', 'issuerVet'])
            ->findOrFail($id);

        abort_unless(Gate::forUser($tutor)->allows('view', $certificate), 404);

        $branch = Branch::where('id', $certificate->branch_id)->first()
            ?? Branch::where('is_active', true)->first();

        $view = $certificate->is_cvi ? 'health-certificates.cvi-pdf' : 'health-certificates.pdf';
        $filename = $certificate->is_cvi
            ? 'cvi-' . str_replace('/', '-', $certificate->cvi_number ?? $certificate->certificate_number ?? (string) $certificate->id) . '.pdf'
            : 'certificado-' . str_replace('/', '-', $certificate->certificate_number ?? (string) $certificate->id) . '.pdf';

        $this->audit->log('portal_certificate_downloaded', $tutor, [
            'certificate_id' => $certificate->id,
            'pet_id' => $certificate->pet_id,
        ], $request->ip());

        $pdf = Pdf::loadView($view, [
            'healthCertificate' => $certificate,
            'branch' => $branch,
        ]);

        return $pdf->download($filename);
    }
}
