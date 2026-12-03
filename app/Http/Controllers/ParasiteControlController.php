<?php

namespace App\Http\Controllers;

use App\Models\ParasiteControl;
use App\Models\Pet;
use App\Models\Product;
use App\Models\User;
use App\Services\ApplicationScheduleService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ParasiteControlController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:parasitario');
    }

    public function index(Request $request)
    {
        $query = ParasiteControl::with(['pet.tutors', 'vet']);

        if ($request->pet_id) {
            $query->where('pet_id', $request->pet_id);
        }
        if ($request->type) {
            $query->where('type', $request->type);
        }
        if ($request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('product_name', 'like', "%{$request->search}%")
                  ->orWhereHas('pet', fn($pq) => $pq->where('name', 'like', "%{$request->search}%"));
            });
        }
        if ($request->status && Schema::hasColumn('parasite_controls', 'status')) {
            if ($request->status === 'overdue') {
                $query->overdue();
            } else {
                $query->where('status', $request->status);
            }
        }

        if (Schema::hasColumn('parasite_controls', 'scheduled_date')) {
            $query->orderByRaw('COALESCE(application_date, scheduled_date) DESC');
        } else {
            $query->orderBy('application_date', 'desc');
        }

        $controls = $query->orderByDesc('id')->get();
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();

        return view('parasite-controls.index', compact('controls', 'pets', 'veterinarians'));
    }

    public function create(Request $request)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $selectedPetId = $request->query('pet_id');
        $selectedPet = $selectedPetId ? Pet::with('tutors')->find($selectedPetId) : null;
        $returnTo = $request->query('return_to');

        return view('parasite-controls.create', compact('pets', 'veterinarians', 'products', 'selectedPetId', 'selectedPet', 'returnTo'));
    }

    public function store(Request $request)
    {
        $hasSchedulingCols = Schema::hasColumn('parasite_controls', 'status')
            && Schema::hasColumn('parasite_controls', 'scheduled_date');

        $isSeriesMode = $request->boolean('schedule_future') && $hasSchedulingCols;
        $firstAlreadyApplied = !$isSeriesMode || $request->boolean('first_already_applied', true);

        $rules = [
            'pet_id' => 'required|exists:pets,id',
            'product_id' => 'nullable|exists:products,id',
            'product_name' => 'required|string|max:200',
            'active_ingredient' => 'nullable|string|max:200',
            'type' => 'required|string|max:50',
            'application_date' => 'required|date',
            'next_due_date' => 'nullable|date|after_or_equal:application_date',
            'next_due_date_manual' => 'nullable|boolean',
            'dose' => 'nullable|string|max:100',
            'batch' => 'nullable|string|max:100',
            'vet_id' => $firstAlreadyApplied ? 'required|exists:users,id' : 'nullable|exists:users,id',
            'notes' => 'nullable|string',
        ];

        if ($isSeriesMode) {
            $rules['future_count'] = 'required|integer|min:1|max:24';
            $rules['interval_value'] = 'required|integer|min:1|max:730';
            $rules['interval_unit'] = 'required|in:days,weeks,months';
        }

        $validated = $request->validate($rules);
        $wasManual = (bool) ($validated['next_due_date_manual'] ?? false);
        unset($validated['next_due_date_manual']);

        $product = !empty($validated['product_id']) ? Product::find($validated['product_id']) : null;
        if ($product && mb_strtolower(trim($product->name)) !== mb_strtolower(trim($validated['product_name']))) {
            // Usuário editou o nome livremente: mantém o nome informado sem forçar produto divergente
            $product = null;
            $validated['product_id'] = null;
        }
        $pet = Pet::find($validated['pet_id']);
        $scheduleService = app(ApplicationScheduleService::class);

        if (!Schema::hasColumn('parasite_controls', 'product_id')) {
            unset($validated['product_id']);
        }

        $baseAttributes = [
            'pet_id' => $validated['pet_id'],
            'product_id' => $validated['product_id'] ?? null,
            'product_name' => trim($validated['product_name']),
            'active_ingredient' => $validated['active_ingredient'] ?? null,
            'type' => $validated['type'],
            'dose' => $validated['dose'] ?? null,
            'batch' => $validated['batch'] ?? null,
            'vet_id' => $validated['vet_id'] ?? null,
            'medical_record_id' => $request->medical_record_id,
            'notes' => $validated['notes'] ?? null,
        ];
        if (!Schema::hasColumn('parasite_controls', 'product_id')) {
            unset($baseAttributes['product_id']);
        }

        // Modo 1: Aplicação única tradicional (retrocompatível)
        if (!$isSeriesMode) {
            $nextDue = $scheduleService->resolveNextDateForPersistence(
                $validated['next_due_date'] ?? null,
                $wasManual,
                $validated['application_date'],
                $product,
                $pet,
                $baseAttributes['product_name'],
                'parasite_control',
                null,
                $baseAttributes['dose'] ?? null
            );

            $data = array_merge($baseAttributes, [
                'application_date' => $validated['application_date'],
                'next_due_date' => $nextDue,
            ]);
            if ($hasSchedulingCols) {
                $data['status'] = ParasiteControl::STATUS_APPLIED;
                $data['completed_at'] = now();
            }

            $created = ParasiteControl::create($data);

            if ($request->boolean('save_and_new')) {
                return redirect()->route('parasite-controls.create', array_filter([
                    'pet_id' => $created->pet_id,
                    'return_to' => $request->input('return_to'),
                ]))->with('success', "Controle parasitário \"{$created->product_name}\" registrado! Você já pode lançar o próximo.");
            }

            $targetUrl = safe_return_to(
                $request->input('return_to'),
                route('parasite-controls.index'),
                $created->pet_id,
                'card-parasitario'
            );

            return redirect()->to($targetUrl)->with('success', 'Controle parasitário registrado com sucesso!');
        }

        // Modo 2: Programação de série recorrente de aplicações futuras
        $count = (int) $validated['future_count'];
        $intervalVal = (int) $validated['interval_value'];
        $intervalUnit = (string) $validated['interval_unit'];
        $intervalDaysApprox = match ($intervalUnit) {
            'weeks' => $intervalVal * 7,
            'months' => $intervalVal * 30,
            default => $intervalVal,
        };

        $groupId = (string) Str::uuid();
        $baseDate = Carbon::parse($validated['application_date'])->startOfDay();
        $createdCount = 0;
        $skippedDuplicates = 0;

        DB::transaction(function () use (
            $baseAttributes,
            $baseDate,
            $count,
            $intervalVal,
            $intervalUnit,
            $intervalDaysApprox,
            $groupId,
            $firstAlreadyApplied,
            $scheduleService,
            &$createdCount,
            &$skippedDuplicates
        ) {
            $dates = [];
            $cursor = $baseDate->copy();

            if ($firstAlreadyApplied) {
                // 1ª realizada na data inicial + N aplicações futuras planejadas
                $total = $count + 1;
                $firstNext = $scheduleService->addInterval($cursor, $intervalVal, $intervalUnit);

                ParasiteControl::create(array_merge($baseAttributes, [
                    'application_date' => $cursor->format('Y-m-d'),
                    'scheduled_date' => $cursor->format('Y-m-d'),
                    'next_due_date' => $firstNext?->format('Y-m-d'),
                    'status' => ParasiteControl::STATUS_APPLIED,
                    'schedule_group_id' => $groupId,
                    'sequence_number' => 1,
                    'sequence_total' => $total,
                    'interval_days' => $intervalDaysApprox,
                    'completed_at' => now(),
                ]));
                $createdCount++;

                for ($i = 1; $i <= $count; $i++) {
                    $cursor = $scheduleService->addInterval($cursor, $intervalVal, $intervalUnit) ?? $cursor->copy()->addDays($intervalDaysApprox);
                    $dates[] = ['seq' => $i + 1, 'total' => $total, 'date' => $cursor->copy()];
                }
            } else {
                // Todas as N aplicações são planejadas a partir da data inicial escolhida
                for ($i = 0; $i < $count; $i++) {
                    if ($i > 0) {
                        $cursor = $scheduleService->addInterval($cursor, $intervalVal, $intervalUnit) ?? $cursor->copy()->addDays($intervalDaysApprox);
                    }
                    $dates[] = ['seq' => $i + 1, 'total' => $count, 'date' => $cursor->copy()];
                }
            }

            foreach ($dates as $idx => $entry) {
                $targetDateStr = $entry['date']->format('Y-m-d');
                $nextInSeries = isset($dates[$idx + 1]) ? $dates[$idx + 1]['date']->format('Y-m-d') : null;

                // Anti-duplicação: não criar agendamento duplicado para o mesmo pet, produto e data
                $exists = ParasiteControl::where('pet_id', $baseAttributes['pet_id'])
                    ->where('status', ParasiteControl::STATUS_SCHEDULED)
                    ->whereDate('scheduled_date', $targetDateStr)
                    ->whereRaw('LOWER(product_name) = ?', [mb_strtolower($baseAttributes['product_name'])])
                    ->exists();

                if ($exists) {
                    $skippedDuplicates++;
                    continue;
                }

                ParasiteControl::create(array_merge($baseAttributes, [
                    'application_date' => null,
                    'scheduled_date' => $targetDateStr,
                    'next_due_date' => $nextInSeries,
                    'batch' => null,
                    'status' => ParasiteControl::STATUS_SCHEDULED,
                    'schedule_group_id' => $groupId,
                    'sequence_number' => $entry['seq'],
                    'sequence_total' => $entry['total'],
                    'interval_days' => $intervalDaysApprox,
                ]));
                $createdCount++;
            }
        });

        $msg = "Programação registrada: {$createdCount} registro(s) criado(s) para {$baseAttributes['product_name']}.";
        if ($skippedDuplicates > 0) {
            $msg .= " ({$skippedDuplicates} agendamento(s) já existente(s) na mesma data foram ignorados para evitar duplicidade.)";
        }

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('parasite-controls.index'),
            $baseAttributes['pet_id'],
            'card-parasitario'
        );

        return redirect()->to($targetUrl)->with('success', $msg);
    }

    public function show(Request $request, ParasiteControl $parasiteControl)
    {
        $parasiteControl->load(['pet.tutors', 'vet', 'product']);
        $series = $parasiteControl->seriesItems();
        $veterinarians = $this->getVeterinarians();
        $returnTo = $request->query('return_to');

        return view('parasite-controls.show', compact('parasiteControl', 'series', 'veterinarians', 'returnTo'));
    }

    public function edit(Request $request, ParasiteControl $parasiteControl)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians($parasiteControl->vet_id);
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $returnTo = $request->query('return_to');

        return view('parasite-controls.edit', compact('parasiteControl', 'pets', 'veterinarians', 'products', 'returnTo'));
    }

    public function update(Request $request, ParasiteControl $parasiteControl)
    {
        $hasSchedulingCols = Schema::hasColumn('parasite_controls', 'status')
            && Schema::hasColumn('parasite_controls', 'scheduled_date');

        $isScheduled = $hasSchedulingCols && $parasiteControl->status === ParasiteControl::STATUS_SCHEDULED;

        $rules = [
            'pet_id' => 'required|exists:pets,id',
            'product_id' => 'nullable|exists:products,id',
            'product_name' => 'required|string|max:200',
            'active_ingredient' => 'nullable|string|max:200',
            'type' => 'required|string|max:50',
            'application_date' => $isScheduled ? 'nullable|date' : 'required|date',
            'scheduled_date' => $isScheduled ? 'required|date' : 'nullable|date',
            'next_due_date' => $isScheduled ? 'nullable|date' : 'nullable|date|after_or_equal:application_date',
            'next_due_date_manual' => 'nullable|boolean',
            'dose' => 'nullable|string|max:100',
            'batch' => 'nullable|string|max:100',
            'vet_id' => ($isScheduled || $parasiteControl->vet_id === null) ? 'nullable|exists:users,id' : 'required|exists:users,id',
            'notes' => 'nullable|string',
        ];

        $validated = $request->validate($rules);
        $wasManual = (bool) ($validated['next_due_date_manual'] ?? true);
        unset($validated['next_due_date_manual']);

        $validated['product_name'] = trim($validated['product_name']);

        // Corrige divergência: se mudou o nome do produto para algo diferente do product_id, limpa product_id
        $product = !empty($validated['product_id']) ? Product::find($validated['product_id']) : null;
        if ($product && mb_strtolower(trim($product->name)) !== mb_strtolower($validated['product_name'])) {
            $product = null;
            $validated['product_id'] = null;
        }

        if (!$isScheduled && !empty($validated['application_date'])) {
            $pet = Pet::find($validated['pet_id']);
            $validated['next_due_date'] = app(ApplicationScheduleService::class)->resolveNextDateForPersistence(
                $validated['next_due_date'] ?? null,
                $wasManual,
                $validated['application_date'],
                $product,
                $pet,
                $validated['product_name'],
                'parasite_control',
                $parasiteControl->id,
                $validated['dose'] ?? null
            );
        }

        if (!Schema::hasColumn('parasite_controls', 'product_id')) {
            unset($validated['product_id']);
        }
        if (!$hasSchedulingCols) {
            unset($validated['scheduled_date']);
        }

        $parasiteControl->update($validated);

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('parasite-controls.index'),
            $parasiteControl->pet_id,
            'card-parasitario'
        );

        return redirect()->to($targetUrl)->with('success', 'Controle parasitário atualizado com sucesso!');
    }

    /**
     * Confirma uma aplicação planejada como efetivamente realizada (operação separada).
     */
    public function confirmApplication(Request $request, ParasiteControl $parasiteControl)
    {
        if (!Schema::hasColumn('parasite_controls', 'status')) {
            return back()->with('error', 'Estrutura de agendamento ainda não migrada neste ambiente.');
        }

        if ($parasiteControl->status !== ParasiteControl::STATUS_SCHEDULED) {
            return back()->with('warning', 'Apenas aplicações planejadas podem ser confirmadas.');
        }

        $validated = $request->validate([
            'application_date' => 'required|date',
            'vet_id' => 'nullable|exists:users,id',
            'batch' => 'nullable|string|max:100',
            'dose' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ]);

        $parasiteControl->update([
            'status' => ParasiteControl::STATUS_APPLIED,
            'application_date' => $validated['application_date'],
            'vet_id' => $validated['vet_id'] ?? $parasiteControl->vet_id ?? auth()->id(),
            'batch' => $validated['batch'] ?? $parasiteControl->batch,
            'dose' => $validated['dose'] ?? $parasiteControl->dose,
            'notes' => $validated['notes'] ?? $parasiteControl->notes,
            'completed_at' => now(),
        ]);

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('parasite-controls.show', $parasiteControl),
            $parasiteControl->pet_id,
            'card-parasitario'
        );

        return redirect()->to($targetUrl)->with('success', 'Aplicação confirmada e registrada no histórico do animal!');
    }

    /**
     * Reagenda uma aplicação planejada (com opção de deslocar as próximas da série).
     */
    public function reschedule(Request $request, ParasiteControl $parasiteControl)
    {
        if (!Schema::hasColumn('parasite_controls', 'status')) {
            return back()->with('error', 'Estrutura de agendamento ainda não migrada neste ambiente.');
        }

        if ($parasiteControl->status !== ParasiteControl::STATUS_SCHEDULED) {
            return back()->with('warning', 'Apenas aplicações planejadas podem ser reagendadas.');
        }

        $validated = $request->validate([
            'scheduled_date' => 'required|date',
            'shift_subsequent' => 'nullable|boolean',
        ]);

        $oldDate = $parasiteControl->scheduled_date ? $parasiteControl->scheduled_date->copy()->startOfDay() : null;
        $newDate = Carbon::parse($validated['scheduled_date'])->startOfDay();

        // Evita duplicidade na nova data
        $duplicate = ParasiteControl::where('pet_id', $parasiteControl->pet_id)
            ->where('id', '!=', $parasiteControl->id)
            ->where('status', ParasiteControl::STATUS_SCHEDULED)
            ->whereDate('scheduled_date', $newDate->format('Y-m-d'))
            ->whereRaw('LOWER(product_name) = ?', [mb_strtolower($parasiteControl->product_name)])
            ->exists();

        if ($duplicate) {
            return back()->with('error', 'Já existe uma aplicação planejada deste produto para este animal nesta data.');
        }

        DB::transaction(function () use ($parasiteControl, $oldDate, $newDate, $request) {
            $parasiteControl->update(['scheduled_date' => $newDate->format('Y-m-d')]);

            if ($request->boolean('shift_subsequent') && $oldDate && $parasiteControl->schedule_group_id) {
                $deltaDays = (int) $oldDate->diffInDays($newDate, false);
                if ($deltaDays !== 0) {
                    $subsequent = ParasiteControl::where('schedule_group_id', $parasiteControl->schedule_group_id)
                        ->where('status', ParasiteControl::STATUS_SCHEDULED)
                        ->where('id', '!=', $parasiteControl->id)
                        ->when($parasiteControl->sequence_number, fn($q) => $q->where('sequence_number', '>', $parasiteControl->sequence_number))
                        ->get();

                    foreach ($subsequent as $item) {
                        if ($item->scheduled_date) {
                            $item->update([
                                'scheduled_date' => $item->scheduled_date->copy()->addDays($deltaDays)->format('Y-m-d'),
                                'next_due_date' => $item->next_due_date ? $item->next_due_date->copy()->addDays($deltaDays)->format('Y-m-d') : null,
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
    public function cancelScheduled(Request $request, ParasiteControl $parasiteControl)
    {
        if (!Schema::hasColumn('parasite_controls', 'status')) {
            return back()->with('error', 'Estrutura de agendamento ainda não migrada neste ambiente.');
        }

        if ($parasiteControl->status !== ParasiteControl::STATUS_SCHEDULED) {
            return back()->with('warning', 'Apenas aplicações planejadas podem ser canceladas.');
        }

        $validated = $request->validate([
            'cancellation_reason' => 'nullable|string|max:255',
        ]);

        $parasiteControl->update([
            'status' => ParasiteControl::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'cancellation_reason' => $validated['cancellation_reason'] ?? null,
        ]);

        return back()->with('success', 'Aplicação futura cancelada (histórico preservado).');
    }

    public function destroy(ParasiteControl $parasiteControl)
    {
        $parasiteControl->delete();
        return redirect()->route('parasite-controls.index')
            ->with('success', 'Controle parasitário excluído!');
    }

    public function petHistoryPrint(Pet $pet)
    {
        $pet->load('tutors');
        $controls = ParasiteControl::where('pet_id', $pet->id)->with('vet')->orderBy('application_date', 'desc')->get();

        return view('parasite-controls.print', [
            'pet' => $pet,
            'controls' => $controls,
            'title' => 'Histórico de Vermifugação e Controle de Parasitas',
            'subtitle' => 'Paciente: ' . $pet->name . ' | Espécie: ' . ($pet->species ?? '-') . ' | Raça: ' . ($pet->breed ?? 'SRD'),
            'pdfUrl' => route('pets.parasite-controls.pdf', $pet),
        ]);
    }

    public function petHistoryPdf(Pet $pet)
    {
        $pet->load('tutors');
        $controls = ParasiteControl::where('pet_id', $pet->id)->with('vet')->orderBy('application_date', 'desc')->get();

        $filename = 'controle-parasitario-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '-', $pet->name)) . '-' . $pet->id;

        return \App\Services\DocumentPdfService::download('parasite-controls.print', [
            'pet' => $pet,
            'controls' => $controls,
            'title' => 'Histórico de Vermifugação e Controle de Parasitas',
            'subtitle' => 'Paciente: ' . $pet->name . ' | Espécie: ' . ($pet->species ?? '-') . ' | Raça: ' . ($pet->breed ?? 'SRD'),
        ], $filename);
    }

    public function reportPrint(Request $request)
    {
        $controls = $this->getFilteredReportControls($request);

        return view('parasite-controls.report-print', [
            'controls' => $controls,
            'title' => 'Relatório de Controle Parasitário',
            'subtitle' => 'Total de registros: ' . $controls->count(),
            'pdfUrl' => route('parasite-controls.report.pdf', $request->all()),
        ]);
    }

    public function reportPdf(Request $request)
    {
        $controls = $this->getFilteredReportControls($request);
        $filename = 'relatorio-controle-parasitario-' . date('Ymd');

        return \App\Services\DocumentPdfService::download('parasite-controls.report-print', [
            'controls' => $controls,
            'title' => 'Relatório de Controle Parasitário',
            'subtitle' => 'Total de registros: ' . $controls->count(),
        ], $filename);
    }

    private function getFilteredReportControls(Request $request)
    {
        $query = ParasiteControl::with(['pet.tutors', 'vet']);
        if ($request->pet_id) {
            $query->where('pet_id', $request->pet_id);
        }
        if ($request->type) {
            $query->where('type', $request->type);
        }
        return $query->orderBy('application_date', 'desc')->get();
    }

    private function getVeterinarians(?int $includeUserId = null)
    {
        return User::where(function ($q) use ($includeUserId) {
            $q->where('is_active', true)
              ->where(fn($sub) => $sub->whereHas('role', fn($r) => $r->where('slug', 'veterinario'))->orWhere('is_veterinarian', true));
            if ($includeUserId) {
                $q->orWhere('id', $includeUserId);
            }
        })->orderBy('name')->get();
    }
}
