<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Vaccination extends Model
{
    use HasFactory, BranchScoped;

    public const TYPE_VACCINE = 'vaccine';
    public const TYPE_DEWORMER = 'dewormer';
    public const TYPE_ANTIPARASITIC = 'antiparasitic';
    public const TYPE_MEDICATION = 'medication';

    public const VALID_RECORD_TYPES = [
        self::TYPE_VACCINE,
        self::TYPE_DEWORMER,
        self::TYPE_ANTIPARASITIC,
        self::TYPE_MEDICATION,
    ];

    public const STATUS_APPLIED = 'applied';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_CANCELLED = 'cancelled';

    public const FOLLOWUP_PENDING = 'pending';
    public const FOLLOWUP_COMPLETED = 'completed';
    public const FOLLOWUP_CANCELLED = 'cancelled';
    public const FOLLOWUP_NONE = 'none';

    public const PARASITE_SUBTYPES = [
        'intestinal' => 'Vermífugo Intestinal',
        'flea' => 'Pulga',
        'tick' => 'Carrapato',
        'heartworm' => 'Verme do Coração',
        'combination' => 'Combinado (Amplo Espectro)',
    ];

    protected $fillable = [
        'pet_id', 'record_type', 'parasite_subtype',
        'vaccine', 'active_ingredient', 'batch', 'date', 'scheduled_date', 'next_date',
        'lot', 'manufacturer', 'laboratory', 'dose', 'status',
        'schedule_group_id', 'sequence_number', 'sequence_total', 'interval_days',
        'completed_at', 'cancelled_at', 'cancellation_reason',
        'followup_status', 'completed_by_vaccination_id',
        'last_contact_at', 'last_contact_notes',
        'application_site', 'vet_id', 'medical_record_id',
        'product_id', 'notes', 'branch_id',
        'sisvetw_recno', 'sisvetw_ficha', 'sisvetw_cod_vac',
        'legacy_parasite_control_id',
    ];

    protected $casts = [
        'date' => 'date',
        'scheduled_date' => 'date',
        'next_date' => 'date',
        'last_contact_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'sequence_number' => 'integer',
        'sequence_total' => 'integer',
        'interval_days' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (Vaccination $vaccination) {
            if (empty($vaccination->record_type) && Schema::hasColumn('vaccinations', 'record_type')) {
                $vaccination->record_type = self::TYPE_VACCINE;
            }
            if (empty($vaccination->status)) {
                $vaccination->status = self::STATUS_APPLIED;
            }

            if ($vaccination->isDirty('laboratory')) {
                $vaccination->manufacturer = $vaccination->laboratory;
            } elseif ($vaccination->isDirty('manufacturer') && !$vaccination->isDirty('laboratory')) {
                $vaccination->laboratory = $vaccination->manufacturer;
            } elseif (empty($vaccination->laboratory) && !empty($vaccination->manufacturer)) {
                $vaccination->laboratory = $vaccination->manufacturer;
            } elseif (empty($vaccination->manufacturer) && !empty($vaccination->laboratory)) {
                $vaccination->manufacturer = $vaccination->laboratory;
            }

            if ($vaccination->isDirty('batch') && !$vaccination->isDirty('lot')) {
                $vaccination->lot = $vaccination->batch;
            } elseif ($vaccination->isDirty('lot') && !$vaccination->isDirty('batch')) {
                $vaccination->batch = $vaccination->lot;
            }

            // Sincroniza followup_status com status e datas previstas
            if ($vaccination->status === self::STATUS_CANCELLED) {
                $vaccination->followup_status = self::FOLLOWUP_CANCELLED;
            } elseif ($vaccination->status === self::STATUS_SCHEDULED) {
                if (empty($vaccination->followup_status) || $vaccination->followup_status === self::FOLLOWUP_NONE) {
                    $vaccination->followup_status = self::FOLLOWUP_PENDING;
                }
            } elseif (empty($vaccination->next_date)) {
                if (empty($vaccination->followup_status) || $vaccination->followup_status === self::FOLLOWUP_PENDING) {
                    $vaccination->followup_status = self::FOLLOWUP_NONE;
                }
            } else {
                if (empty($vaccination->followup_status) || $vaccination->followup_status === self::FOLLOWUP_NONE) {
                    $vaccination->followup_status = self::FOLLOWUP_PENDING;
                }
            }
        });

        static::created(function () {
            Cache::forget('vaccination_center_dashboard_stats');
        });

        static::updated(function (Vaccination $vaccination) {
            Cache::forget('vaccination_center_dashboard_stats');

            if ($vaccination->wasChanged('next_date') || $vaccination->wasChanged('scheduled_date')) {
                $vaccination->reminders()
                    ->whereIn('status', [VaccinationReminder::STATUS_PREPARED, VaccinationReminder::STATUS_PENDING])
                    ->update([
                        'status' => VaccinationReminder::STATUS_CANCELLED,
                        'cancelled_at' => now(),
                        'cancelled_reason' => 'Data prevista da próxima aplicação alterada',
                    ]);
            }

            $becameTerminalFollowup = $vaccination->wasChanged('followup_status')
                && in_array($vaccination->followup_status, [self::FOLLOWUP_COMPLETED, self::FOLLOWUP_CANCELLED], true);
            $becameCancelled = $vaccination->wasChanged('status') && $vaccination->status === self::STATUS_CANCELLED;

            if ($becameTerminalFollowup || $becameCancelled) {
                $reason = ($vaccination->followup_status === self::FOLLOWUP_COMPLETED && !$becameCancelled)
                    ? 'Aplicação registrada como realizada'
                    : 'Aplicação pendente cancelada';

                $vaccination->reminders()
                    ->whereIn('status', [
                        VaccinationReminder::STATUS_PREPARED,
                        VaccinationReminder::STATUS_PENDING,
                        VaccinationReminder::STATUS_FAILED,
                    ])
                    ->update([
                        'status' => VaccinationReminder::STATUS_CANCELLED,
                        'cancelled_at' => now(),
                        'cancelled_reason' => $reason,
                    ]);
            }
        });

        static::deleted(function () {
            Cache::forget('vaccination_center_dashboard_stats');
        });
    }

    public function getLaboratoryAttribute($value): ?string
    {
        if ($value !== null && $value !== '') {
            return $value;
        }
        return $this->attributes['manufacturer'] ?? null;
    }

    public function getRecordTypeLabelAttribute(): string
    {
        return match ($this->record_type ?? self::TYPE_VACCINE) {
            self::TYPE_DEWORMER => 'Vermífugo',
            self::TYPE_ANTIPARASITIC => 'Antiparasitário',
            self::TYPE_MEDICATION => 'Medicamento / Aplicação',
            default => 'Vacina',
        };
    }

    public function getRecordTypeBadgeAttribute(): string
    {
        return match ($this->record_type ?? self::TYPE_VACCINE) {
            self::TYPE_DEWORMER => 'info',
            self::TYPE_ANTIPARASITIC => 'warning',
            self::TYPE_MEDICATION => 'purple',
            default => 'primary',
        };
    }

    public function getParasiteSubtypeLabelAttribute(): ?string
    {
        if (empty($this->parasite_subtype)) {
            return null;
        }
        return self::PARASITE_SUBTYPES[$this->parasite_subtype] ?? ucfirst((string) $this->parasite_subtype);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status ?? self::STATUS_APPLIED) {
            self::STATUS_SCHEDULED => 'Planejada',
            self::STATUS_CANCELLED => 'Cancelada',
            default => 'Realizada',
        };
    }

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status ?? self::STATUS_APPLIED) {
            self::STATUS_SCHEDULED => 'info',
            self::STATUS_CANCELLED => 'secondary',
            default => 'success',
        };
    }

    public function getIsVaccineAttribute(): bool
    {
        return ($this->record_type ?? self::TYPE_VACCINE) === self::TYPE_VACCINE;
    }

    public function getIsScheduledAttribute(): bool
    {
        return ($this->status ?? self::STATUS_APPLIED) === self::STATUS_SCHEDULED;
    }

    public function getIsCancelledAttribute(): bool
    {
        return ($this->status ?? self::STATUS_APPLIED) === self::STATUS_CANCELLED;
    }

    public function getEffectiveDueDateAttribute()
    {
        if ($this->is_scheduled && $this->scheduled_date) {
            return $this->scheduled_date;
        }
        return $this->next_date;
    }

    public function getIsOverdueAttribute(): bool
    {
        if ($this->is_cancelled || $this->followup_status === self::FOLLOWUP_COMPLETED) {
            return false;
        }
        $today = now()->startOfDay();
        if ($this->is_scheduled && $this->scheduled_date) {
            return $this->scheduled_date->copy()->startOfDay()->lt($today);
        }
        if ($this->next_date && $this->followup_status === self::FOLLOWUP_PENDING) {
            return $this->next_date->copy()->startOfDay()->lt($today);
        }
        return false;
    }

    public function getClassificationAttribute(): string
    {
        if ($this->status === self::STATUS_CANCELLED || $this->followup_status === self::FOLLOWUP_CANCELLED) {
            return 'cancelled';
        }
        if ($this->followup_status === self::FOLLOWUP_COMPLETED) {
            return 'completed';
        }

        $due = $this->effective_due_date;
        if (!$due || $this->followup_status === self::FOLLOWUP_NONE) {
            return 'none';
        }

        $today = now()->startOfDay();
        $next = $due->copy()->startOfDay();

        if ($next->equalTo($today)) {
            return 'due_today';
        }
        if ($next->lt($today)) {
            return 'overdue';
        }
        if ($next->lte($today->copy()->addDays(7))) {
            return 'next_7_days';
        }
        if ($next->lte($today->copy()->addDays(30))) {
            return 'next_30_days';
        }

        return 'scheduled';
    }

    public function getClassificationLabelAttribute(): string
    {
        return match ($this->classification) {
            'due_today' => 'Vence Hoje',
            'overdue' => 'Em Atraso',
            'next_7_days' => 'Próximos 7 dias',
            'next_30_days' => 'Próximos 30 dias',
            'completed' => 'Concluída',
            'cancelled' => 'Cancelada',
            'scheduled' => 'Programada',
            default => 'Sem próxima dose',
        };
    }

    public function getClassificationBadgeAttribute(): string
    {
        return match ($this->classification) {
            'due_today' => 'warning',
            'overdue' => 'danger',
            'next_7_days' => 'info',
            'next_30_days' => 'primary',
            'completed' => 'success',
            'cancelled' => 'secondary',
            default => 'light',
        };
    }

    public function scopeOnlyVaccines($query)
    {
        if (Schema::hasColumn('vaccinations', 'record_type')) {
            return $query->where('record_type', self::TYPE_VACCINE);
        }
        return $query;
    }

    public function scopeByRecordType($query, string $type)
    {
        if (Schema::hasColumn('vaccinations', 'record_type') && in_array($type, self::VALID_RECORD_TYPES, true)) {
            return $query->where('record_type', $type);
        }
        return $query;
    }

    public function scopeApplied($query)
    {
        return $query->where('status', self::STATUS_APPLIED);
    }

    public function scopeScheduled($query)
    {
        return $query->where('status', self::STATUS_SCHEDULED);
    }

    public function scopeCancelled($query)
    {
        return $query->where('status', self::STATUS_CANCELLED);
    }

    public function scopeOverduePreventive($query)
    {
        $todayStr = now()->toDateString();
        $hasScheduledCol = Schema::hasColumn('vaccinations', 'scheduled_date');

        return $query->where('status', '!=', self::STATUS_CANCELLED)
            ->where(function ($q) use ($todayStr, $hasScheduledCol) {
                if ($hasScheduledCol) {
                    $q->where(function ($sub) use ($todayStr) {
                        $sub->where('status', self::STATUS_SCHEDULED)
                            ->whereNotNull('scheduled_date')
                            ->whereDate('scheduled_date', '<', $todayStr);
                    })->orWhere(function ($sub) use ($todayStr) {
                        $sub->where('status', self::STATUS_APPLIED)
                            ->where('followup_status', self::FOLLOWUP_PENDING)
                            ->whereNotNull('next_date')
                            ->whereDate('next_date', '<', $todayStr);
                    });
                } else {
                    $q->where('followup_status', self::FOLLOWUP_PENDING)
                        ->whereNotNull('next_date')
                        ->whereDate('next_date', '<', $todayStr);
                }
            });
    }

    public function scopeOpenPending($query)
    {
        $hasScheduledCol = Schema::hasColumn('vaccinations', 'scheduled_date');

        return $query->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', self::STATUS_CANCELLED);
            })
            ->where('followup_status', self::FOLLOWUP_PENDING)
            ->where(function ($q) use ($hasScheduledCol) {
                if ($hasScheduledCol) {
                    $q->where(function ($sub) {
                        $sub->where('status', self::STATUS_SCHEDULED)
                            ->whereNotNull('scheduled_date');
                    })->orWhere(function ($sub) {
                        $sub->where(function ($ns) {
                                $ns->whereNull('status')->orWhere('status', '!=', self::STATUS_SCHEDULED);
                            })
                            ->whereNotNull('next_date');
                    });
                } else {
                    $q->whereNotNull('next_date');
                }
            })
            ->whereHas('pet', fn ($q) => $q->where('is_active', true));
    }

    /**
     * Filtra pela data efetiva de vencimento:
     * - Para doses planejadas (status = scheduled): usa scheduled_date (inclusive na última dose da série!)
     * - Para registros já aplicados (status = applied ou NULL legado): usa next_date
     */
    public function scopeWhereEffectiveDueDate($query, string $operator, string $date)
    {
        $hasScheduledCol = Schema::hasColumn('vaccinations', 'scheduled_date');
        if (!$hasScheduledCol) {
            return $query->whereDate('next_date', $operator, $date);
        }

        return $query->where(function ($q) use ($operator, $date) {
            $q->where(function ($sub) use ($operator, $date) {
                $sub->where('status', self::STATUS_SCHEDULED)
                    ->whereNotNull('scheduled_date')
                    ->whereDate('scheduled_date', $operator, $date);
            })->orWhere(function ($sub) use ($operator, $date) {
                $sub->where(function ($ns) {
                        $ns->whereNull('status')->orWhere('status', '!=', self::STATUS_SCHEDULED);
                    })
                    ->whereNotNull('next_date')
                    ->whereDate('next_date', $operator, $date);
            });
        });
    }

    public function seriesItems()
    {
        if (empty($this->schedule_group_id) || !Schema::hasColumn('vaccinations', 'schedule_group_id')) {
            return collect([$this]);
        }

        return static::where('schedule_group_id', $this->schedule_group_id)
            ->orderBy('sequence_number')
            ->orderBy('scheduled_date')
            ->orderBy('date')
            ->get();
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function vet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vet_id');
    }

    public function veterinarian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vet_id');
    }

    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(VaccinationReminder::class);
    }

    public function completedByVaccination(): BelongsTo
    {
        return $this->belongsTo(Vaccination::class, 'completed_by_vaccination_id');
    }
}
