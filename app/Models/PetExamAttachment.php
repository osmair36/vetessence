<?php

namespace App\Models;

use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PetExamAttachment extends Model
{
    use HasFactory, BranchScoped, SoftDeletes;

    protected $fillable = [
        'pet_exam_result_id',
        'pet_id',
        'original_name',
        'stored_disk',
        'stored_path',
        'mime_type',
        'file_size',
        'sha256_hash',
        'description',
        'version',
        'is_current',
        'replaced_by_id',
        'replacement_reason',
        'uploaded_by',
        'archived_by',
        'archived_reason',
        'branch_id',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'version' => 'integer',
        'is_current' => 'boolean',
    ];

    public function examResult(): BelongsTo
    {
        return $this->belongsTo(PetExamResult::class, 'pet_exam_result_id')->withTrashed();
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_id')->withTrashed();
    }

    public function getFormattedSizeAttribute(): string
    {
        $bytes = (int) $this->file_size;
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, ',', '.') . ' KB';
        }
        return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
    }

    public function getVersionLabelAttribute(): string
    {
        return 'v' . max(1, (int) $this->version);
    }
}
