<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\OnlineAccessToken;
use App\Models\OnlineOrder;
use App\Models\Service;
use App\Models\Tutor;
use App\Services\Notification\WhatsApp\WhatsAppPhoneNormalizer;
use App\Services\OnlineOrders\OnlineCatalogService;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use App\Services\OnlineOrders\OnlineOrderNotificationService;
use App\Services\OnlineOrders\OnlineOrderService;
use App\Services\OnlineOrders\OnlineReservationService;
use App\Services\OnlineOrders\OnlineScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OnlineStoreController extends Controller
{
    public function __construct(
        private readonly OnlineCatalogService $catalogService,
        private readonly OnlineScheduleService $scheduleService,
        private readonly OnlineReservationService $reservationService,
        private readonly OnlineOrderService $orderService,
        private readonly OnlineOrderConfigService $config,
        private readonly OnlineOrderNotificationService $notifier,
    ) {}

    public function identifyForm(Request $request)
    {
        return view('online-store.identify', [
            'expiredMessage' => $request->query('expired') ? 'Seu link de acesso expirou. Informe seu telefone cadastrado para gerar um novo acesso seguro.' : null,
        ]);
    }

    public function identify(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string|min:8|max:30',
            'pet_or_name' => 'required|string|min:2|max:120',
        ], [
            'phone.required' => 'Informe seu telefone/WhatsApp cadastrado na clínica.',
            'pet_or_name.required' => 'Informe seu primeiro nome ou o nome de um de seus pets para confirmação.',
        ]);

        $digits = preg_replace('/\D+/', '', $validated['phone']) ?? '';
        $normalized = WhatsAppPhoneNormalizer::normalize($validated['phone']);
        $last8 = strlen($digits) >= 8 ? substr($digits, -8) : $digits;

        if (strlen($last8) < 8) {
            return back()->withInput()->withErrors(['phone' => 'Informe um número de telefone válido com DDD.']);
        }

        $candidates = Tutor::with('pets')
            ->where(function ($q) use ($last8) {
                $q->where('phone', 'like', "%{$last8}%")
                    ->orWhere('phone_secondary', 'like', "%{$last8}%");
            })
            ->get()
            ->filter(function (Tutor $tutor) use ($normalized, $digits) {
                $tutorNorm = $tutor->normalizedWhatsAppPhone();
                if ($normalized && $tutorNorm && $tutorNorm === $normalized) {
                    return true;
                }
                $tDigits = preg_replace('/\D+/', '', (string) $tutor->phone) ?? '';

                return $tDigits !== '' && substr($tDigits, -8) === substr($digits, -8);
            });

        $needle = mb_strtolower(trim($validated['pet_or_name']));
        $matched = $candidates->first(function (Tutor $tutor) use ($needle) {
            if (str_contains(mb_strtolower((string) $tutor->name), $needle)) {
                return true;
            }

            return $tutor->pets->contains(fn ($p) => str_contains(mb_strtolower((string) $p->name), $needle));
        });

        if (!$matched) {
            return back()->withInput()->withErrors([
                'phone' => 'Não conseguimos confirmar seu cadastro com os dados informados. Verifique o telefone e o nome informados ou fale com a clínica pelo WhatsApp.',
            ]);
        }

        $token = OnlineAccessToken::generateForTutor(
            $matched,
            $matched->pets->first(),
            $matched->created_at_branch_id,
            'self_identify',
            3
        );

        return redirect()->route('online-store.show', ['token' => $token->token]);
    }

    public function show(Request $request, string $token)
    {
        $accessToken = $this->resolveValidToken($token);
        if (!$accessToken) {
            return redirect()->route('online-store.identify', ['expired' => 1]);
        }

        $accessToken->markUsed();
        $this->reservationService->expireStaleOrders($this->notifier);

        $tutor = $accessToken->tutor()->with(['pets' => fn ($q) => $q->where('is_active', true)->orderBy('name')])->firstOrFail();
        $pets = $tutor->pets;

        $selectedPetId = (int) ($request->query('pet_id') ?: $accessToken->pet_id ?: ($pets->first()?->id ?? 0));
        $selectedPet = $pets->firstWhere('id', $selectedPetId) ?: $pets->first();

        $branches = Branch::where('is_active', true)->orderByDesc('is_main')->orderBy('name')->get();
        $cfg = $this->config->all();

        $defaultBranchId = $accessToken->branch_id
            ?: ($branches->first()?->id ?? 0);

        $products = $this->catalogService->getAvailableProducts();
        $services = $this->catalogService->getAvailableServices($selectedPet);

        $productCategories = $products->pluck('category_name', 'category_id')->filter()->unique();
        $serviceCategories = $services->pluck('category_name', 'category_id')->filter()->unique();

        $recentOrders = OnlineOrder::where('tutor_id', $tutor->id)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $savedAddress = collect([
            trim(($tutor->address ?? '') . ($tutor->number ? ', ' . $tutor->number : '')),
            $tutor->complement,
            $tutor->neighborhood,
            trim(($tutor->city ?? '') . ($tutor->state ? ' - ' . $tutor->state : '')),
            $tutor->zipcode ? 'CEP ' . $tutor->zipcode : null,
        ])->filter()->implode(' | ');

        return view('online-store.index', [
            'accessToken' => $accessToken,
            'tutor' => $tutor,
            'pets' => $pets,
            'selectedPet' => $selectedPet,
            'branches' => $branches,
            'defaultBranchId' => $defaultBranchId,
            'config' => $cfg,
            'products' => $products,
            'services' => $services,
            'productCategories' => $productCategories,
            'serviceCategories' => $serviceCategories,
            'recentOrders' => $recentOrders,
            'savedAddress' => $savedAddress,
        ]);
    }

    public function catalogJson(Request $request, string $token): JsonResponse
    {
        $accessToken = $this->resolveValidToken($token);
        if (!$accessToken) {
            return response()->json(['success' => false, 'message' => 'Token inválido ou expirado.'], 401);
        }

        $this->reservationService->expireStaleOrders($this->notifier);

        $tutor = $accessToken->tutor;
        $pet = null;
        if ($request->filled('pet_id')) {
            $pet = $tutor->pets()->where('pets.id', (int) $request->query('pet_id'))->first();
            if (!$pet) {
                return response()->json(['success' => false, 'message' => 'Pet não pertence ao tutor.'], 403);
            }
        }

        return response()->json([
            'success' => true,
            'products' => $this->catalogService->getAvailableProducts(
                $request->query('search'),
                $request->filled('category_id') ? (int) $request->query('category_id') : null
            ),
            'services' => $this->catalogService->getAvailableServices(
                $pet,
                $request->query('search'),
                $request->filled('category_id') ? (int) $request->query('category_id') : null
            ),
        ]);
    }

    public function slotsJson(Request $request, string $token): JsonResponse
    {
        $accessToken = $this->resolveValidToken($token);
        if (!$accessToken) {
            return response()->json(['success' => false, 'message' => 'Token inválido ou expirado.'], 401);
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'service_id' => 'required|integer|exists:services,id',
            'branch_id' => 'required|integer|exists:branches,id',
            'date' => 'required|date_format:Y-m-d|after_or_equal:today',
        ], [
            'date.required' => 'Informe uma data para consultar os horários.',
            'date.date_format' => 'Informe uma data completa e válida.',
            'date.after_or_equal' => 'Escolha uma data igual ou posterior a hoje.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first() ?: 'Data inválida para consulta de horários.',
                'slots' => [],
            ], 422);
        }

        $validated = $validator->validated();
        $year = (int) substr($validated['date'], 0, 4);
        if ($year < 2000 || $year > 2100) {
            return response()->json([
                'success' => false,
                'message' => 'Informe um ano válido com 4 dígitos.',
                'slots' => [],
            ], 422);
        }

        $this->reservationService->expireStaleOrders($this->notifier);

        $service = Service::with('category')->where('id', $validated['service_id'])->availableOnline()->first();
        if (!$service) {
            return response()->json(['success' => false, 'message' => 'Serviço indisponível para agendamento online.', 'slots' => []], 404);
        }

        $slots = $this->scheduleService->getAvailableSlots(
            $service,
            (int) $validated['branch_id'],
            $validated['date']
        );

        return response()->json([
            'success' => true,
            'date' => $validated['date'],
            'service_id' => $service->id,
            'duration_minutes' => max(15, (int) ($service->duration ?: 30)),
            'slots' => $slots,
        ]);
    }

    public function checkout(Request $request, string $token): JsonResponse
    {
        $accessToken = $this->resolveValidToken($token);
        if (!$accessToken) {
            return response()->json(['success' => false, 'message' => 'Link de acesso inválido ou expirado.'], 401);
        }

        $validated = $request->validate([
            'branch_id' => 'required|integer|exists:branches,id',
            'pet_id' => 'nullable|integer',
            'fulfillment_type' => 'required|in:pickup,delivery',
            'delivery_address' => 'nullable|string|max:1000',
            'delivery_notes' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:50',
            'items.*.item_type' => 'required|in:product,service',
            'items.*.product_id' => 'nullable|integer',
            'items.*.service_id' => 'nullable|integer',
            'items.*.pet_id' => 'nullable|integer',
            'items.*.quantity' => 'nullable|numeric|gt:0|max:999',
            'items.*.pricing_mode' => 'nullable|in:unit,fractional',
            'items.*.scheduled_date' => 'nullable|date|after_or_equal:today',
            'items.*.scheduled_time' => 'nullable|string|max:10',
            'items.*.professional_id' => 'nullable|integer',
        ]);

        try {
            $order = $this->orderService->createOrder(
                $accessToken->tutor,
                (int) $validated['branch_id'],
                $validated,
                'whatsapp'
            );

            return response()->json([
                'success' => true,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'status_label' => $order->statusLabel(),
                'total' => (float) $order->total,
                'redirect_url' => route('online-store.order.show', ['orderToken' => $order->public_token]),
            ], 201);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function showOrder(string $orderToken)
    {
        $this->reservationService->expireStaleOrders($this->notifier);

        $order = OnlineOrder::with(['tutor', 'pet', 'branch', 'items.pet', 'items.appointment', 'invoice', 'statusHistories'])
            ->where('public_token', $orderToken)
            ->first();

        if (!$order) {
            abort(404, 'Pedido não encontrado.');
        }

        return view('online-store.track', [
            'order' => $order,
        ]);
    }

    public function orderStatusJson(string $orderToken): JsonResponse
    {
        $this->reservationService->expireStaleOrders($this->notifier);

        $order = OnlineOrder::where('public_token', $orderToken)->first();
        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Pedido não encontrado.'], 404);
        }

        return response()->json([
            'success' => true,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'status_badge' => $order->statusBadge(),
            'is_paid' => $order->isPaid(),
            'paid_at' => $order->paid_at?->format('d/m/Y H:i'),
            'has_pix' => !empty($order->pix_qr_code),
            'reserved_until' => $order->reserved_until?->toIso8601String(),
        ]);
    }

    private function resolveValidToken(string $token): ?OnlineAccessToken
    {
        if (strlen($token) < 32) {
            return null;
        }

        $record = OnlineAccessToken::with('tutor')->where('token', $token)->first();
        if (!$record || !$record->isValid()) {
            return null;
        }

        return $record;
    }
}
