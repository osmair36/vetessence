<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResourceBlock extends Model
{
    protected $fillable = [
        'clinic_resource_id',
        'branch_id',
        'created_by',
        'start_at',
        'end_at',
        'reason',
        'notes',
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
    ];

    public function resource(): BelongsTo
    {
        return $this->belongsTo(ClinicResource::class, 'clinic_resource_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
