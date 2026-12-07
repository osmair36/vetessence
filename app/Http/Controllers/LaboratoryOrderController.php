<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\LaboratoryOrder;
use App\Models\LaboratoryTest;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LaboratoryOrderController extends Controller
{
    use Traits\AutoInvoicesEntity;

    public const COMMON_EXAM_GROUPS = [
        'Hematologia' => [
            'Hemograma Completo',
            'Contagem de Plaquetas',
            'Reticulócitos',
            'Coagulograma (TP / TTPA)',
            'Pesquisa de Hemoparasitas',
            'Tipagem Sanguínea',
        ],
        'Bioquímica' => [
            'Bioquímico Renal (Ureia e Creatinina)',
            'SDMA',
            'Bioquímico Hepático (ALT, FA, GGT)',
            'Bilirrubinas Totais e Frações',
            'Proteínas Totais e Frações',
            'Glicemia',
            'Frutosamina',
            'Colesterol e Triglicerídeos',
            'Eletrólitos (Na / K / Cl / Ca / P)',
            'Lipase Pancreática Específica (cPL / fPL)',
        ],
        'Urina e Fezes' => [
            'Urinálise (EAS)',
            'Relação Proteína/Creatinina Urinária (UPC)',
            'Urocultura com Antibiograma',
            'Coproparasitológico',
            'Pesquisa de Giardia',
        ],
        'Sorologia e Hormônios' => [
            'Teste Rápido FIV / FeLV',
            'Sorologia 4Dx (Erliquiose / Anaplasmose / Dirofilariose / Lyme)',
            'Sorologia Leishmaniose',
            'Perfil Tireoidiano (T4 Livre / TSH)',
            'Cortisol Basal / Teste de Supressão',
            'Cultura e Antibiograma',
            'Raspado de Pele (Pesquisa de Ácaros / Fungos)',
        ],
        'Citologia e Imagem' => [
            'Citologia Aspirativa (PAAF)',
            'Histopatológico (Biópsia)',
            'Ultrassonografia Abdominal',
            'Radiografia (Raio-X)',
            'Ecocardiograma',
            'Eletrocardiograma (ECG)',
        ],
    ];

    public const COMMON_EXAMS = [
        'Hemograma Completo',
        'Bioquímico Renal (Ureia e Creatinina)',
        'Bioquímico Hepático (ALT, FA, GGT)',
        'Proteínas Totais e Frações',
        'Glicemia',
        'Urinálise (EAS)',
        'Relação Proteína/Creatinina Urinária (UPC)',
        'Coproparasitológico',
        'Citologia Aspirativa (PAAF)',
        'Histopatológico (Biópsia)',
        'Teste Rápido FIV / FeLV',
        'Sorologia 4Dx (Erliquiose / Anaplasmose / Dirofilariose / Lyme)',
        'Sorologia Leishmaniose',
        'Perfil Tireoidiano (T4 Livre / TSH)',
        'Cultura e Antibiograma',
        'Coagulograma (TP / TTPA)',
    ];

    public const FASTING_PRESETS = [
        'Jejum alimentar de 8 a 12 horas (água à vontade)',
        'Jejum alimentar de 12 horas (água à vontade)',
        'Sem necessidade de jejum',
        'Trazer primeira urina da manhã / amostra de fezes fresca',
    ];

    public function __construct()
    {
        $this->middleware('can:laboratorio');
    }

    public function index(Request $request)
    {
        $query = LaboratoryOrder::with(['pet.tutors', 'vet', 'tests']);

        if ($request->pet_id) {
            $query->where('pet_id', $request->pet_id);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->search) {
            $term = trim((string) $request->search);
            $query->where(function ($q) use ($term) {
                $q->where('order_number', 'like', "%{$term}%")
                  ->orWhere('clinical_indication', 'like', "%{$term}%")
                  ->orWhereHas('pet', fn($pq) => $pq->where('name', 'like', "%{$term}%"))
                  ->orWhereHas('pet.tutors', fn($tq) => $tq->where('name', 'like', "%{$term}%"))
                  ->orWhereHas('tests', fn($eq) => $eq->where('test_name', 'like', "%{$term}%"));
            });
        }

        $orders = $query->orderBy('order_date', 'desc')->orderByDesc('id')->get();

        return view('laboratory-orders.index', compact('orders'));
    }

    public function create(Request $request)
    {
        $pets = Pet::with('tutors')->where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();
        $selectedPetId = $request->query('pet_id');
        $selectedPet = $selectedPetId ? Pet::with('tutors')->find($selectedPetId) : null;
        $returnTo = $request->query('return_to');
        $commonExams = self::COMMON_EXAMS;
        $commonExamGroups = self::COMMON_EXAM_GROUPS;
        $fastingPresets = self::FASTING_PRESETS;

        return view('laboratory-orders.create', compact(
            'pets',
            'veterinarians',
            'selectedPetId',
            'selectedPet',
            'returnTo',
            'commonExams',
            'commonExamGroups',
            'fastingPresets'
        ));
    }

    public function store(Request $request)
    {
        $rawTests = collect($request->input('tests', []))
            ->filter(fn($item) => is_array($item) && trim((string) ($item['test_name'] ?? '')) !== '')
            ->values()
            ->all();

        $request->merge([
            'tests' => $rawTests,
            'status' => $request->input('status', 'requested'),
            'urgency' => $request->input('urgency', 'routine'),
        ]);

        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'vet_id' => 'required|exists:users,id',
            'appointment_id' => 'nullable|exists:appointments,id',
            'lab_name' => 'nullable|string|max:255',
            'order_date' => 'required|date',
            'urgency' => 'required|in:routine,urgent',
            'clinical_indication' => 'nullable|string|max:2000',
            'fasting_instructions' => 'nullable|string|max:255',
            'result_date' => 'nullable|date|after_or_equal:order_date',
            'status' => 'required|string|max:50',
            'notes' => 'nullable|string',
            'tests' => 'required|array|min:1',
            'tests.*.test_name' => 'required|string|max:255',
            'tests.*.test_code' => 'nullable|string|max:50',
            'tests.*.reference_range' => 'nullable|string',
            'tests.*.unit' => 'nullable|string|max:50',
            'tests.*.observations' => 'nullable|string',
        ], [
            'tests.required' => 'Informe pelo menos um exame para emitir a solicitação.',
            'tests.min' => 'Informe pelo menos um exame para emitir a solicitação.',
        ]);

        DB::beginTransaction();
        try {
            $validated['order_number'] = LaboratoryOrder::generateNumber();
            $tests = $validated['tests'] ?? [];
            unset($validated['tests']);

            $order = LaboratoryOrder::create($validated);

            foreach ($tests as $testData) {
                $testData['laboratory_order_id'] = $order->id;
                LaboratoryTest::create($testData);
            }

            DB::commit();

            if ($request->boolean('open_print')) {
                $printParams = ['laboratoryOrder' => $order];
                if ($request->filled('return_to')) {
                    $printParams['return_to'] = $request->input('return_to');
                }
                return redirect()->route('laboratory-orders.print', $printParams);
            }

            $targetUrl = safe_return_to(
                $request->input('return_to'),
                route('laboratory-orders.index'),
                $order->pet_id,
                'card-exames'
            );

            return redirect()->to($targetUrl)->with('success', "Solicitação de exames {$order->order_number} emitida com sucesso!");
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Erro ao emitir solicitação de exames.')->withInput();
        }
    }

    public function show(Request $request, LaboratoryOrder $laboratoryOrder)
    {
        $relations = ['pet.tutors', 'vet', 'appointment', 'tests'];
        if (\Illuminate\Support\Facades\Schema::hasTable('pet_exam_results')) {
            $relations[] = 'examResult.currentAttachments.uploader';
        }
        $laboratoryOrder->load($relations);
        $order = $laboratoryOrder;
        $returnTo = $request->query('return_to');
        return view('laboratory-orders.show', compact('order', 'returnTo'));
    }

    public function print(Request $request, LaboratoryOrder $laboratoryOrder)
    {
        $laboratoryOrder->load(['pet.tutors', 'vet', 'tests']);
        $branch = Branch::where('id', $laboratoryOrder->branch_id)->first()
            ?? Branch::where('is_active', true)->first();

        $backUrl = safe_return_to(
            $request->query('return_to'),
            route('laboratory-orders.show', $laboratoryOrder),
            $laboratoryOrder->pet_id,
            'card-exames'
        );

        return view('laboratory-orders.print', [
            'order' => $laboratoryOrder,
            'branch' => $branch,
            'title' => 'Solicitação de Exames Veterinários',
            'subtitle' => 'Pedido Nº ' . $laboratoryOrder->order_number . ' — Emitido em ' . ($laboratoryOrder->order_date ? $laboratoryOrder->order_date->format('d/m/Y') : now()->format('d/m/Y')),
            'pdfUrl' => route('laboratory-orders.pdf', $laboratoryOrder),
            'backUrl' => $backUrl,
        ]);
    }

    public function pdf(LaboratoryOrder $laboratoryOrder)
    {
        $laboratoryOrder->load(['pet.tutors', 'vet', 'tests']);
        $branch = Branch::where('id', $laboratoryOrder->branch_id)->first()
            ?? Branch::where('is_active', true)->first();

        $filename = 'solicitacao-exames-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '-', $laboratoryOrder->order_number));

        return \App\Services\DocumentPdfService::download('laboratory-orders.print', [
            'order' => $laboratoryOrder,
            'branch' => $branch,
            'title' => 'Solicitação de Exames Veterinários',
            'subtitle' => 'Pedido Nº ' . $laboratoryOrder->order_number . ' — Emitido em ' . ($laboratoryOrder->order_date ? $laboratoryOrder->order_date->format('d/m/Y') : now()->format('d/m/Y')),
        ], $filename);
    }

    public function edit(Request $request, LaboratoryOrder $laboratoryOrder)
    {
        $order = $laboratoryOrder;
        $order->load(['pet.tutors', 'vet', 'tests']);
        $veterinarians = $this->getVeterinarians();
        $commonExams = self::COMMON_EXAMS;
        $commonExamGroups = self::COMMON_EXAM_GROUPS;
        $fastingPresets = self::FASTING_PRESETS;
        $returnTo = $request->query('return_to');

        return view('laboratory-orders.edit', compact(
            'order',
            'veterinarians',
            'commonExams',
            'commonExamGroups',
            'fastingPresets',
            'returnTo'
        ));
    }

    public function update(Request $request, LaboratoryOrder $laboratoryOrder)
    {
        $request->merge([
            'status' => $request->input('status', $laboratoryOrder->status ?? 'requested'),
            'urgency' => $request->input('urgency', $laboratoryOrder->urgency ?? 'routine'),
        ]);

        $rules = [
            'status' => 'required|string|max:50',
            'urgency' => 'required|in:routine,urgent',
            'clinical_indication' => 'nullable|string|max:2000',
            'fasting_instructions' => 'nullable|string|max:255',
            'result_date' => 'nullable|date',
            'lab_name' => 'nullable|string|max:255',
            'order_date' => 'nullable|date',
            'vet_id' => 'nullable|exists:users,id',
            'notes' => 'nullable|string',
        ];

        $hasTestsPayload = $request->has('tests');
        if ($hasTestsPayload) {
            $rawTests = collect($request->input('tests', []))
                ->filter(fn($item) => is_array($item) && trim((string) ($item['test_name'] ?? '')) !== '')
                ->values()
                ->all();
            $request->merge(['tests' => $rawTests]);
            $rules['tests'] = 'required|array|min:1';
            $rules['tests.*.test_name'] = 'required|string|max:255';
            $rules['tests.*.observations'] = 'nullable|string';
        }

        $validated = $request->validate($rules, [
            'tests.required' => 'Informe pelo menos um exame na solicitação.',
            'tests.min' => 'Informe pelo menos um exame na solicitação.',
        ]);

        $validated['result_date'] = $request->status === 'completed'
            ? ($request->filled('result_date') ? $request->validate(['result_date' => 'date'])['result_date'] : now()->toDateString())
            : ($request->result_date ?? null);

        $tests = $validated['tests'] ?? null;
        unset($validated['tests']);

        // Preserva campos existentes caso não tenham sido enviados na requisição
        foreach (['lab_name', 'order_date', 'vet_id', 'notes', 'clinical_indication', 'fasting_instructions'] as $optionalField) {
            if (!$request->has($optionalField)) {
                unset($validated[$optionalField]);
            }
        }

        $wasStatus = $laboratoryOrder->status;
        $laboratoryOrder->update($validated);

        if ($hasTestsPayload && is_array($tests)) {
            $laboratoryOrder->tests()->delete();
            foreach ($tests as $testData) {
                LaboratoryTest::create([
                    'laboratory_order_id' => $laboratoryOrder->id,
                    'test_name' => $testData['test_name'],
                    'observations' => $testData['observations'] ?? null,
                ]);
            }
        }

        if ($wasStatus !== 'ready' && $laboratoryOrder->status === 'ready') {
            $laboratoryOrder->load('pet');
            $this->autoInvoice(
                $laboratoryOrder,
                'exame',
                "Exame laboratorial #{$laboratoryOrder->order_number}"
            );
        }

        if ($request->boolean('open_print')) {
            $printParams = ['laboratoryOrder' => $laboratoryOrder];
            if ($request->filled('return_to')) {
                $printParams['return_to'] = $request->input('return_to');
            }
            return redirect()->route('laboratory-orders.print', $printParams);
        }

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('laboratory-orders.index'),
            $laboratoryOrder->pet_id,
            'card-exames'
        );

        return redirect()->to($targetUrl)->with('success', 'Solicitação de exames atualizada!');
    }

    public function destroy(LaboratoryOrder $laboratoryOrder)
    {
        $laboratoryOrder->tests()->delete();
        $laboratoryOrder->delete();

        return redirect()->route('laboratory-orders.index')->with('success', 'Solicitação de exames excluída!');
    }

    private function getVeterinarians()
    {
        return User::where('is_active', true)
            ->where(fn($q) => $q->whereHas('role', fn($q) => $q->where('slug', 'veterinario'))->orWhere('is_veterinarian', true))
            ->orderBy('name')
            ->get();
    }
}
