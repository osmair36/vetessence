<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Appointment extends Model
{
    use HasFactory, BranchScoped, SoftDeletes;

    protected $fillable = [
        'pet_id', 'vet_id', 'groomer_id', 'date', 'time', 'duration', 'type',
        'status', 'reason', 'notes', 'room', 'resource_id', 'created_by',
        'is_recurring', 'recurrence_rule', 'recurrence_end_date', 'parent_appointment_id',
        'branch_id', 'pet_shop_subscription_id', 'package_session_number',
        'booked_via_portal', 'portal_confirmed_at', 'cancelled_by_tutor_at', 'cancellation_reason', 'rescheduled_at',
        'checked_in_at', 'started_at', 'completed_at', 'grooming_alert_read_at', 'grooming_alert_read_by',
        'is_fit_in', 'fit_in_reason',
        'slot_lock_key', 'resource_slot_lock_key',
    ];

    public static function buildSlotLockKey(?int $vetId, ?string $date, ?string $time): ?string
    {
        if (!$vetId || !$date || !$time) {
            return null;
        }

        $dateStr = substr(trim($date), 0, 10);
        $hhmm = substr(trim($time), 0, 5);
        if ($dateStr === '' || $hhmm === '') {
            return null;
        }

        return "vet:{$vetId}:{$dateStr}:{$hhmm}";
    }

    public static function buildProfessionalSlotLockKey(?int $vetId, ?int $groomerId, ?string $date, ?string $time): ?string
    {
        if ($vetId) {
            return self::buildSlotLockKey($vetId, $date, $time);
        }
        if (!$groomerId || !$date || !$time) {
            return null;
        }

        $dateStr = substr(trim($date), 0, 10);
        $hhmm = substr(trim($time), 0, 5);
        if ($dateStr === '' || $hhmm === '') {
            return null;
        }

        return "groomer:{$groomerId}:{$dateStr}:{$hhmm}";
    }

    public static function buildResourceSlotLockKey(?int $resourceId, ?string $date, ?string $time): ?string
    {
        if (!$resourceId || !$date || !$time) {
            return null;
        }

        $dateStr = substr(trim($date), 0, 10);
        $hhmm = substr(trim($time), 0, 5);
        if ($dateStr === '' || $hhmm === '') {
            return null;
        }

        return "res:{$resourceId}:{$dateStr}:{$hhmm}";
    }


    protected $casts = [
        'date' => 'date',
        'time' => 'datetime:H:i',
        'is_recurring' => 'boolean',
        'recurrence_end_date' => 'date',
        'booked_via_portal' => 'boolean',
        'portal_confirmed_at' => 'datetime',
        'cancelled_by_tutor_at' => 'datetime',
        'rescheduled_at' => 'datetime',
        'checked_in_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'grooming_alert_read_at' => 'datetime',
        'is_fit_in' => 'boolean',
    ];

    public function scopeUnreadGroomingAlerts($query)
    {
        return $query->where('type', 'grooming')
            ->whereDate('date', '>=', today()->toDateString())
            ->whereNotIn('status', ['cancelled', 'delivered'])
            ->whereNull('grooming_alert_read_at')
            ->orderBy('date')
            ->orderBy('time');
    }

    public function getScheduledAtAttribute(): ?\Carbon\Carbon
    {
        if (!$this->date) {
            return null;
        }

        $timeStr = $this->time instanceof \Carbon\CarbonInterface
            ? $this->time->format('H:i')
            : substr((string) ($this->time ?? '00:00'), 0, 5);

        return \Carbon\Carbon::parse($this->date->format('Y-m-d') . ' ' . $timeStr);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'scheduled' => 'Agendado',
            'confirmed' => 'Confirmado',
            'checked_in', 'waiting' => 'Aguardando atendimento',
            'in_progress' => 'Em Andamento',
            'completed' => 'Concluído',
            'cancelled' => 'Cancelado',
            'no_show' => 'Não Compareceu',
            default => ucfirst((string) $this->status),
        };
    }

    public function getTypeLabelAttribute(): string
    {
        $map = (array) config('portal.appointments.allowed_types', []);

        return $map[$this->type] ?? match ($this->type) {
            'consulta' => 'Consulta Veterinária',
            'retorno' => 'Retorno',
            'vacinacao' => 'Vacinação / Preventivo',
            'avaliacao' => 'Avaliação Geral',
            'cirurgia' => 'Cirurgia',
            'banho_tosa', 'grooming' => 'Banho e Tosa',
            'vacina' => 'Vacina',
            'exame' => 'Exame',
            'emergencia' => 'Emergência',
            default => ucfirst((string) ($this->type ?? 'Consulta')),
        };
    }

    public function canBeConfirmedByTutor(): bool
    {
        if ($this->status !== 'scheduled') {
            return false;
        }
        $at = $this->scheduled_at;

        return $at !== null && $at->isFuture();
    }

    public function canBeModifiedByTutor(): bool
    {
        if (!in_array($this->status, ['scheduled', 'confirmed'], true)) {
            return false;
        }
        $at = $this->scheduled_at;
        if (!$at) {
            return false;
        }

        $minHours = max(0, (int) config('portal.appointments.min_cancel_hours', 4));

        return now()->diffInMinutes($at, false) >= ($minHours * 60);
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function vet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vet_id');
    }

    public function groomer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'groomer_id');
    }

    public function resource(): BelongsTo
    {
        return $this->belongsTo(ClinicResource::class, 'resource_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function services(): HasMany
    {
        return $this->hasMany(AppointmentService::class);
    }

    public function medicalRecord(): HasOne
    {
        return $this->hasOne(MedicalRecord::class);
    }

    public function exam(): HasOne
    {
        return $this->hasOne(Exam::class);
    }

    public function invoices(): BelongsToMany
    {
        return $this->belongsToMany(Invoice::class, 'appointment_invoice')
            ->withTimestamps();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'parent_appointment_id');
    }

    public function hasPaidInvoice(): bool
    {
        return $this->invoices()->where('status', 'paid')->exists();
    }

    public function children(): HasMany
    {
        return $this->hasMany(Appointment::class, 'parent_appointment_id');
    }

    public function petShopSubscription(): BelongsTo
    {
        return $this->belongsTo(PetShopSubscription::class, 'pet_shop_subscription_id');
    }

    public function petShopConsumption(): HasOne
    {
        return $this->hasOne(PetShopConsumption::class, 'appointment_id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(VaccinationReminder::class, 'appointment_id');
    }

    public function getTotalAttribute(): float
    {
        return $this->services->sum(function ($service) {
            return ($service->price * $service->quantity) - $service->discount;
        });
    }
}
