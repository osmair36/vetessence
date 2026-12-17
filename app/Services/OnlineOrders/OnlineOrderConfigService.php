<?php

namespace App\Services\OnlineOrders;

use App\Models\Branch;
use App\Models\Setting;

class OnlineOrderConfigService
{
    public const KEY_PREFIX = 'online_orders.';

    protected ?array $memoizedAll = null;

    public function all(): array
    {
        if ($this->memoizedAll !== null) {
            return $this->memoizedAll;
        }

        $allBranchIds = Branch::where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $pickupBranches = $this->decodeIntArray(Setting::get(self::KEY_PREFIX . 'pickup_branch_ids'));
        $deliveryBranches = $this->decodeIntArray(Setting::get(self::KEY_PREFIX . 'delivery_branch_ids'));

        return $this->memoizedAll = [
            'pickup_enabled' => $this->boolSetting('pickup_enabled', true),
            'delivery_enabled' => $this->boolSetting('delivery_enabled', true),
            'delivery_fee' => max(0.0, (float) Setting::get(self::KEY_PREFIX . 'delivery_fee', 10.00)),
            'pickup_branch_ids' => $pickupBranches !== null ? $pickupBranches : $allBranchIds,
            'delivery_branch_ids' => $deliveryBranches !== null ? $deliveryBranches : $allBranchIds,
            'reservation_ttl_minutes' => max(5, min(180, (int) Setting::get(self::KEY_PREFIX . 'reservation_ttl_minutes', 30))),
            'business_hours_start' => $this->timeSetting('business_hours_start', '08:00'),
            'business_hours_end' => $this->timeSetting('business_hours_end', '18:00'),
            'slot_interval_minutes' => max(15, min(120, (int) Setting::get(self::KEY_PREFIX . 'slot_interval_minutes', 30))),
            'grooming_capacity' => max(1, min(10, (int) Setting::get(self::KEY_PREFIX . 'grooming_capacity', 1))),
            'notify_events' => $this->notifyEvents(),
        ];
    }

    public function save(array $data): void
    {
        $this->memoizedAll = null;
        Setting::set(self::KEY_PREFIX . 'pickup_enabled', !empty($data['pickup_enabled']) ? '1' : '0');
        Setting::set(self::KEY_PREFIX . 'delivery_enabled', !empty($data['delivery_enabled']) ? '1' : '0');
        Setting::set(self::KEY_PREFIX . 'delivery_fee', number_format(max(0, (float) ($data['delivery_fee'] ?? 0)), 2, '.', ''));

        $pickupIds = array_values(array_unique(array_map('intval', $data['pickup_branch_ids'] ?? [])));
        $deliveryIds = array_values(array_unique(array_map('intval', $data['delivery_branch_ids'] ?? [])));
        Setting::set(self::KEY_PREFIX . 'pickup_branch_ids', json_encode($pickupIds));
        Setting::set(self::KEY_PREFIX . 'delivery_branch_ids', json_encode($deliveryIds));

        $ttl = max(5, min(180, (int) ($data['reservation_ttl_minutes'] ?? 30)));
        Setting::set(self::KEY_PREFIX . 'reservation_ttl_minutes', (string) $ttl);

        Setting::set(self::KEY_PREFIX . 'business_hours_start', $this->sanitizeTime($data['business_hours_start'] ?? '08:00', '08:00'));
        Setting::set(self::KEY_PREFIX . 'business_hours_end', $this->sanitizeTime($data['business_hours_end'] ?? '18:00', '18:00'));
        Setting::set(self::KEY_PREFIX . 'slot_interval_minutes', (string) max(15, min(120, (int) ($data['slot_interval_minutes'] ?? 30))));
        Setting::set(self::KEY_PREFIX . 'grooming_capacity', (string) max(1, min(10, (int) ($data['grooming_capacity'] ?? 1))));

        if (isset($data['notify_events']) && is_array($data['notify_events'])) {
            $events = [];
            foreach (array_keys($this->defaultNotifyEvents()) as $eventKey) {
                $events[$eventKey] = !empty($data['notify_events'][$eventKey]);
            }
            Setting::set(self::KEY_PREFIX . 'notify_events', json_encode($events));
        }
    }

    public function isPickupEnabledForBranch(int $branchId): bool
    {
        $cfg = $this->all();

        return $cfg['pickup_enabled'] && in_array($branchId, $cfg['pickup_branch_ids'], true);
    }

    public function isDeliveryEnabledForBranch(int $branchId): bool
    {
        $cfg = $this->all();

        return $cfg['delivery_enabled'] && in_array($branchId, $cfg['delivery_branch_ids'], true);
    }

    public function getDeliveryFee(): float
    {
        return $this->all()['delivery_fee'];
    }

    public function getReservationTtlMinutes(): int
    {
        return $this->all()['reservation_ttl_minutes'];
    }

    public function isNotificationEnabled(string $eventKey): bool
    {
        $events = $this->notifyEvents();

        return (bool) ($events[$eventKey] ?? true);
    }

    public function defaultNotifyEvents(): array
    {
        return [
            'order_received' => true,
            'delivery_approved_pix' => true,
            'pix_confirmed' => true,
            'preparing' => true,
            'ready_for_pickup' => true,
            'out_for_delivery' => true,
            'completed' => true,
            'cancelled_or_expired' => true,
        ];
    }

    public function notifyEvents(): array
    {
        $defaults = $this->defaultNotifyEvents();
        $raw = Setting::get(self::KEY_PREFIX . 'notify_events');
        if (!$raw) {
            return $defaults;
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        $result = [];
        foreach ($defaults as $k => $v) {
            $result[$k] = array_key_exists($k, $decoded) ? (bool) $decoded[$k] : $v;
        }

        return $result;
    }

    private function boolSetting(string $key, bool $default): bool
    {
        $val = Setting::get(self::KEY_PREFIX . $key);
        if ($val === null) {
            return $default;
        }

        return in_array((string) $val, ['1', 'true', 'yes', 'on'], true);
    }

    private function timeSetting(string $key, string $default): string
    {
        return $this->sanitizeTime((string) Setting::get(self::KEY_PREFIX . $key, $default), $default);
    }

    private function sanitizeTime(string $value, string $fallback): string
    {
        return preg_match('/^\d{2}:\d{2}$/', $value) ? $value : $fallback;
    }

    private function decodeIntArray(mixed $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        return array_values(array_unique(array_map('intval', $decoded)));
    }
}
