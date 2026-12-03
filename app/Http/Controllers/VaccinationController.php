<?php

namespace App\Http\Controllers;

use App\Models\Vaccination;
use App\Models\Pet;
use App\Models\User;
use App\Models\Role;
use App\Events\ProcedurePerformed;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class VaccinationController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:vacinas');
    }

    public function index(Request $request)
    {
        $query = Vaccination::with(['pet', 'vet']);

        if ($request->pet_id) {
            $query->where('pet_id', $request->pet_id);
        }

        if ($request->search) {
            $term = $request->search;
            $query->where(function ($q) use ($term) {
                $q->where('vaccine', 'like', "%{$term}%")
                  ->orWhere('laboratory', 'like', "%{$term}%")
                  ->orWhere('manufacturer', 'like', "%{$term}%")
                  ->orWhere('batch', 'like', "%{$term}%")
                  ->orWhereHas('pet', fn($pq) => $pq->where('name', 'like', "%{$term}%"));
            });
        }

        if ($request->date_from) {
            $query->whereDate('date', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->whereDate('date', '<=', $request->date_to);
        }

        $vaccinations = $query
            ->orderByRaw('CASE WHEN date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('date', 'desc')
            ->orderBy('next_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(20);

        return view('vaccinations.index', compact('vaccinations'));
    }

    public function create(Request $request)
    {
        $pets = Pet::where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();
        $completingVaccination = $request->complete_vaccination_id
            ? Vaccination::with('pet.tutors')->find($request->complete_vaccination_id)
            : null;
        $selectedPet = $completingVaccination?->pet
            ?? ($request->pet_id ? Pet::with('tutors')->find($request->pet_id) : null);
        $products = \App\Models\Product::where('is_active', true)->orderBy('name')->get();
        $laboratories = $this->getKnownLaboratories();
        $vaccineOptions = $this->getKnownVaccineOptions();
        $returnTo = $request->query('return_to');
        $submissionToken = (string) \Illuminate\Support\Str::uuid();

        return view('vaccinations.create', compact(
            'pets',
            'veterinarians',
            'selectedPet',
            'products',
            'laboratories',
            'completingVaccination',
            'vaccineOptions',
            'returnTo',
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
                return redirect()->to($targetUrl)->with('info', 'Esta vacina já havia sido registrada (envio duplicado ignorado).');
            }
        }

        $validated = $request->validate([
            'pet_id' => 'required|exists:pets,id',
            'vaccine' => 'required|string|max:100',
            'date' => 'required|date',
            'next_date' => 'nullable|date|after:date',
            'next_date_manual' => 'nullable|boolean',
            'batch' => 'nullable|string|max:50',
            'lot' => 'nullable|string|max:50',
            'laboratory' => 'nullable|string|max:100',
            'manufacturer' => 'nullable|string|max:100',
            'dose' => 'nullable|string|max:50',
            'vet_id' => 'required|exists:users,id',
            'product_id' => 'nullable|exists:products,id',
            'notes' => 'nullable|string',
            'complete_vaccination_id' => 'nullable|exists:vaccinations,id',
        ]);

        $explicitPendingId = $validated['complete_vaccination_id'] ?? null;
        $wasManual = (bool) ($validated['next_date_manual'] ?? false);
        unset($validated['complete_vaccination_id'], $validated['next_date_manual']);

        // Cálculo confiável no backend: preserva alteração manual e preenche automaticamente se omitido
        $product = !empty($validated['product_id']) ? \App\Models\Product::find($validated['product_id']) : null;
        $pet = Pet::find($validated['pet_id']);
        $validated['next_date'] = app(\App\Services\ApplicationScheduleService::class)->resolveNextDateForPersistence(
            $validated['next_date'] ?? null,
            $wasManual,
            $validated['date'],
            $product,
            $pet,
            $validated['vaccine'],
            'vaccination',
            null,
            $validated['dose'] ?? null
        );

        $lab = $validated['laboratory'] ?? $validated['manufacturer'] ?? null;
        $validated['laboratory'] = $lab;
        $validated['manufacturer'] = $lab;

        if (!empty($validated['batch']) && empty($validated['lot'])) {
            $validated['lot'] = $validated['batch'];
        } elseif (!empty($validated['lot']) && empty($validated['batch'])) {
            $validated['batch'] = $validated['lot'];
        }

        $vaccination = Vaccination::create($validated);

        if ($submissionToken !== '') {
            $usedTokens = (array) $request->session()->get('vaccination_used_tokens', []);
            $usedTokens[] = $submissionToken;
            $request->session()->put('vaccination_used_tokens', array_slice($usedTokens, -30));
        }

        // Conclui automaticamente a pendencia anterior correspondente e cancela lembretes futuros
        app(\App\Services\Vaccination\VaccinationNotificationCenterService::class)
            ->autoCompletePreviousForNewVaccination($vaccination, $explicitPendingId ? (int) $explicitPendingId : null);

        event(new ProcedurePerformed($vaccination));

        $successMessage = "Vacina \"{$vaccination->vaccine}\" registrada com sucesso!";

        if ($request->boolean('save_and_new')) {
            return redirect()->route('vaccinations.create', array_filter([
                'pet_id' => $vaccination->pet_id,
                'return_to' => $returnTo,
            ]))->with('success', $successMessage . ' Você já pode lançar a próxima vacina.');
        }

        $targetUrl = safe_return_to($returnTo, route('vaccinations.index'), $vaccination->pet_id, 'card-vacinas');
        return redirect()->to($targetUrl)->with('success', $successMessage);
    }

    public function show(Request $request, Vaccination $vaccination)
    {
        $vaccination->load(['pet', 'vet']);
        $returnTo = $request->query('return_to');
        return view('vaccinations.show', compact('vaccination', 'returnTo'));
    }

    public function edit(Request $request, Vaccination $vaccination)
    {
        $pets = Pet::where('is_active', true)->orderBy('name')->get();
        $veterinarians = $this->getVeterinarians();
        $products = \App\Models\Product::where('is_active', true)->orderBy('name')->get();
        $laboratories = $this->getKnownLaboratories();
        $vaccineOptions = $this->getKnownVaccineOptions($vaccination->vaccine);
        $returnTo = $request->query('return_to');

        return view('vaccinations.edit', compact('vaccination', 'pets', 'veterinarians', 'products', 'laboratories', 'vaccineOptions', 'returnTo'));
    }

    public function update(Request $request, Vaccination $vaccination)
    {
        $validated = $request->validate([
            'vaccine' => 'required|string|max:100',
            'date' => 'required|date',
            'next_date' => 'nullable|date|after_or_equal:date',
            'batch' => 'nullable|string|max:50',
            'lot' => 'nullable|string|max:50',
            'laboratory' => 'nullable|string|max:100',
            'manufacturer' => 'nullable|string|max:100',
            'dose' => 'nullable|string|max:50',
            'vet_id' => 'required|exists:users,id',
            'product_id' => 'nullable|exists:products,id',
            'notes' => 'nullable|string',
        ]);

        if (array_key_exists('laboratory', $validated) || array_key_exists('manufacturer', $validated)) {
            $lab = $validated['laboratory'] ?? $validated['manufacturer'] ?? null;
            $validated['laboratory'] = $lab;
            $validated['manufacturer'] = $lab;
        }

        if (array_key_exists('batch', $validated)) {
            $validated['lot'] = $validated['batch'];
        }

        $vaccination->update($validated);

        $targetUrl = safe_return_to(
            $request->input('return_to'),
            route('vaccinations.index'),
            $vaccination->pet_id,
            'card-vacinas'
        );

        return redirect()->to($targetUrl)->with('success', 'Vacina atualizada!');
    }

    public function destroy(Request $request, Vaccination $vaccination)
    {
        $petId = $vaccination->pet_id;
        $vaccination->delete();
        $targetUrl = safe_return_to($request->input('return_to'), route('vaccinations.index'), $petId, 'card-vacinas');
        return redirect()->to($targetUrl)->with('success', 'Vacina excluída!');
    }

    public function certificate(Pet $pet)
    {
        $vaccinations = $pet->vaccinations()
            ->with('vet')
            ->where('status', 'applied')
            ->whereNotNull('date')
            ->orderBy('date', 'desc')
            ->get();
        $pet->load('tutors');

        $pdf = Pdf::loadView('vaccinations.certificate-pdf', compact('pet', 'vaccinations'));

        return $pdf->download("certificado-vacinas-{$pet->name}.pdf");
    }

    public function cardPrint(Pet $pet)
    {
        $vaccinations = $pet->vaccinations()->with(['vet', 'veterinarian'])->orderBy('date', 'desc')->get();
        $pet->load('tutors');

        return view('vaccinations.card-print', [
            'pet' => $pet,
            'vaccinations' => $vaccinations,
            'title' => 'Carteira de Vacinação Veterinária',
            'subtitle' => 'Paciente: ' . $pet->name . ' | Espécie: ' . ($pet->species ?? '-') . ' | Raça: ' . ($pet->breed ?? 'SRD'),
            'pdfUrl' => route('pets.vaccinations.card.pdf', $pet),
        ]);
    }

    public function cardPdf(Pet $pet)
    {
        $vaccinations = $pet->vaccinations()->with(['vet', 'veterinarian'])->orderBy('date', 'desc')->get();
        $pet->load('tutors');

        $filename = 'carteira-vacinacao-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '-', $pet->name)) . '-' . $pet->id;

        return \App\Services\DocumentPdfService::download('vaccinations.card-print', [
            'pet' => $pet,
            'vaccinations' => $vaccinations,
            'title' => 'Carteira de Vacinação Veterinária',
            'subtitle' => 'Paciente: ' . $pet->name . ' | Espécie: ' . ($pet->species ?? '-') . ' | Raça: ' . ($pet->breed ?? 'SRD'),
        ], $filename);
    }

    public function reportPrint(Request $request)
    {
        $query = Vaccination::with(['pet.tutors', 'vet']);

        if ($request->pet_id) {
            $query->where('pet_id', $request->pet_id);
        }
        if ($request->date_from) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->date_to) {
            $query->whereDate('date', '<=', $request->date_to);
        }

        if (!$request->pet_id && !$request->date_from && !$request->date_to) {
            $query->limit(500);
        }

        $vaccinations = $query->orderBy('date', 'desc')->get();

        $subtitle = 'Relatório Geral de Vacinações';
        if ($request->date_from && $request->date_to) {
            $subtitle .= ' — Período: ' . Carbon::parse($request->date_from)->format('d/m/Y') . ' a ' . Carbon::parse($request->date_to)->format('d/m/Y');
        }

        return view('vaccinations.report-print', [
            'vaccinations' => $vaccinations,
            'title' => 'Relatório Geral de Vacinações',
            'periodSubtitle' => $subtitle,
            'pdfUrl' => route('vaccinations.report.pdf', $request->all()),
        ]);
    }

    public function reportPdf(Request $request)
    {
        $query = Vaccination::with(['pet.tutors', 'vet']);

        if ($request->pet_id) {
            $query->where('pet_id', $request->pet_id);
        }
        if ($request->date_from) {
            $query->whereDate('date', '>=', $request->date_from);
        }
        if ($request->date_to) {
            $query->whereDate('date', '<=', $request->date_to);
        }

        if (!$request->pet_id && !$request->date_from && !$request->date_to) {
            $query->limit(500);
        }

        $vaccinations = $query->orderBy('date', 'desc')->get();

        $subtitle = 'Relatório Geral de Vacinações';
        if ($request->date_from && $request->date_to) {
            $subtitle .= ' — Período: ' . Carbon::parse($request->date_from)->format('d/m/Y') . ' a ' . Carbon::parse($request->date_to)->format('d/m/Y');
        }

        return \App\Services\DocumentPdfService::download('vaccinations.report-print', [
            'vaccinations' => $vaccinations,
            'title' => 'Relatório Geral de Vacinações',
            'periodSubtitle' => $subtitle,
        ], 'relatorio-vacinacoes-' . now()->format('Y-m-d'), 'landscape');
    }

    public function forecast(Request $request)
    {
        $days = (int) $request->get('days', 30);
        $species = $request->get('species');

        $query = \App\Models\Vaccination::with(['pet', 'vet'])
            ->openPending()
            ->whereBetween('next_date', [Carbon::today(), Carbon::today()->addDays($days)]);

        if ($species) {
            $query->whereHas('pet', fn($q) => $q->where('species', $species));
        }

        $vaccinations = $query->orderBy('next_date')->get();

        $speciesList = \App\Models\Pet::select('species')->distinct()->whereNotNull('species')->pluck('species');

        return view('vaccinations.forecast', compact('vaccinations', 'days', 'species', 'speciesList'));
    }

    protected function getVeterinarians()
    {
        return User::where('is_active', true)
            ->where(fn($q) => $q->whereHas('role', fn($q) => $q->where('slug', 'veterinario'))->orWhere('is_veterinarian', true))
            ->orderBy('name')
            ->get();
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

        // 1. Protocolos cadastrados e ativos (correlacionados por espécie)
        if (\Illuminate\Support\Facades\Schema::hasTable('vaccine_protocols')) {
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

        // 2. Vacinas já registradas no histórico da clínica (com inferência de espécie pelo uso real)
        if (\Illuminate\Support\Facades\Schema::hasTable('vaccinations')) {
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
                    // Se >= 95% das aplicações foram em uma única espécie, correlaciona com ela
                    if ($info['total'] > 0 && ($topCount / $info['total']) >= 0.95) {
                        $inferredSpecies = $topSpecies;
                    }
                }
                $addOption($vName, $inferredSpecies, 'history', null);
            }
        }

        // 3. Garante que o valor atual em edição esteja sempre presente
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
