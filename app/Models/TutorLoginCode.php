<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TutorLoginCode extends Model
{
    protected $fillable = ['tutor_id', 'phone_hash', 'code_hash', 'attempts', 'expires_at', 'consumed_at'];

    protected $casts = ['expires_at' => 'datetime', 'consumed_at' => 'datetime'];

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }
}
