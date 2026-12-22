<?php

namespace App\Services\Pdv;

use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PdvCatalogService
{
    public function categories()
    {
        return Category::orderBy('name')->get(['id', 'name']);
    }

    public function searchCatalog(array $filters, ?int $branchId = null): array
    {
        $tab = $filters['tab'] ?? 'all'; // all | favorites | products | services
        $q = trim((string) ($filters['q'] ?? ''));
        $barcode = trim((string) ($filters['barcode'] ?? ''));
        $categoryId = !empty($filters['category_id']) ? (int) $filters['category_id'] : null;
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(50, max(6, (int) ($filters['per_page'] ?? 24)));

        // Leitura direta por código de barras (scanner USB / teclado)
        if ($barcode !== '') {
            $exactProduct = Product::where('is_active', true)
                ->where(function ($query) use ($barcode) {
                    $query->where('barcode', $barcode)
                        ->orWhere('sku', $barcode);
                    if (ctype_digit($barcode)) {
                        $query->orWhere('id', (int) $barcode);
                    }
                })
                ->with('category:id,name')
                ->first();

            if ($exactProduct) {
                $mapped = $this->mapProduct($exactProduct, $branchId);
                return [
                    'barcode_match' => $mapped,
                    'items' => [$mapped],
                    'meta' => ['page' => 1, 'per_page' => $perPage, 'total' => 1, 'last_page' => 1],
                ];
            }

            return [
                'barcode_match' => null,
                'items' => [],
                'meta' => ['page' => 1, 'per_page' => $perPage, 'total' => 0, 'last_page' => 1],
            ];
        }

        if ($tab === 'favorites') {
            return $this->topSellingItems($q, $categoryId, $branchId, $perPage);
        }

        $items = collect();

        if (in_array($tab, ['all', 'products'], true)) {
            $prodQuery = Product::where('is_active', true)
                ->with('category:id,name');

            if ($categoryId) {
                $prodQuery->where('category_id', $categoryId);
            }

            if ($q !== '') {
                $prodQuery->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('sku', 'like', "%{$q}%")
                        ->orWhere('barcode', 'like', "%{$q}%");
                    if (ctype_digit($q)) {
                        $sub->orWhere('id', (int) $q);
                    }
                });
            }

            $prodQuery->orderBy('name');

            if ($tab === 'products') {
                $paginator = $prodQuery->paginate($perPage, ['*'], 'page', $page);
                return [
                    'barcode_match' => null,
                    'items' => $paginator->getCollection()->map(fn (Product $p) => $this->mapProduct($p, $branchId))->values()->all(),
                    'meta' => [
                        'page' => $paginator->currentPage(),
                        'per_page' => $paginator->perPage(),
                        'total' => $paginator->total(),
                        'last_page' => $paginator->lastPage(),
                    ],
                ];
            }

            $items = $items->concat(
                $prodQuery->limit(200)->get()->map(fn (Product $p) => $this->mapProduct($p, $branchId))
            );
        }

        if (in_array($tab, ['all', 'services'], true) && !$categoryId) {
            $svcQuery = Service::where('is_active', true)->with('priceTiers');

            if ($q !== '') {
                $svcQuery->where(function ($sub) use ($q) {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('category', 'like', "%{$q}%");
                    if (ctype_digit($q)) {
                        $sub->orWhere('id', (int) $q);
                    }
                });
            }

            $svcQuery->orderBy('name');

            if ($tab === 'services') {
                $paginator = $svcQuery->paginate($perPage, ['*'], 'page', $page);
                return [
                    'barcode_match' => null,
                    'items' => $paginator->getCollection()->map(fn (Service $s) => $this->mapService($s))->values()->all(),
                    'meta' => [
                        'page' => $paginator->currentPage(),
                        'per_page' => $paginator->perPage(),
                        'total' => $paginator->total(),
                        'last_page' => $paginator->lastPage(),
                    ],
                ];
            }

            $items = $items->concat(
                $svcQuery->limit(200)->get()->map(fn (Service $s) => $this->mapService($s))
            );
        }

        $total = $items->count();
        $slice = $items->slice(($page - 1) * $perPage, $perPage)->values()->all();

        return [
            'barcode_match' => null,
            'items' => $slice,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    private function topSellingItems(string $q, ?int $categoryId, ?int $branchId, int $limit): array
    {
        $since = now()->subDays(90);

        $topProductsQuery = InvoiceItem::withoutBranch()
            ->select('product_id', DB::raw('SUM(quantity) as total_qty'))
            ->where('item_type', 'product')
            ->whereNotNull('product_id')
            ->where('created_at', '>=', $since)
            ->when($branchId, fn ($qr) => $qr->where('branch_id', $branchId))
            ->groupBy('product_id')
            ->orderByDesc('total_qty')
            ->limit($limit)
            ->pluck('total_qty', 'product_id');

        $topServicesQuery = InvoiceItem::withoutBranch()
            ->select('service_id', DB::raw('SUM(quantity) as total_qty'))
            ->where('item_type', 'service')
            ->whereNotNull('service_id')
            ->where('created_at', '>=', $since)
            ->when($branchId, fn ($qr) => $qr->where('branch_id', $branchId))
            ->groupBy('service_id')
            ->orderByDesc('total_qty')
            ->limit($limit)
            ->pluck('total_qty', 'service_id');

        $products = Product::where('is_active', true)
            ->when($topProductsQuery->isNotEmpty(), fn ($qr) => $qr->whereIn('id', $topProductsQuery->keys()))
            ->when($categoryId, fn ($qr) => $qr->where('category_id', $categoryId))
            ->when($q !== '', fn ($qr) => $qr->where(fn ($sub) => $sub->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")->orWhere('barcode', 'like', "%{$q}%")))
            ->with('category:id,name')
            ->limit($limit)
            ->get()
            ->sortByDesc(fn (Product $p) => (float) ($topProductsQuery[$p->id] ?? 0))
            ->map(fn (Product $p) => $this->mapProduct($p, $branchId));

        $services = collect();
        if (!$categoryId) {
            $services = Service::where('is_active', true)
                ->when($topServicesQuery->isNotEmpty(), fn ($qr) => $qr->whereIn('id', $topServicesQuery->keys()))
                ->when($q !== '', fn ($qr) => $qr->where('name', 'like', "%{$q}%"))
                ->with('priceTiers')
                ->limit(max(6, (int) floor($limit / 2)))
                ->get()
                ->sortByDesc(fn (Service $s) => (float) ($topServicesQuery[$s->id] ?? 0))
                ->map(fn (Service $s) => $this->mapService($s));
        }

        $merged = $products->concat($services)->take($limit)->values()->all();

        return [
            'barcode_match' => null,
            'items' => $merged,
            'meta' => [
                'page' => 1,
                'per_page' => $limit,
                'total' => count($merged),
                'last_page' => 1,
            ],
        ];
    }

    public function mapProduct(Product $product, ?int $branchId = null): array
    {
        $expiryInfo = $this->resolveProductExpiryStatus($product, $branchId);
        $salePrice = (float) ($product->sale_price ?? 0);

        return [
            'type' => 'product',
            'id' => $product->id,
            'code' => $product->sku ?: ('#' . $product->id),
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'name' => $product->name,
            'category' => $product->category?->name ?? 'Produto',
            'price' => round($salePrice, 2),
            'fractional_price' => $product->allows_fractional ? round((float) ($product->fractional_sale_price ?? 0), 2) : null,
            'allows_fractional' => (bool) $product->allows_fractional,
            'stock' => (float) $product->stock,
            'stock_unit' => $product->stock_unit ?: 'un',
            'dispensing_unit' => $product->dispensing_unit ?: ($product->stock_unit ?: 'un'),
            'has_batch_tracking' => $expiryInfo['has_batches'] || !empty($product->batch_number) || !empty($product->lot_number) || !empty($product->expiration_date),
            'nearest_expiration' => $expiryInfo['nearest_expiration'],
            'is_expired' => $expiryInfo['is_expired'],
            'expiring_soon' => $expiryInfo['expiring_soon'],
            'pricing_rule' => 'Preço padrão de catálogo',
        ];
    }

    public function mapService(Service $service): array
    {
        return [
            'type' => 'service',
            'id' => $service->id,
            'code' => 'SRV-' . $service->id,
            'sku' => null,
            'barcode' => null,
            'name' => $service->name,
            'category' => $service->category ?: 'Serviço',
            'price' => round((float) ($service->price ?? 0), 2),
            'fractional_price' => null,
            'allows_fractional' => false,
            'stock' => null,
            'stock_unit' => 'serv',
            'dispensing_unit' => 'serv',
            'has_batch_tracking' => false,
            'nearest_expiration' => null,
            'is_expired' => false,
            'expiring_soon' => false,
            'has_price_tiers' => $service->relationLoaded('priceTiers') ? $service->priceTiers->isNotEmpty() : false,
            'pricing_rule' => ($service->relationLoaded('priceTiers') && $service->priceTiers->isNotEmpty())
                ? 'Tabela por espécie/porte disponível'
                : 'Preço padrão de serviço',
        ];
    }

    public function resolveProductExpiryStatus(Product $product, ?int $branchId = null): array
    {
        $today = Carbon::today();
        $soonLimit = Carbon::today()->addDays(30);

        if (Schema::hasTable('inventory_batches')) {
            $batches = InventoryBatch::withoutBranch()
                ->where('product_id', $product->id)
                ->when($branchId, fn ($q) => $q->where(fn ($sub) => $sub->where('branch_id', $branchId)->orWhereNull('branch_id')))
                ->where('status', 'active')
                ->where('quantity_available', '>', 0)
                ->orderBy('expiration_date')
                ->get(['expiration_date', 'quantity_available']);

            if ($batches->isNotEmpty()) {
                $validBatch = $batches->first(fn ($b) => !$b->expiration_date || Carbon::parse($b->expiration_date)->gte($today));
                $nearest = $validBatch?->expiration_date ?? $batches->first()?->expiration_date;
                $nearestDate = $nearest ? Carbon::parse($nearest) : null;

                return [
                    'has_batches' => true,
                    'nearest_expiration' => $nearestDate?->format('Y-m-d'),
                    'is_expired' => $validBatch === null,
                    'expiring_soon' => $validBatch !== null && $nearestDate !== null && $nearestDate->lte($soonLimit),
                ];
            }
        }

        if ($product->expiration_date) {
            $exp = Carbon::parse($product->expiration_date)->startOfDay();
            return [
                'has_batches' => false,
                'nearest_expiration' => $exp->format('Y-m-d'),
                'is_expired' => $exp->lt($today),
                'expiring_soon' => $exp->gte($today) && $exp->lte($soonLimit),
            ];
        }

        return [
            'has_batches' => false,
            'nearest_expiration' => null,
            'is_expired' => false,
            'expiring_soon' => false,
        ];
    }
}
