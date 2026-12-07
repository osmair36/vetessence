<?php

namespace App\Http\Controllers;

use App\Models\Pet;
use App\Models\MedicalRecord;
use App\Models\Vaccination;
use App\Models\Exam;
use App\Models\ImagingExam;
use App\Models\LaboratoryOrder;
use App\Models\PetExamResult;
use App\Models\Surgery;
use App\Models\Hospitalization;
use App\Models\Invoice;
use Illuminate\Support\Facades\Schema;

class PatientTimelineController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:pets.view');
    }

    public function index(Pet $pet)
    {
        $hasExamResults = Schema::hasTable('pet_exam_results');
        $pet->load('tutors');

        $events = collect();

        foreach ($pet->medicalRecords as $r) {
            $events->push([
                'date' => $r->created_at,
                'type' => 'Prontuário',
                'icon' => 'fa-notes-medical',
                'color' => 'success',
                'summary' => $r->diagnosis ?? $r->chief_complaint ?? 'Atendimento',
                'url' => route('medical-records.show', $r),
            ]);
        }

        foreach ($pet->vaccinations as $v) {
            $events->push([
                'date' => $v->date ?? $v->scheduled_date ?? $v->created_at,
                'type' => $v->record_type_label,
                'icon' => $v->is_vaccine ? 'fa-syringe' : 'fa-shield-virus',
                'color' => $v->is_vaccine ? 'info' : 'warning',
                'summary' => $v->vaccine
                    . ($v->status === 'scheduled' ? ' (Planejada)' : ($v->status === 'cancelled' ? ' (Cancelada)' : ''))
                    . ($v->batch ? " (lote {$v->batch})" : ''),
                'url' => route('vaccinations.show', $v),
            ]);
        }

        foreach ($pet->appointments as $a) {
            $events->push([
                'date' => $a->start_time,
                'type' => 'Consulta',
                'icon' => 'fa-calendar-check',
                'color' => 'primary',
                'summary' => 'Status: ' . ($a->status ?? 'agendado'),
                'url' => route('appointments.show', $a),
            ]);
        }

        // Mapa de resultados vinculados para enriquecer eventos existentes SEM duplicar
        $linkedResultsByKey = collect();
        $externalResults = collect();
        if ($hasExamResults) {
            $allResults = PetExamResult::with('currentAttachments')
                ->where('pet_id', $pet->id)
                ->get();

            foreach ($allResults as $res) {
                if ($res->examable_type && $res->examable_id) {
                    $linkedResultsByKey->put($res->examable_type . '#' . $res->examable_id, $res);
                } else {
                    $externalResults->push($res);
                }
            }
        }

        $canViewPdf = auth()->user()?->can('exam-results.view') ?? false;

        $buildPdfMeta = function (?PetExamResult $res) use ($pet, $canViewPdf): array {
            if (!$res || $res->currentAttachments->isEmpty()) {
                return ['has_pdf' => false, 'pdf_count' => 0, 'pdf_url' => null, 'laboratory' => $res?->laboratory_name];
            }
            $firstAtt = $res->currentAttachments->first();
            return [
                'has_pdf' => true,
                'pdf_count' => $res->currentAttachments->count(),
                'pdf_url' => $canViewPdf ? route('pets.exam-results.attachments.viewer', [$pet, $firstAtt]) : null,
                'laboratory' => $res->laboratory_name,
            ];
        };

        // 1. Exames legados (exams) — enriquecidos se tiverem PDF
        foreach ($pet->exams as $e) {
            $linkedRes = $linkedResultsByKey->get(Exam::class . '#' . $e->id);
            $pdfMeta = $buildPdfMeta($linkedRes);
            $events->push([
                'date' => $e->requested_date ?? $e->date ?? $e->created_at,
                'type' => 'Exame',
                'icon' => 'fa-flask',
                'color' => 'warning',
                'summary' => ($e->type ?? 'Exame')
                    . ($pdfMeta['laboratory'] ? " — Lab.: {$pdfMeta['laboratory']}" : ($e->lab_name ? " — Lab.: {$e->lab_name}" : '')),
                'url' => route('exams.show', $e),
                'has_pdf' => $pdfMeta['has_pdf'],
                'pdf_count' => $pdfMeta['pdf_count'],
                'pdf_url' => $pdfMeta['pdf_url'],
            ]);
        }

        // 2. Solicitações de Exames Laboratoriais (laboratory_orders) — enriquecidas se tiverem PDF
        $labOrders = LaboratoryOrder::with('tests')->where('pet_id', $pet->id)->get();
        foreach ($labOrders as $lo) {
            $linkedRes = $linkedResultsByKey->get(LaboratoryOrder::class . '#' . $lo->id);
            $pdfMeta = $buildPdfMeta($linkedRes);
            $testNames = $lo->tests->pluck('test_name')->filter()->join(', ');
            $events->push([
                'date' => $lo->order_date ?? $lo->created_at,
                'type' => 'Exame Laboratorial',
                'icon' => 'fa-vials',
                'color' => 'info',
                'summary' => ($testNames ?: $lo->order_number)
                    . ($pdfMeta['laboratory'] ? " — Lab.: {$pdfMeta['laboratory']}" : ($lo->lab_name ? " — Lab.: {$lo->lab_name}" : '')),
                'url' => route('laboratory-orders.show', [$lo, 'return_to' => 'pet']),
                'has_pdf' => $pdfMeta['has_pdf'],
                'pdf_count' => $pdfMeta['pdf_count'],
                'pdf_url' => $pdfMeta['pdf_url'],
            ]);
        }

        // 3. Exames de Imagem (imaging_exams) — enriquecidos se tiverem PDF
        $imagingExams = ImagingExam::where('pet_id', $pet->id)->get();
        foreach ($imagingExams as $ie) {
            $linkedRes = $linkedResultsByKey->get(ImagingExam::class . '#' . $ie->id);
            $pdfMeta = $buildPdfMeta($linkedRes);
            $events->push([
                'date' => $ie->exam_date ?? $ie->created_at,
                'type' => 'Exame de Imagem',
                'icon' => 'fa-x-ray',
                'color' => 'primary',
                'summary' => trim(($ie->exam_type ?: 'Imagem') . ($ie->region ? " ({$ie->region})" : ''))
                    . ($pdfMeta['laboratory'] ? " — {$pdfMeta['laboratory']}" : ''),
                'url' => route('imaging-exams.show', $ie),
                'has_pdf' => $pdfMeta['has_pdf'],
                'pdf_count' => $pdfMeta['pdf_count'],
                'pdf_url' => $pdfMeta['pdf_url'],
            ]);
        }

        // 4. Resultados de Exames Externos (registrados diretamente na ficha do pet)
        foreach ($externalResults as $ext) {
            $pdfMeta = $buildPdfMeta($ext);
            $events->push([
                'date' => $ext->exam_date ?? $ext->created_at,
                'type' => 'Exame Externo (' . $ext->category_label . ')',
                'icon' => 'fa-file-pdf',
                'color' => 'teal',
                'summary' => $ext->exam_name
                    . ($ext->laboratory_name ? " — Lab.: {$ext->laboratory_name}" : ''),
                'url' => route('pets.show', $pet) . '#card-exames',
                'has_pdf' => $pdfMeta['has_pdf'],
                'pdf_count' => $pdfMeta['pdf_count'],
                'pdf_url' => $pdfMeta['pdf_url'],
            ]);
        }

        foreach ($pet->surgeries as $s) {
            $events->push([
                'date' => $s->date ?? $s->created_at,
                'type' => 'Cirurgia',
                'icon' => 'fa-user-md',
                'color' => 'danger',
                'summary' => $s->surgery_type ?? 'Procedimento cirúrgico',
                'url' => route('surgeries.show', $s),
            ]);
        }

        $hospitalizations = Hospitalization::where('pet_id', $pet->id)->get();
        foreach ($hospitalizations as $h) {
            $events->push([
                'date' => $h->admission_date,
                'type' => 'Internação',
                'icon' => 'fa-procedures',
                'color' => 'secondary',
                'summary' => 'Admitido: ' . ($h->admission_reason ?? '') . ($h->discharged_at ? ' | Alta: ' . $h->discharged_at->format('d/m/Y') : ''),
                'url' => route('hospitalizations.show', $h),
            ]);
        }

        foreach ($pet->invoices as $i) {
            $events->push([
                'date' => $i->created_at,
                'type' => 'Fatura',
                'icon' => 'fa-file-invoice-dollar',
                'color' => 'dark',
                'summary' => 'R$ ' . number_format($i->total, 2, ',', '.') . ' — ' . ($i->status ?? ''),
                'url' => route('invoices.show', $i),
            ]);
        }

        $events = $events->sortByDesc('date')->values();

        return view('pets.timeline', compact('pet', 'events'));
    }
}
