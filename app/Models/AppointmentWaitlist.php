<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentWaitlist extends Model
{
    public const STATUS_WAITING = 'waiting';
    public const STATUS_NOTIFIED = 'notified';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    public const PRIORITIES = [
        'urgent' => 'Urgente',
        'high' => 'Alta',
        'normal' => 'Normal',
        'low' => 'Baixa',
    ];

    public const PERIODS = [
        'any' => 'Qualquer período',
        'morning' => 'Manhã (08h–12h)',
        'afternoon' => 'Tarde (12h–18h)',
        'evening' => 'Noite (18h–21h)',
    ];

    protected $fillable = [
        'branch_id',
        'tutor_id',
        'pet_id',
        'preferred_vet_id',
        'preferred_resource_id',
        'appointment_type',
        'desired_date',
        'desired_period',
        'priority',
        'reason',
        'notes',
        'status',
        'notified_at',
        'converted_appointment_id',
        'created_by',
    ];

    protected $casts = [
        'desired_date' => 'date',
        'notified_at' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function preferredVet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'preferred_vet_id');
    }

    public function preferredResource(): BelongsTo
    {
        return $this->belongsTo(ClinicResource::class, 'preferred_resource_id');
    }

    public function convertedAppointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'converted_appointment_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority] ?? ucfirst((string) $this->priority);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_WAITING => 'Aguardando Vaga',
            self::STATUS_NOTIFIED => 'Tutor Notificado',
            self::STATUS_SCHEDULED => 'Agendado / Convertido',
            self::STATUS_CANCELLED => 'Cancelado',
            self::STATUS_EXPIRED => 'Expirado',
            default => ucfirst((string) $this->status),
        };
    }

    public function periodLabel(): string
    {
        return self::PERIODS[$this->desired_period] ?? 'Qualquer período';
    }
}
