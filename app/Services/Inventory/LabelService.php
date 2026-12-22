<?php

namespace App\Services\Inventory;

use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\LabelPrintLog;
use App\Models\Product;
use App\Models\User;
use App\Services\Pricing\PricingService;

class LabelService
{
    public const FORMATS = [
        'a4_3x7' => ['label' => 'Folha A4 (3x7 — 21 etiquetas)', 'cols' => 3, 'width_mm' => 63.5, 'height_mm' => 38.1, 'page' => 'a4'],
        'a4_2x5' => ['label' => 'Folha A4 Grande (2x5 — 10 etiquetas)', 'cols' => 2, 'width_mm' => 95, 'height_mm' => 54, 'page' => 'a4'],
        'thermal_50x30' => ['label' => 'Térmica 50 × 30 mm', 'cols' => 1, 'width_mm' => 50, 'height_mm' => 30, 'page' => 'thermal'],
        'thermal_60x40' => ['label' => 'Térmica 60 × 40 mm', 'cols' => 1, 'width_mm' => 60, 'height_mm' => 40, 'page' => 'thermal'],
    ];

    public function __construct(
        private readonly BarcodeGeneratorService $barcodeGenerator,
        private readonly PricingService $pricingService,
    ) {}

    /**
     * Monta os dados renderizáveis da etiqueta (código 1D SVG + QR Code PNG + preço oficial + lote/validade).
     */
    public function buildLabelData(array $params, ?int $branchId = null): array
    {
        $targetType = (string) ($params['target_type'] ?? 'product');
        $format = array_key_exists((string) ($params['format'] ?? 'a4_3x7'), self::FORMATS)
            ? (string) $params['format']
            : 'a4_3x7';
        $copies = max(1, min(200, (int) ($params['copies'] ?? 1)));
        $includePrice = (bool) ($params['include_price'] ?? true);
        $includeExpiry = (bool) ($params['include_expiry'] ?? true);

        $product = null;
        $batch = null;
        $container = null;
        $codeValue = '';
        $subtitle = '';
        $expiryText = null;

        if ($targetType === 'container' && !empty($params['inventory_container_id'])) {
            $container = InventoryContainer::with(['batch.product'])->findOrFail((int) $params['inventory_container_id']);
            $batch = $container->batch;
            $product = $batch?->product;
            if (!$product) {
                throw new \RuntimeException('Recipiente fracionado sem produto vinculado.');
            }
            $codeValue = 'CONT:' . $container->id;
            $subtitle = 'Fracionado ' . ($container->identifier ?: ('#' . $container->id)) . ($batch ? ' · Lote ' . $batch->batch_number : '');
            $expiryText = $container->beyond_use_at?->format('d/m/Y') ?? $batch?->expiration_date?->format('d/m/Y');
        } elseif ($targetType === 'batch' && !empty($params['inventory_batch_id'])) {
            $batch = InventoryBatch::with('product')->findOrFail((int) $params['inventory_batch_id']);
            $product = $batch->product;
            $codeValue = 'BATCH:' . $batch->id;
            $subtitle = 'Lote: ' . $batch->batch_number;
            $expiryText = $batch->expiration_date?->format('d/m/Y');
        } else {
            $targetType = 'product';
            $product = Product::findOrFail((int) $params['product_id']);
            $codeValue = trim((string) ($product->barcode ?: $product->sku ?: ('PROD:' . $product->id)));
            $subtitle = 'SKU: ' . ($product->sku ?: '#' . $product->id);
            $expiryText = $product->expiration_date?->format('d/m/Y');
        }

        $pricing = $this->pricingService->resolveProductPrice($product, 1.0, [
            'channel' => PricingService::CHANNEL_PDV,
            'branch_id' => $branchId,
        ]);

        $qrPayload = json_encode([
            'app' => 'amigobicho',
            'type' => $targetType,
            'code' => $codeValue,
            'product_id' => $product->id,
            'batch_id' => $batch?->id,
            'container_id' => $container?->id,
        ], JSON_UNESCAPED_UNICODE);

        return [
            'target_type' => $targetType,
            'product' => $product,
            'batch' => $batch,
            'container' => $container,
            'title' => $product->name,
            'subtitle' => $subtitle,
            'code_value' => $codeValue,
            'price' => $pricing['unit_price'],
            'expiry_text' => $expiryText,
            'include_price' => $includePrice,
            'include_expiry' => $includeExpiry,
            'format' => $format,
            'format_meta' => self::FORMATS[$format],
            'copies' => $copies,
            'barcode_svg' => $this->barcodeGenerator->generateCode128Svg($codeValue, 36, 1.3),
            'qr_data_uri' => $this->barcodeGenerator->generateQrCodeDataUri((string) $qrPayload, 88),
        ];
    }

    /**
     * Registra auditoria imutável de impressão / reimpressão de etiquetas.
     */
    public function logPrint(array $labelData, User $operator, ?int $branchId = null): LabelPrintLog
    {
        $alreadyPrinted = LabelPrintLog::query()
            ->where('target_type', $labelData['target_type'])
            ->where('code_value', $labelData['code_value'])
            ->exists();

        return LabelPrintLog::create([
            'branch_id' => $branchId ?? $operator->branch_id,
            'user_id' => $operator->id,
            'target_type' => $labelData['target_type'],
            'product_id' => $labelData['product']->id,
            'inventory_batch_id' => $labelData['batch']?->id,
            'inventory_container_id' => $labelData['container']?->id,
            'code_value' => $labelData['code_value'],
            'format' => $labelData['format'],
            'copies' => $labelData['copies'],
            'include_price' => $labelData['include_price'],
            'include_expiry' => $labelData['include_expiry'],
            'is_reprint' => $alreadyPrinted,
            'printed_at' => now(),
        ]);
    }
}
