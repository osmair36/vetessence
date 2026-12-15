<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\HealthCertificate;
use App\Models\MedicalRecord;
use App\Models\Prescription;
use App\Models\TutorNotification;
use App\Services\Portal\PortalNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class PortalPublicationController extends Controller
{
    /**
     * Publica ou revoga explicitamente um registro clínico no Portal do Tutor.
     * Somente profissionais autorizados podem publicar; registra autoria (shared_by/shared_at) e AuditLog.
     */
    public function toggle(Request $request, string $type, int $id): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $map = [
            'medical_record' => [
                'class' => MedicalRecord::class,
                'table' => 'medical_records',
                'permission' => 'medical-records.edit',
                'label' => 'Prontuário',
                'notif_category' => TutorNotification::CATEGORY_ACCOUNT,
            ],
            'prescription' => [
                'class' => Prescription::class,
                'table' => 'prescriptions',
                'permission' => 'prescriptions.edit',
                'label' => 'Receita',
                'notif_category' => TutorNotification::CATEGORY_ACCOUNT,
            ],
            'health_certificate' => [
                'class' => HealthCertificate::class,
                'table' => 'health_certificates',
                'permission' => 'health-certificates.edit',
                'label' => 'Certificado sanitário',
                'notif_category' => TutorNotification::CATEGORY_ACCOUNT,
            ],
            'exam' => [
                'class' => Exam::class,
                'table' => 'exams',
                'permission' => 'exams.edit',
                'label' => 'Exame',
                'notif_category' => TutorNotification::CATEGORY_EXAM,
            ],
        ];

        abort_unless(isset($map[$type]), 404);
        $meta = $map[$type];

        $allowed = $user->hasRole(['super-admin', 'admin', 'veterinario'])
            || $user->can($meta['permission']);
        abort_unless($allowed, 403, 'Você não tem permissão para publicar ou revogar este registro clínico no Portal do Tutor.');

        $modelClass = $meta['class'];
        $record = $modelClass::withoutBranch()->findOrFail($id);

        $old = (bool) ($record->shared_with_tutor === true);
        $new = $request->has('shared_with_tutor') ? $request->boolean('shared_with_tutor') : !$old;

        $updateData = ['shared_with_tutor' => $new];
        if (Schema::hasColumn($meta['table'], 'shared_at')) {
            $updateData['shared_at'] = $new ? now() : null;
        }
        if (Schema::hasColumn($meta['table'], 'shared_by')) {
            $updateData['shared_by'] = $new ? $user->id : null;
        }

        $record->forceFill($updateData)->save();

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'clinical_portal_share_toggled',
            'model_type' => $modelClass,
            'model_id' => $record->id,
            'old_values' => ['shared_with_tutor' => $old],
            'new_values' => [
                'shared_with_tutor' => $new,
                'shared_by' => $new ? $user->id : null,
                'type' => $type,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) ($request->userAgent() ?? ''), 0, 255),
        ]);

        if ($new && !$old) {
            $pet = $record->pet ?? ($record->medicalRecord?->pet ?? null);
            if ($pet) {
                $notifier = app(PortalNotificationService::class);
                foreach ($pet->tutors()->get() as $tutor) {
                    $notifier->notify(
                        $tutor,
                        $meta['notif_category'],
                        "{$meta['label']} disponível no Portal",
                        "{$meta['label']} de {$pet->name} foi liberado pela equipe veterinária para consulta no Portal do Tutor.",
                        [
                            'pet_id' => $pet->id,
                            'action_url' => route('portal.documents.index', ['pet_id' => $pet->id]),
                            'action_label' => 'Visualizar no portal',
                            'idempotency_key' => "clinical_shared:{$type}:{$record->id}:tutor:{$tutor->id}",
                        ]
                    );
                }
            }
        }

        $msg = $new
            ? "{$meta['label']} liberado para visualização no Portal do Tutor."
            : "Visualização de {$meta['label']} no Portal do Tutor foi revogada.";

        return back()->with('success', $msg);
    }
}
