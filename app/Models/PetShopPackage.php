<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PetShopPackage extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id', 'name', 'description', 'type', 'services',
        'total_price', 'original_price', 'validity_days', 'max_uses', 'is_active',
        'default_frequency',
    ];

    protected $casts = [
        'services' => 'array',
        'total_price' => 'decimal:2',
        'original_price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    /**
     * Retorna lista normalizada de serviços mesmo se registros antigos foram salvos com double JSON encode.
     *
     * @return array<int, array{service_id:int, name:string, qty:int}>
     */
    public function getNormalizedServicesAttribute(): array
    {
        $raw = $this->services;
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }

        $serviceIds = collect($raw)->pluck('service_id')->filter()->unique()->all();
        $namesMap = !empty($serviceIds)
            ? Service::whereIn('id', $serviceIds)->pluck('name', 'id')->all()
            : [];

        $result = [];
        foreach ($raw as $entry) {
            if (!is_array($entry) || empty($entry['service_id'])) {
                continue;
            }
            $sid = (int) $entry['service_id'];
            $result[] = [
                'service_id' => $sid,
                'name' => $entry['name'] ?? ($namesMap[$sid] ?? 'Serviço #' . $sid),
                'qty' => max(1, (int) ($entry['qty'] ?? 1)),
            ];
        }

        return $result;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(PetShopSubscription::class, 'package_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
