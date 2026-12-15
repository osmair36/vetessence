<?php

namespace App\Services\Portal;

use App\Models\Appointment;
use App\Models\Exam;
use App\Models\HealthCertificate;
use App\Models\Invoice;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\PetExamResult;
use App\Models\Prescription;
use App\Models\Tutor;
use App\Models\Vaccination;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class PortalHealthService
{
    /**
     * Linha do tempo consolidada de saúde de um pet (somente registros autorizados/publicados para o tutor).
     * Não duplica exames vinculados a PetExamResult.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function timelineForPet(Pet $pet, ?string $categoryFilter = null): Collection
    {
        $events = collect();

        // 1. Prontuários publicados
        if (!$categoryFilter || $categoryFilter === 'medical_record') {
            $records = MedicalRecord::withoutGlobalScopes()
                ->with('vet')
                ->where('pet_id', $pet->id)
                ->when(
                    Schema::hasColumn('medical_records', 'shared_with_tutor'),
                    fn ($q) => $q->where(fn ($sub) => $sub->where('shared_with_tutor', true)->orWhereNull('shared_with_tutor'))
                )
                ->orderByDesc('date')
                ->orderByDesc('created_at')
                ->get();

            foreach ($records as $r) {
                $events->push([
                    'date' => $r->date ?? $r->created_at,
                    'category' => 'medical_record',
                    'label' => 'Prontuário / Atendimento',
                    'icon' => 'fa-notes-medical',
                    'color' => 'emerald',
                    'title' => $r->diagnosis ?: ($r->chief_complaint ?: 'Atendimento Clínico'),
                    'subtitle' => $r->vet ? ($r->vet->name . ($r->vet->formatted_crmv ? ' — ' . $r->vet->formatted_crmv : '')) : 'Equipe Veterinária',
                    'details' => $r->portal_summary ?: $r->treatment,
                    'meta' => $r->return_date ? 'Retorno sugerido: ' . $r->return_date->format('d/m/Y') : null,
                    'action_url' => route('portal.medical-records.show', $pet->id),
                    'action_label' => 'Ver prontuário',
                ]);
            }
        }

        // 2. Vacinas e preventivos (histórico aplicado e planejado)
        if (!$categoryFilter || $categoryFilter === 'vaccination') {
            $vaccinations = Vaccination::withoutGlobalScopes()
                ->with('vet')
                ->where('pet_id', $pet->id)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', Vaccination::STATUS_CANCELLED))
                ->get();

            foreach ($vaccinations as $v) {
                $effectiveDate = $v->date ?? $v->scheduled_date ?? $v->created_at;
                $events->push([
                    'date' => $effectiveDate,
                    'category' => 'vaccination',
                    'label' => $v->record_type_label,
                    'icon' => $v->is_vaccine ? 'fa-syringe' : 'fa-shield-alt',
                    'color' => $v->is_overdue ? 'red' : 'blue',
                    'title' => $v->vaccine ?: $v->record_type_label,
                    'subtitle' => trim(implode(' · ', array_filter([
                        $v->status_label,
                        $v->laboratory ? 'Lab: ' . $v->laboratory : null,
                        $v->batch ? 'Lote: ' . $v->batch : null,
                        $v->vet ? $v->vet->name : null,
                    ]))),
                    'details' => $v->effective_due_date
                        ? 'Próxima dose: ' . $v->effective_due_date->format('d/m/Y') . ' (' . $v->classification_label . ')'
                        : null,
                    'meta' => $v->classification_label,
                    'action_url' => route('portal.vaccinations.index', ['pet_id' => $pet->id]),
                    'action_label' => 'Carteira vacinal',
                ]);
            }
        }

        // 3. Exames (PetExamResult liberados + exames legados não duplicados)
        if (!$categoryFilter || $categoryFilter === 'exam') {
            $linkedExamIds = [];

            if (Schema::hasTable('pet_exam_results')) {
                $examResults = PetExamResult::withoutGlobalScopes()
                    ->with(['currentAttachments', 'requestingVet'])
                    ->where('pet_id', $pet->id)
                    ->where('shared_with_tutor', true)
                    ->orderByDesc('exam_date')
                    ->get();

                foreach ($examResults as $er) {
                    if ($er->examable_type === Exam::class && $er->examable_id) {
                        $linkedExamIds[] = (int) $er->examable_id;
                    }

                    $firstPdf = $er->currentAttachments->first();
                    $pdfCount = $er->currentAttachments->count();

                    $events->push([
                        'date' => $er->result_date ?? $er->exam_date ?? $er->created_at,
                        'category' => 'exam',
                        'label' => 'Exame (' . $er->category_label . ')',
                        'icon' => 'fa-flask',
                        'color' => 'amber',
                        'title' => $er->exam_name,
                        'subtitle' => trim(implode(' · ', array_filter([
                            $er->laboratory_name ? 'Lab: ' . $er->laboratory_name : null,
                            $er->requestingVet ? 'Solicitante: ' . $er->requestingVet->name : null,
                            $pdfCount > 0 ? "{$pdfCount} PDF(s) anexado(s)" : null,
                        ]))),
                        'details' => $er->notes,
                        'meta' => $pdfCount > 0 ? 'Laudo PDF disponível' : null,
                        'action_url' => $firstPdf
                            ? route('portal.exams.attachments.view', $firstPdf->id)
                            : route('portal.exams.index', ['pet_id' => $pet->id]),
                        'action_label' => $firstPdf ? 'Abrir PDF' : 'Ver exames',
                        'action_target' => $firstPdf ? '_blank' : null,
                    ]);
                }
            }

            $legacyExams = Exam::withoutGlobalScopes()
                ->where('pet_id', $pet->id)
                ->when(!empty($linkedExamIds), fn ($q) => $q->whereNotIn('id', $linkedExamIds))
                ->get();

            foreach ($legacyExams as $e) {
                $events->push([
                    'date' => $e->result_date ?? $e->date ?? $e->requested_date ?? $e->created_at,
                    'category' => 'exam',
                    'label' => 'Exame',
                    'icon' => 'fa-vial',
                    'color' => 'amber',
                    'title' => $e->type ?? $e->name ?? 'Exame',
                    'subtitle' => $e->lab_name ? 'Lab: ' . $e->lab_name : 'Clínica',
                    'details' => $e->result ? strip_tags((string) $e->result) : null,
                    'meta' => null,
                    'action_url' => route('portal.exams.index', ['pet_id' => $pet->id]),
                    'action_label' => 'Ver exame',
                ]);
            }
        }

        // 4. Receitas publicadas
        if (!$categoryFilter || $categoryFilter === 'prescription') {
            $prescriptions = $this->publishedPrescriptionsForPets(collect([$pet->id]));
            foreach ($prescriptions as $p) {
                $events->push([
                    'date' => $p->prescription_date ?? $p->created_at,
                    'category' => 'prescription',
                    'label' => $p->type_label,
                    'icon' => 'fa-prescription',
                    'color' => 'purple',
                    'title' => $p->medication ?: ('Receita ' . ($p->prescription_number ?? '#' . $p->id)),
                    'subtitle' => $p->resolved_vet ? ($p->resolved_vet->name . ($p->resolved_vet->formatted_crmv ? ' — ' . $p->resolved_vet->formatted_crmv : '')) : 'Veterinário',
                    'details' => $p->general_instructions ?: $p->instructions,
                    'meta' => $p->prescription_number,
                    'action_url' => route('portal.prescriptions.download', $p->id),
                    'action_label' => 'Baixar PDF',
                ]);
            }
        }

        // 5. Certificados Sanitários emitidos e publicados
        if (!$categoryFilter || $categoryFilter === 'document') {
            $certificates = HealthCertificate::withoutGlobalScopes()
                ->with('issuerVet')
                ->where('pet_id', $pet->id)
                ->where('status', 'issued')
                ->when(
                    Schema::hasColumn('health_certificates', 'shared_with_tutor'),
                    fn ($q) => $q->where(fn ($sub) => $sub->where('shared_with_tutor', true)->orWhereNull('shared_with_tutor'))
                )
                ->get();

            foreach ($certificates as $c) {
                $events->push([
                    'date' => $c->issue_date ?? $c->created_at,
                    'category' => 'document',
                    'label' => $c->is_cvi ? 'Certificado Veterinário Internacional (CVI)' : 'Certificado Sanitário',
                    'icon' => 'fa-file-medical',
                    'color' => 'indigo',
                    'title' => 'Certificado ' . ($c->certificate_number ?: '#' . $c->id) . ' — ' . $c->type_label,
                    'subtitle' => trim(implode(' · ', array_filter([
                        $c->formatted_destination !== '-' ? 'Destino: ' . $c->formatted_destination : null,
                        $c->expiration_date ? 'Validade: ' . $c->expiration_date->format('d/m/Y') : null,
                    ]))),
                    'details' => null,
                    'meta' => $c->status_label,
                    'action_url' => route('portal.documents.certificate.download', $c->id),
                    'action_label' => 'Baixar PDF',
                ]);
            }
        }

        // 6. Consultas / Agendamentos
        if (!$categoryFilter || $categoryFilter === 'appointment') {
            $appointments = Appointment::withoutGlobalScopes()
                ->with('vet')
                ->where('pet_id', $pet->id)
                ->orderByDesc('date')
                ->orderByDesc('time')
                ->limit(30)
                ->get();

            foreach ($appointments as $a) {
                $events->push([
                    'date' => $a->date ?? $a->created_at,
                    'category' => 'appointment',
                    'label' => 'Agendamento',
                    'icon' => 'fa-calendar-check',
                    'color' => 'sky',
                    'title' => strip_tags((string) ($a->reason ?: 'Consulta')),
                    'subtitle' => trim(implode(' · ', array_filter([
                        $a->time ? 'Horário: ' . \Carbon\Carbon::parse($a->time)->format('H:i') : null,
                        $a->vet ? $a->vet->name : null,
                    ]))),
                    'details' => null,
                    'meta' => $a->status,
                    'action_url' => route('portal.appointments.show', $a->id),
                    'action_label' => 'Detalhes',
                ]);
            }
        }

        return $events
            ->sortByDesc(fn (array $e) => $e['date'] ? \Carbon\Carbon::parse($e['date'])->timestamp : 0)
            ->values();
    }

    /**
     * Retorna indicadores e listas reais da carteira de vacinação / preventivos do tutor.
     *
     * @return array{all: Collection, overdue: Collection, upcoming: Collection, up_to_date: Collection, counts: array<string, int>}
     */
    public function vaccinationSummary(Tutor $tutor, ?int $petId = null): array
    {
        $petIds = $tutor->pets()->pluck('pets.id');
        if ($petId !== null) {
            $petIds = $petIds->filter(fn ($id) => (int) $id === $petId)->values();
        }

        $all = Vaccination::withoutGlobalScopes()
            ->with(['pet', 'vet'])
            ->whereIn('pet_id', $petIds)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', Vaccination::STATUS_CANCELLED))
            ->orderByDesc('date')
            ->orderByDesc('scheduled_date')
            ->orderByDesc('id')
            ->get();

        $overdue = $all->filter(fn (Vaccination $v) => $v->classification === 'overdue')
            ->sortBy(fn (Vaccination $v) => $v->effective_due_date?->timestamp ?? 0)
            ->values();

        $upcoming = $all->filter(fn (Vaccination $v) => in_array($v->classification, ['due_today', 'next_7_days', 'next_30_days', 'scheduled'], true))
            ->sortBy(fn (Vaccination $v) => $v->effective_due_date?->timestamp ?? PHP_INT_MAX)
            ->values();

        $upToDate = $all->filter(fn (Vaccination $v) => ($v->status ?? Vaccination::STATUS_APPLIED) === Vaccination::STATUS_APPLIED && $v->classification !== 'overdue')
            ->values();

        return [
            'all' => $all,
            'overdue' => $overdue,
            'upcoming' => $upcoming,
            'up_to_date' => $upToDate,
            'counts' => [
                'total' => $all->count(),
                'overdue' => $overdue->count(),
                'upcoming' => $upcoming->count(),
                'up_to_date' => $upToDate->count(),
            ],
        ];
    }

    /**
     * Receitas publicadas vinculadas aos pets do tutor (por pet_id direto ou via medical_record).
     *
     * @param  Collection<int, int>  $petIds
     * @return Collection<int, Prescription>
     */
    public function publishedPrescriptionsForPets(Collection $petIds): Collection
    {
        if ($petIds->isEmpty()) {
            return collect();
        }

        $hasPetIdCol = Schema::hasColumn('prescriptions', 'pet_id');
        $hasItemsTable = Schema::hasTable('prescription_items');

        $relations = ['medicalRecord.pet', 'medicalRecord.vet', 'creator'];
        if ($hasPetIdCol) {
            $relations[] = 'pet';
            $relations[] = 'vet';
        }
        if ($hasItemsTable) {
            $relations[] = 'items';
        }

        return Prescription::withoutGlobalScopes()
            ->with($relations)
            ->where(function ($q) use ($petIds, $hasPetIdCol) {
                $q->whereHas('medicalRecord', fn ($mq) => $mq->withoutGlobalScopes()->whereIn('pet_id', $petIds));
                if ($hasPetIdCol) {
                    $q->orWhereIn('pet_id', $petIds);
                }
            })
            ->when(
                Schema::hasColumn('prescriptions', 'shared_with_tutor'),
                fn ($q) => $q->where(fn ($sub) => $sub->where('shared_with_tutor', true)->orWhereNull('shared_with_tutor'))
            )
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Biblioteca unificada de documentos autorizados do tutor (laudos PDF, receitas, certificados, faturas).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function documentsForTutor(Tutor $tutor, ?int $petId = null, ?string $typeFilter = null): Collection
    {
        $petIds = $tutor->pets()->pluck('pets.id');
        if ($petId !== null) {
            $petIds = $petIds->filter(fn ($id) => (int) $id === $petId)->values();
        }

        $docs = collect();

        // 1. Laudos e Exames em PDF (somente shared_with_tutor = true)
        if ((!$typeFilter || $typeFilter === 'exam') && Schema::hasTable('pet_exam_results') && $petIds->isNotEmpty()) {
            $results = PetExamResult::withoutGlobalScopes()
                ->with(['pet', 'currentAttachments'])
                ->whereIn('pet_id', $petIds)
                ->where('shared_with_tutor', true)
                ->orderByDesc('exam_date')
                ->get();

            foreach ($results as $er) {
                foreach ($er->currentAttachments as $att) {
                    $docs->push([
                        'type' => 'exam',
                        'type_label' => 'Laudo / Exame PDF',
                        'icon' => 'fa-file-pdf',
                        'color' => 'amber',
                        'title' => $er->exam_name . ' — ' . $att->original_name,
                        'pet_name' => $er->pet?->name ?? '-',
                        'date' => $er->result_date ?? $er->exam_date ?? $att->created_at,
                        'subtitle' => trim(implode(' · ', array_filter([
                            $er->category_label,
                            $er->laboratory_name,
                        ]))),
                        'view_url' => route('portal.exams.attachments.view', $att->id),
                        'download_url' => route('portal.exams.attachments.download', $att->id),
                    ]);
                }
            }
        }

        // 2. Receitas publicadas
        if ((!$typeFilter || $typeFilter === 'prescription') && $petIds->isNotEmpty()) {
            foreach ($this->publishedPrescriptionsForPets($petIds) as $p) {
                $docs->push([
                    'type' => 'prescription',
                    'type_label' => $p->type_label,
                    'icon' => 'fa-prescription',
                    'color' => 'purple',
                    'title' => $p->medication ?: ('Receita ' . ($p->prescription_number ?? '#' . $p->id)),
                    'pet_name' => $p->resolved_pet?->name ?? '-',
                    'date' => $p->prescription_date ?? $p->created_at,
                    'subtitle' => $p->resolved_vet?->name ?? 'Veterinário',
                    'view_url' => null,
                    'download_url' => route('portal.prescriptions.download', $p->id),
                ]);
            }
        }

        // 3. Certificados Sanitários / Atestados emitidos e publicados
        if ((!$typeFilter || $typeFilter === 'certificate') && $petIds->isNotEmpty()) {
            $certs = HealthCertificate::withoutGlobalScopes()
                ->with(['pet', 'issuerVet'])
                ->whereIn('pet_id', $petIds)
                ->where('status', 'issued')
                ->when(
                    Schema::hasColumn('health_certificates', 'shared_with_tutor'),
                    fn ($q) => $q->where(fn ($sub) => $sub->where('shared_with_tutor', true)->orWhereNull('shared_with_tutor'))
                )
                ->orderByDesc('issue_date')
                ->get();

            foreach ($certs as $c) {
                $docs->push([
                    'type' => 'certificate',
                    'type_label' => $c->is_cvi ? 'CVI' : 'Certificado Sanitário',
                    'icon' => 'fa-file-medical',
                    'color' => 'indigo',
                    'title' => ($c->certificate_number ?: 'Certificado #' . $c->id) . ' — ' . $c->type_label,
                    'pet_name' => $c->pet?->name ?? '-',
                    'date' => $c->issue_date ?? $c->created_at,
                    'subtitle' => $c->expiration_date ? 'Validade até ' . $c->expiration_date->format('d/m/Y') : 'Emitido',
                    'view_url' => null,
                    'download_url' => route('portal.documents.certificate.download', $c->id),
                ]);
            }
        }

        // 4. Faturas / Recibos
        if (!$typeFilter || $typeFilter === 'invoice') {
            $invoices = Invoice::withoutGlobalScopes()
                ->with('pet')
                ->where('tutor_id', $tutor->id)
                ->when($petId !== null, fn ($q) => $q->where('pet_id', $petId))
                ->orderByDesc('created_at')
                ->get();

            foreach ($invoices as $inv) {
                $docs->push([
                    'type' => 'invoice',
                    'type_label' => 'Fatura / Comprovante',
                    'icon' => 'fa-file-invoice-dollar',
                    'color' => 'emerald',
                    'title' => 'Fatura ' . ($inv->invoice_number ?: '#' . $inv->id),
                    'pet_name' => $inv->pet?->name ?? 'Geral',
                    'date' => $inv->created_at,
                    'subtitle' => 'R$ ' . number_format((float) ($inv->total ?? 0), 2, ',', '.'),
                    'view_url' => route('portal.invoices.show', $inv->id),
                    'download_url' => route('portal.invoices.download', $inv->id),
                ]);
            }
        }

        return $docs
            ->sortByDesc(fn (array $d) => $d['date'] ? \Carbon\Carbon::parse($d['date'])->timestamp : 0)
            ->values();
    }
}
