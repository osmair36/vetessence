<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Support\SchemaCache as Schema;
use Illuminate\Database\Eloquent\SoftDeletes;

class ParasiteControl extends Model
{
    use HasFactory, BranchScoped, SoftDeletes;

    public const STATUS_APPLIED = 'applied';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'pet_id', 'product_id', 'product_name', 'active_ingredient', 'type',
        'application_date', 'scheduled_date', 'next_due_date', 'dose', 'batch',
        'vet_id', 'medical_record_id', 'notes', 'branch_id',
        'status', 'schedule_group_id', 'sequence_number', 'sequence_total',
        'interval_days', 'completed_at', 'cancelled_at', 'cancellation_reason',
    ];

    protected $casts = [
        'application_date' => 'date',
        'scheduled_date' => 'date',
        'next_due_date' => 'date',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function scopeOverdue($query)
    {
        if (Schema::hasColumn('parasite_controls', 'status')) {
            return $query->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->where('status', self::STATUS_SCHEDULED)
                        ->whereNotNull('scheduled_date')
                        ->whereDate('scheduled_date', '<', today());
                })->orWhere(function ($sub) {
                    $sub->where('status', self::STATUS_APPLIED)
                        ->whereNotNull('next_due_date')
                        ->whereDate('next_due_date', '<', today());
                });
            });
        }

        return $query->where('next_due_date', '<', now());
    }

    public function scopeApplied($query)
    {
        if (Schema::hasColumn('parasite_controls', 'status')) {
            return $query->where('status', self::STATUS_APPLIED);
        }
        return $query;
    }

    public function scopeScheduled($query)
    {
        if (Schema::hasColumn('parasite_controls', 'status')) {
            return $query->where('status', self::STATUS_SCHEDULED);
        }
        return $query->whereRaw('1 = 0');
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status ?? self::STATUS_APPLIED) {
            self::STATUS_SCHEDULED => 'Planejada',
            self::STATUS_CANCELLED => 'Cancelada',
            default => 'Realizada',
        };
    }

    public function getIsScheduledAttribute(): bool
    {
        return ($this->status ?? self::STATUS_APPLIED) === self::STATUS_SCHEDULED;
    }

    public function getIsCancelledAttribute(): bool
    {
        return ($this->status ?? self::STATUS_APPLIED) === self::STATUS_CANCELLED;
    }

    public function seriesItems()
    {
        if (empty($this->schedule_group_id) || !Schema::hasColumn('parasite_controls', 'schedule_group_id')) {
            return collect([$this]);
        }

        return static::where('schedule_group_id', $this->schedule_group_id)
            ->orderBy('sequence_number')
            ->orderBy('scheduled_date')
            ->orderBy('application_date')
            ->get();
    }

    public function pet(): BelongsTo { return $this->belongsTo(Pet::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function vet(): BelongsTo { return $this->belongsTo(User::class, 'vet_id'); }
    public function medicalRecord(): BelongsTo { return $this->belongsTo(MedicalRecord::class); }
}
