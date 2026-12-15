<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortalCartItem extends Model
{
    protected $fillable = [
        'tutor_id',
        'item_type',
        'product_id',
        'service_id',
        'pet_id',
        'quantity',
        'pricing_mode',
        'scheduled_date',
        'scheduled_time',
        'professional_id',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'scheduled_date' => 'date',
    ];

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'professional_id');
    }
}
