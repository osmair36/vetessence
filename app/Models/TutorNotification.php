<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TutorNotification extends Model
{
    public const CATEGORY_APPOINTMENT = 'appointment';
    public const CATEGORY_VACCINATION = 'vaccination';
    public const CATEGORY_EXAM = 'exam';
    public const CATEGORY_ORDER = 'order';
    public const CATEGORY_DOCUMENT = 'document';
    public const CATEGORY_CLINIC = 'clinic';
    public const CATEGORY_ACCOUNT = 'account';

    public const CATEGORIES = [
        self::CATEGORY_APPOINTMENT => 'Agendamentos',
        self::CATEGORY_VACCINATION => 'Vacinas e Preventivos',
        self::CATEGORY_EXAM => 'Exames e Laudos',
        self::CATEGORY_ORDER => 'Pedidos e Pagamentos',
        self::CATEGORY_DOCUMENT => 'Documentos',
        self::CATEGORY_CLINIC => 'Avisos da Clínica',
        self::CATEGORY_ACCOUNT => 'Conta e Segurança',
    ];

    protected $fillable = [
        'tutor_id',
        'pet_id',
        'category',
        'title',
        'body',
        'action_url',
        'action_label',
        'channel_summary',
        'idempotency_key',
        'read_at',
        'metadata',
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    public function markAsRead(): void
    {
        if ($this->read_at === null) {
            $this->forceFill(['read_at' => now()])->save();
        }
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? 'Aviso';
    }

    public function getCategoryIconAttribute(): string
    {
        return match ($this->category) {
            self::CATEGORY_APPOINTMENT => 'fa-calendar-check',
            self::CATEGORY_VACCINATION => 'fa-syringe',
            self::CATEGORY_EXAM => 'fa-flask',
            self::CATEGORY_ORDER => 'fa-shopping-bag',
            self::CATEGORY_DOCUMENT => 'fa-file-medical',
            self::CATEGORY_ACCOUNT => 'fa-shield-alt',
            default => 'fa-bell',
        };
    }
}
