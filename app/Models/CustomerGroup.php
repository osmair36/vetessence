<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CustomerGroup extends Model
{
    protected $fillable = [
        'branch_id',
        'name',
        'code',
        'description',
        'default_discount_percent',
        'is_active',
    ];

    protected $casts = [
        'default_discount_percent' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function tutors(): BelongsToMany
    {
        return $this->belongsToMany(Tutor::class, 'customer_group_tutor')
            ->withPivot(['assigned_by', 'assigned_at'])
            ->withTimestamps();
    }
}
