<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\PaymentGateway;
use App\Models\Service;
use App\Models\ServicePriceTier;
use App\Models\Tutor;
use App\Services\Pdv\CashSessionService;
use App\Services\Pdv\PdvCatalogService;
use App\Services\Pdv\PdvCheckoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PdvController extends Controller
{
    public function __construct(
        protected PdvCatalogService $catalogService,
        protected CashSessionService $cashSessionService,
        protected PdvCheckoutService $checkoutService,
    ) {
        $this->middleware('can:pdv.access');
    }

    public function index()
    {
        $user = auth()->user();
        $branchId = $user?->branch_id;

        $categories = $this->catalogService->categories();
        $gateways = PaymentGateway::where('is_active', true)
            ->where(fn ($q) => $q->where('channel', 'pdv')->orWhere('channel', 'both'))
            ->get();

        $activeSession = $user ? $this->cashSessionService->getActiveSessionForOperator($user, $branchId) : null;
        $sessionSummary = $activeSession ? $this->cashSessionService->summarizeSession($activeSession) : null;

        $defaultRegister = $this->cashSessionService->ensureDefaultRegister($branchId);
        $registers = CashRegister::withoutBranch()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => $q->whereNull('branch_id'))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $canDiscount = Gate::allows('pdv.discount');
        $canBleed = Gate::allows('cash-register.bleed');
        $canSupply = Gate::allows('cash-register.supply');

        return view('pdv.index', compact(
            'categories',
            'gateways',
            'activeSession',
            'sessionSummary',
            'defaultRegister',
            'registers',
            'canDiscount',
            'canBleed',
            'canSupply'
        ));
    }

    public function catalog(Request $request)
    {
        $branchId = auth()->user()?->branch_id;
        $result = $this->catalogService->searchCatalog($request->only([
            'tab',
            'q',
            'barcode',
            'category_id',
            'page',
            'per_page',
        ]), $branchId);

        return response()->json($result);
    }

    public function search(Request $request)
    {
        $query = trim((string) $request->get('q', ''));

        $tutors = Tutor::query()
            ->when($query !== '', function ($q) use ($query) {
                $q->where(function ($sub) use ($query) {
                    $sub->where('name', 'like', "%{$query}%")
                        ->orWhere('phone', 'like', "%{$query}%")
                        ->orWhere('cpf', 'like', "%{$query}%");
                });
            })
            ->with(['pets' => fn ($q) => $q->where('is_active', true)->orderBy('name')])
            ->orderBy('name')
            ->limit(15)
            ->get()
            ->map(function (Tutor $t) {
                $branchId = auth()->user()?->branch_id;
                $balance = $t->accountBalance($branchId);

                return [
                    'id' => $t->id,
                    'name' => $t->name,
                    'phone' => $t->phone,
                    'cpf' => $t->cpf,
                    'account_balance' => $balance,
                    'available_credit' => max(0.0, $balance),
                    'pets' => $t->pets->map(fn ($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'species' => $p->species,
                        'size' => $p->size ?? null,
                    ])->values(),
                ];
            });

        return response()->json($tutors);
    }

    public function serviceTiers(Request $request, Service $service)
    {
        $tiers = ServicePriceTier::where('service_id', $service->id)->get();

        return response()->json([
            'base_price' => (float) $service->price,
            'tiers' => $tiers->map(fn ($t) => [
                'species' => $t->species,
                'size' => $t->size,
                'price' => (float) $t->price,
            ]),
        ]);
    }

    public function checkout(Request $request)
    {
        $validated = $request->validate([
            'idempotency_key' => 'nullable|string|max:100',
            'cash_session_id' => 'nullable|integer|exists:cash_sessions,id',
            'items' => 'required|array|min:1',
            'items.*.type' => 'required|in:service,product',
            'items.*.id' => 'required|integer',
            'items.*.qty' => 'required|numeric|gt:0',
            'items.*.pricing_mode' => 'nullable|in:unit,fractional',
            'items.*.price' => 'nullable|numeric|min:0',
            'items.*.name' => 'nullable|string|max:255',
            'payment_method' => 'required_without:payments|in:cash,dinheiro,card,cartao_credito,cartao_debito,pix,boleto,gateway,credito_tutor,conta_corrente',
            'payments' => 'required_without:payment_method|array|min:1',
            'payments.*.method' => 'required_with:payments|in:dinheiro,pix,cartao_debito,cartao_credito,boleto,transferencia,convenio,credito_tutor,conta_corrente,outro',
            'payments.*.amount' => 'required_with:payments|numeric|min:0',
            'payments.*.amount_received' => 'nullable|numeric|min:0',
            'payments.*.installments' => 'nullable|integer|min:1|max:12',
            'payments.*.use_gateway' => 'nullable|boolean',
            'payments.*.gateway_id' => 'nullable|integer|exists:payment_gateways,id',
            'payments.*.confirmed' => 'nullable|boolean',
            'payments.*.nsu' => 'nullable|string|max:60',
            'payments.*.card_brand' => 'nullable|string|max:40',
            'payments.*.notes' => 'nullable|string|max:255',
            'tutor_id' => 'nullable|integer|exists:tutors,id',
            'pet_id' => 'nullable|integer|exists:pets,id',
            'gateway_id' => 'nullable|integer|exists:payment_gateways,id',
            'discount' => 'nullable|numeric|min:0',
            'discount_reason' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'installments' => 'nullable|integer|min:1|max:12',
            'amount_received' => 'nullable|numeric|min:0',
            'confirmed' => 'nullable|boolean',
            'nsu' => 'nullable|string|max:60',
            'card_brand' => 'nullable|string|max:40',
        ]);

        try {
            $result = $this->checkoutService->checkout($validated, auth()->user());

            return response()->json($result, 200);
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?: $e->getMessage();

            return response()->json([
                'success' => false,
                'message' => $firstMessage,
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
