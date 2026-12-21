<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\PetExamAttachment;
use App\Models\PetExamResult;
use App\Services\ExamAttachmentService;
use App\Services\Portal\TutorPortalAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use App\Support\SchemaCache as Schema;

class ExamController extends Controller
{
    public function __construct(
        protected ExamAttachmentService $attachments,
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

        $examResults = collect();
        $linkedLegacyIds = [];
        if (Schema::hasTable('pet_exam_results') && $petIds->isNotEmpty()) {
            // Usa withoutBranch() (preservando SoftDeletes para nunca expor exames arquivados/excluídos).
            $examResults = PetExamResult::withoutBranch()
                ->with(['pet', 'requestingVet', 'currentAttachments'])
                ->whereIn('pet_id', $petIds)
                ->where('shared_with_tutor', true)
                ->orderByDesc('exam_date')
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString();

            foreach ($examResults as $er) {
                if ($er->examable_type === Exam::class && $er->examable_id) {
                    $linkedLegacyIds[] = (int) $er->examable_id;
                }
            }
        }

        // Exames legados somente aparecem quando explicitamente publicados (shared_with_tutor = true).
        $exams = collect();
        if (Schema::hasColumn('exams', 'shared_with_tutor') && $petIds->isNotEmpty()) {
            $exams = Exam::withoutBranch()
                ->with('pet')
                ->whereIn('pet_id', $petIds)
                ->where('shared_with_tutor', true)
                ->when(!empty($linkedLegacyIds), fn ($q) => $q->whereNotIn('id', $linkedLegacyIds))
                ->orderByDesc('result_date')
                ->orderByDesc('requested_date')
                ->orderByDesc('id')
                ->get();
        }

        return view('portal.exams.index', compact(
            'examResults',
            'exams',
            'pets',
            'selectedPetId'
        ));
    }

    public function viewAttachment(Request $request, $attachmentId)
    {
        $tutor = Auth::guard('tutor')->user();
        abort_unless($tutor, 403);

        $attachment = PetExamAttachment::findOrFail($attachmentId);
        abort_unless(Gate::forUser($tutor)->allows('view', $attachment), 404);

        $this->audit->log('portal_exam_pdf_viewed', $tutor, [
            'attachment_id' => $attachment->id,
            'pet_exam_result_id' => $attachment->pet_exam_result_id,
            'pet_id' => $attachment->pet_id,
        ], $request->ip());

        return $this->attachments->streamAttachment($attachment, false);
    }

    public function downloadAttachment(Request $request, $attachmentId)
    {
        $tutor = Auth::guard('tutor')->user();
        abort_unless($tutor, 403);

        $attachment = PetExamAttachment::findOrFail($attachmentId);
        abort_unless(Gate::forUser($tutor)->allows('download', $attachment), 404);

        $this->audit->log('portal_exam_pdf_downloaded', $tutor, [
            'attachment_id' => $attachment->id,
            'pet_exam_result_id' => $attachment->pet_exam_result_id,
            'pet_id' => $attachment->pet_id,
        ], $request->ip());

        return $this->attachments->streamAttachment($attachment, true);
    }
}
