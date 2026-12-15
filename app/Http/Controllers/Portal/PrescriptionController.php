<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Prescription;
use App\Services\DocumentPdfService;
use App\Services\Portal\PortalHealthService;
use App\Services\Portal\TutorPortalAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class PrescriptionController extends Controller
{
    public function __construct(
        protected PortalHealthService $health,
        protected TutorPortalAuditLogger $audit
    ) {}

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

        $prescriptions = $this->health->publishedPrescriptionsForPets($petIds);

        return view('portal.prescriptions.index', compact('prescriptions', 'pets', 'selectedPetId'));
    }

    public function download(Request $request, $id)
    {
        $tutor = Auth::guard('tutor')->user();
        abort_unless($tutor, 403);

        $relations = ['medicalRecord.pet.tutors', 'medicalRecord.vet', 'creator'];
        if (Schema::hasColumn('prescriptions', 'pet_id')) {
            $relations = array_merge($relations, ['pet.tutors', 'tutor', 'vet']);
        }
        if (Schema::hasTable('prescription_items')) {
            $relations[] = 'items';
        }

        $prescription = Prescription::withoutGlobalScopes()->with($relations)->findOrFail($id);
        abort_unless(Gate::forUser($tutor)->allows('view', $prescription), 404);

        $branch = Branch::where('id', $prescription->branch_id)->first()
            ?? Branch::where('is_active', true)->first();

        $petName = $prescription->resolved_pet?->name ?? 'pet';
        $prefix = $prescription->is_controlled ? 'receita-controle-especial-' : 'receituario-';
        $filename = $prefix . $prescription->id . '-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '-', $petName));

        $this->audit->log('portal_prescription_downloaded', $tutor, [
            'prescription_id' => $prescription->id,
            'pet_id' => $prescription->resolved_pet?->id,
        ], $request->ip());

        return DocumentPdfService::download('prescriptions.print', [
            'prescription' => $prescription,
            'branch' => $branch,
            'isPdf' => true,
        ], $filename);
    }
}
