<?php

namespace App\Http\Controllers;

use App\Models\PetShopPackage;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class PetShopPackageController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:pet-shop-packages.view')->only(['index', 'create', 'edit']);
        $this->middleware('can:pet-shop-packages.create')->only(['store']);
        $this->middleware('can:pet-shop-packages.edit')->only(['update']);
        $this->middleware('can:pet-shop-packages.delete')->only(['destroy']);
    }

    public function index()
    {
        $packages = PetShopPackage::with('branch')->orderBy('name')->get();
        return view('pet-shop-packages.index', compact('packages'));
    }

    public function create()
    {
        $services = Service::where('is_active', true)->orderBy('name')->get();
        return view('pet-shop-packages.create', compact('services'));
    }

    public function edit(PetShopPackage $petShopPackage)
    {
        $services = Service::where('is_active', true)->orderBy('name')->get();
        return view('pet-shop-packages.edit', compact('petShopPackage', 'services'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:grooming,boarding,both',
            'services' => 'nullable|array',
            'services.*.service_id' => 'required_with:services|exists:services,id',
            'services.*.qty' => 'required_with:services|integer|min:1',
            'service_ids' => 'nullable|array',
            'service_ids.*' => 'exists:services,id',
            'total_price' => 'required|numeric|min:0',
            'original_price' => 'required|numeric|min:0',
            'validity_days' => 'required|integer|min:1',
            'max_uses' => 'required|integer|min:1',
            'default_frequency' => 'nullable|in:weekly,biweekly,monthly',
            'branch_id' => 'required|exists:branches,id',
        ]);

        $data['services'] = $this->normalizeServicesPayload($request, $data);
        unset($data['service_ids']);
        if (!Schema::hasColumn('pet_shop_packages', 'default_frequency')) {
            unset($data['default_frequency']);
        }
        $data['is_active'] = $request->boolean('is_active', true);

        PetShopPackage::create($data);

        return redirect()->route('pet-shop-packages.index')
            ->with('success', 'Pacote cadastrado com sucesso.');
    }

    public function update(Request $request, PetShopPackage $petShopPackage)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:grooming,boarding,both',
            'services' => 'nullable|array',
            'services.*.service_id' => 'required_with:services|exists:services,id',
            'services.*.qty' => 'required_with:services|integer|min:1',
            'service_ids' => 'nullable|array',
            'service_ids.*' => 'exists:services,id',
            'total_price' => 'required|numeric|min:0',
            'original_price' => 'required|numeric|min:0',
            'validity_days' => 'required|integer|min:1',
            'max_uses' => 'required|integer|min:1',
            'default_frequency' => 'nullable|in:weekly,biweekly,monthly',
            'branch_id' => 'required|exists:branches,id',
        ]);

        $data['services'] = $this->normalizeServicesPayload($request, $data);
        unset($data['service_ids']);
        if (!Schema::hasColumn('pet_shop_packages', 'default_frequency')) {
            unset($data['default_frequency']);
        }
        $data['is_active'] = $request->boolean('is_active', true);

        $petShopPackage->update($data);

        return redirect()->route('pet-shop-packages.index')
            ->with('success', 'Pacote atualizado com sucesso.');
    }

    public function destroy(PetShopPackage $petShopPackage)
    {
        if ($petShopPackage->subscriptions()->count() > 0) {
            return back()->with('error', 'Não é possível excluir pacote com assinaturas ativas.');
        }

        $petShopPackage->delete();

        return redirect()->route('pet-shop-packages.index')
            ->with('success', 'Pacote excluído.');
    }

    /**
     * Salva array PHP limpo (sem double json_encode) para o cast 'array' do Eloquent.
     */
    private function normalizeServicesPayload(Request $request, array $data): array
    {
        $entries = [];
        if (!empty($data['services'])) {
            $ids = collect($data['services'])->pluck('service_id')->unique()->all();
            $names = Service::whereIn('id', $ids)->pluck('name', 'id')->all();
            foreach ($data['services'] as $s) {
                $sid = (int) $s['service_id'];
                $entries[] = [
                    'service_id' => $sid,
                    'name' => $names[$sid] ?? 'Serviço #' . $sid,
                    'qty' => max(1, (int) ($s['qty'] ?? 1)),
                ];
            }
        } elseif (!empty($data['service_ids'])) {
            $services = Service::whereIn('id', $data['service_ids'])->get();
            foreach ($services as $svc) {
                $entries[] = [
                    'service_id' => $svc->id,
                    'name' => $svc->name,
                    'qty' => 1,
                ];
            }
        }

        return $entries;
    }
}
