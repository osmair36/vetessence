<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ClinicalContentRevision extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'revisable_type',
        'revisable_id',
        'version',
        'editorial_status',
        'change_summary',
        'bibliographic_source',
        'snapshot',
        'changed_by',
        'created_at',
    ];

    protected $casts = [
        'version' => 'integer',
        'snapshot' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException('Revisões de conteúdo clínico são imutáveis.');
        });
        static::deleting(function () {
            throw new \LogicException('Revisões de conteúdo clínico não podem ser excluídas.');
        });
    }

    public function revisable(): MorphTo
    {
        return $this->morphTo();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
