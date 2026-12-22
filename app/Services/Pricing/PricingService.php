<?php

namespace App\Services\Pricing;

use App\Models\CommercialPromotion;
use App\Models\ConvenioSubscription;
use App\Models\CustomerGroup;
use App\Models\DiscountAuthorization;
use App\Models\Invoice;
use App\Models\Pet;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServicePriceTier;
use App\Models\Tutor;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * Serviço central único de precificação do Amigo Bicho.
 *
 * ORDEM DETERMINÍSTICA DE PRECEDÊNCIA:
 * 1. Preço base de catálogo (Produto: sale_price/fractional_sale_price | Serviço: ServicePriceTier [espécie+porte > espécie] > Service.price)
 * 2. Tabela de preço vigente mais específica (Convênio ativo > Grupo de Clientes > Filial > Canal > Geral; prioridade crescente)
 * 3. Promoção comercial vigente (fixed_price / percent_discount / fixed_discount / quantity_tier) respeitando vigência, canal, filial e regra anti-empilhamento (stackable=false)
 * 4. Desconto padrão de Grupo de Clientes (somente quando não bloqueado por promoção não acumulável)
 * 5. Arredondamento exato em centavos e piso mínimo R$ 0,00 (nunca negativo)
 */
class PricingService
{
    public const CHANNEL_ALL = 'all';
    public const CHANNEL_PDV = 'pdv';
    public const CHANNEL_INVOICE = 'invoice';
    public const CHANNEL_PUBLIC = 'public';
    public const CHANNEL_PORTAL = 'portal';

    /**
     * Resolve preço oficial de produto no servidor.
     */
    public function resolveProductPrice(Product $product, float $quantity = 1.0, array $context = []): array
    {
        $now = $context['at'] ?? now();
        $channel = (string) ($context['channel'] ?? self::CHANNEL_PDV);
        $branchId = isset($context['branch_id']) ? (int) $context['branch_id'] : null;
        /** @var Tutor|null $tutor */
        $tutor = $context['tutor'] ?? null;
        /** @var Pet|null $pet */
        $pet = $context['pet'] ?? null;
        $requestedMode = (string) ($context['pricing_mode'] ?? 'unit');

        $salePrice = (float) ($product->sale_price ?? 0);
        $fractionalPrice = (float) ($product->fractional_sale_price ?? 0);
        $useFractional = $product->allows_fractional
            && $fractionalPrice > 0
            && ($requestedMode === 'fractional' || $salePrice <= 0);

        $pricingMode = $useFractional ? 'fractional' : 'unit';
        $unit = $useFractional
            ? ($product->dispensing_unit ?: $product->stock_unit ?: 'un')
            : ($product->stock_unit ?: 'un');

        $baseUnitPrice = round($useFractional ? $fractionalPrice : $salePrice, 2);
        $baseSource = $useFractional ? 'catalog_fractional' : 'catalog_base';

        return $this->applyCommercialPolicies(
            itemType: 'product',
            itemId: (int) $product->id,
            itemName: (string) $product->name,
            categoryId: $product->category_id ? (int) $product->category_id : null,
            baseUnitPrice: $baseUnitPrice,
            baseSource: $baseSource,
            quantity: max(0.001, $quantity),
            unit: $unit,
            pricingMode: $pricingMode,
            channel: $channel,
            branchId: $branchId,
            tutor: $tutor,
            pet: $pet,
            now: $now,
            extraSnapshot: [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'lot_number' => $product->lot_number ?: $product->batch_number,
                'expiration_date' => $product->expiration_date?->format('Y-m-d'),
            ]
        );
    }

    /**
     * Resolve preço oficial de serviço no servidor (incluindo ServicePriceTier por espécie/porte).
     */
    public function resolveServicePrice(Service $service, float $quantity = 1.0, array $context = []): array
    {
        $now = $context['at'] ?? now();
        $channel = (string) ($context['channel'] ?? self::CHANNEL_PDV);
        $branchId = isset($context['branch_id']) ? (int) $context['branch_id'] : null;
        /** @var Tutor|null $tutor */
        $tutor = $context['tutor'] ?? null;
        /** @var Pet|null $pet */
        $pet = $context['pet'] ?? null;

        $tierPrice = null;
        $baseSource = 'base';

        if ($pet && $pet->species) {
            if ($service->relationLoaded('priceTiers')) {
                $tiers = $service->priceTiers;
                $exact = $pet->size
                    ? $tiers->first(fn ($t) => $t->species === $pet->species && $t->size === $pet->size)
                    : null;
                $fallback = $exact ?? $tiers->first(fn ($t) => $t->species === $pet->species && $t->size === null);
                $tierPrice = $fallback ? (float) $fallback->price : null;
            } else {
                $tierPrice = ServicePriceTier::getPrice($service->id, $pet->species, $pet->size);
            }

            if ($tierPrice !== null) {
                $baseSource = 'tier:' . $pet->species . ($pet->size ? ':' . $pet->size : '');
            }
        }

        $baseUnitPrice = round((float) ($tierPrice ?? $service->price ?? 0), 2);
        $duration = max(15, (int) ($service->duration ?: 30));

        $result = $this->applyCommercialPolicies(
            itemType: 'service',
            itemId: (int) $service->id,
            itemName: (string) $service->name,
            categoryId: $service->category_id ? (int) $service->category_id : null,
            baseUnitPrice: $baseUnitPrice,
            baseSource: $baseSource,
            quantity: max(0.001, $quantity),
            unit: 'srv',
            pricingMode: 'unit',
            channel: $channel,
            branchId: $branchId,
            tutor: $tutor,
            pet: $pet,
            now: $now,
            extraSnapshot: [
                'service_id' => $service->id,
                'service_name' => $service->name,
                'pet_id' => $pet?->id,
                'pet_species' => $pet?->species,
                'pet_size' => $pet?->size,
                'duration_minutes' => $duration,
            ]
        );

        $result['duration_minutes'] = $duration;

        return $result;
    }

    /**
     * Avalia a alçada percentual máxima de desconto permitida para o operador.
     */
    public function evaluateDiscountLimit(User $operator, float $subtotal, float $discountAmount): array
    {
        $subtotalCents = (int) round(max(0, $subtotal) * 100);
        $discountCents = (int) round(max(0, $discountAmount) * 100);
        $requestedPercent = $subtotalCents > 0
            ? round(($discountCents / $subtotalCents) * 100, 2)
            : 0.0;

        if ($discountCents === 0) {
            return [
                'allowed' => true,
                'max_percent' => 100.0,
                'requested_percent' => 0.0,
                'requires_override' => false,
            ];
        }

        // Gate básico de desconto obrigatório (preserva regra da Etapa 1)
        if (!Gate::forUser($operator)->allows('pdv.discount')) {
            return [
                'allowed' => false,
                'max_percent' => 0.0,
                'requested_percent' => $requestedPercent,
                'requires_override' => true,
            ];
        }

        $maxPercent = $this->maxDiscountPercentForUser($operator);

        return [
            'allowed' => $requestedPercent <= ($maxPercent + 0.01),
            'max_percent' => $maxPercent,
            'requested_percent' => $requestedPercent,
            'requires_override' => $requestedPercent > ($maxPercent + 0.01),
        ];
    }

    public function maxDiscountPercentForUser(User $operator): float
    {
        if ($operator->isSuperAdmin() || $operator->hasRole('admin') || Gate::forUser($operator)->allows('pricing.discount.unlimited')) {
            return 100.0;
        }
        if (Gate::forUser($operator)->allows('pricing.discount.tier2')) {
            return 25.0;
        }
        if (Gate::forUser($operator)->allows('pricing.discount.tier1')) {
            return 10.0;
        }

        // Se possui pdv.discount legado sem permissão de alçada específica, teto seguro de 10%
        return Gate::forUser($operator)->allows('pdv.discount') ? 10.0 : 0.0;
    }

    /**
     * Grava registro auditável de autorização de desconto quando tabela existir.
     */
    public function recordDiscountAuthorization(
        User $requester,
        ?User $authorizer,
        ?Invoice $invoice,
        float $subtotal,
        float $discountAmount,
        float $maxAllowedPercent,
        string $reason,
        ?int $branchId = null
    ): ?DiscountAuthorization {
        if ($discountAmount <= 0 || !Schema::hasTable('discount_authorizations')) {
            return null;
        }

        $pct = $subtotal > 0 ? round(($discountAmount / $subtotal) * 100, 2) : 0.0;

        return DiscountAuthorization::create([
            'branch_id' => $branchId ?? $invoice?->branch_id ?? $requester->branch_id,
            'invoice_id' => $invoice?->id,
            'requested_by' => $requester->id,
            'authorized_by' => $authorizer?->id ?? $requester->id,
            'subtotal' => round($subtotal, 2),
            'discount_amount' => round($discountAmount, 2),
            'discount_percent' => $pct,
            'max_allowed_percent' => $maxAllowedPercent,
            'reason' => trim($reason) !== '' ? trim($reason) : 'Desconto aplicado no PDV',
            'status' => 'approved',
            'authorized_at' => now(),
        ]);
    }

    private function applyCommercialPolicies(
        string $itemType,
        int $itemId,
        string $itemName,
        ?int $categoryId,
        float $baseUnitPrice,
        string $baseSource,
        float $quantity,
        string $unit,
        string $pricingMode,
        string $channel,
        ?int $branchId,
        ?Tutor $tutor,
        ?Pet $pet,
        Carbon $now,
        array $extraSnapshot
    ): array {
        $currentPrice = max(0.0, round($baseUnitPrice, 2));
        $ruleSource = $baseSource;
        $appliedRules = [[
            'stage' => 'base',
            'source' => $baseSource,
            'price' => $currentPrice,
        ]];
        $blockedPromotions = [];

        $hasPricingTables = Schema::hasTable('price_tables') && Schema::hasTable('price_table_items');
        $hasPromotions = Schema::hasTable('commercial_promotions');
        $hasGroups = Schema::hasTable('customer_groups') && Schema::hasTable('customer_group_tutor');

        $tutorGroupIds = collect();
        $tutorGroups = collect();
        if ($tutor && $hasGroups) {
            $tutorGroups = $tutor->customerGroups()
                ->where('customer_groups.is_active', true)
                ->when($branchId !== null, fn ($q) => $q->where(fn ($sub) => $sub->whereNull('customer_groups.branch_id')->orWhere('customer_groups.branch_id', $branchId)))
                ->get();
            $tutorGroupIds = $tutorGroups->pluck('id');
        }

        $activeConvenioId = null;
        if ($tutor && $pet && method_exists($tutor, 'activeConvenioSubscriptionForPet')) {
            /** @var ConvenioSubscription|null $sub */
            $sub = $tutor->activeConvenioSubscriptionForPet($pet);
            if ($sub && $sub->convenio && $sub->convenio->is_active && ($sub->start_date === null || $sub->start_date->lte($now))) {
                $activeConvenioId = (int) $sub->convenio_id;
            }
        }

        // 2. Tabelas de Preços vigentes (Convênio > Grupo > Filial > Canal > Geral)
        if ($hasPricingTables) {
            $matchedTableItem = $this->findBestPriceTableItem(
                $itemType,
                $itemId,
                $pricingMode,
                $quantity,
                $channel,
                $branchId,
                $activeConvenioId,
                $tutorGroupIds,
                $pet,
                $now
            );

            if ($matchedTableItem) {
                $currentPrice = max(0.0, round((float) $matchedTableItem->price, 2));
                $tableName = $matchedTableItem->priceTable?->name ?? 'Tabela';
                $ruleSource = 'price_table:' . $tableName;
                $appliedRules[] = [
                    'stage' => 'price_table',
                    'table_id' => $matchedTableItem->price_table_id,
                    'table_name' => $tableName,
                    'scope' => $matchedTableItem->priceTable?->scope,
                    'price' => $currentPrice,
                ];
            }
        }

        // 3. Promoções Comerciais vigentes (com bloqueio estrito contra empilhamento incompatível)
        $hasNonStackablePromo = false;
        if ($hasPromotions) {
            $candidates = $this->findMatchingPromotions(
                $itemType,
                $itemId,
                $categoryId,
                $quantity,
                $channel,
                $branchId,
                $tutorGroupIds,
                $now
            );

            if ($candidates->isNotEmpty()) {
                $evaluated = $candidates->map(function (CommercialPromotion $promo) use ($currentPrice) {
                    $newPrice = $this->computePromotionalUnitPrice($promo, $currentPrice);
                    return [
                        'promotion' => $promo,
                        'new_price' => $newPrice,
                        'savings' => round($currentPrice - $newPrice, 2),
                    ];
                })->filter(fn ($row) => $row['new_price'] < $currentPrice)
                    ->sortBy([
                        fn ($a, $b) => $a['promotion']->priority <=> $b['promotion']->priority,
                        fn ($a, $b) => $a['new_price'] <=> $b['new_price'],
                    ])
                    ->values();

                if ($evaluated->isNotEmpty()) {
                    $winner = $evaluated->first();
                    /** @var CommercialPromotion $winnerPromo */
                    $winnerPromo = $winner['promotion'];

                    if (!$winnerPromo->stackable) {
                        // Promoção exclusiva: aplica somente a vencedora e bloqueia as demais
                        $currentPrice = $winner['new_price'];
                        $ruleSource = 'promotion:' . $winnerPromo->name;
                        $hasNonStackablePromo = true;
                        $appliedRules[] = [
                            'stage' => 'promotion',
                            'promotion_id' => $winnerPromo->id,
                            'name' => $winnerPromo->name,
                            'rule_type' => $winnerPromo->rule_type,
                            'stackable' => false,
                            'price' => $currentPrice,
                        ];

                        foreach ($evaluated->slice(1) as $other) {
                            $blockedPromotions[] = [
                                'promotion_id' => $other['promotion']->id,
                                'name' => $other['promotion']->name,
                                'reason' => "Incompatível com promoção exclusiva \"{$winnerPromo->name}\"",
                            ];
                        }
                    } else {
                        // Promoções acumuláveis podem somar; qualquer não-acumulável subsequente é bloqueada
                        foreach ($evaluated as $idx => $entry) {
                            /** @var CommercialPromotion $p */
                            $p = $entry['promotion'];
                            if ($idx > 0 && !$p->stackable) {
                                $blockedPromotions[] = [
                                    'promotion_id' => $p->id,
                                    'name' => $p->name,
                                    'reason' => 'Promoção não acumulável bloqueada pois outra promoção já foi aplicada',
                                ];
                                continue;
                            }
                            $nextPrice = $this->computePromotionalUnitPrice($p, $currentPrice);
                            if ($nextPrice < $currentPrice) {
                                $currentPrice = $nextPrice;
                                $ruleSource = 'promotion:' . $p->name;
                                $appliedRules[] = [
                                    'stage' => 'promotion',
                                    'promotion_id' => $p->id,
                                    'name' => $p->name,
                                    'rule_type' => $p->rule_type,
                                    'stackable' => true,
                                    'price' => $currentPrice,
                                ];
                            }
                        }
                    }
                }
            }
        }

        // 4. Desconto padrão de Grupo de Clientes (se não bloqueado por promoção exclusiva)
        if (!$hasNonStackablePromo && $tutorGroups->isNotEmpty()) {
            /** @var CustomerGroup|null $bestGroup */
            $bestGroup = $tutorGroups
                ->filter(fn (CustomerGroup $g) => (float) $g->default_discount_percent > 0)
                ->sortByDesc('default_discount_percent')
                ->first();

            if ($bestGroup) {
                $pct = min(100.0, max(0.0, (float) $bestGroup->default_discount_percent));
                $discounted = max(0.0, round($currentPrice * (1 - ($pct / 100)), 2));
                if ($discounted < $currentPrice) {
                    $currentPrice = $discounted;
                    $ruleSource = 'customer_group:' . $bestGroup->name;
                    $appliedRules[] = [
                        'stage' => 'customer_group',
                        'group_id' => $bestGroup->id,
                        'group_name' => $bestGroup->name,
                        'discount_percent' => $pct,
                        'price' => $currentPrice,
                    ];
                }
            }
        }

        $unitPrice = max(0.0, round($currentPrice, 2));
        $subtotal = round($unitPrice * $quantity, 2);
        $discountPerUnit = max(0.0, round($baseUnitPrice - $unitPrice, 2));

        return [
            'base_unit_price' => $baseUnitPrice,
            'unit_price' => $unitPrice,
            'subtotal' => $subtotal,
            'discount_per_unit' => $discountPerUnit,
            'discount_total' => round($discountPerUnit * $quantity, 2),
            'unit' => $unit,
            'pricing_mode' => $pricingMode,
            'pricing_source' => $ruleSource,
            'pricing_rule_source' => $ruleSource,
            'applied_rules' => $appliedRules,
            'blocked_promotions' => $blockedPromotions,
            'snapshot' => array_merge($extraSnapshot, [
                'unit' => $unit,
                'pricing_mode' => $pricingMode,
                'base_unit_price' => $baseUnitPrice,
                'unit_price' => $unitPrice,
                'pricing_source' => $ruleSource,
                'channel' => $channel,
                'resolved_at' => $now->toIso8601String(),
            ]),
        ];
    }

    private function findBestPriceTableItem(
        string $itemType,
        int $itemId,
        string $pricingMode,
        float $quantity,
        string $channel,
        ?int $branchId,
        ?int $activeConvenioId,
        Collection $tutorGroupIds,
        ?Pet $pet,
        Carbon $now
    ): ?PriceTableItem {
        $items = PriceTableItem::query()
            ->where('is_active', true)
            ->where('item_type', $itemType)
            ->when($itemType === 'product', fn ($q) => $q->where('product_id', $itemId))
            ->when($itemType === 'service', fn ($q) => $q->where('service_id', $itemId))
            ->where('pricing_mode', $pricingMode)
            ->where('min_quantity', '<=', $quantity)
            ->whereHas('priceTable', function ($q) use ($now, $channel) {
                $q->where('is_active', true)
                    ->where(fn ($s) => $s->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                    ->where(fn ($e) => $e->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
                    ->where(fn ($c) => $c->where('channel', self::CHANNEL_ALL)->orWhere('channel', $channel));
            })
            ->with('priceTable')
            ->get();

        if ($items->isEmpty()) {
            return null;
        }

        $eligible = $items->filter(function (PriceTableItem $item) use ($branchId, $activeConvenioId, $tutorGroupIds, $pet) {
            $table = $item->priceTable;
            if (!$table) {
                return false;
            }

            // Validar filial
            if ($table->branch_id !== null && $branchId !== null && (int) $table->branch_id !== $branchId) {
                return false;
            }
            if ($table->scope === PriceTable::SCOPE_BRANCH && ($branchId === null || (int) $table->branch_id !== $branchId)) {
                return false;
            }

            // Validar convênio
            if ($table->scope === PriceTable::SCOPE_CONVENIO) {
                if ($activeConvenioId === null || (int) $table->convenio_id !== $activeConvenioId) {
                    return false;
                }
            }

            // Validar grupo de clientes
            if ($table->scope === PriceTable::SCOPE_CUSTOMER_GROUP) {
                if (!$table->customer_group_id || !$tutorGroupIds->contains((int) $table->customer_group_id)) {
                    return false;
                }
            }

            // Validar espécie / porte quando especificados no item da tabela
            if ($item->species !== null && (!$pet || $pet->species !== $item->species)) {
                return false;
            }
            if ($item->size !== null && (!$pet || $pet->size !== $item->size)) {
                return false;
            }

            return true;
        });

        if ($eligible->isEmpty()) {
            return null;
        }

        $scopeRank = [
            PriceTable::SCOPE_CONVENIO => 1,
            PriceTable::SCOPE_CUSTOMER_GROUP => 2,
            PriceTable::SCOPE_BRANCH => 3,
            PriceTable::SCOPE_CHANNEL => 4,
            PriceTable::SCOPE_GENERAL => 5,
        ];

        return $eligible->sort(function (PriceTableItem $a, PriceTableItem $b) use ($scopeRank) {
            $rankA = $scopeRank[$a->priceTable->scope] ?? 9;
            $rankB = $scopeRank[$b->priceTable->scope] ?? 9;
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }
            if ($a->priceTable->priority !== $b->priceTable->priority) {
                return $a->priceTable->priority <=> $b->priceTable->priority;
            }
            // Maior quantidade mínima vencida tem preferência (ex.: atacado >= 5 sobre >= 1)
            if ((float) $a->min_quantity !== (float) $b->min_quantity) {
                return (float) $b->min_quantity <=> (float) $a->min_quantity;
            }
            // Espécie+porte mais específico tem preferência
            $specA = ($a->species ? 1 : 0) + ($a->size ? 1 : 0);
            $specB = ($b->species ? 1 : 0) + ($b->size ? 1 : 0);
            if ($specA !== $specB) {
                return $specB <=> $specA;
            }

            return (float) $a->price <=> (float) $b->price;
        })->first();
    }

    private function findMatchingPromotions(
        string $itemType,
        int $itemId,
        ?int $categoryId,
        float $quantity,
        string $channel,
        ?int $branchId,
        Collection $tutorGroupIds,
        Carbon $now
    ): Collection {
        $promos = CommercialPromotion::query()
            ->where('is_active', true)
            ->where('min_quantity', '<=', $quantity)
            ->where(fn ($s) => $s->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($e) => $e->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->where(fn ($c) => $c->where('channel', self::CHANNEL_ALL)->orWhere('channel', $channel))
            ->get();

        return $promos->filter(function (CommercialPromotion $p) use ($itemType, $itemId, $categoryId, $branchId, $tutorGroupIds) {
            if ($p->branch_id !== null && $branchId !== null && (int) $p->branch_id !== $branchId) {
                return false;
            }
            if ($p->branch_id !== null && $branchId === null) {
                return false;
            }
            if ($p->customer_group_id !== null && !$tutorGroupIds->contains((int) $p->customer_group_id)) {
                return false;
            }

            // Alvo: produto específico, serviço específico, categoria ou global
            if ($p->product_id !== null) {
                return $itemType === 'product' && (int) $p->product_id === $itemId;
            }
            if ($p->service_id !== null) {
                return $itemType === 'service' && (int) $p->service_id === $itemId;
            }
            if ($p->category_id !== null) {
                return $categoryId !== null && (int) $p->category_id === $categoryId;
            }

            return true;
        })->values();
    }

    private function computePromotionalUnitPrice(CommercialPromotion $promo, float $currentPrice): float
    {
        $val = (float) $promo->value;

        return match ($promo->rule_type) {
            CommercialPromotion::RULE_FIXED_PRICE => max(0.0, round($val, 2)),
            CommercialPromotion::RULE_FIXED_DISCOUNT => max(0.0, round($currentPrice - $val, 2)),
            CommercialPromotion::RULE_PERCENT_DISCOUNT,
            CommercialPromotion::RULE_QUANTITY_TIER => max(0.0, round($currentPrice * (1 - (min(100.0, max(0.0, $val)) / 100)), 2)),
            default => $currentPrice,
        };
    }
}
