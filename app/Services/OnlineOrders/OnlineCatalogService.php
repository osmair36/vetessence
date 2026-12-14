<?php

namespace App\Services\OnlineOrders;

use App\Models\OnlineStockReservation;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServicePriceTier;
use Illuminate\Support\Collection;

class OnlineCatalogService
{
    public function getAvailableStock(Product $product): float
    {
        $reserved = (float) OnlineStockReservation::where('product_id', $product->id)
            ->activeUnexpired()
            ->sum('quantity');

        return max(0.0, round((float) $product->stock - $reserved, 3));
    }

    public function getAvailableProducts(?string $search = null, ?int $categoryId = null): Collection
    {
        $query = Product::query()
            ->with('category')
            ->availableOnline()
            ->where(function ($q) {
                $q->whereNull('expiration_date')
                    ->orWhereDate('expiration_date', '>=', now()->toDateString());
            })
            ->where('stock', '>', 0);

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        if ($search && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhere('manufacturer', 'like', $term);
            });
        }

        $products = $query->orderBy('name')->get();
        if ($products->isEmpty()) {
            return collect();
        }

        $reservedByProduct = OnlineStockReservation::query()
            ->selectRaw('product_id, SUM(quantity) as reserved_qty')
            ->whereIn('product_id', $products->pluck('id'))
            ->activeUnexpired()
            ->groupBy('product_id')
            ->pluck('reserved_qty', 'product_id');

        return $products->map(function (Product $product) use ($reservedByProduct) {
            $reserved = (float) ($reservedByProduct[$product->id] ?? 0);
            $availableStock = max(0.0, round((float) $product->stock - $reserved, 3));
            $pricing = $this->resolveProductPricing($product, 1.0, 'unit');

            return [
                'id' => $product->id,
                'name' => $product->name,
                'description' => strip_tags((string) ($product->description ?? '')),
                'manufacturer' => $product->manufacturer,
                'category_id' => $product->category_id,
                'category_name' => $product->category?->name ?? 'Produtos',
                'image' => $product->online_image,
                'unit' => $pricing['unit'],
                'allows_fractional' => (bool) $product->allows_fractional,
                'dispensing_unit' => $product->dispensing_unit ?: $product->stock_unit ?: 'un',
                'unit_price' => $pricing['unit_price'],
                'fractional_price' => $product->allows_fractional && $product->fractional_sale_price !== null
                    ? (float) $product->fractional_sale_price
                    : null,
                'available_stock' => $availableStock,
                'expiration_date' => $product->expiration_date?->format('Y-m-d'),
                'lot_number' => $product->lot_number ?: $product->batch_number,
            ];
        })->filter(fn (array $item) => $item['available_stock'] > 0 && $item['unit_price'] > 0)->values();
    }

    public function getAvailableServices(?Pet $pet = null, ?string $search = null, ?int $categoryId = null): Collection
    {
        $query = Service::query()
            ->with(['category', 'priceTiers'])
            ->availableOnline();

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        if ($search && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        return $query->orderBy('name')->get()->map(function (Service $service) use ($pet) {
            $pricing = $this->resolveServicePricing($service, $pet);

            return [
                'id' => $service->id,
                'name' => $service->name,
                'description' => strip_tags((string) ($service->description ?? '')),
                'category_id' => $service->category_id,
                'category_name' => $service->category?->name ?? 'Serviços',
                'image' => $service->online_image,
                'duration_minutes' => $pricing['duration_minutes'],
                'unit_price' => $pricing['unit_price'],
                'pricing_source' => $pricing['pricing_source'],
                'has_tiers' => $service->priceTiers->isNotEmpty(),
            ];
        })->filter(fn (array $item) => $item['unit_price'] > 0)->values();
    }

    /**
     * Resolve preço de produto exclusivamente no servidor (nunca confia no navegador).
     */
    public function resolveProductPricing(Product $product, float $quantity, string $pricingMode = 'unit'): array
    {
        $salePrice = (float) ($product->sale_price ?? 0);
        $fractionalPrice = (float) ($product->fractional_sale_price ?? 0);

        $useFractional = $product->allows_fractional
            && $fractionalPrice > 0
            && ($pricingMode === 'fractional' || $salePrice <= 0);

        $unitPrice = $useFractional
            ? round($fractionalPrice, 2)
            : round($salePrice, 2);

        $unit = $useFractional
            ? ($product->dispensing_unit ?: $product->stock_unit ?: 'un')
            : ($product->stock_unit ?: 'un');

        $subtotal = round($unitPrice * $quantity, 2);

        return [
            'unit_price' => $unitPrice,
            'subtotal' => $subtotal,
            'unit' => $unit,
            'pricing_mode' => $useFractional ? 'fractional' : 'unit',
            'snapshot' => [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'unit' => $unit,
                'pricing_mode' => $useFractional ? 'fractional' : 'unit',
                'unit_price' => $unitPrice,
                'lot_number' => $product->lot_number ?: $product->batch_number,
                'expiration_date' => $product->expiration_date?->format('Y-m-d'),
            ],
        ];
    }

    /**
     * Resolve preço de serviço exclusivamente no servidor considerando espécie e porte do pet.
     */
    public function resolveServicePricing(Service $service, ?Pet $pet = null): array
    {
        $tierPrice = null;
        $pricingSource = 'base';

        if ($pet && $pet->species) {
            $tierPrice = ServicePriceTier::getPrice($service->id, $pet->species, $pet->size);
            if ($tierPrice !== null) {
                $pricingSource = 'tier:' . $pet->species . ($pet->size ? ':' . $pet->size : '');
            }
        }

        $unitPrice = round((float) ($tierPrice ?? $service->price ?? 0), 2);
        $duration = max(15, (int) ($service->duration ?: 30));

        return [
            'unit_price' => $unitPrice,
            'duration_minutes' => $duration,
            'pricing_source' => $pricingSource,
            'snapshot' => [
                'service_id' => $service->id,
                'service_name' => $service->name,
                'pet_id' => $pet?->id,
                'pet_species' => $pet?->species,
                'pet_size' => $pet?->size,
                'pricing_source' => $pricingSource,
                'unit_price' => $unitPrice,
                'duration_minutes' => $duration,
            ],
        ];
    }
}
