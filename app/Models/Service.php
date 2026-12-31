<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Service extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['category_id', 'name', 'description', 'price', 'duration', 'is_active', 'available_online', 'online_image', 'service_code', 'cnae', 'iss_aliquot', 'iss_municipio_ibge'];

    protected $casts = [
        'price' => 'decimal:2',
        'is_active' => 'boolean',
        'available_online' => 'boolean',
        'iss_aliquot' => 'decimal:2',
    ];

    public function scopeAvailableOnline($query)
    {
        return $query->where('is_active', true)->where('available_online', true);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function appointmentServices(): HasMany
    {
        return $this->hasMany(AppointmentService::class);
    }

    public function priceTiers(): HasMany
    {
        return $this->hasMany(ServicePriceTier::class);
    }
}
