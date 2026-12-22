<?php

namespace App\Services\Inventory;

use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\Product;
use App\Services\Pricing\PricingService;

class ScannerLookupService
{
    public function __construct(
        private readonly PricingService $pricingService
    ) {}

    /**
     * Consulta unificada de código lido por scanner (USB teclado, câmera ou manual):
     * resolve Produto (barcode / SKU / #ID), Lote (BATCH:id ou batch_number) e Recipiente Fracionado (CONT:id).
     * Trata código desconhecido e código duplicado (ambíguo) de forma segura.
     */
    public function lookup(string $rawCode, ?int $branchId = null): array
    {
        $code = trim($rawCode);
        if ($code === '') {
            return ['status' => 'not_found', 'code' => '', 'message' => 'Informe ou escaneie um código.'];
        }

        // 1. Recipiente fracionado (CONT:123)
        if (preg_match('/^CONT:(\d+)$/i', $code, $m)) {
            $container = InventoryContainer::with(['batch.product'])->find((int) $m[1]);
            if ($container && $container->batch && $container->batch->product) {
                return [
                    'status' => 'found_exact',
                    'match_type' => 'container',
                    'code' => $code,
                    'product' => $this->formatProduct($container->batch->product, $branchId),
                    'container' => [
                        'id' => $container->id,
                        'identifier' => $container->identifier,
                        'status' => $container->status,
                        'remaining_quantity' => (float) $container->available_quantity,
                        'opened_at' => $container->opened_at?->format('d/m/Y H:i'),
                        'expires_at' => $container->beyond_use_at?->format('d/m/Y H:i'),
                    ],
                    'batch' => [
                        'id' => $container->batch->id,
                        'batch_number' => $container->batch->batch_number,
                        'expiration_date' => $container->batch->expiration_date?->format('d/m/Y'),
                        'remaining_quantity' => (float) $container->batch->quantity_available,
                    ],
                ];
            }
        }

        // 2. Lote específico (BATCH:123)
        if (preg_match('/^BATCH:(\d+)$/i', $code, $m)) {
            $batch = InventoryBatch::with('product')->find((int) $m[1]);
            if ($batch && $batch->product) {
                return [
                    'status' => 'found_exact',
                    'match_type' => 'batch',
                    'code' => $code,
                    'product' => $this->formatProduct($batch->product, $branchId),
                    'batch' => [
                        'id' => $batch->id,
                        'batch_number' => $batch->batch_number,
                        'expiration_date' => $batch->expiration_date?->format('d/m/Y'),
                        'remaining_quantity' => (float) $batch->quantity_available,
                    ],
                ];
            }
        }

        // 3. Código interno (#123 ou PROD:123)
        if (preg_match('/^(?:#|PROD:)(\d+)$/i', $code, $m)) {
            $prod = Product::with(['category:id,name', 'supplier:id,name'])->find((int) $m[1]);
            if ($prod) {
                return [
                    'status' => 'found_exact',
                    'match_type' => 'product',
                    'code' => $code,
                    'product' => $this->formatProduct($prod, $branchId),
                ];
            }
        }

        // 4. Busca exata por barcode ou SKU em produtos
        $matches = Product::with(['category:id,name', 'supplier:id,name'])
            ->where(function ($q) use ($code) {
                $q->where('barcode', $code)->orWhere('sku', $code);
            })
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        if ($matches->count() === 1) {
            return [
                'status' => 'found_exact',
                'match_type' => 'product',
                'code' => $code,
                'product' => $this->formatProduct($matches->first(), $branchId),
            ];
        }

        if ($matches->count() > 1) {
            return [
                'status' => 'ambiguous',
                'code' => $code,
                'message' => sprintf('Código "%s" está duplicado em %d produtos. Selecione o item correto.', $code, $matches->count()),
                'candidates' => $matches->map(fn (Product $p) => $this->formatProduct($p, $branchId))->values()->all(),
            ];
        }

        // 5. Fallback por batch_number em InventoryBatch
        $batchByNum = InventoryBatch::with('product')
            ->where('batch_number', $code)
            ->orderByDesc('quantity_available')
            ->first();

        if ($batchByNum && $batchByNum->product) {
            return [
                'status' => 'found_exact',
                'match_type' => 'batch',
                'code' => $code,
                'product' => $this->formatProduct($batchByNum->product, $branchId),
                'batch' => [
                    'id' => $batchByNum->id,
                    'batch_number' => $batchByNum->batch_number,
                    'expiration_date' => $batchByNum->expiration_date?->format('d/m/Y'),
                    'remaining_quantity' => (float) $batchByNum->quantity_available,
                ],
            ];
        }

        return [
            'status' => 'not_found',
            'code' => $code,
            'message' => "Nenhum produto, lote ou recipiente encontrado para o código \"{$code}\".",
            'register_url' => route('products.index', ['barcode' => $code]),
        ];
    }

    private function formatProduct(Product $product, ?int $branchId): array
    {
        $resolved = $this->pricingService->resolveProductPrice($product, 1.0, [
            'channel' => PricingService::CHANNEL_PDV,
            'branch_id' => $branchId,
        ]);

        $batches = InventoryBatch::where('product_id', $product->id)
            ->where('quantity_available', '>', 0)
            ->orderBy('expiration_date')
            ->limit(5)
            ->get()
            ->map(fn (InventoryBatch $b) => [
                'id' => $b->id,
                'batch_number' => $b->batch_number,
                'expiration_date' => $b->expiration_date?->format('d/m/Y'),
                'remaining_quantity' => (float) $b->quantity_available,
            ])
            ->values()
            ->all();

        $isExpired = $product->expiration_date && $product->expiration_date->isPast();

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'category' => $product->category?->name,
            'supplier' => $product->supplier?->name,
            'stock' => (float) $product->stock,
            'min_stock' => (float) ($product->min_stock ?? 0),
            'stock_unit' => $product->stock_unit ?: 'un',
            'sale_price' => $resolved['unit_price'],
            'pricing_rule_source' => $resolved['pricing_rule_source'],
            'expiration_date' => $product->expiration_date?->format('d/m/Y'),
            'is_expired' => (bool) $isExpired,
            'is_active' => (bool) $product->is_active,
            'batches' => $batches,
            'urls' => [
                'products' => route('products.index', ['barcode' => $product->barcode ?: $product->sku ?: $product->name]),
                'stock_entry' => route('stock.adjust', ['product_id' => $product->id]),
                'stock_transfer' => route('stock.transfer-form', ['product_id' => $product->id]),
                'labels' => route('labels.index', ['product_id' => $product->id]),
                'pdv' => route('pdv.index'),
            ],
        ];
    }
}
