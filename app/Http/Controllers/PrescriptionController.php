<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\ControlledSubstance;
use App\Models\DrugFormulary;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PrescriptionController extends Controller
{
    public const ADMINISTRATION_ROUTES = [
        'Oral (VO)',
        'Tópica',
        'Otológica',
        'Oftálmica',
        'Subcutânea (SC)',
        'Intramuscular (IM)',
        'Intravenosa (IV)',
        'Inalatória',
        'Retal',
        'Uso Externo / Banho',
    ];

    public const DOSE_UNITS = [
        'comprimido(s)',
        'cápsula(s)',
        'mL',
        'gota(s)',
        'mg',
        'g',
        'sachê(s)',
        'aplicação(ões)',
        'jato(s)',
        'dose(s)',
    ];

    public function __construct()
    {
        $this->middleware('can:prescricoes');
    }

    public function index(Request $request)
    {
        $relations = ['medicalRecord.pet.tutors', 'vet', 'creator'];
        if (Schema::hasColumn('prescriptions', 'pet_id')) {
            $relations[] = 'pet.tutors';
        }
        if (Schema::hasTable('prescription_items')) {
            $relations[] = 'items';
        }

        $query = Prescription::with($relations);

        if ($request->pet_id) {
            $petId = (int) $request->pet_id;
            $query->where(function ($q) use ($petId) {
                if (Schema::hasColumn('prescriptions', 'pet_id')) {
                    $q->where('pet_id', $petId)
                      ->orWhereHas('medicalRecord', fn($m) => $m->where('pet_id', $petId));
                } else {
                    $q->whereHas('medicalRecord', fn($m) => $m->where('pet_id', $petId));
                }
            });
        }

        if ($request->prescription_type && Schema::hasColumn('prescriptions', 'prescription_type')) {
            $query->where('prescription_type', $request->prescription_type);
        }

        $prescriptions = $query->orderByDesc('created_at')->orderByDesc('id')->get();

        return view('prescriptions.index', compact('prescriptions'));
    }

    public function create(Request $request)
    {
        $formData = $this->loadFormOptions();
        $selectedPetId = $request->query('pet_id');
        $selectedMedicalRecordId = $request->query('medical_record_id');
        if (!$selectedPetId && $selectedMedicalRecordId) {
            $selectedPetId = MedicalRecord::where('id', $selectedMedicalRecordId)->value('pet_id');
        }
        $selectedPet = $selectedPetId ? Pet::with('tutors')->find($selectedPetId) : null;
        $returnTo = $request->query('return_to');

        return view('prescriptions.create', array_merge($formData, compact(
            'selectedPetId',
            'selectedPet',
            'selectedMedicalRecordId',
            'returnTo'
        )));
    }

    public function store(Request $request)
    {
        $hasNewSchema = Schema::hasTable('prescription_items') && Schema::hasColumn('prescriptions', 'pet_id');

        // Compatibilidade retroativa: payload legado (1 medicamento via medical_record_id sem items[])
        if (!$request->has('items')) {
            $validated = $request->validate([
                'medical_record_id' => 'required|exists:medical_records,id',
                'medication' => 'required|string|max:255',
                'dosage' => 'required|string|max:100',
                'frequency' => 'required|string|max:100',
                'duration' => 'required|string|max:100',
                'unit' => 'nullable|string|max:50',
                'route' => 'nullable|string|max:80',
                'instructions' => 'nullable|string',
                'notes' => 'nullable|string',
            ]);
            $validated['created_by'] = auth()->id();
            if ($hasNewSchema) {
                $mr = MedicalRecord::with('pet.tutors')->find($validated['medical_record_id']);
                $validated['pet_id'] = $mr?->pet_id;
                $validated['tutor_id'] = $mr?->pet?->tutors?->first()?->id;
                $validated['vet_id'] = $mr?->vet_id ?? auth()->id();
                $validated['prescription_date'] = date('Y-m-d');
                $validated['prescription_type'] = Prescription::TYPE_SIMPLE;
            }
            $prescription = Prescription::create($validated);
            $prescription->sign();

            $targetUrl = safe_return_to($request->input('return_to'), route('prescriptions.index'), $prescription->pet_id ?? $prescription->medicalRecord?->pet_id);
            return redirect()->to($targetUrl)->with('success', 'Prescrição criada com sucesso!');
        }

        // Novo fluxo estruturado multi-item (simples ou controle especial)
        $rawItems = collect($request->input('items', []))
            ->filter(fn($it) => is_array($it) && trim((string) ($it['medication_name'] ?? '')) !== '')
            ->values()
            ->all();
        $request->merge(['items' => $rawItems]);

        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'medical_record_id' => 'nullable|exists:medical_records,id',
            'vet_id' => 'required|exists:users,id',
            'prescription_date' => 'required|date',
            'prescription_type' => 'required|in:simple,controlled',
            'validity_days' => 'nullable|integer|min:1|max:365',
            'general_instructions' => 'nullable|string',
            'notes' => 'nullable|string',
            'buyer_name' => 'nullable|string|max:200',
            'buyer_document' => 'nullable|string|max:60',
            'buyer_address' => 'nullable|string|max:255',
            'buyer_phone' => 'nullable|string|max:40',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.drug_formulary_id' => 'nullable|exists:drug_formulary,id',
            'items.*.controlled_substance_id' => 'nullable|exists:controlled_substances,id',
            'items.*.medication_name' => 'required|string|max:255',
            'items.*.presentation' => 'nullable|string|max:150',
            'items.*.concentration' => 'nullable|string|max:100',
            'items.*.posology_mode' => 'required|in:structured,free_text',
            'items.*.dosage' => 'nullable|string|max:100',
            'items.*.unit' => 'nullable|string|max:50',
            'items.*.frequency' => 'nullable|string|max:100',
            'items.*.frequency_hours' => 'nullable|integer|min:1|max:720',
            'items.*.duration' => 'nullable|string|max:100',
            'items.*.duration_days' => 'nullable|integer|min:1|max:3650',
            'items.*.route' => 'nullable|string|max:80',
            'items.*.quantity' => 'nullable|string|max:100',
            'items.*.free_text_posology' => 'nullable|string',
            'items.*.instructions' => 'nullable|string',
        ], [
            'items.required' => 'Adicione pelo menos um medicamento à receita.',
            'items.min' => 'Adicione pelo menos um medicamento à receita.',
        ]);

        $pet = Pet::with('tutors')->findOrFail($validated['pet_id']);
        $tutor = $pet->tutors()->first();
        $firstItem = $validated['items'][0];

        $prescription = DB::transaction(function () use ($validated, $pet, $tutor, $firstItem, $hasNewSchema) {
            $summaryName = count($validated['items']) > 1
                ? $firstItem['medication_name'] . ' (+' . (count($validated['items']) - 1) . ')'
                : $firstItem['medication_name'];

            $payload = [
                'medical_record_id' => $validated['medical_record_id'] ?? null,
                'medication' => $summaryName,
                'dosage' => $firstItem['dosage'] ?: '-',
                'unit' => $firstItem['unit'] ?? null,
                'frequency' => $firstItem['frequency'] ?: '-',
                'duration' => $firstItem['duration'] ?: '-',
                'route' => $firstItem['route'] ?? null,
                'instructions' => $validated['general_instructions'] ?? ($firstItem['instructions'] ?? null),
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
            ];

            if ($hasNewSchema) {
                $payload = array_merge($payload, [
                    'pet_id' => $pet->id,
                    'tutor_id' => $tutor?->id,
                    'vet_id' => $validated['vet_id'],
                    'prescription_date' => $validated['prescription_date'],
                    'prescription_type' => $validated['prescription_type'],
                    'general_instructions' => $validated['general_instructions'] ?? null,
                    'validity_days' => $validated['validity_days'] ?? ($validated['prescription_type'] === 'controlled' ? 30 : null),
                    'buyer_name' => $validated['buyer_name'] ?? null,
                    'buyer_document' => $validated['buyer_document'] ?? null,
                    'buyer_address' => $validated['buyer_address'] ?? null,
                    'buyer_phone' => $validated['buyer_phone'] ?? null,
                    'pet_snapshot' => [
                        'name' => $pet->name,
                        'species' => $pet->species,
                        'breed' => $pet->breed,
                        'gender' => $pet->gender,
                        'age' => $pet->age,
                        'weight' => $pet->weight,
                    ],
                    'tutor_snapshot' => $tutor ? [
                        'name' => $tutor->name,
                        'cpf' => $tutor->cpf,
                        'rg' => $tutor->rg,
                        'phone' => $tutor->phone,
                        'address' => trim(implode(', ', array_filter([$tutor->address, $tutor->number, $tutor->neighborhood, $tutor->city]))),
                    ] : null,
                ]);
            }

            $prescription = Prescription::create($payload);

            if ($hasNewSchema) {
                $this->syncItems($prescription, $validated['items']);
            }

            $prescription->sign();

            return $prescription;
        });

        if ($request->boolean('open_print')) {
            $printParams = ['prescription' => $prescription];
            if ($request->filled('return_to')) {
                $printParams['return_to'] = $request->input('return_to');
            }
            return redirect()->route('prescriptions.print', $printParams);
        }

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('prescriptions.index'),
            $pet->id
        );

        return redirect()->to($targetUrl)->with('success', 'Receita registrada com sucesso!');
    }

    public function show(Request $request, Prescription $prescription)
    {
        $this->loadPrescriptionRelations($prescription);
        $returnTo = $request->query('return_to');
        return view('prescriptions.show', compact('prescription', 'returnTo'));
    }

    public function edit(Request $request, Prescription $prescription)
    {
        $this->loadPrescriptionRelations($prescription);
        $formData = $this->loadFormOptions();
        $returnTo = $request->query('return_to');

        return view('prescriptions.edit', array_merge($formData, compact('prescription', 'returnTo')));
    }

    public function update(Request $request, Prescription $prescription)
    {
        $hasNewSchema = Schema::hasTable('prescription_items') && Schema::hasColumn('prescriptions', 'pet_id');

        if (!$request->has('items')) {
            $validated = $request->validate([
                'medical_record_id' => 'required|exists:medical_records,id',
                'medication' => 'required|string|max:255',
                'dosage' => 'required|string|max:100',
                'frequency' => 'required|string|max:100',
                'duration' => 'required|string|max:100',
                'instructions' => 'nullable|string',
                'notes' => 'nullable|string',
            ]);
            $prescription->update($validated);
            $prescription->sign();

            $targetUrl = safe_return_to($request->input('return_to'), route('prescriptions.index'), $prescription->pet_id ?? $prescription->medicalRecord?->pet_id);
            return redirect()->to($targetUrl)->with('success', 'Prescrição atualizada!');
        }

        $rawItems = collect($request->input('items', []))
            ->filter(fn($it) => is_array($it) && trim((string) ($it['medication_name'] ?? '')) !== '')
            ->values()
            ->all();
        $request->merge(['items' => $rawItems]);

        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'medical_record_id' => 'nullable|exists:medical_records,id',
            'vet_id' => 'required|exists:users,id',
            'prescription_date' => 'required|date',
            'prescription_type' => 'required|in:simple,controlled',
            'validity_days' => 'nullable|integer|min:1|max:365',
            'general_instructions' => 'nullable|string',
            'notes' => 'nullable|string',
            'buyer_name' => 'nullable|string|max:200',
            'buyer_document' => 'nullable|string|max:60',
            'buyer_address' => 'nullable|string|max:255',
            'buyer_phone' => 'nullable|string|max:40',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.drug_formulary_id' => 'nullable|exists:drug_formulary,id',
            'items.*.controlled_substance_id' => 'nullable|exists:controlled_substances,id',
            'items.*.medication_name' => 'required|string|max:255',
            'items.*.presentation' => 'nullable|string|max:150',
            'items.*.concentration' => 'nullable|string|max:100',
            'items.*.posology_mode' => 'required|in:structured,free_text',
            'items.*.dosage' => 'nullable|string|max:100',
            'items.*.unit' => 'nullable|string|max:50',
            'items.*.frequency' => 'nullable|string|max:100',
            'items.*.frequency_hours' => 'nullable|integer|min:1|max:720',
            'items.*.duration' => 'nullable|string|max:100',
            'items.*.duration_days' => 'nullable|integer|min:1|max:3650',
            'items.*.route' => 'nullable|string|max:80',
            'items.*.quantity' => 'nullable|string|max:100',
            'items.*.free_text_posology' => 'nullable|string',
            'items.*.instructions' => 'nullable|string',
        ]);

        $pet = Pet::with('tutors')->findOrFail($validated['pet_id']);
        $tutor = $pet->tutors()->first();
        $firstItem = $validated['items'][0];

        DB::transaction(function () use ($prescription, $validated, $pet, $tutor, $firstItem, $hasNewSchema) {
            $summaryName = count($validated['items']) > 1
                ? $firstItem['medication_name'] . ' (+' . (count($validated['items']) - 1) . ')'
                : $firstItem['medication_name'];

            $payload = [
                'medical_record_id' => $validated['medical_record_id'] ?? null,
                'medication' => $summaryName,
                'dosage' => $firstItem['dosage'] ?: '-',
                'unit' => $firstItem['unit'] ?? null,
                'frequency' => $firstItem['frequency'] ?: '-',
                'duration' => $firstItem['duration'] ?: '-',
                'route' => $firstItem['route'] ?? null,
                'instructions' => $validated['general_instructions'] ?? ($firstItem['instructions'] ?? null),
                'notes' => $validated['notes'] ?? null,
            ];

            if ($hasNewSchema) {
                $payload = array_merge($payload, [
                    'pet_id' => $pet->id,
                    'tutor_id' => $tutor?->id,
                    'vet_id' => $validated['vet_id'],
                    'prescription_date' => $validated['prescription_date'],
                    'prescription_type' => $validated['prescription_type'],
                    'general_instructions' => $validated['general_instructions'] ?? null,
                    'validity_days' => $validated['validity_days'] ?? ($validated['prescription_type'] === 'controlled' ? 30 : null),
                    'buyer_name' => $validated['buyer_name'] ?? null,
                    'buyer_document' => $validated['buyer_document'] ?? null,
                    'buyer_address' => $validated['buyer_address'] ?? null,
                    'buyer_phone' => $validated['buyer_phone'] ?? null,
                ]);
            }

            $prescription->update($payload);

            if ($hasNewSchema) {
                $prescription->items()->delete();
                $this->syncItems($prescription, $validated['items']);
            }

            $prescription->sign();
        });

        if ($request->boolean('open_print')) {
            $printParams = ['prescription' => $prescription];
            if ($request->filled('return_to')) {
                $printParams['return_to'] = $request->input('return_to');
            }
            return redirect()->route('prescriptions.print', $printParams);
        }

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('prescriptions.index'),
            $pet->id
        );

        return redirect()->to($targetUrl)->with('success', 'Receita atualizada com sucesso!');
    }

    public function destroy(Prescription $prescription)
    {
        $prescription->delete();
        return redirect()->back()->with('success', 'Prescrição excluída!');
    }

    public function print(Request $request, Prescription $prescription)
    {
        $this->loadPrescriptionRelations($prescription);
        $branch = Branch::where('id', $prescription->branch_id)->first()
            ?? Branch::where('is_active', true)->first();
        $pdfUrl = route('prescriptions.pdf', $prescription);
        $backUrl = safe_return_to(
            $request->query('return_to'),
            route('prescriptions.show', $prescription),
            $prescription->resolved_pet?->id
        );

        return view('prescriptions.print', compact('prescription', 'branch', 'pdfUrl', 'backUrl'));
    }

    public function pdf(Prescription $prescription)
    {
        $this->loadPrescriptionRelations($prescription);
        $branch = Branch::where('id', $prescription->branch_id)->first()
            ?? Branch::where('is_active', true)->first();

        $petName = $prescription->resolved_pet?->name ?? 'pet';
        $prefix = $prescription->is_controlled ? 'receita-controle-especial-' : 'receituario-';
        $filename = $prefix . $prescription->id . '-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '-', $petName));

        return \App\Services\DocumentPdfService::download('prescriptions.print', [
            'prescription' => $prescription,
            'branch' => $branch,
            'isPdf' => true,
        ], $filename);
    }

    private function syncItems(Prescription $prescription, array $items): void
    {
        $hasStructuredCols = Schema::hasColumn('prescription_items', 'frequency_hours');

        foreach (array_values($items) as $index => $itemData) {
            $freqRaw = trim((string) ($itemData['frequency'] ?? ''));
            $freqHours = isset($itemData['frequency_hours']) && $itemData['frequency_hours'] !== ''
                ? (int) $itemData['frequency_hours']
                : null;
            if ($freqHours === null && preg_match('/^(\d+)\s*(?:h|hs|hr|hrs|hora|horas)?$/iu', $freqRaw, $m)) {
                $freqHours = (int) $m[1];
            }
            if ($freqHours !== null && $freqHours > 0 && ($freqRaw === '' || preg_match('/^\d+\s*(?:h|hs|hr|hrs|hora|horas)?$/iu', $freqRaw))) {
                $freqRaw = 'a cada ' . $freqHours . ($freqHours === 1 ? ' hora' : ' horas');
            }

            $durRaw = trim((string) ($itemData['duration'] ?? ''));
            $durDays = isset($itemData['duration_days']) && $itemData['duration_days'] !== ''
                ? (int) $itemData['duration_days']
                : null;
            if ($durDays === null && preg_match('/^(\d+)\s*(?:d|dia|dias)?$/iu', $durRaw, $m)) {
                $durDays = (int) $m[1];
            }
            if ($durDays !== null && $durDays > 0 && ($durRaw === '' || preg_match('/^\d+$/', $durRaw))) {
                $durRaw = $durDays . ($durDays === 1 ? ' dia' : ' dias');
            }

            $attrs = [
                'prescription_id' => $prescription->id,
                'sort_order' => $index + 1,
                'product_id' => $itemData['product_id'] ?? null,
                'drug_formulary_id' => $itemData['drug_formulary_id'] ?? null,
                'controlled_substance_id' => $itemData['controlled_substance_id'] ?? null,
                'medication_name' => trim((string) $itemData['medication_name']),
                'presentation' => $itemData['presentation'] ?? null,
                'concentration' => $itemData['concentration'] ?? null,
                'posology_mode' => $itemData['posology_mode'] ?? 'structured',
                'dosage' => $itemData['dosage'] ?? null,
                'unit' => $itemData['unit'] ?? null,
                'frequency' => $freqRaw !== '' ? $freqRaw : null,
                'duration' => $durRaw !== '' ? $durRaw : null,
                'route' => $itemData['route'] ?? null,
                'quantity' => $itemData['quantity'] ?? null,
                'free_text_posology' => $itemData['free_text_posology'] ?? null,
                'instructions' => $itemData['instructions'] ?? null,
            ];

            if ($hasStructuredCols) {
                $attrs['frequency_hours'] = $freqHours;
                $attrs['duration_days'] = $durDays;
            }

            $item = new PrescriptionItem($attrs);
            $item->generated_posology = $item->buildPosologyText();
            $item->save();
        }
    }

    private function loadPrescriptionRelations(Prescription $prescription): void
    {
        $relations = ['medicalRecord.pet.tutors', 'medicalRecord.vet', 'creator'];
        if (Schema::hasColumn('prescriptions', 'pet_id')) {
            $relations = array_merge($relations, ['pet.tutors', 'tutor', 'vet']);
        }
        if (Schema::hasTable('prescription_items')) {
            $relations[] = 'items';
        }
        $prescription->load($relations);
    }

    private function loadFormOptions(): array
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = User::where('is_active', true)
            ->where(fn($q) => $q->whereHas('role', fn($r) => $r->where('slug', 'veterinario'))->orWhere('is_veterinarian', true))
            ->orderBy('name')
            ->get();
        $medicalRecords = MedicalRecord::with('pet', 'vet')->orderBy('date', 'desc')->limit(150)->get();
        $products = Product::where('is_active', true)->orderBy('name')->get(['id', 'name', 'active_ingredient', 'unit', 'dispensing_unit']);
        $drugFormularies = Schema::hasTable('drug_formulary')
            ? DrugFormulary::where('is_active', true)->orderBy('drug')->get()
            : collect();
        $controlledSubstances = Schema::hasTable('controlled_substances')
            ? ControlledSubstance::where('is_active', true)->orderBy('name')->get()
            : collect();

        $catalogItems = [];
        foreach ($products as $p) {
            $catalogItems[] = [
                'source' => 'product',
                'id' => $p->id,
                'label' => $p->name . ($p->active_ingredient ? ' — ' . $p->active_ingredient : '') . ' [Estoque]',
                'name' => $p->name,
                'unit' => $p->dispensing_unit ?: $p->unit,
                'route' => '',
                'is_controlled' => false,
            ];
        }
        foreach ($drugFormularies as $df) {
            $catalogItems[] = [
                'source' => 'drug_formulary',
                'id' => $df->id,
                'label' => $df->drug . ' (' . \App\Models\Pet::translateSpecies($df->species) . ') [Bulário]',
                'name' => $df->drug,
                'unit' => 'mg',
                'route' => $df->route ?? '',
                'is_controlled' => false,
            ];
        }
        foreach ($controlledSubstances as $cs) {
            $catalogItems[] = [
                'source' => 'controlled',
                'id' => $cs->id,
                'label' => $cs->name . ($cs->schedule ? ' [Lista ' . $cs->schedule . ']' : ' [Controlado]'),
                'name' => $cs->name,
                'unit' => $cs->unit ?? '',
                'route' => '',
                'is_controlled' => true,
            ];
        }

        return [
            'pets' => $pets,
            'veterinarians' => $veterinarians,
            'medicalRecords' => $medicalRecords,
            'catalogItems' => $catalogItems,
            'routes' => self::ADMINISTRATION_ROUTES,
            'units' => self::DOSE_UNITS,
        ];
    }
}
