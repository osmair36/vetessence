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

    public const COMMON_EXAMS = [
        'Hemograma Completo',
        'Bioquímico Renal (Ureia e Creatinina)',
        'Bioquímico Hepático (ALT, FA, GGT)',
        'Proteínas Totais e Frações',
        'Glicemia',
        'Urinálise (EAS)',
        'Relação Proteína/Creatinina Urinária (UPC)',
        'Coproparasitológico',
        'Citologia',
        'Histopatológico',
        'Teste Rápido FIV / FeLV',
        'Sorologia 4Dx (Erliquiose / Anaplasmose / Dirofilariose / Lyme)',
        'Sorologia Leishmaniose',
        'Perfil Tireoidiano (T4 Livre / TSH)',
        'Cultura e Antibiograma',
        'Coagulograma (TP / TTPA)',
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
            $query->where(function ($q) use ($request) {
                $q->where('order_number', 'like', "%{$request->search}%")
                  ->orWhere('lab_name', 'like', "%{$request->search}%")
                  ->orWhereHas('pet', fn($pq) => $pq->where('name', 'like', "%{$request->search}%"));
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

        return view('laboratory-orders.create', compact('pets', 'veterinarians', 'selectedPetId', 'selectedPet', 'returnTo', 'commonExams'));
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
        ]);

        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'vet_id' => 'required|exists:users,id',
            'appointment_id' => 'nullable|exists:appointments,id',
            'lab_name' => 'nullable|string|max:255',
            'order_date' => 'required|date',
            'result_date' => 'nullable|date|after_or_equal:order_date',
            'status' => 'required|string|max:50',
            'notes' => 'nullable|string',
            'tests' => 'nullable|array',
            'tests.*.test_name' => 'required|string|max:255',
            'tests.*.test_code' => 'nullable|string|max:50',
            'tests.*.reference_range' => 'nullable|string',
            'tests.*.unit' => 'nullable|string|max:50',
            'tests.*.observations' => 'nullable|string',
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
                return redirect()->route('laboratory-orders.print', $order);
            }

            $targetUrl = safe_return_to(
                $request->input('return_to'),
                route('laboratory-orders.index'),
                $order->pet_id
            );

            return redirect()->to($targetUrl)->with('success', "Solicitação de exames {$order->order_number} cadastrada com sucesso!");
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Erro ao cadastrar solicitação de exames.')->withInput();
        }
    }

    public function show(Request $request, LaboratoryOrder $laboratoryOrder)
    {
        $laboratoryOrder->load(['pet.tutors', 'vet', 'appointment', 'tests']);
        $order = $laboratoryOrder;
        $returnTo = $request->query('return_to');
        return view('laboratory-orders.show', compact('order', 'returnTo'));
    }

    public function print(LaboratoryOrder $laboratoryOrder)
    {
        $laboratoryOrder->load(['pet.tutors', 'vet', 'tests']);
        $branch = Branch::where('id', $laboratoryOrder->branch_id)->first()
            ?? Branch::where('is_active', true)->first();

        return view('laboratory-orders.print', [
            'order' => $laboratoryOrder,
            'branch' => $branch,
            'title' => 'Solicitação de Exames Laboratoriais',
            'subtitle' => 'Solicitação ' . $laboratoryOrder->order_number . ' — Paciente: ' . ($laboratoryOrder->pet->name ?? '-'),
            'pdfUrl' => route('laboratory-orders.pdf', $laboratoryOrder),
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
            'title' => 'Solicitação de Exames Laboratoriais',
            'subtitle' => 'Solicitação ' . $laboratoryOrder->order_number . ' — Paciente: ' . ($laboratoryOrder->pet->name ?? '-'),
        ], $filename);
    }

    public function edit(Request $request, LaboratoryOrder $laboratoryOrder)
    {
        $order = $laboratoryOrder;
        $order->load(['pet.tutors', 'vet', 'tests']);
        $veterinarians = $this->getVeterinarians();
        $commonExams = self::COMMON_EXAMS;
        $returnTo = $request->query('return_to');

        return view('laboratory-orders.edit', compact('order', 'veterinarians', 'commonExams', 'returnTo'));
    }

    public function update(Request $request, LaboratoryOrder $laboratoryOrder)
    {
        $rules = [
            'status' => 'required|string|max:50',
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
            $rules['tests'] = 'nullable|array';
            $rules['tests.*.test_name'] = 'required|string|max:255';
            $rules['tests.*.observations'] = 'nullable|string';
        }

        $validated = $request->validate($rules);

        $validated['result_date'] = $request->status === 'completed'
            ? $request->validate(['result_date' => 'required|date'])['result_date']
            : ($request->result_date ?? null);

        $tests = $validated['tests'] ?? null;
        unset($validated['tests']);

        // Preserva campos existentes caso não tenham sido enviados na requisição (ex: atualização rápida de status)
        foreach (['lab_name', 'order_date', 'vet_id', 'notes'] as $optionalField) {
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

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('laboratory-orders.index'),
            $laboratoryOrder->pet_id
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
