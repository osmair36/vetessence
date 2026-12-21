<?php

namespace App\Models;

use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PetExamResult extends Model
{
    use HasFactory, BranchScoped, SoftDeletes;

    public const ORIGIN_EXTERNAL = 'external';
    public const ORIGIN_INTERNAL = 'internal';

    public const CATEGORY_LABORATORY = 'laboratory';
    public const CATEGORY_IMAGING = 'imaging';
    public const CATEGORY_PATHOLOGY = 'pathology';
    public const CATEGORY_CARDIOLOGY = 'cardiology';
    public const CATEGORY_OTHER = 'other';

    public const CATEGORIES = [
        self::CATEGORY_LABORATORY => 'Laboratorial',
        self::CATEGORY_IMAGING => 'Imagem',
        self::CATEGORY_PATHOLOGY => 'Patologia / Citologia',
        self::CATEGORY_CARDIOLOGY => 'Cardiologia',
        self::CATEGORY_OTHER => 'Outro',
    ];

    protected $attributes = [
        'shared_with_tutor' => false,
    ];

    protected $fillable = [
        'pet_id',
        'examable_type',
        'examable_id',
        'origin',
        'exam_name',
        'category',
        'exam_date',
        'result_date',
        'laboratory_name',
        'requesting_vet_id',
        'notes',
        'shared_with_tutor',
        'shared_at',
        'shared_by',
        'created_by',
        'updated_by',
        'branch_id',
    ];

    protected $casts = [
        'exam_date' => 'date',
        'result_date' => 'date',
        'shared_with_tutor' => 'boolean',
        'shared_at' => 'datetime',
    ];

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function examable(): MorphTo
    {
        return $this->morphTo();
    }

    public function requestingVet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requesting_vet_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PetExamAttachment::class, 'pet_exam_result_id')
            ->orderByDesc('is_current')
            ->orderByDesc('version')
            ->orderByDesc('id');
    }

    public function currentAttachments(): HasMany
    {
        return $this->hasMany(PetExamAttachment::class, 'pet_exam_result_id')
            ->where('is_current', true)
            ->orderBy('id');
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    public function getCategoryBadgeAttribute(): string
    {
        return match ($this->category) {
            self::CATEGORY_LABORATORY => 'info',
            self::CATEGORY_IMAGING => 'primary',
            self::CATEGORY_PATHOLOGY => 'purple',
            self::CATEGORY_CARDIOLOGY => 'danger',
            default => 'secondary',
        };
    }

    public function getIsExternalAttribute(): bool
    {
        return ($this->origin ?? self::ORIGIN_EXTERNAL) === self::ORIGIN_EXTERNAL && empty($this->examable_type);
    }

    public function getOriginLabelAttribute(): string
    {
        if ($this->is_external) {
            return 'Externo';
        }
        return match ($this->examable_type) {
            LaboratoryOrder::class => 'Solicitação Lab.',
            ImagingExam::class => 'Exame Imagem',
            Exam::class => 'Exame Interno',
            default => 'Interno',
        };
    }

    public function getLinkedReferenceCodeAttribute(): ?string
    {
        if (!$this->examable_type || !$this->examable_id) {
            return null;
        }
        $linked = $this->examable;
        if (!$linked) {
            return null;
        }
        if ($linked instanceof LaboratoryOrder) {
            return $linked->order_number;
        }
        if ($linked instanceof ImagingExam) {
            return $linked->exam_number;
        }
        if ($linked instanceof Exam) {
            return 'EXM-' . str_pad((string) $linked->id, 4, '0', STR_PAD_LEFT);
        }
        return null;
    }

    public function getLinkedShowUrlAttribute(): ?string
    {
        if (!$this->examable_type || !$this->examable_id) {
            return null;
        }
        return match ($this->examable_type) {
            LaboratoryOrder::class => route('laboratory-orders.show', [$this->examable_id, 'return_to' => 'pet']),
            ImagingExam::class => route('imaging-exams.show', $this->examable_id),
            Exam::class => route('exams.show', $this->examable_id),
            default => null,
        };
    }
}
