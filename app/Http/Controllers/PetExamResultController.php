<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Pet;
use App\Models\PetExamAttachment;
use App\Models\PetExamResult;
use App\Services\ExamAttachmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PetExamResultController extends Controller
{
    public function __construct(
        protected ExamAttachmentService $service,
    ) {}

    /**
     * Registra um novo resultado de exame (Cenário B: externo) ou vincula a exame existente (Cenário A)
     * e anexa 1 ou mais arquivos PDF no armazenamento privado.
     */
    public function store(Request $request, Pet $pet): RedirectResponse
    {
        $this->authorize('create', PetExamResult::class);

        $returnTo = $request->input('return_to');
        $fallbackUrl = route('pets.show', $pet) . '#card-exames';
        $targetUrl = safe_return_to($returnTo, $fallbackUrl, $pet->id, 'card-exames');

        // Proteção anti-duplo-clique
        $token = trim((string) $request->input('submission_token', ''));
        if ($token !== '') {
            $usedTokens = (array) $request->session()->get('exam_pdf_used_tokens', []);
            if (in_array($token, $usedTokens, true)) {
                return redirect()->to($targetUrl)->with('info', 'Este envio já foi processado (duplo clique ignorado).');
            }
        }

        $isExistingLink = $request->filled('linked_exam_type') && $request->filled('linked_exam_id');
        $validCategories = implode(',', array_keys(PetExamResult::CATEGORIES));

        $validated = $request->validate([
            'linked_exam_type' => 'nullable|in:laboratory_order,imaging_exam,exam',
            'linked_exam_id' => 'nullable|integer|min:1|required_with:linked_exam_type',
            'exam_name' => $isExistingLink ? 'nullable|string|max:255' : 'required|string|max:255',
            'category' => ($isExistingLink ? 'nullable' : 'required') . "|in:{$validCategories}",
            'exam_date' => $isExistingLink ? 'nullable|date' : 'required|date',
            'result_date' => 'nullable|date',
            'laboratory_name' => 'nullable|string|max:200',
            'requesting_vet_id' => 'nullable|exists:users,id',
            'notes' => 'nullable|string|max:4000',
            'file_description' => 'nullable|string|max:255',
            'files' => 'nullable|array',
            'files.*' => 'file',
            'file' => 'nullable|file',
        ], [
            'exam_name.required' => 'Informe o nome do exame.',
            'category.required' => 'Selecione a categoria do exame.',
            'exam_date.required' => 'Informe a data em que o exame foi realizado.',
        ]);

        $uploadedFiles = [];
        if ($request->hasFile('files')) {
            $raw = $request->file('files');
            $uploadedFiles = is_array($raw) ? $raw : [$raw];
        } elseif ($request->hasFile('file')) {
            $uploadedFiles = [$request->file('file')];
        }

        // Exige pelo menos 1 PDF no fluxo de "Anexar Resultado"
        if (empty($uploadedFiles)) {
            return back()
                ->withErrors(['files' => 'Selecione ao menos um arquivo PDF para anexar ao exame.'])
                ->withInput();
        }

        // Valida todos os arquivos PDF antes de abrir transação / criar registros
        foreach ($uploadedFiles as $f) {
            $this->service->validatePdfFile($f, 'files');
        }

        $attachSummary = null;
        $examResult = null;

        DB::transaction(function () use (
            $pet,
            $isExistingLink,
            $validated,
            $uploadedFiles,
            &$examResult,
            &$attachSummary
        ) {
            if ($isExistingLink) {
                $examResult = $this->service->findOrCreateResultForExistingExam(
                    $pet,
                    (string) $validated['linked_exam_type'],
                    (int) $validated['linked_exam_id'],
                    [
                        'exam_name' => $validated['exam_name'] ?? null,
                        'category' => $validated['category'] ?? null,
                        'exam_date' => $validated['exam_date'] ?? null,
                        'result_date' => $validated['result_date'] ?? null,
                        'laboratory_name' => $validated['laboratory_name'] ?? null,
                        'requesting_vet_id' => $validated['requesting_vet_id'] ?? null,
                        'notes' => $validated['notes'] ?? null,
                    ],
                    auth()->id()
                );
            } else {
                $examResult = PetExamResult::create([
                    'pet_id' => $pet->id,
                    'origin' => PetExamResult::ORIGIN_EXTERNAL,
                    'exam_name' => trim((string) $validated['exam_name']),
                    'category' => (string) $validated['category'],
                    'exam_date' => $validated['exam_date'],
                    'result_date' => $validated['result_date'] ?? null,
                    'laboratory_name' => !empty($validated['laboratory_name']) ? trim((string) $validated['laboratory_name']) : null,
                    'requesting_vet_id' => $validated['requesting_vet_id'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'shared_with_tutor' => false,
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id(),
                    'branch_id' => $pet->created_at_branch_id,
                ]);

                $this->service->safeAuditLog($examResult, 'exam_result_created', [], [
                    'pet_id' => $pet->id,
                    'origin' => PetExamResult::ORIGIN_EXTERNAL,
                    'exam_name' => $examResult->exam_name,
                    'category' => $examResult->category,
                    'exam_date' => $examResult->exam_date?->toDateString(),
                ]);
            }

            $attachSummary = $this->service->attachFiles(
                $examResult,
                $uploadedFiles,
                $validated['file_description'] ?? null,
                auth()->id()
            );
        });

        if ($token !== '') {
            $usedTokens = array_slice(array_merge((array) $request->session()->get('exam_pdf_used_tokens', []), [$token]), -30);
            $request->session()->put('exam_pdf_used_tokens', $usedTokens);
        }

        $attachedCount = $attachSummary['attachments']->count();
        $skipped = (int) ($attachSummary['skipped_duplicates'] ?? 0);

        $msg = $attachedCount > 0
            ? "Resultado de \"{$examResult->exam_name}\" salvo com {$attachedCount} arquivo(s) PDF anexado(s)!"
            : "Registro \"{$examResult->exam_name}\" atualizado.";

        if ($skipped > 0) {
            $msg .= " ({$skipped} arquivo(s) idêntico(s) já anexado(s) neste exame foram ignorados.)";
        }

        return redirect()->to($targetUrl)->with('success', $msg);
    }

    /**
     * Atualiza metadados descritivos do exame/resultado.
     */
    public function update(Request $request, Pet $pet, PetExamResult $examResult): RedirectResponse
    {
        abort_if((int) $examResult->pet_id !== (int) $pet->id, 404);
        $this->authorize('update', $examResult);

        $validCategories = implode(',', array_keys(PetExamResult::CATEGORIES));
        $validated = $request->validate([
            'exam_name' => 'required|string|max:255',
            'category' => "required|in:{$validCategories}",
            'exam_date' => 'required|date',
            'result_date' => 'nullable|date',
            'laboratory_name' => 'nullable|string|max:200',
            'requesting_vet_id' => 'nullable|exists:users,id',
            'notes' => 'nullable|string|max:4000',
        ]);

        $old = [
            'exam_name' => $examResult->exam_name,
            'category' => $examResult->category,
            'exam_date' => $examResult->exam_date?->toDateString(),
            'result_date' => $examResult->result_date?->toDateString(),
            'laboratory_name' => $examResult->laboratory_name,
        ];

        $examResult->update([
            'exam_name' => trim((string) $validated['exam_name']),
            'category' => $validated['category'],
            'exam_date' => $validated['exam_date'],
            'result_date' => $validated['result_date'] ?? null,
            'laboratory_name' => !empty($validated['laboratory_name']) ? trim((string) $validated['laboratory_name']) : null,
            'requesting_vet_id' => $validated['requesting_vet_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'updated_by' => auth()->id(),
        ]);

        $this->service->safeAuditLog($examResult, 'exam_result_updated', $old, [
            'exam_name' => $examResult->exam_name,
            'category' => $examResult->category,
            'exam_date' => $examResult->exam_date?->toDateString(),
            'result_date' => $examResult->result_date?->toDateString(),
            'laboratory_name' => $examResult->laboratory_name,
        ]);

        $targetUrl = safe_return_to($request->input('return_to'), route('pets.show', $pet) . '#card-exames', $pet->id, 'card-exames');
        return redirect()->to($targetUrl)->with('success', 'Dados do exame atualizados com sucesso!');
    }

    /**
     * Anexa 1 ou mais PDFs complementares a um resultado de exame já existente.
     */
    public function attachMore(Request $request, Pet $pet, PetExamResult $examResult): RedirectResponse
    {
        abort_if((int) $examResult->pet_id !== (int) $pet->id, 404);
        $this->authorize('create', PetExamAttachment::class);

        $request->validate([
            'files' => 'nullable|array',
            'files.*' => 'file',
            'file' => 'nullable|file',
            'file_description' => 'nullable|string|max:255',
        ]);

        $uploadedFiles = [];
        if ($request->hasFile('files')) {
            $raw = $request->file('files');
            $uploadedFiles = is_array($raw) ? $raw : [$raw];
        } elseif ($request->hasFile('file')) {
            $uploadedFiles = [$request->file('file')];
        }

        $summary = $this->service->attachFiles(
            $examResult,
            $uploadedFiles,
            $request->input('file_description'),
            auth()->id()
        );

        $count = $summary['attachments']->count();
        $skipped = (int) ($summary['skipped_duplicates'] ?? 0);
        $msg = $count > 0
            ? "{$count} documento(s) complementar(es) anexado(s) ao exame \"{$examResult->exam_name}\"!"
            : "Nenhum novo arquivo anexado ({$skipped} duplicado(s) ignorado(s)).";

        $targetUrl = safe_return_to($request->input('return_to'), route('pets.show', $pet) . '#card-exames', $pet->id, 'card-exames');
        return redirect()->to($targetUrl)->with('success', $msg);
    }

    /**
     * Substitui um PDF mantendo integralmente a versão anterior e o histórico de auditoria.
     */
    public function replaceAttachment(Request $request, Pet $pet, PetExamAttachment $attachment): RedirectResponse
    {
        abort_if((int) $attachment->pet_id !== (int) $pet->id, 404);
        $this->authorize('replace', $attachment);

        $validated = $request->validate([
            'file' => 'required|file',
            'replacement_reason' => 'nullable|string|max:255',
            'file_description' => 'nullable|string|max:255',
        ], [
            'file.required' => 'Selecione o novo arquivo PDF para substituição.',
        ]);

        $newAttachment = $this->service->replaceAttachment(
            $attachment,
            $request->file('file'),
            $validated['replacement_reason'] ?? null,
            $validated['file_description'] ?? null,
            auth()->id()
        );

        $targetUrl = safe_return_to($request->input('return_to'), route('pets.show', $pet) . '#card-exames', $pet->id, 'card-exames');
        return redirect()->to($targetUrl)->with(
            'success',
            "PDF substituído com sucesso (agora na {$newAttachment->version_label}). A versão anterior foi preservada no histórico."
        );
    }

    /**
     * Arquiva (exclusão lógica) apenas o anexo PDF, preservando integralmente o exame original e a auditoria.
     */
    public function archiveAttachment(Request $request, Pet $pet, PetExamAttachment $attachment): RedirectResponse
    {
        abort_if((int) $attachment->pet_id !== (int) $pet->id, 404);
        $this->authorize('delete', $attachment);

        $validated = $request->validate([
            'archived_reason' => 'nullable|string|max:255',
        ]);

        $this->service->archiveAttachment(
            $attachment,
            $validated['archived_reason'] ?? null,
            auth()->id()
        );

        $targetUrl = safe_return_to($request->input('return_to'), route('pets.show', $pet) . '#card-exames', $pet->id, 'card-exames');
        return redirect()->to($targetUrl)->with('success', 'Anexo PDF arquivado com segurança (histórico e exame original preservados).');
    }

    /**
     * Arquiva (exclusão lógica) um resultado de exame externo (sem apagar exames internos vinculados).
     */
    public function destroyResult(Request $request, Pet $pet, PetExamResult $examResult): RedirectResponse
    {
        abort_if((int) $examResult->pet_id !== (int) $pet->id, 404);
        $this->authorize('delete', $examResult);

        DB::transaction(function () use ($examResult, $request) {
            $reason = trim((string) $request->input('archived_reason', 'Arquivado pelo usuário'));
            foreach ($examResult->currentAttachments as $att) {
                $this->service->archiveAttachment($att, $reason, auth()->id());
            }
            $examResult->delete();

            $this->service->safeAuditLog($examResult, 'exam_result_archived', [
                'exam_name' => $examResult->exam_name,
            ], [
                'pet_id' => $examResult->pet_id,
                'reason' => $reason,
            ]);
        });

        $targetUrl = safe_return_to($request->input('return_to'), route('pets.show', $pet) . '#card-exames', $pet->id, 'card-exames');
        return redirect()->to($targetUrl)->with('success', 'Registro de exame arquivado com histórico preservado.');
    }

    /**
     * Visualizador integrado de PDF (autenticado, responsivo e com fallback de download/nova aba).
     */
    public function viewer(Request $request, Pet $pet, PetExamAttachment $attachment)
    {
        abort_if((int) $attachment->pet_id !== (int) $pet->id, 404);
        $this->authorize('view', $attachment);

        $attachment->load(['examResult.requestingVet', 'uploader']);
        $backUrl = safe_return_to($request->query('return_to'), route('pets.show', $pet) . '#card-exames', $pet->id, 'card-exames');

        return view('pets.exam-results.viewer', [
            'pet' => $pet,
            'attachment' => $attachment,
            'examResult' => $attachment->examResult,
            'streamUrl' => route('pets.exam-results.attachments.stream', [$pet, $attachment]),
            'downloadUrl' => route('pets.exam-results.attachments.download', [$pet, $attachment]),
            'backUrl' => $backUrl,
        ]);
    }

    /**
     * Streaming inline autenticado do PDF (sem URL pública).
     */
    public function stream(Pet $pet, PetExamAttachment $attachment): StreamedResponse
    {
        abort_if((int) $attachment->pet_id !== (int) $pet->id, 404);
        $this->authorize('view', $attachment);

        return $this->service->streamAttachment($attachment, false);
    }

    /**
     * Download autenticado do PDF (com permissão específica de download).
     */
    public function download(Pet $pet, PetExamAttachment $attachment): StreamedResponse
    {
        abort_if((int) $attachment->pet_id !== (int) $pet->id, 404);
        $this->authorize('download', $attachment);

        return $this->service->streamAttachment($attachment, true);
    }

    /**
     * Retorna o histórico completo de versões, anexos arquivados e eventos de auditoria do exame.
     */
    public function history(Pet $pet, PetExamResult $examResult): JsonResponse
    {
        abort_if((int) $examResult->pet_id !== (int) $pet->id, 404);
        $this->authorize('view', $examResult);

        $allAttachments = PetExamAttachment::withTrashed()
            ->with(['uploader', 'archiver'])
            ->where('pet_exam_result_id', $examResult->id)
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->get();

        $attIds = $allAttachments->pluck('id')->all();

        $logs = AuditLog::with('user')
            ->where(function ($q) use ($examResult, $attIds) {
                $q->where(function ($sub) use ($examResult) {
                    $sub->where('model_type', PetExamResult::class)
                        ->where('model_id', $examResult->id);
                });
                if (!empty($attIds)) {
                    $q->orWhere(function ($sub) use ($attIds) {
                        $sub->where('model_type', PetExamAttachment::class)
                            ->whereIn('model_id', $attIds);
                    });
                }
            })
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $actionLabels = [
            'exam_result_created' => 'Exame registrado',
            'exam_result_updated' => 'Dados do exame editados',
            'exam_result_archived' => 'Exame arquivado',
            'exam_pdf_uploaded' => 'PDF anexado',
            'exam_pdf_replaced' => 'PDF substituído (nova versão)',
            'exam_pdf_archived' => 'PDF arquivado',
            'exam_pdf_viewed' => 'PDF visualizado',
            'exam_pdf_downloaded' => 'PDF baixado',
        ];

        return response()->json([
            'exam_name' => $examResult->exam_name,
            'attachments' => $allAttachments->map(fn (PetExamAttachment $a) => [
                'id' => $a->id,
                'original_name' => $a->original_name,
                'version' => $a->version_label,
                'formatted_size' => $a->formatted_size,
                'is_current' => (bool) $a->is_current,
                'is_archived' => $a->trashed(),
                'description' => $a->description,
                'replacement_reason' => $a->replacement_reason,
                'archived_reason' => $a->archived_reason,
                'uploader' => $a->uploader?->name ?? '-',
                'archiver' => $a->archiver?->name,
                'created_at' => $a->created_at?->format('d/m/Y H:i'),
                'deleted_at' => $a->deleted_at?->format('d/m/Y H:i'),
                'viewer_url' => !$a->trashed() ? route('pets.exam-results.attachments.viewer', [$pet, $a]) : null,
                'download_url' => !$a->trashed() ? route('pets.exam-results.attachments.download', [$pet, $a]) : null,
            ])->values(),
            'audit_logs' => $logs->map(fn (AuditLog $l) => [
                'action' => $actionLabels[$l->action] ?? $l->action,
                'user' => $l->user?->name ?? 'Sistema',
                'date' => $l->created_at?->format('d/m/Y H:i:s'),
                'details' => $l->new_values['original_name'] ?? $l->new_values['exam_name'] ?? $l->new_values['reason'] ?? $l->new_values['archived_reason'] ?? '',
            ])->values(),
        ]);
    }

    /**
     * Libera ou revoga explicitamente a visualização de um exame e seus PDFs no Portal do Tutor.
     */
    public function togglePortalShare(Request $request, Pet $pet, PetExamResult $examResult): RedirectResponse
    {
        $this->authorize('update', $examResult);
        abort_unless((int) $examResult->pet_id === (int) $pet->id, 404);

        $user = $request->user();
        if ($user && !$user->isSuperAdmin() && !$user->can('branches.manage')) {
            $activeBranchId = \App\Services\BranchContext::hasBranch()
                ? \App\Services\BranchContext::get()
                : ($user->branch_id !== null ? (int) $user->branch_id : null);
            $recordBranchId = $examResult->branch_id !== null ? (int) $examResult->branch_id : null;
            if ($activeBranchId !== null && $recordBranchId !== null && $activeBranchId !== $recordBranchId) {
                abort(403, 'Você não tem permissão para alterar a visibilidade de exames de outra unidade.');
            }
        }

        $old = (bool) $examResult->shared_with_tutor;
        $new = $request->has('shared_with_tutor') ? $request->boolean('shared_with_tutor') : !$old;

        $updateData = [
            'shared_with_tutor' => $new,
            'updated_by' => auth()->id(),
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('pet_exam_results', 'shared_at')) {
            $updateData['shared_at'] = $new ? now() : null;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('pet_exam_results', 'shared_by')) {
            $updateData['shared_by'] = $new ? auth()->id() : null;
        }

        $examResult->forceFill($updateData)->save();

        $this->service->safeAuditLog($examResult, 'exam_result_portal_share_toggled', [
            'shared_with_tutor' => $old,
        ], [
            'shared_with_tutor' => $new,
            'exam_name' => $examResult->exam_name,
        ]);

        if ($new && !$old) {
            $portalNotifier = app(\App\Services\Portal\PortalNotificationService::class);
            foreach ($pet->tutors()->get() as $tutor) {
                $portalNotifier->notify(
                    $tutor,
                    \App\Models\TutorNotification::CATEGORY_EXAM,
                    'Novo resultado de exame disponível',
                    "O exame \"{$examResult->exam_name}\" de {$pet->name} já está disponível para consulta no Portal do Tutor.",
                    [
                        'pet_id' => $pet->id,
                        'action_url' => route('portal.exams.index', ['pet_id' => $pet->id]),
                        'action_label' => 'Ver exame',
                        'idempotency_key' => "exam_shared:{$examResult->id}:tutor:{$tutor->id}",
                    ]
                );
            }
        }

        $msg = $new
            ? 'Exame liberado para visualização no Portal do Tutor.'
            : 'Visualização do exame no Portal do Tutor foi revogada.';

        return back()->with('success', $msg);
    }
}
