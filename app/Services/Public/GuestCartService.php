<?php

namespace App\Services\Public;

use App\Models\OnlineOrder;
use App\Models\Product;
use App\Models\Tutor;
use App\Services\OnlineOrders\OnlineCatalogService;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use App\Services\OnlineOrders\OnlineOrderNotificationService;
use App\Services\OnlineOrders\OnlineReservationService;
use App\Services\Portal\PortalCartService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Carrinho híbrido de visitante (sessão) para a Loja Pública Integrada.
 * - Recalcula 100% dos preços, estoques e taxa fixa exclusivamente no servidor.
 * - Mescla automaticamente para `PortalCartItem` após autenticação OTP WhatsApp do tutor.
 */
class GuestCartService
{
    public const SESSION_KEY = 'public_store_cart';

    public function __construct(
        protected OnlineCatalogService $catalog,
        protected OnlineOrderConfigService $config,
        protected OnlineReservationService $reservations,
        protected OnlineOrderNotificationService $notifier,
        protected PortalCartService $portalCart
    ) {}

    /**
     * @return array<string, array{product_id: int, quantity: float, pricing_mode: string}>
     */
    public function rawItems(Request $request): array
    {
        $items = $request->session()->get(self::SESSION_KEY, []);

        return is_array($items) ? $items : [];
    }

    public function countItems(Request $request): int
    {
        return count($this->rawItems($request));
    }

    public function addProduct(Request $request, int $productId, float $quantity = 1.0, string $pricingMode = 'unit'): array
    {
        $this->reservations->expireStaleOrders($this->notifier);

        $product = Product::query()->availableOnline()->find($productId);
        if (!$product) {
            throw ValidationException::withMessages([
                'product_id' => 'Este produto não está disponível para compra online.',
            ]);
        }

        if ($product->expiration_date && $product->expiration_date->lt(today())) {
            throw ValidationException::withMessages([
                'product_id' => 'Este produto está indisponível no momento.',
            ]);
        }

        $pricing = $this->catalog->resolveProductPricing($product, 1.0, $pricingMode);
        if ($pricing['unit_price'] <= 0) {
            throw ValidationException::withMessages([
                'product_id' => 'Produto sem preço de venda configurado.',
            ]);
        }

        $availableStock = $this->catalog->getAvailableStock($product);
        $key = $this->itemKey($product->id, $pricing['pricing_mode']);
        $items = $this->rawItems($request);

        $currentQty = isset($items[$key]) ? (float) $items[$key]['quantity'] : 0.0;
        $targetQty = round($currentQty + $quantity, 3);

        if ($targetQty <= 0 || $targetQty > $availableStock) {
            throw ValidationException::withMessages([
                'quantity' => "Quantidade solicitada excede o estoque disponível ({$availableStock}).",
            ]);
        }

        $items[$key] = [
            'product_id' => $product->id,
            'quantity' => $targetQty,
            'pricing_mode' => $pricing['pricing_mode'],
            'seen_unit_price' => round((float) $pricing['unit_price'], 2),
            'merge_id' => (string) Str::uuid(),
        ];

        $request->session()->put(self::SESSION_KEY, $items);

        return $items[$key];
    }

    public function updateQuantity(Request $request, string $key, float $quantity): void
    {
        $items = $this->rawItems($request);
        if (!isset($items[$key])) {
            abort(404);
        }

        $this->reservations->expireStaleOrders($this->notifier);
        $product = Product::query()->availableOnline()->find((int) $items[$key]['product_id']);
        if (!$product) {
            unset($items[$key]);
            $request->session()->put(self::SESSION_KEY, $items);
            throw ValidationException::withMessages([
                'quantity' => 'Produto não está mais disponível online e foi removido do carrinho.',
            ]);
        }

        $available = $this->catalog->getAvailableStock($product);
        if ($quantity > $available) {
            throw ValidationException::withMessages([
                'quantity' => "Estoque disponível para {$product->name}: {$available}.",
            ]);
        }

        $items[$key]['quantity'] = round($quantity, 3);
        $items[$key]['merge_id'] = (string) Str::uuid();
        $request->session()->put(self::SESSION_KEY, $items);
    }

    public function removeItem(Request $request, string $key): void
    {
        $items = $this->rawItems($request);
        if (isset($items[$key])) {
            unset($items[$key]);
            $request->session()->put(self::SESSION_KEY, $items);
        }
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    /**
     * Recalcula TODOS os preços, disponibilidade e taxa de entrega exclusivamente no servidor.
     *
     * @return array{items: array<int, array<string, mixed>>, subtotal: float, delivery_fee: float, total: float, has_unavailable: bool}
     */
    public function summarize(Request $request, string $fulfillmentType = OnlineOrder::FULFILLMENT_PICKUP): array
    {
        $this->reservations->expireStaleOrders($this->notifier, true);

        $raw = $this->rawItems($request);
        if (empty($raw)) {
            return [
                'items' => [],
                'subtotal' => 0.0,
                'delivery_fee' => 0.0,
                'total' => 0.0,
                'has_unavailable' => false,
            ];
        }

        $productIds = array_values(array_unique(array_map(fn (array $row) => (int) $row['product_id'], $raw)));
        $products = Product::with('category')->whereIn('id', $productIds)->get()->keyBy('id');
        $reservedByProduct = $this->catalog->getReservedQuantitiesByProductIds($productIds);

        $items = [];
        $subtotal = 0.0;
        $hasUnavailable = false;

        foreach ($raw as $key => $row) {
            /** @var Product|null $product */
            $product = $products->get((int) $row['product_id']);
            $qty = (float) $row['quantity'];
            $mode = (string) ($row['pricing_mode'] ?? 'unit');

            $isAvailable = $product !== null
                && $product->is_active
                && $product->available_online
                && (!$product->expiration_date || $product->expiration_date->gte(today()));

            $availableStock = $product
                ? max(0.0, round((float) $product->stock - (float) ($reservedByProduct[$product->id] ?? 0.0), 3))
                : 0.0;
            $pricing = $product
                ? $this->catalog->resolveProductPricing($product, $qty, $mode)
                : ['unit_price' => 0.0, 'subtotal' => 0.0, 'unit' => 'un', 'pricing_mode' => $mode];

            $itemUnavailableReason = null;
            if (!$isAvailable || $pricing['unit_price'] <= 0) {
                $itemUnavailableReason = 'Produto indisponível no momento.';
                $hasUnavailable = true;
            } elseif ($qty > $availableStock) {
                $itemUnavailableReason = "Estoque insuficiente (disponível: {$availableStock}).";
                $hasUnavailable = true;
            } else {
                $subtotal += $pricing['subtotal'];
            }

            $items[] = [
                'key' => $key,
                'product_id' => (int) $row['product_id'],
                'name' => $product?->name ?? 'Produto removido',
                'category_name' => $product?->category?->name ?? 'Produtos',
                'image' => $product?->online_image,
                'quantity' => $qty,
                'unit' => $pricing['unit'],
                'pricing_mode' => $pricing['pricing_mode'],
                'unit_price' => $pricing['unit_price'],
                'subtotal' => $pricing['subtotal'],
                'available_stock' => $availableStock,
                'unavailable_reason' => $itemUnavailableReason,
            ];
        }

        $subtotal = round($subtotal, 2);
        $cfg = $this->config->all();
        $deliveryFee = ($fulfillmentType === OnlineOrder::FULFILLMENT_DELIVERY && !empty($cfg['delivery_enabled']) && $subtotal > 0)
            ? round((float) ($cfg['delivery_fee'] ?? 0), 2)
            : 0.0;

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'total' => round($subtotal + $deliveryFee, 2),
            'has_unavailable' => $hasUnavailable,
        ];
    }

    /**
     * Mescla itens do carrinho de visitante para `PortalCartItem` após login OTP do tutor.
     *
     * Garantias transacionais e de idempotência na fronteira Banco de Dados <-> Sessão HTTP:
     * - Toda a transferência ocorre dentro de transação atômica (`DB::transaction`) com savepoints por item.
     * - Cada item válido registra uma chave única em `guest_cart_merge_claims` (UNIQUE tutor_id + idempotency_key)
     *   na mesma transação da gravação em `portal_cart_items`:
     *   - Se uma requisição repetida/concorrente ou uma falha na gravação da sessão HTTP reenviar o mesmo item
     *     após o commit no banco, a chave única impede qualquer duplicação e limpa o item residual da sessão.
     *   - Se um item falhar por validação de negócio (`ValidationException`: indisponível, expirado, estoque ou preço),
     *     apenas o savepoint daquele item sofre rollback, preservando o item na sessão visitante com motivo claro.
     *   - Se ocorrer falha inesperada (`\Throwable`) após um primeiro item ter sido processado, toda a transação
     *     externa sofre rollback atômico (nenhum item ou claim fica parcialmente gravado), a sessão original do
     *     visitante é preservada integralmente e uma nova tentativa transfere sem duplicações.
     * - Preço, disponibilidade e estoque são sempre revalidados exclusivamente no servidor.
     *
     * @return array{
     *     status: string,
     *     interrupted: bool,
     *     interrupted_reason: ?string,
     *     merged: int,
     *     skipped: int,
     *     already_merged: int,
     *     merged_items: array<int, array<string, mixed>>,
     *     rejected_items: array<int, array<string, mixed>>,
     *     already_merged_items: array<int, array<string, mixed>>,
     *     remaining_count: int
     * }
     */
    public function mergeIntoTutorCart(Request $request, Tutor $tutor): array
    {
        $raw = $this->rawItems($request);
        if (empty($raw)) {
            return [
                'status' => 'empty',
                'interrupted' => false,
                'interrupted_reason' => null,
                'merged' => 0,
                'skipped' => 0,
                'already_merged' => 0,
                'merged_items' => [],
                'rejected_items' => [],
                'already_merged_items' => [],
                'remaining_count' => 0,
            ];
        }

        $this->reservations->expireStaleOrders($this->notifier);

        $productIds = array_values(array_unique(array_filter(array_map(
            fn ($row) => is_array($row) ? (int) ($row['product_id'] ?? 0) : 0,
            $raw
        ))));
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');
        $sessionId = (string) $request->session()->getId();

        $mergedItems = [];
        $rejectedItems = [];
        $alreadyMergedItems = [];
        $remaining = [];

        try {
            DB::transaction(function () use (
                $raw,
                $tutor,
                $products,
                $sessionId,
                &$mergedItems,
                &$rejectedItems,
                &$alreadyMergedItems,
                &$remaining
            ) {
                foreach ($raw as $key => $row) {
                    $itemKey = (string) $key;
                    $productId = is_array($row) ? (int) ($row['product_id'] ?? 0) : 0;
                    $quantity = is_array($row) ? round((float) ($row['quantity'] ?? 0), 3) : 0.0;
                    $rawMode = is_array($row) ? (string) ($row['pricing_mode'] ?? 'unit') : 'unit';
                    $pricingMode = in_array($rawMode, ['unit', 'fractional'], true) ? $rawMode : 'unit';

                    /** @var Product|null $product */
                    $product = $products->get($productId);
                    $productName = $product?->name ?? "Produto #{$productId}";

                    if ($productId <= 0 || $quantity <= 0) {
                        $remaining[$itemKey] = $row;
                        $rejectedItems[] = [
                            'key' => $itemKey,
                            'product_id' => $productId,
                            'name' => $productName,
                            'quantity' => $quantity,
                            'pricing_mode' => $pricingMode,
                            'reason' => 'Item ou quantidade inválida no carrinho.',
                        ];
                        continue;
                    }

                    $idempotencyKey = $this->resolveIdempotencyKey($itemKey, $row, $sessionId, $productId, $quantity, $pricingMode);

                    $seenUnitPrice = (is_array($row) && isset($row['seen_unit_price']) && is_numeric($row['seen_unit_price']))
                        ? round((float) $row['seen_unit_price'], 2)
                        : null;

                    $livePricing = $product
                        ? $this->catalog->resolveProductPricing($product, 1.0, $pricingMode)
                        : null;
                    $currentUnitPrice = $livePricing ? round((float) $livePricing['unit_price'], 2) : 0.0;

                    try {
                        $mergedEntry = DB::transaction(function () use (
                            $tutor,
                            $idempotencyKey,
                            $itemKey,
                            $productId,
                            $productName,
                            $quantity,
                            $pricingMode,
                            $seenUnitPrice,
                            $livePricing,
                            $currentUnitPrice
                        ) {
                            $now = now();
                            DB::table('guest_cart_merge_claims')->insert([
                                'tutor_id' => $tutor->id,
                                'idempotency_key' => $idempotencyKey,
                                'product_id' => $productId,
                                'pricing_mode' => $pricingMode,
                                'quantity' => $quantity,
                                'merged_at' => $now,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);

                            $this->portalCart->runWithoutPerItemExpire(fn () => $this->portalCart->addProduct(
                                $tutor,
                                $productId,
                                $quantity,
                                $pricingMode
                            ));

                            $priceChanged = $seenUnitPrice !== null
                                && $currentUnitPrice > 0
                                && abs($seenUnitPrice - $currentUnitPrice) >= 0.01;

                            return [
                                'key' => $itemKey,
                                'product_id' => $productId,
                                'name' => $productName,
                                'quantity' => $quantity,
                                'pricing_mode' => $livePricing['pricing_mode'] ?? $pricingMode,
                                'previous_unit_price' => $seenUnitPrice,
                                'current_unit_price' => $currentUnitPrice,
                                'price_changed' => $priceChanged,
                            ];
                        });

                        $mergedItems[] = $mergedEntry;
                    } catch (ValidationException $e) {
                        // Savepoint já desfez o claim deste item; item rejeitado permanece na sessão do visitante.
                        $reason = collect($e->errors())->flatten()->first()
                            ?: 'Não foi possível transferir este item para o carrinho.';

                        $remaining[$itemKey] = $row;
                        $rejectedItems[] = [
                            'key' => $itemKey,
                            'product_id' => $productId,
                            'name' => $productName,
                            'quantity' => $quantity,
                            'pricing_mode' => $pricingMode,
                            'reason' => (string) $reason,
                        ];
                    } catch (QueryException $e) {
                        if ($this->isUniqueConstraintViolation($e) && $this->hasMergeClaim($tutor->id, $idempotencyKey)) {
                            // Item já transferido anteriormente (retentativa após falha de sessão ou requisição concorrente):
                            // não duplica no carrinho autenticado e remove o item residual da sessão visitante.
                            $alreadyMergedItems[] = [
                                'key' => $itemKey,
                                'product_id' => $productId,
                                'name' => $productName,
                                'quantity' => $quantity,
                                'pricing_mode' => $pricingMode,
                            ];
                            continue;
                        }

                        throw $e;
                    }
                }
            });
        } catch (\Throwable $e) {
            // Falha inesperada: a transação externa já sofreu rollback atômico no banco (zero duplicação).
            // A sessão original do visitante permanece intacta (zero perda silenciosa).
            Log::error('guest_cart_merge_interrupted', [
                'tutor_id' => $tutor->id,
                'item_count' => count($raw),
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            $request->session()->put(self::SESSION_KEY, $raw);

            return [
                'status' => 'interrupted',
                'interrupted' => true,
                'interrupted_reason' => 'Ocorreu uma falha temporária ao transferir seu carrinho de visitante. Seus itens foram preservados; acesse o carrinho novamente para concluir.',
                'merged' => 0,
                'skipped' => 0,
                'already_merged' => 0,
                'merged_items' => [],
                'rejected_items' => [],
                'already_merged_items' => [],
                'remaining_count' => count($raw),
            ];
        }

        if (empty($remaining)) {
            $this->clear($request);
        } else {
            $request->session()->put(self::SESSION_KEY, $remaining);
        }

        $status = match (true) {
            !empty($mergedItems) && !empty($rejectedItems) => 'partial',
            !empty($mergedItems) && empty($rejectedItems) => 'completed',
            empty($mergedItems) && !empty($rejectedItems) => 'rejected',
            !empty($alreadyMergedItems) => 'already_merged',
            default => 'empty',
        };

        return [
            'status' => $status,
            'interrupted' => false,
            'interrupted_reason' => null,
            'merged' => count($mergedItems),
            'skipped' => count($rejectedItems),
            'already_merged' => count($alreadyMergedItems),
            'merged_items' => $mergedItems,
            'rejected_items' => $rejectedItems,
            'already_merged_items' => $alreadyMergedItems,
            'remaining_count' => count($remaining),
        ];
    }

    /**
     * Formata mensagens amigáveis de feedback para transferência concluída, parcial ou interrompida.
     *
     * @param  array<string, mixed>  $mergeResult
     * @return array{status: ?string, errors: array<string, string>}
     */
    public function formatMergeFeedback(array $mergeResult): array
    {
        $statusParts = [];
        $errors = [];

        if (!empty($mergeResult['interrupted'])) {
            $reason = (string) ($mergeResult['interrupted_reason']
                ?? 'A transferência do carrinho foi interrompida por uma falha temporária. Seus itens foram preservados.');

            return [
                'status' => null,
                'errors' => ['guest_cart_interrupted' => $reason],
            ];
        }

        $mergedItems = is_array($mergeResult['merged_items'] ?? null) ? $mergeResult['merged_items'] : [];
        $rejectedItems = is_array($mergeResult['rejected_items'] ?? null) ? $mergeResult['rejected_items'] : [];

        $priceUpdatedNames = [];
        foreach ($mergedItems as $item) {
            if (!empty($item['price_changed'])) {
                $newPrice = number_format((float) ($item['current_unit_price'] ?? 0), 2, ',', '.');
                $priceUpdatedNames[] = "{$item['name']} (R$ {$newPrice})";
            }
        }

        if (!empty($mergedItems) && empty($rejectedItems)) {
            $count = count($mergedItems);
            $statusParts[] = $count === 1
                ? '1 item do seu carrinho de visitante foi transferido para o seu carrinho do Portal.'
                : "{$count} itens do seu carrinho de visitante foram transferidos para o seu carrinho do Portal.";
        } elseif (!empty($mergedItems) && !empty($rejectedItems)) {
            $count = count($mergedItems);
            $statusParts[] = $count === 1
                ? 'Transferência parcial: 1 item do carrinho de visitante foi transferido para o Portal.'
                : "Transferência parcial: {$count} itens do carrinho de visitante foram transferidos para o Portal.";
        }

        if (!empty($priceUpdatedNames)) {
            $statusParts[] = 'Preço atualizado no servidor para: ' . implode(', ', $priceUpdatedNames) . '.';
        }

        foreach ($rejectedItems as $idx => $item) {
            $name = (string) ($item['name'] ?? 'Item');
            $reason = (string) ($item['reason'] ?? 'Indisponível no momento.');
            $errors["guest_cart_{$idx}"] = "Não foi possível transferir \"{$name}\": {$reason}";
        }

        return [
            'status' => !empty($statusParts) ? implode(' ', $statusParts) : null,
            'errors' => $errors,
        ];
    }

    protected function resolveIdempotencyKey(
        string $itemKey,
        mixed $row,
        string $sessionId,
        int $productId,
        float $quantity,
        string $pricingMode
    ): string {
        if (is_array($row) && !empty($row['merge_id']) && is_string($row['merge_id'])) {
            return hash('sha256', "guest_cart:{$itemKey}:{$row['merge_id']}");
        }

        return hash('sha256', "guest_cart_legacy:{$sessionId}:{$itemKey}:{$productId}:{$quantity}:{$pricingMode}");
    }

    protected function hasMergeClaim(int $tutorId, string $idempotencyKey): bool
    {
        return DB::table('guest_cart_merge_claims')
            ->where('tutor_id', $tutorId)
            ->where('idempotency_key', $idempotencyKey)
            ->exists();
    }

    protected function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return $sqlState === '23000'
            || $sqlState === '23505'
            || $driverCode === 1062
            || $driverCode === 19
            || str_contains($message, 'unique constraint')
            || str_contains($message, 'duplicate entry');
    }

    public function itemKey(int $productId, string $pricingMode): string
    {
        return "p-{$productId}-{$pricingMode}";
    }
}
