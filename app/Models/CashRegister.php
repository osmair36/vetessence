<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CashRegister extends Model
{
    use HasFactory, BranchScoped, Auditable;

    protected $fillable = [
        'branch_id',
        'name',
        'code',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function sessions(): HasMany
    {
        return $this->hasMany(CashSession::class);
    }

    public function openSession(): HasOne
    {
        return $this->hasOne(CashSession::class)->where('status', CashSession::STATUS_OPEN)->latestOfMany('opened_at');
    }
}
