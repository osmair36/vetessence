<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TutorPortalSession extends Model
{
    protected $fillable = ['tutor_id', 'token_hash', 'expires_at', 'last_used_at', 'revoked_at'];

    protected $casts = ['expires_at' => 'datetime', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }
}
