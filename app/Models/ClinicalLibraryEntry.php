<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ClinicalLibraryEntry extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_OUTDATED = 'outdated';
    public const STATUS_ARCHIVED = 'archived';

    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Rascunho',
        self::STATUS_IN_REVIEW => 'Em Revisão Técnica',
        self::STATUS_APPROVED => 'Aprovado (RT/CRMV)',
        self::STATUS_OUTDATED => 'Desatualizado',
        self::STATUS_ARCHIVED => 'Arquivado',
    ];

    protected $fillable = [
        'title', 'slug', 'species', 'specialty', 'pathology_category',
        'clinical_signs', 'suggested_exams', 'protocols', 'treatment_guidelines', 'tutor_guidance',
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
        return self::STATUS_LABELS[$this->editorial_status] ?? ucfirst((string) $this->editorial_status);
    }

    public function scopeApproved($query)
    {
        return $query->where('editorial_status', self::STATUS_APPROVED)->where('is_active', true);
    }
}
