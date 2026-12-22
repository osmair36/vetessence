<?php

namespace App\Http\Controllers;

use App\Events\ProcedurePerformed;
use App\Models\Branch;
use App\Models\Pet;
use App\Models\Product;
use App\Models\User;
use App\Models\Vaccination;
use App\Services\ApplicationScheduleService;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class VaccinationController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(Gate::any(['vacinas', 'parasitario']), 403);
            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $hasUnifiedCols = Schema::hasColumn('vaccinations', 'record_type');
        $hasScheduledCol = Schema::hasColumn('vaccinations', 'scheduled_date');

        $query = Vaccination::with(['pet.tutors', 'vet', 'product']);

        if ($request->filled('pet_id')) {
            $query->where('pet_id', $request->pet_id);
        }

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->product_id);
        }

        if ($hasUnifiedCols && $request->filled('record_type') && in_array($request->record_type, Vaccination::VALID_RECORD_TYPES, true)) {
            $query->where('record_type', $request->record_type);
        }

        if ($request->filled('status')) {
            if ($request->status === 'overdue') {
                $query->overduePreventive();
            } elseif ($request->status === Vaccination::MANUAL_STATUS_AVISADO && Schema::hasColumn('vaccinations', 'manual_status')) {
                $query->where('manual_status', Vaccination::MANUAL_STATUS_AVISADO);
            } elseif (in_array($request->status, [Vaccination::STATUS_APPLIED, Vaccination::STATUS_SCHEDULED, Vaccination::STATUS_CANCELLED], true)) {
                $query->where('status', $request->status);
            }
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->search);
            $query->where(function ($q) use ($term, $hasUnifiedCols) {
                $q->where('vaccine', 'like', "%{$term}%")
                  ->orWhere('laboratory', 'like', "%{$term}%")
                  ->orWhere('manufacturer', 'like', "%{$term}%")
                  ->orWhere('batch', 'like', "%{$term}%")
                  ->orWhereHas('pet', fn ($pq) => $pq->where('name', 'like', "%{$term}%"));
                if ($hasUnifiedCols) {
                    $q->orWhere('active_ingredient', 'like', "%{$term}%");
                }
            });
        }

        if ($request->filled('date_from')) {
            $from = $request->date_from;
            $query->where(function ($q) use ($from, $hasScheduledCol) {
                $q->whereDate('date', '>=', $from);
                if ($hasScheduledCol) {
                    $q->orWhere(function ($sub) use ($from) {
                        $sub->whereNull('date')->whereDate('scheduled_date', '>=', $from);
                    });
                }
            });
        }

        if ($request->filled('date_to')) {
            $to = $request->date_to;
            $query->where(function ($q) use ($to, $hasScheduledCol) {
                $q->whereDate('date', '<=', $to);
                if ($hasScheduledCol) {
                    $q->orWhere(function ($sub) use ($to) {
                        $sub->whereNull('date')->whereDate('scheduled_date', '<=', $to);
                    });
                }
            });
        }

        if ($hasScheduledCol) {
            $query->orderByRaw('CASE WHEN COALESCE(date, scheduled_date) IS NULL THEN 1 ELSE 0 END ASC')
                ->orderByRaw('COALESCE(date, scheduled_date) DESC');
        } else {
            $query->orderByRaw('CASE WHEN date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('date', 'desc');
        }

        $vaccinations = $query
            ->orderBy('next_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(20);

        $pets = Pet::where('is_active', true)->select('id', 'name')->orderBy('name')->get();
        $products = Product::where('is_active', true)->select('id', 'name')->orderBy('name')->get();

        return view('vaccinations.index', compact('vaccinations', 'pets', 'products'));
    }

    public function create(Request $request)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();
        $completingVaccination = $request->complete_vaccination_id
            ? Vaccination::with('pet.tutors')->find($request->complete_vaccination_id)
            : null;
        $selectedPet = $completingVaccination?->pet
            ?? ($request->pet_id ? Pet::with('tutors')->find($request->pet_id) : null);
        $products = Product::with('category')->where('is_active', true)->orderBy('name')->get();
        $laboratories = $this->getKnownLaboratories();
        $vaccineOptions = $this->getKnownVaccineOptions();
        $returnTo = $request->query('return_to');
        $requestedType = $request->query('record_type');
        $defaultRecordType = $completingVaccination?->record_type
            ?: (in_array($requestedType, Vaccination::VALID_RECORD_TYPES, true) ? $requestedType : '');
        $submissionToken = (string) Str::uuid();

        return view('vaccinations.create', compact(
            'pets',
            'veterinarians',
            'selectedPet',
            'products',
            'laboratories',
            'completingVaccination',
            'vaccineOptions',
            'returnTo',
            'defaultRecordType',
            'submissionToken'
        ));
    }

    public function store(Request $request)
    {
        $returnTo = $request->input('return_to');
        $submissionToken = trim((string) $request->input('submission_token', ''));

        // Proteção contra duplo clique / reenvio do mesmo formulário no backend
        if ($submissionToken !== '') {
            $usedTokens = (array) $request->session()->get('vaccination_used_tokens', []);
            if (in_array($submissionToken, $usedTokens, true)) {
                $targetUrl = safe_return_to(
                    $returnTo,
                    route('vaccinations.index'),
                    $request->integer('pet_id') ?: null,
                    'card-vacinas'
                );
                return redirect()->to($targetUrl)->with('info', 'Este registro já havia sido salvo (envio duplicado ignorado).');
            }
        }

        // Aceita alias product_name caso algum formulário/cliente envie assim
        if (!$request->filled('vaccine') && $request->filled('product_name')) {
            $request->merge(['vaccine' => $request->input('product_name')]);
        }

        $hasUnifiedCols = Schema::hasColumn('vaccinations', 'record_type')
            && Schema::hasColumn('vaccinations', 'scheduled_date');
        $isSeriesMode = $request->boolean('schedule_future') && $hasUnifiedCols;
        $firstAlreadyApplied = !$isSeriesMode || $request->boolean('first_already_applied', true);

        $rules = [
            'pet_id' => 'required|exists:pets,id',
            'record_type' => 'required|in:vaccine,dewormer,antiparasitic,medication',
            'parasite_subtype' => 'nullable|string|max:50',
            'vaccine' => 'required|string|max:150',
            'active_ingredient' => 'nullable|string|max:200',
            'date' => 'required|date',
            'next_date' => 'nullable|date|after_or_equal:date',
            'next_date_manual' => 'nullable|boolean',
            'batch' => 'nullable|string|max:50',
            'lot' => 'nullable|string|max:50',
            'laboratory' => 'nullable|string|max:100',
            'manufacturer' => 'nullable|string|max:100',
            'dose' => 'nullable|string|max:100',
            'vet_id' => $firstAlreadyApplied ? 'required|exists:users,id' : 'nullable|exists:users,id',
            'product_id' => 'nullable|exists:products,id',
            'medical_record_id' => 'nullable|exists:medical_records,id',
            'notes' => 'nullable|string',
            'complete_vaccination_id' => 'nullable|exists:vaccinations,id',
            'planned_dates' => 'nullable|array',
            'planned_dates.*' => 'nullable|date',
        ];

        if ($isSeriesMode) {
            $rules['future_count'] = 'required|integer|min:1|max:24';
            $rules['interval_value'] = 'required|integer|min:1|max:730';
            $rules['interval_unit'] = 'required|in:days,weeks,months';
        }

        $validated = $request->validate($rules, [
            'record_type.required' => 'Selecione a classificação do registro (Vacina, Vermífugo, Antiparasitário ou Medicamento).',
            'record_type.in' => 'Classificação inválida. Escolha Vacina, Vermífugo, Antiparasitário ou Medicamento.',
        ]);

        $explicitPendingId = $validated['complete_vaccination_id'] ?? null;
        $wasManual = (bool) ($validated['next_date_manual'] ?? false);
        $recordType = $validated['record_type'];
        $scheduleContext = match ($recordType) {
            Vaccination::TYPE_VACCINE => 'vaccination',
            Vaccination::TYPE_MEDICATION => 'general',
            default => 'parasite_control',
        };

        $product = !empty($validated['product_id']) ? Product::find($validated['product_id']) : null;
        $pet = Pet::find($validated['pet_id']);
        $scheduleService = app(ApplicationScheduleService::class);

        $lab = $validated['laboratory'] ?? $validated['manufacturer'] ?? null;
        $batch = $validated['batch'] ?? $validated['lot'] ?? null;
        $parasiteSubtype = in_array($recordType, [Vaccination::TYPE_VACCINE, Vaccination::TYPE_MEDICATION], true)
            ? null
            : ($validated['parasite_subtype'] ?? ($recordType === Vaccination::TYPE_DEWORMER ? 'intestinal' : null));

        $baseAttributes = [
            'pet_id' => $validated['pet_id'],
            'record_type' => $recordType,
            'parasite_subtype' => $parasiteSubtype,
            'vaccine' => trim($validated['vaccine']),
            'active_ingredient' => $validated['active_ingredient'] ?? null,
            'batch' => $batch,
            'lot' => $batch,
            'laboratory' => $lab,
            'manufacturer' => $lab,
            'dose' => $validated['dose'] ?? null,
            'vet_id' => $validated['vet_id'] ?? null,
            'product_id' => $validated['product_id'] ?? null,
            'medical_record_id' => $validated['medical_record_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ];

        // MODO 1: Registro único (aplicação realizada)
        if (!$isSeriesMode) {
            $nextDate = $scheduleService->resolveNextDateForPersistence(
                $validated['next_date'] ?? null,
                $wasManual,
                $validated['date'],
                $product,
                $pet,
                $baseAttributes['vaccine'],
                $scheduleContext,
                null,
                $baseAttributes['dose'] ?? null
            );

            $data = array_merge($baseAttributes, [
                'date' => $validated['date'],
                'next_date' => $nextDate,
                'status' => Vaccination::STATUS_APPLIED,
                'completed_at' => now(),
            ]);

            $vaccination = Vaccination::create($data);

            $this->markSubmissionTokenUsed($request, $submissionToken);

            // Conclui automaticamente pendência anterior correspondente da mesma categoria/item
            app(VaccinationNotificationCenterService::class)
                ->autoCompletePreviousForNewVaccination($vaccination, $explicitPendingId ? (int) $explicitPendingId : null);

            event(new ProcedurePerformed($vaccination));

            $typeLabel = $vaccination->record_type_label;
            $successMessage = "{$typeLabel} \"{$vaccination->vaccine}\" registrado(a) com sucesso!";

            if ($request->boolean('save_and_new')) {
                return redirect()->route('vaccinations.create', array_filter([
                    'pet_id' => $vaccination->pet_id,
                    'record_type' => $vaccination->record_type,
                    'return_to' => $returnTo,
                ]))->with('success', $successMessage . ' Você já pode lançar o próximo registro.');
            }

            $targetUrl = safe_return_to($returnTo, route('vaccinations.index'), $vaccination->pet_id, 'card-vacinas');
            return redirect()->to($targetUrl)->with('success', $successMessage);
        }

        // MODO 2: Programação de série recorrente de aplicações futuras
        $count = (int) $validated['future_count'];
        $intervalVal = (int) $validated['interval_value'];
        $intervalUnit = (string) $validated['interval_unit'];
        $intervalDaysApprox = match ($intervalUnit) {
            'weeks' => $intervalVal * 7,
            'months' => $intervalVal * 30,
            default => $intervalVal,
        };

        $groupId = (string) Str::uuid();
        $baseDate = Carbon::parse($validated['date'])->startOfDay();
        $customPlannedDates = collect($validated['planned_dates'] ?? [])
            ->filter(fn ($d) => is_string($d) && trim($d) !== '')
            ->values()
            ->all();
        $createdCount = 0;
        $skippedDuplicates = 0;
        $firstAppliedModel = null;

        $formatSeriesDose = function (?string $rawDose, int $seq, int $total): string {
            $trimmed = trim((string) ($rawDose ?? ''));
            if ($trimmed === '' || preg_match('/^\d+\s*ª\s*dose(\s*\(\d+\/\d+\))?$/iu', $trimmed)) {
                return "{$seq}ª dose ({$seq}/{$total})";
            }
            return $trimmed;
        };

        DB::transaction(function () use (
            $baseAttributes,
            $baseDate,
            $count,
            $intervalVal,
            $intervalUnit,
            $intervalDaysApprox,
            $groupId,
            $firstAlreadyApplied,
            $customPlannedDates,
            $formatSeriesDose,
            $scheduleService,
            &$createdCount,
            &$skippedDuplicates,
            &$firstAppliedModel
        ) {
            $dates = [];
            $cursor = $baseDate->copy();
            $createdScheduledCount = 0;

            if ($firstAlreadyApplied) {
                $total = $count + 1;
                for ($i = 1; $i <= $count; $i++) {
                    if (!empty($customPlannedDates[$i - 1])) {
                        $cursor = Carbon::parse($customPlannedDates[$i - 1])->startOfDay();
                    } else {
                        $cursor = $scheduleService->addInterval($cursor, $intervalVal, $intervalUnit) ?? $cursor->copy()->addDays($intervalDaysApprox);
                    }
                    $dates[] = ['seq' => $i + 1, 'total' => $total, 'date' => $cursor->copy()];
                }

                $firstNext = $dates[0]['date'] ?? $scheduleService->addInterval($baseDate, $intervalVal, $intervalUnit);

                $firstAppliedModel = Vaccination::create(array_merge($baseAttributes, [
                    'dose' => $formatSeriesDose($baseAttributes['dose'] ?? null, 1, $total),
                    'date' => $baseDate->format('Y-m-d'),
                    'scheduled_date' => $baseDate->format('Y-m-d'),
                    'next_date' => $firstNext?->format('Y-m-d'),
                    'status' => Vaccination::STATUS_APPLIED,
                    'followup_status' => $firstNext ? Vaccination::FOLLOWUP_PENDING : Vaccination::FOLLOWUP_NONE,
                    'schedule_group_id' => $groupId,
                    'sequence_number' => 1,
                    'sequence_total' => $total,
                    'interval_days' => $intervalDaysApprox,
                    'completed_at' => now(),
                ]));
                $createdCount++;
            } else {
                for ($i = 0; $i < $count; $i++) {
                    if (!empty($customPlannedDates[$i])) {
                        $cursor = Carbon::parse($customPlannedDates[$i])->startOfDay();
                    } elseif ($i > 0) {
                        $cursor = $scheduleService->addInterval($cursor, $intervalVal, $intervalUnit) ?? $cursor->copy()->addDays($intervalDaysApprox);
                    }
                    $dates[] = ['seq' => $i + 1, 'total' => $count, 'date' => $cursor->copy()];
                }
            }

            foreach ($dates as $idx => $entry) {
                $targetDateStr = $entry['date']->format('Y-m-d');
                $nextInSeries = isset($dates[$idx + 1]) ? $dates[$idx + 1]['date']->format('Y-m-d') : null;

                // Anti-duplicação: não criar agendamento planejado duplicado para mesmo pet, item e data
                $exists = Vaccination::where('pet_id', $baseAttributes['pet_id'])
                    ->where('status', Vaccination::STATUS_SCHEDULED)
                    ->whereDate('scheduled_date', $targetDateStr)
                    ->whereRaw('LOWER(vaccine) = ?', [mb_strtolower($baseAttributes['vaccine'])])
                    ->exists();

                if ($exists) {
                    $skippedDuplicates++;
                    continue;
                }

                Vaccination::create(array_merge($baseAttributes, [
                    'dose' => $formatSeriesDose($baseAttributes['dose'] ?? null, (int) $entry['seq'], (int) $entry['total']),
                    'date' => null,
                    'scheduled_date' => $targetDateStr,
                    'next_date' => $nextInSeries,
                    'batch' => null,
                    'lot' => null,
                    'status' => Vaccination::STATUS_SCHEDULED,
                    'followup_status' => Vaccination::FOLLOWUP_PENDING,
                    'schedule_group_id' => $groupId,
                    'sequence_number' => $entry['seq'],
                    'sequence_total' => $entry['total'],
                    'interval_days' => $intervalDaysApprox,
                ]));
                $createdCount++;
                $createdScheduledCount++;
            }

            // Anti-duplicação de notificação: quando as doses futuras planejadas existem como registros próprios (status=scheduled),
            // a 1ª dose já aplicada marca followup_status=completed para que apenas a próxima dose planejada dispare lembretes.
            if ($firstAppliedModel && $createdScheduledCount > 0) {
                $firstAppliedModel->update(['followup_status' => Vaccination::FOLLOWUP_COMPLETED]);
            }
        });

        $this->markSubmissionTokenUsed($request, $submissionToken);

        // Estoque e conclusão automática ocorrem SOMENTE se a 1ª dose foi efetivamente aplicada
        if ($firstAppliedModel) {
            app(VaccinationNotificationCenterService::class)
                ->autoCompletePreviousForNewVaccination($firstAppliedModel, $explicitPendingId ? (int) $explicitPendingId : null);
            event(new ProcedurePerformed($firstAppliedModel));
        }

        $msg = "Programação registrada: {$createdCount} registro(s) criado(s) para {$baseAttributes['vaccine']}.";
        if ($skippedDuplicates > 0) {
            $msg .= " ({$skippedDuplicates} agendamento(s) já existente(s) na mesma data foram ignorados para evitar duplicidade.)";
        }

        $targetUrl = safe_return_to($returnTo, route('vaccinations.index'), $baseAttributes['pet_id'], 'card-vacinas');
        return redirect()->to($targetUrl)->with('success', $msg);
    }

    public function show(Request $request, Vaccination $vaccination)
    {
        $vaccination->load(['pet.tutors', 'vet', 'product', 'reminders.sentByUser']);
        $series = $vaccination->seriesItems();
        $veterinarians = $this->getVeterinarians($vaccination->vet_id);
        $returnTo = $request->query('return_to');

        return view('vaccinations.show', compact('vaccination', 'series', 'veterinarians', 'returnTo'));
    }

    public function edit(Request $request, Vaccination $vaccination)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians($vaccination->vet_id);
        $products = Product::with('category')->where('is_active', true)->orderBy('name')->get();
        $laboratories = $this->getKnownLaboratories();
        $vaccineOptions = $this->getKnownVaccineOptions($vaccination->vaccine);
        $returnTo = $request->query('return_to');

        return view('vaccinations.edit', compact(
            'vaccination',
            'pets',
            'veterinarians',
            'products',
            'laboratories',
            'vaccineOptions',
            'returnTo'
        ));
    }

    public function update(Request $request, Vaccination $vaccination)
    {
        $isScheduled = $vaccination->status === Vaccination::STATUS_SCHEDULED;

        if (!$request->filled('vaccine') && $request->filled('product_name')) {
            $request->merge(['vaccine' => $request->input('product_name')]);
        }

        $validated = $request->validate([
            'record_type' => 'nullable|in:vaccine,dewormer,antiparasitic,medication',
            'parasite_subtype' => 'nullable|string|max:50',
            'vaccine' => 'required|string|max:150',
            'active_ingredient' => 'nullable|string|max:200',
            'manual_status' => 'nullable|in:' . implode(',', array_keys(Vaccination::MANUAL_STATUS_OPTIONS)),
            'date' => $isScheduled ? 'nullable|date' : 'required|date',
            'scheduled_date' => $isScheduled ? 'required|date' : 'nullable|date',
            'next_date' => $isScheduled ? 'nullable|date' : 'nullable|date|after_or_equal:date',
            'next_date_manual' => 'nullable|boolean',
            'batch' => 'nullable|string|max:50',
            'lot' => 'nullable|string|max:50',
            'laboratory' => 'nullable|string|max:100',
            'manufacturer' => 'nullable|string|max:100',
            'dose' => 'nullable|string|max:100',
            'vet_id' => ($isScheduled || $vaccination->vet_id === null) ? 'nullable|exists:users,id' : 'required|exists:users,id',
            'product_id' => 'nullable|exists:products,id',
            'notes' => 'nullable|string',
        ]);

        $requestedManualStatus = $validated['manual_status'] ?? null;
        unset($validated['manual_status']);

        $wasManual = (bool) ($validated['next_date_manual'] ?? true);
        unset($validated['next_date_manual']);

        $validated['record_type'] = $validated['record_type'] ?? ($vaccination->record_type ?? Vaccination::TYPE_VACCINE);
        $validated['vaccine'] = trim($validated['vaccine']);

        if (in_array($validated['record_type'], [Vaccination::TYPE_VACCINE, Vaccination::TYPE_MEDICATION], true)) {
            $validated['parasite_subtype'] = null;
        }

        if (array_key_exists('laboratory', $validated) || array_key_exists('manufacturer', $validated)) {
            $lab = $validated['laboratory'] ?? $validated['manufacturer'] ?? null;
            $validated['laboratory'] = $lab;
            $validated['manufacturer'] = $lab;
        }

        if (array_key_exists('batch', $validated)) {
            $validated['lot'] = $validated['batch'];
        }

        if (!$isScheduled && !empty($validated['date'])) {
            $product = !empty($validated['product_id']) ? Product::find($validated['product_id']) : null;
            $pet = Pet::find($vaccination->pet_id);
            $ctx = match ($validated['record_type']) {
                Vaccination::TYPE_VACCINE => 'vaccination',
                Vaccination::TYPE_MEDICATION => 'general',
                default => 'parasite_control',
            };
            $validated['next_date'] = app(ApplicationScheduleService::class)->resolveNextDateForPersistence(
                $validated['next_date'] ?? null,
                $wasManual,
                $validated['date'],
                $product,
                $pet,
                $validated['vaccine'],
                $ctx,
                $vaccination->id,
                $validated['dose'] ?? null
            );
        }

        $vaccination->update($validated);

        if ($requestedManualStatus) {
            $vaccination->applyManualStatus($requestedManualStatus);
        }

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('vaccinations.index'),
            $vaccination->pet_id,
            'card-vacinas'
        );

        return redirect()->to($targetUrl)->with('success', $vaccination->record_type_label . ' atualizado(a) com sucesso!');
    }

    /**
     * Atualiza manualmente a situação/status de uma vacina, vermífugo, antiparasitário ou medicamento.
     */
    public function updateStatus(Request $request, Vaccination $vaccination)
    {
        $validated = $request->validate([
            'manual_status' => 'required|in:' . implode(',', array_keys(Vaccination::MANUAL_STATUS_OPTIONS)),
            'status_notes' => 'nullable|string|max:500',
        ]);

        $vaccination->applyManualStatus($validated['manual_status'], $validated['status_notes'] ?? null);
        $label = Vaccination::MANUAL_STATUS_OPTIONS[$validated['manual_status']] ?? $validated['manual_status'];

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'manual_status' => $vaccination->manual_status,
                'status_label' => $vaccination->status_label,
                'status_badge' => $vaccination->status_badge,
            ]);
        }

        $returnTo = $request->input('return_to');
        if ($returnTo) {
            $targetUrl = safe_return_to($returnTo, route('vaccinations.show', $vaccination), $vaccination->pet_id, 'card-vacinas');
            return redirect()->to($targetUrl)->with('success', 'Situação alterada para "' . $label . '" com sucesso!');
        }

        return back()->with('success', 'Situação alterada para "' . $label . '" com sucesso!');
    }

    /**
     * Confirma uma aplicação planejada como efetivamente realizada (sem alterar aplicações anteriores).
     * Se houver doses futuras na mesma série e shift_subsequent estiver ativo, desloca proporcionalmente as próximas datas.
     * Ao confirmar a última dose da série, agenda reforço pós-série apenas se configurado no produto; caso contrário encerra a série sem falsos alertas.
     */
    public function confirmApplication(Request $request, Vaccination $vaccination)
    {
        if ($vaccination->status !== Vaccination::STATUS_SCHEDULED) {
            return back()->with('warning', 'Apenas aplicações planejadas podem ser confirmadas.');
        }

        $validated = $request->validate([
            'application_date' => 'required|date',
            'vet_id' => 'nullable|exists:users,id',
            'batch' => 'nullable|string|max:50',
            'dose' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'shift_subsequent' => 'nullable|boolean',
        ]);

        $batch = $validated['batch'] ?? $vaccination->batch;
        $appliedDate = Carbon::parse($validated['application_date'])->startOfDay();
        $originalScheduled = $vaccination->scheduled_date ? $vaccination->scheduled_date->copy()->startOfDay() : null;
        $shiftSubsequent = $request->boolean('shift_subsequent', false);
        $scheduleService = app(ApplicationScheduleService::class);
        $shiftedCount = 0;

        DB::transaction(function () use (
            $vaccination,
            $validated,
            $batch,
            $appliedDate,
            $originalScheduled,
            $shiftSubsequent,
            $scheduleService,
            &$shiftedCount
        ) {
            $subsequent = collect();
            if ($vaccination->schedule_group_id) {
                $subsequent = Vaccination::where('schedule_group_id', $vaccination->schedule_group_id)
                    ->where('status', Vaccination::STATUS_SCHEDULED)
                    ->where('id', '!=', $vaccination->id)
                    ->when($vaccination->sequence_number, fn ($q) => $q->where('sequence_number', '>', $vaccination->sequence_number))
                    ->orderBy('sequence_number')
                    ->orderBy('scheduled_date')
                    ->get();
            }

            if ($shiftSubsequent && $originalScheduled && $subsequent->isNotEmpty()) {
                $deltaDays = (int) $originalScheduled->diffInDays($appliedDate, false);
                if ($deltaDays !== 0) {
                    foreach ($subsequent as $item) {
                        if ($item->scheduled_date) {
                            $newScheduled = $item->scheduled_date->copy()->addDays($deltaDays);
                            $newNext = $item->next_date ? $item->next_date->copy()->addDays($deltaDays) : null;
                            $item->update([
                                'scheduled_date' => $newScheduled->format('Y-m-d'),
                                'next_date' => $newNext?->format('Y-m-d'),
                            ]);
                            $shiftedCount++;
                        }
                    }
                    $subsequent = $subsequent->fresh();
                }
            }

            $finalNextDate = $vaccination->next_date?->format('Y-m-d');
            $finalFollowupStatus = Vaccination::FOLLOWUP_COMPLETED;

            if ($subsequent->isNotEmpty()) {
                // Próxima dose planejada assume os lembretes (anti-duplicação)
                $firstRemaining = $subsequent->first();
                $finalNextDate = $firstRemaining?->scheduled_date?->format('Y-m-d') ?? $finalNextDate;
                $finalFollowupStatus = Vaccination::FOLLOWUP_COMPLETED;
            } else {
                // Última dose da série (ou dose planejada avulsa)
                $product = $vaccination->product_id ? Product::find($vaccination->product_id) : null;
                $mode = $product?->resolved_schedule_mode;

                if ($product && $product->booster_interval_value && $product->booster_interval_unit) {
                    $boosterDate = $scheduleService->addInterval(
                        $appliedDate,
                        (int) $product->booster_interval_value,
                        (string) $product->booster_interval_unit
                    );
                    $finalNextDate = $boosterDate?->format('Y-m-d');
                    $finalFollowupStatus = $finalNextDate ? Vaccination::FOLLOWUP_PENDING : Vaccination::FOLLOWUP_COMPLETED;
                } elseif ($product && $mode === Product::SCHEDULE_RECURRING && $product->reapplication_interval && $product->reapplication_unit) {
                    $recDate = $scheduleService->addInterval(
                        $appliedDate,
                        (int) $product->reapplication_interval,
                        (string) $product->reapplication_unit
                    );
                    $finalNextDate = $recDate?->format('Y-m-d');
                    $finalFollowupStatus = $finalNextDate ? Vaccination::FOLLOWUP_PENDING : Vaccination::FOLLOWUP_COMPLETED;
                } elseif ($product && in_array($mode, [Product::SCHEDULE_FIXED_SERIES, Product::SCHEDULE_SINGLE], true)) {
                    $finalNextDate = null;
                    $finalFollowupStatus = Vaccination::FOLLOWUP_COMPLETED;
                } else {
                    $finalFollowupStatus = $finalNextDate ? Vaccination::FOLLOWUP_PENDING : Vaccination::FOLLOWUP_COMPLETED;
                }
            }

            $vaccination->update([
                'status' => Vaccination::STATUS_APPLIED,
                'date' => $appliedDate->format('Y-m-d'),
                'next_date' => $finalNextDate,
                'vet_id' => $validated['vet_id'] ?? $vaccination->vet_id ?? auth()->id(),
                'batch' => $batch,
                'lot' => $batch,
                'dose' => $validated['dose'] ?? $vaccination->dose,
                'notes' => $validated['notes'] ?? $vaccination->notes,
                'completed_at' => now(),
                'followup_status' => $finalFollowupStatus,
            ]);
        });

        // Baixa estoque no momento em que a aplicação planejada é efetivamente realizada
        event(new ProcedurePerformed($vaccination->fresh()));

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('vaccinations.show', $vaccination),
            $vaccination->pet_id,
            'card-vacinas'
        );

        $msg = 'Aplicação confirmada e registrada no histórico do animal!';
        if ($shiftedCount > 0) {
            $msg .= " {$shiftedCount} dose(s) futura(s) desta série foram recalculadas automaticamente.";
        }

        return redirect()->to($targetUrl)->with('success', $msg);
    }

    /**
     * Reagenda uma aplicação planejada (com opção de deslocar proporcionalmente as próximas planejadas da série).
     */
    public function reschedule(Request $request, Vaccination $vaccination)
    {
        if ($vaccination->status !== Vaccination::STATUS_SCHEDULED) {
            return back()->with('warning', 'Apenas aplicações planejadas podem ser reagendadas.');
        }

        $validated = $request->validate([
            'scheduled_date' => 'required|date',
            'shift_subsequent' => 'nullable|boolean',
        ]);

        $oldDate = $vaccination->scheduled_date ? $vaccination->scheduled_date->copy()->startOfDay() : null;
        $newDate = Carbon::parse($validated['scheduled_date'])->startOfDay();

        $duplicate = Vaccination::where('pet_id', $vaccination->pet_id)
            ->where('id', '!=', $vaccination->id)
            ->where('status', Vaccination::STATUS_SCHEDULED)
            ->whereDate('scheduled_date', $newDate->format('Y-m-d'))
            ->whereRaw('LOWER(vaccine) = ?', [mb_strtolower($vaccination->vaccine)])
            ->exists();

        if ($duplicate) {
            return back()->with('error', 'Já existe uma aplicação planejada deste produto para este animal nesta data.');
        }

        DB::transaction(function () use ($vaccination, $oldDate, $newDate, $request) {
            $vaccination->update(['scheduled_date' => $newDate->format('Y-m-d')]);

            if ($request->boolean('shift_subsequent') && $oldDate && $vaccination->schedule_group_id) {
                $deltaDays = (int) $oldDate->diffInDays($newDate, false);
                if ($deltaDays !== 0) {
                    $subsequent = Vaccination::where('schedule_group_id', $vaccination->schedule_group_id)
                        ->where('status', Vaccination::STATUS_SCHEDULED)
                        ->where('id', '!=', $vaccination->id)
                        ->when($vaccination->sequence_number, fn ($q) => $q->where('sequence_number', '>', $vaccination->sequence_number))
                        ->get();

                    foreach ($subsequent as $item) {
                        if ($item->scheduled_date) {
                            $item->update([
                                'scheduled_date' => $item->scheduled_date->copy()->addDays($deltaDays)->format('Y-m-d'),
                                'next_date' => $item->next_date ? $item->next_date->copy()->addDays($deltaDays)->format('Y-m-d') : null,
                            ]);
                        }
                    }
                }
            }
        });

        return back()->with('success', 'Aplicação futura reagendada para ' . $newDate->format('d/m/Y') . '.');
    }

    /**
     * Cancela uma aplicação futura preservando integralmente o histórico.
     */
    public function cancelScheduled(Request $request, Vaccination $vaccination)
    {
        if ($vaccination->status !== Vaccination::STATUS_SCHEDULED) {
            return back()->with('warning', 'Apenas aplicações planejadas podem ser canceladas.');
        }

        $validated = $request->validate([
            'cancellation_reason' => 'nullable|string|max:255',
        ]);

        $vaccination->update([
            'status' => Vaccination::STATUS_CANCELLED,
            'followup_status' => Vaccination::FOLLOWUP_CANCELLED,
            'cancelled_at' => now(),
            'cancellation_reason' => $validated['cancellation_reason'] ?? null,
        ]);

        return back()->with('success', 'Aplicação futura cancelada (histórico preservado).');
    }

    public function destroy(Request $request, Vaccination $vaccination)
    {
        $petId = $vaccination->pet_id;
        $label = $vaccination->record_type_label;
        DB::transaction(function () use ($vaccination) {
            $vaccination->reminders()->delete();
            $vaccination->delete();
        });
        $targetUrl = safe_return_to($request->input('return_to'), route('vaccinations.index'), $petId, 'card-vacinas');
        return redirect()->to($targetUrl)->with('success', "{$label} excluído(a) com sucesso!");
    }

    /**
     * Certificado Oficial de Vacinação — estritamente registros classificados como VACINA e APLICADOS.
     */
    public function certificate(Pet $pet)
    {
        $vaccinations = $pet->vaccinations()
            ->onlyVaccines()
            ->applied()
            ->with('vet')
            ->whereNotNull('date')
            ->orderBy('date', 'desc')
            ->get();
        $pet->load('tutors');
        $branch = Branch::where('is_active', true)->first();

        $pdf = Pdf::loadView('vaccinations.certificate-pdf', compact('pet', 'vaccinations', 'branch'));

        return $pdf->download("certificado-vacinas-{$pet->name}.pdf");
    }

    /**
     * Carteira de Vacinação — estritamente registros classificados como VACINA e APLICADOS.
     */
    public function cardPrint(Pet $pet)
    {
        $vaccinations = $pet->vaccinations()
            ->onlyVaccines()
            ->applied()
            ->whereNotNull('date')
            ->with(['vet', 'veterinarian'])
            ->orderBy('date', 'desc')
            ->get();
        $pet->load('tutors');
        $branch = Branch::where('is_active', true)->first();

        return view('vaccinations.card-print', [
            'pet' => $pet,
            'vaccinations' => $vaccinations,
            'branch' => $branch,
            'title' => 'Carteira de Vacinação Veterinária',
            'subtitle' => 'Paciente: ' . $pet->name . ' | Espécie: ' . ($pet->species ?? '-') . ' | Raça: ' . ($pet->breed ?? 'SRD'),
            'pdfUrl' => route('pets.vaccinations.card.pdf', $pet),
            'backUrl' => route('pets.show', $pet) . '#card-vacinas',
        ]);
    }

    public function cardPdf(Pet $pet)
    {
        $vaccinations = $pet->vaccinations()
            ->onlyVaccines()
            ->applied()
            ->whereNotNull('date')
            ->with(['vet', 'veterinarian'])
            ->orderBy('date', 'desc')
            ->get();
        $pet->load('tutors');
        $branch = Branch::where('is_active', true)->first();

        $filename = 'carteira-vacinacao-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '-', $pet->name)) . '-' . $pet->id;

        return \App\Services\DocumentPdfService::download('vaccinations.card-print', [
            'pet' => $pet,
            'vaccinations' => $vaccinations,
            'branch' => $branch,
            'title' => 'Carteira de Vacinação Veterinária',
            'subtitle' => 'Paciente: ' . $pet->name . ' | Espécie: ' . ($pet->species ?? '-') . ' | Raça: ' . ($pet->breed ?? 'SRD'),
        ], $filename);
    }

    /**
     * Histórico Preventivo Unificado do Animal (Vacinas, Vermífugos e Antiparasitários — Impressão e PDF).
     */
    public function petHistoryPrint(Request $request, Pet $pet)
    {
        $pet->load('tutors');
        $query = $pet->vaccinations()->with(['vet', 'product']);
        $typeFilter = $request->query('record_type');
        if ($typeFilter && in_array($typeFilter, Vaccination::VALID_RECORD_TYPES, true)) {
            $query->byRecordType($typeFilter);
        } elseif ($typeFilter === 'parasites') {
            $query->whereIn('record_type', [Vaccination::TYPE_DEWORMER, Vaccination::TYPE_ANTIPARASITIC]);
        }

        $records = $query
            ->orderByRaw('COALESCE(date, scheduled_date) DESC')
            ->orderByDesc('id')
            ->get();
        $branch = Branch::where('is_active', true)->first();

        $title = match ($typeFilter) {
            'vaccine' => 'Histórico de Vacinação do Paciente',
            'dewormer' => 'Histórico de Vermifugação do Paciente',
            'antiparasitic' => 'Histórico de Controle Antiparasitário',
            'medication' => 'Histórico de Aplicações de Medicamentos do Paciente',
            'parasites' => 'Histórico de Vermifugação e Controle de Parasitas',
            default => 'Histórico Preventivo Unificado (Vacinas, Vermífugos, Antiparasitários e Medicamentos)',
        };

        return view('vaccinations.preventive-history-print', [
            'pet' => $pet,
            'records' => $records,
            'branch' => $branch,
            'title' => $title,
            'subtitle' => 'Paciente: ' . $pet->name . ' | Espécie: ' . ($pet->species ?? '-') . ' | Raça: ' . ($pet->breed ?? 'SRD'),
            'pdfUrl' => route('pets.preventive.pdf', array_filter(['pet' => $pet, 'record_type' => $typeFilter])),
            'backUrl' => route('pets.show', $pet) . '#card-vacinas',
        ]);
    }

    public function petHistoryPdf(Request $request, Pet $pet)
    {
        $pet->load('tutors');
        $query = $pet->vaccinations()->with(['vet', 'product']);
        $typeFilter = $request->query('record_type');
        if ($typeFilter && in_array($typeFilter, Vaccination::VALID_RECORD_TYPES, true)) {
            $query->byRecordType($typeFilter);
        } elseif ($typeFilter === 'parasites') {
            $query->whereIn('record_type', [Vaccination::TYPE_DEWORMER, Vaccination::TYPE_ANTIPARASITIC]);
        }

        $records = $query
            ->orderByRaw('COALESCE(date, scheduled_date) DESC')
            ->orderByDesc('id')
            ->get();
        $branch = Branch::where('is_active', true)->first();

        $title = match ($typeFilter) {
            'vaccine' => 'Histórico de Vacinação do Paciente',
            'dewormer' => 'Histórico de Vermifugação do Paciente',
            'antiparasitic' => 'Histórico de Controle Antiparasitário',
            'medication' => 'Histórico de Aplicações de Medicamentos do Paciente',
            'parasites' => 'Histórico de Vermifugação e Controle de Parasitas',
            default => 'Histórico Preventivo Unificado (Vacinas, Vermífugos, Antiparasitários e Medicamentos)',
        };

        $filename = 'historico-preventivo-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '-', $pet->name)) . '-' . $pet->id;

        return \App\Services\DocumentPdfService::download('vaccinations.preventive-history-print', [
            'pet' => $pet,
            'records' => $records,
            'branch' => $branch,
            'title' => $title,
            'subtitle' => 'Paciente: ' . $pet->name . ' | Espécie: ' . ($pet->species ?? '-') . ' | Raça: ' . ($pet->breed ?? 'SRD'),
        ], $filename);
    }

    public function reportPrint(Request $request)
    {
        $vaccinations = $this->buildReportQuery($request)->get();
        $subtitle = $this->buildReportSubtitle($request);

        return view('vaccinations.report-print', [
            'vaccinations' => $vaccinations,
            'title' => 'Relatório de Vacinas, Vermífugos e Antiparasitários',
            'periodSubtitle' => $subtitle,
            'pdfUrl' => route('vaccinations.report.pdf', $request->all()),
            'backUrl' => route('vaccinations.index', $request->all()),
        ]);
    }

    public function reportPdf(Request $request)
    {
        $vaccinations = $this->buildReportQuery($request)->get();
        $subtitle = $this->buildReportSubtitle($request);

        return \App\Services\DocumentPdfService::download('vaccinations.report-print', [
            'vaccinations' => $vaccinations,
            'title' => 'Relatório de Vacinas, Vermífugos e Antiparasitários',
            'periodSubtitle' => $subtitle,
        ], 'relatorio-vacinas-preventivos-' . now()->format('Y-m-d'), 'landscape');
    }

    public function forecast(Request $request)
    {
        $days = (int) $request->get('days', 30);
        $species = $request->get('species');
        $recordType = $request->get('record_type');

        $query = Vaccination::with(['pet', 'vet'])
            ->openPending()
            ->whereBetween('next_date', [Carbon::today(), Carbon::today()->addDays($days)]);

        if ($species) {
            $query->whereHas('pet', fn ($q) => $q->where('species', $species));
        }

        if ($recordType && in_array($recordType, Vaccination::VALID_RECORD_TYPES, true)) {
            $query->byRecordType($recordType);
        }

        $vaccinations = $query->orderBy('next_date')->get();

        $speciesList = Pet::select('species')->distinct()->whereNotNull('species')->pluck('species');

        return view('vaccinations.forecast', compact('vaccinations', 'days', 'species', 'speciesList', 'recordType'));
    }

    protected function buildReportQuery(Request $request)
    {
        $hasUnifiedCols = Schema::hasColumn('vaccinations', 'record_type');
        $hasScheduledCol = Schema::hasColumn('vaccinations', 'scheduled_date');

        $query = Vaccination::with(['pet.tutors', 'vet', 'product']);

        if ($request->filled('pet_id')) {
            $query->where('pet_id', $request->pet_id);
        }
        if ($request->filled('product_id')) {
            $query->where('product_id', $request->product_id);
        }
        if ($hasUnifiedCols && $request->filled('record_type') && in_array($request->record_type, Vaccination::VALID_RECORD_TYPES, true)) {
            $query->where('record_type', $request->record_type);
        }
        if ($request->filled('status')) {
            if ($request->status === 'overdue') {
                $query->overduePreventive();
            } elseif ($request->status === Vaccination::MANUAL_STATUS_AVISADO && Schema::hasColumn('vaccinations', 'manual_status')) {
                $query->where('manual_status', Vaccination::MANUAL_STATUS_AVISADO);
            } elseif (in_array($request->status, [Vaccination::STATUS_APPLIED, Vaccination::STATUS_SCHEDULED, Vaccination::STATUS_CANCELLED], true)) {
                $query->where('status', $request->status);
            }
        }
        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', $request->date_to);
        }
        if ($request->filled('search')) {
            $term = trim((string) $request->search);
            $query->where(function ($q) use ($term) {
                $q->where('vaccine', 'like', "%{$term}%")
                  ->orWhere('laboratory', 'like', "%{$term}%")
                  ->orWhereHas('pet', fn ($pq) => $pq->where('name', 'like', "%{$term}%"));
            });
        }

        if (!$request->filled('pet_id') && !$request->filled('date_from') && !$request->filled('date_to') && !$request->filled('record_type')) {
            $query->limit(500);
        }

        return $hasScheduledCol
            ? $query->orderByRaw('COALESCE(date, scheduled_date) DESC')->orderByDesc('id')
            : $query->orderBy('date', 'desc')->orderByDesc('id');
    }

    protected function buildReportSubtitle(Request $request): string
    {
        $typeLabel = match ($request->get('record_type')) {
            'vaccine' => 'Somente Vacinas',
            'dewormer' => 'Somente Vermífugos',
            'antiparasitic' => 'Somente Antiparasitários',
            default => 'Todas as Categorias (Vacinas, Vermífugos e Antiparasitários)',
        };

        $subtitle = $typeLabel;
        if ($request->date_from && $request->date_to) {
            $subtitle .= ' — Período: ' . Carbon::parse($request->date_from)->format('d/m/Y') . ' a ' . Carbon::parse($request->date_to)->format('d/m/Y');
        }
        return $subtitle;
    }

    protected function markSubmissionTokenUsed(Request $request, string $submissionToken): void
    {
        if ($submissionToken === '') {
            return;
        }
        $usedTokens = (array) $request->session()->get('vaccination_used_tokens', []);
        $usedTokens[] = $submissionToken;
        $request->session()->put('vaccination_used_tokens', array_slice($usedTokens, -30));
    }

    protected function getVeterinarians(?int $includeUserId = null)
    {
        return User::where(function ($q) use ($includeUserId) {
            $q->where('is_active', true)
                ->where(fn ($sub) => $sub->whereHas('role', fn ($r) => $r->where('slug', 'veterinario'))->orWhere('is_veterinarian', true));
            if ($includeUserId) {
                $q->orWhere('id', $includeUserId);
            }
        })->orderBy('name')->get();
    }

    protected function getKnownVaccineOptions(?string $ensureIncluded = null): array
    {
        $options = [];
        $seenKeys = [];

        $addOption = function (string $name, string $species, string $source, ?int $productId = null) use (&$options, &$seenKeys) {
            $cleanName = trim($name);
            if ($cleanName === '') {
                return;
            }
            $normSpecies = trim(mb_strtolower($species)) ?: 'all';
            $key = mb_strtolower($cleanName) . '|' . $normSpecies;
            if (isset($seenKeys[$key])) {
                return;
            }
            $seenKeys[$key] = true;
            $options[] = [
                'name' => $cleanName,
                'species' => $normSpecies,
                'source' => $source,
                'product_id' => $productId,
            ];
        };

        if (Schema::hasTable('vaccine_protocols')) {
            $protocols = \App\Models\VaccineProtocol::where('is_active', true)
                ->orderBy('is_core', 'desc')
                ->orderBy('vaccine_name')
                ->get();

            foreach ($protocols as $proto) {
                $addOption(
                    (string) $proto->vaccine_name,
                    (string) ($proto->species ?: 'all'),
                    'protocol',
                    $proto->product_id ? (int) $proto->product_id : null
                );
            }
        }

        if (Schema::hasTable('vaccinations')) {
            $rows = DB::table('vaccinations as v')
                ->leftJoin('pets as p', 'p.id', '=', 'v.pet_id')
                ->whereNotNull('v.vaccine')
                ->whereRaw("TRIM(v.vaccine) != ''")
                ->selectRaw('TRIM(v.vaccine) as vaccine_name, LOWER(COALESCE(p.species, "")) as species, COUNT(*) as total')
                ->groupBy('vaccine_name', 'species')
                ->orderByDesc('total')
                ->get();

            $byName = [];
            foreach ($rows as $row) {
                $vName = trim((string) $row->vaccine_name);
                if ($vName === '') {
                    continue;
                }
                $sp = trim((string) $row->species);
                if (!isset($byName[$vName])) {
                    $byName[$vName] = ['total' => 0, 'species' => []];
                }
                $byName[$vName]['total'] += (int) $row->total;
                if ($sp !== '') {
                    $byName[$vName]['species'][$sp] = ($byName[$vName]['species'][$sp] ?? 0) + (int) $row->total;
                }
            }

            uasort($byName, fn ($a, $b) => $b['total'] <=> $a['total']);

            foreach ($byName as $vName => $info) {
                $speciesList = $info['species'];
                arsort($speciesList);
                $inferredSpecies = 'all';
                if (count($speciesList) === 1) {
                    $inferredSpecies = (string) array_key_first($speciesList);
                } elseif (count($speciesList) > 1) {
                    $topSpecies = (string) array_key_first($speciesList);
                    $topCount = (int) reset($speciesList);
                    if ($info['total'] > 0 && ($topCount / $info['total']) >= 0.95) {
                        $inferredSpecies = $topSpecies;
                    }
                }
                $addOption($vName, $inferredSpecies, 'history', null);
            }
        }

        if ($ensureIncluded !== null && trim($ensureIncluded) !== '') {
            $addOption($ensureIncluded, 'all', 'current', null);
        }

        return $options;
    }

    protected function getKnownLaboratories(): array
    {
        return [
            'ZOETIS',
            'VIRBAC',
            'PFIZER',
            'OURO FINO',
            'BAYER',
            'ELANCO',
            'MSD',
            'MERIAL',
            'CEVA',
            'VETNIL',
            'KONIG',
            'SYNTEC',
            'FORT DODGE',
            'BIOVET',
            'VANSIL',
            'BOEHRINGER INGELHEIM',
            'HERTAPE',
        ];
    }
}
