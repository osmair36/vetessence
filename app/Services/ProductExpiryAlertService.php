<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductExpiryAlert;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class ProductExpiryAlertService
{
    public const DEFAULT_ALERT_1_DAYS = 30;
    public const DEFAULT_ALERT_2_DAYS = 15;
    public const DEFAULT_ALERT_3_DAYS = 7;

    /**
     * Retorna as 3 antecedências configuradas (em dias) ordenadas da maior para a menor.
     * Ex.: ['stage_1' => 30, 'stage_2' => 15, 'stage_3' => 7]
     */
    public function getAlertDays(): array
    {
        $d1 = max(1, (int) (Setting::get('product_expiry.alert_1_days', self::DEFAULT_ALERT_1_DAYS) ?? self::DEFAULT_ALERT_1_DAYS));
        $d2 = max(1, (int) (Setting::get('product_expiry.alert_2_days', self::DEFAULT_ALERT_2_DAYS) ?? self::DEFAULT_ALERT_2_DAYS));
        $d3 = max(1, (int) (Setting::get('product_expiry.alert_3_days', self::DEFAULT_ALERT_3_DAYS) ?? self::DEFAULT_ALERT_3_DAYS));

        $ordered = [$d1, $d2, $d3];
        rsort($ordered);

        return [
            ProductExpiryAlert::STAGE_1 => $ordered[0],
            ProductExpiryAlert::STAGE_2 => $ordered[1],
            ProductExpiryAlert::STAGE_3 => $ordered[2],
        ];
    }

    public function saveAlertDays(int $days1, int $days2, int $days3): array
    {
        $ordered = [max(1, $days1), max(1, $days2), max(1, $days3)];
        rsort($ordered);

        Setting::set('product_expiry.alert_1_days', (string) $ordered[0]);
        Setting::set('product_expiry.alert_2_days', (string) $ordered[1]);
        Setting::set('product_expiry.alert_3_days', (string) $ordered[2]);

        return [
            ProductExpiryAlert::STAGE_1 => $ordered[0],
            ProductExpiryAlert::STAGE_2 => $ordered[1],
            ProductExpiryAlert::STAGE_3 => $ordered[2],
        ];
    }

    /**
     * Sincroniza os alertas de vencimento para um único produto (sem duplicar).
     */
    public function syncForProduct(Product $product): int
    {
        if (!Schema::hasTable('product_expiry_alerts')) {
            return 0;
        }

        if (!$product->is_active || !$product->expiration_date) {
            ProductExpiryAlert::where('product_id', $product->id)
                ->where('status', ProductExpiryAlert::STATUS_ACTIVE)
                ->update(['status' => ProductExpiryAlert::STATUS_RESOLVED]);
            return 0;
        }

        $expDateStr = $product->expiration_date->toDateString();

        // Resolve alertas antigos de uma data de validade anterior do mesmo produto
        ProductExpiryAlert::where('product_id', $product->id)
            ->whereDate('expiration_date', '!=', $expDateStr)
            ->where('status', ProductExpiryAlert::STATUS_ACTIVE)
            ->update(['status' => ProductExpiryAlert::STATUS_RESOLVED]);

        $daysRemaining = (int) today()->diffInDays($product->expiration_date->copy()->startOfDay(), false);
        $created = 0;

        if ($daysRemaining < 0) {
            $exists = ProductExpiryAlert::where('product_id', $product->id)
                ->whereDate('expiration_date', $expDateStr)
                ->where('alert_stage', ProductExpiryAlert::STAGE_EXPIRED)
                ->exists();
            if (!$exists) {
                ProductExpiryAlert::create([
                    'product_id' => $product->id,
                    'expiration_date' => $expDateStr,
                    'alert_stage' => ProductExpiryAlert::STAGE_EXPIRED,
                    'days_before' => 0,
                    'triggered_at' => now(),
                    'status' => ProductExpiryAlert::STATUS_ACTIVE,
                ]);
                $created++;
            }
            return $created;
        }

        $stages = $this->getAlertDays();
        foreach ($stages as $stageKey => $thresholdDays) {
            if ($daysRemaining <= $thresholdDays) {
                $exists = ProductExpiryAlert::where('product_id', $product->id)
                    ->whereDate('expiration_date', $expDateStr)
                    ->where('alert_stage', $stageKey)
                    ->exists();
                if (!$exists) {
                    ProductExpiryAlert::create([
                        'product_id' => $product->id,
                        'expiration_date' => $expDateStr,
                        'alert_stage' => $stageKey,
                        'days_before' => $thresholdDays,
                        'triggered_at' => now(),
                        'status' => ProductExpiryAlert::STATUS_ACTIVE,
                    ]);
                    $created++;
                }
            }
        }

        return $created;
    }

    /**
     * Sincroniza todos os produtos ativos com data de validade e gera os 3 avisos configurados + vencidos.
     */
    public function syncAllAlerts(): array
    {
        if (!Schema::hasTable('product_expiry_alerts')) {
            return ['created' => 0, 'expired' => 0, 'expiring' => 0, 'active_alerts' => 0];
        }

        $created = 0;
        $products = Product::where('is_active', true)
            ->whereNotNull('expiration_date')
            ->get();

        foreach ($products as $product) {
            $created += $this->syncForProduct($product);
        }

        $maxDays = max($this->getAlertDays());

        return [
            'created' => $created,
            'expired' => Product::expired()->count(),
            'expiring' => Product::expiringSoon($maxDays)->count(),
            'active_alerts' => ProductExpiryAlert::where('status', ProductExpiryAlert::STATUS_ACTIVE)->count(),
        ];
    }

    public function acknowledge(ProductExpiryAlert $alert, ?int $userId = null, ?string $notes = null): ProductExpiryAlert
    {
        $alert->update([
            'status' => ProductExpiryAlert::STATUS_ACKNOWLEDGED,
            'acknowledged_at' => now(),
            'acknowledged_by_user_id' => $userId,
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : $alert->notes,
        ]);

        return $alert->fresh();
    }

    public function getDashboardSummary(): array
    {
        $alertDays = $this->getAlertDays();
        $maxDays = max($alertDays);

        $expiredProducts = Product::with('category')
            ->expired()
            ->orderBy('expiration_date')
            ->get();

        $expiringProducts = Product::with('category')
            ->expiringSoon($maxDays)
            ->orderBy('expiration_date')
            ->get();

        $activeAlerts = Schema::hasTable('product_expiry_alerts')
            ? ProductExpiryAlert::with(['product', 'acknowledgedBy'])
                ->where('status', ProductExpiryAlert::STATUS_ACTIVE)
                ->orderBy('expiration_date')
                ->orderByDesc('triggered_at')
                ->limit(30)
                ->get()
            : collect();

        $recentHistory = Schema::hasTable('product_expiry_alerts')
            ? ProductExpiryAlert::with(['product', 'acknowledgedBy'])
                ->orderByDesc('triggered_at')
                ->limit(50)
                ->get()
            : collect();

        return [
            'alert_days' => $alertDays,
            'max_days' => $maxDays,
            'expired_products' => $expiredProducts,
            'expiring_products' => $expiringProducts,
            'active_alerts' => $activeAlerts,
            'recent_history' => $recentHistory,
            'expired_count' => $expiredProducts->count(),
            'expiring_count' => $expiringProducts->count(),
            'total_attention' => $expiredProducts->count() + $expiringProducts->count(),
        ];
    }
}
