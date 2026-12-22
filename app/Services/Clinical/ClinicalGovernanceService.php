<?php

namespace App\Services\Clinical;

use App\Models\AttendanceTemplate;
use App\Models\ClinicalContentRevision;
use App\Models\ClinicalLibraryEntry;
use App\Models\DrugFormulary;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ClinicalGovernanceService
{
    public const VALID_STATUSES = [
        ClinicalLibraryEntry::STATUS_DRAFT,
        ClinicalLibraryEntry::STATUS_IN_REVIEW,
        ClinicalLibraryEntry::STATUS_APPROVED,
        ClinicalLibraryEntry::STATUS_OUTDATED,
        ClinicalLibraryEntry::STATUS_ARCHIVED,
    ];

    /**
     * Registra uma nova revisão imutável (snapshot completo) para um conteúdo clínico.
     */
    public function recordRevision(Model $model, User $actor, string $summary): ClinicalContentRevision
    {
        return ClinicalContentRevision::create([
            'revisable_type' => $model::class,
            'revisable_id' => $model->getKey(),
            'version' => (int) ($model->version ?? 1),
            'editorial_status' => (string) ($model->editorial_status ?? ClinicalLibraryEntry::STATUS_DRAFT),
            'change_summary' => mb_substr(trim($summary), 0, 500),
            'bibliographic_source' => $model->bibliographic_source ?? null,
            'snapshot' => $model->toArray(),
            'changed_by' => $actor->id,
            'created_at' => now(),
        ]);
    }

    /**
     * Envia conteúdo para revisão técnica.
     */
    public function submitForReview(Model $model, User $actor, ?string $summary = null): Model
    {
        return DB::transaction(function () use ($model, $actor, $summary) {
            $model->forceFill([
                'editorial_status' => ClinicalLibraryEntry::STATUS_IN_REVIEW,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            $this->recordRevision($model, $actor, $summary ?: 'Enviado para revisão técnica.');

            return $model->fresh();
        });
    }

    /**
     * Aprova oficialmente conteúdo clínico: exige permissão `clinical-library.approve` E CRMV válido cadastrado.
     */
    public function approve(Model $model, User $approver, ?string $summary = null): Model
    {
        if (!Gate::forUser($approver)->allows('clinical-library.approve')) {
            abort(403, 'Sem permissão para aprovar conteúdo clínico.');
        }

        $crmv = trim((string) ($approver->crmv ?? ''));
        if ($crmv === '' || $crmv === '-') {
            throw ValidationException::withMessages([
                'crmv' => 'A aprovação de conteúdo clínico é restrita a profissionais habilitados com CRMV cadastrado no perfil.',
            ]);
        }

        return DB::transaction(function () use ($model, $approver, $summary, $crmv) {
            $model->forceFill([
                'editorial_status' => ClinicalLibraryEntry::STATUS_APPROVED,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'technical_responsible_id' => $model->technical_responsible_id ?: $approver->id,
                'is_active' => true,
            ])->save();

            $this->recordRevision(
                $model,
                $approver,
                $summary ?: "Aprovado tecnicamente por {$approver->name} ({$crmv})."
            );

            return $model->fresh();
        });
    }

    /**
     * Altera status para desatualizado ou arquivado, preservando histórico completo.
     */
    public function transitionStatus(Model $model, string $targetStatus, User $actor, string $reason): Model
    {
        if (!in_array($targetStatus, [
            ClinicalLibraryEntry::STATUS_DRAFT,
            ClinicalLibraryEntry::STATUS_IN_REVIEW,
            ClinicalLibraryEntry::STATUS_OUTDATED,
            ClinicalLibraryEntry::STATUS_ARCHIVED,
        ], true)) {
            throw ValidationException::withMessages([
                'editorial_status' => 'Transição editorial inválida. Use aprovação formal para publicar como aprovado.',
            ]);
        }

        return DB::transaction(function () use ($model, $targetStatus, $actor, $reason) {
            $payload = ['editorial_status' => $targetStatus];
            if ($targetStatus === ClinicalLibraryEntry::STATUS_ARCHIVED) {
                $payload['is_active'] = false;
            }
            $model->forceFill($payload)->save();

            $this->recordRevision($model, $actor, $reason);

            return $model->fresh();
        });
    }

    /**
     * Atualiza conteúdo versionado incrementando `version`, retornando para rascunho se necessário
     * e gravando revisão imutável.
     */
    public function updateContent(Model $model, array $attributes, User $actor, string $summary): Model
    {
        return DB::transaction(function () use ($model, $attributes, $actor, $summary) {
            $attributes['version'] = ((int) ($model->version ?? 1)) + 1;
            $attributes['editorial_status'] = ClinicalLibraryEntry::STATUS_DRAFT;
            $attributes['approved_by'] = null;
            $attributes['approved_at'] = null;

            $model->fill($attributes)->save();
            $this->recordRevision($model, $actor, $summary ?: 'Conteúdo editado (nova versão em rascunho).');

            return $model->fresh();
        });
    }

    public function resolveModel(string $type, int $id): Model
    {
        return match ($type) {
            'library' => ClinicalLibraryEntry::findOrFail($id),
            'template' => AttendanceTemplate::findOrFail($id),
            'drug' => DrugFormulary::findOrFail($id),
            default => throw ValidationException::withMessages(['type' => 'Tipo de conteúdo clínico inválido.']),
        };
    }
}
