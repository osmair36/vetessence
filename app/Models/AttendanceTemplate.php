<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class AttendanceTemplate extends Model
{
    protected $fillable = [
        'name', 'specialty', 'appointment_type', 'species',
        'subjective_template', 'objective_template', 'assessment_template', 'plan_template',
        'bibliographic_source', 'editorial_status', 'version',
        'technical_responsible_id', 'reviewed_by', 'reviewed_at', 'approved_by', 'approved_at',
        'created_by', 'is_active',
    ];

    protected $casts = [
        'version' => 'integer',
        'reviewed_at' => 'datetime',
        'approved_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function technicalResponsible(): BelongsTo { return $this->belongsTo(User::class, 'technical_responsible_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function revisions(): MorphMany
    {
        return $this->morphMany(ClinicalContentRevision::class, 'revisable')->orderByDesc('version');
    }

    public function statusLabel(): string
    {
        return ClinicalLibraryEntry::STATUS_LABELS[$this->editorial_status] ?? ucfirst((string) $this->editorial_status);
    }

    public function scopeApproved($query)
    {
        return $query->where('editorial_status', ClinicalLibraryEntry::STATUS_APPROVED)->where('is_active', true);
    }
}
