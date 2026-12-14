<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class OnlineAccessToken extends Model
{
    protected $fillable = [
        'token',
        'tutor_id',
        'pet_id',
        'branch_id',
        'source',
        'expires_at',
        'last_used_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    public static function generateForTutor(
        Tutor $tutor,
        ?Pet $pet = null,
        ?int $branchId = null,
        string $source = 'whatsapp',
        int $ttlDays = 7
    ): self {
        $resolvedBranchId = $branchId
            ?: $tutor->created_at_branch_id
            ?: Branch::where('is_active', true)->orderByDesc('is_main')->value('id');

        return static::create([
            'token' => bin2hex(random_bytes(32)),
            'tutor_id' => $tutor->id,
            'pet_id' => $pet?->id,
            'branch_id' => $resolvedBranchId,
            'source' => Str::limit($source, 40, ''),
            'expires_at' => now()->addDays(max(1, $ttlDays)),
        ]);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isValid(): bool
    {
        return !$this->isExpired() && $this->tutor()->exists();
    }

    public function markUsed(): void
    {
        $this->forceFill(['last_used_at' => now()])->save();
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
