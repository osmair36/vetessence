<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Support\SchemaCache as Schema;
use App\Traits\ConsentLoggable;
use App\Traits\HasPhoto;

class Tutor extends Authenticatable
{
    use HasFactory, HasPhoto, Notifiable, ConsentLoggable;

    protected static function booted(): void
    {
        static::saving(function (Tutor $tutor) {
            if (Schema::hasColumn('tutors', 'phone_normalized')) {
                $tutor->phone_normalized = \App\Services\Notification\WhatsApp\WhatsAppPhoneNormalizer::normalize($tutor->phone);
            }
            if (Schema::hasColumn('tutors', 'phone_secondary_normalized')) {
                $tutor->phone_secondary_normalized = \App\Services\Notification\WhatsApp\WhatsAppPhoneNormalizer::normalize($tutor->phone_secondary);
            }
        });

        static::deleting(function (Tutor $tutor) {
            if ($tutor->pets()->exists()) {
                throw new \RuntimeException(
                    'Não é possível excluir o tutor "' . $tutor->name . '" pois possui ' .
                    $tutor->pets()->count() . ' pet(s) vinculado(s).'
                );
            }
        });
    }

    protected $fillable = [
        'name', 'birth_date', 'user_id', 'cpf', 'rg', 'phone', 'phone_secondary',
        'phone_normalized', 'phone_secondary_normalized', 'email',
        'zipcode', 'address', 'number', 'complement', 'neighborhood',
        'city', 'state', 'profession', 'photo', 'notes',
        'password', 'remember_token',
        'created_at_branch_id',
        'state_id', 'city_id',
        'notify_sms', 'notify_whatsapp', 'notify_email',
        'whatsapp_opt_in', 'whatsapp_opt_in_at', 'whatsapp_opt_out_at', 'whatsapp_opt_in_source',
        'portal_notify_appointments', 'portal_notify_vaccines', 'portal_notify_exams',
        'portal_notify_orders', 'portal_notify_marketing',
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected $appends = ['name'];

    protected $casts = [
        'birth_date' => 'date',
        'email_verified_at' => 'datetime',
        'notify_sms' => 'boolean',
        'notify_whatsapp' => 'boolean',
        'notify_email' => 'boolean',
        'whatsapp_opt_in' => 'boolean',
        'whatsapp_opt_in_at' => 'datetime',
        'whatsapp_opt_out_at' => 'datetime',
        'portal_notify_appointments' => 'boolean',
        'portal_notify_vaccines' => 'boolean',
        'portal_notify_exams' => 'boolean',
        'portal_notify_orders' => 'boolean',
        'portal_notify_marketing' => 'boolean',
    ];

    /**
     * Normaliza telefone brasileiro/internacional para o padrão da WhatsApp Cloud API (somente dígitos + DDI).
     */
    public function normalizedWhatsAppPhone(): ?string
    {
        return \App\Services\Notification\WhatsApp\WhatsAppPhoneNormalizer::normalizeFirst([
            $this->phone,
            $this->phone_secondary,
        ]);
    }

    public function hasValidWhatsAppPhone(): bool
    {
        return $this->normalizedWhatsAppPhone() !== null;
    }

    /**
     * Verifica consentimento explicito para envios automaticos pelo WhatsApp (LGPD).
     * Nao presume autorizacao apenas porque o telefone esta cadastrado.
     */
    public function canReceiveAutoWhatsApp(): bool
    {
        return $this->whatsapp_opt_in === true && $this->hasValidWhatsAppPhone();
    }

    public function getNameAttribute()
    {
        if ($this->user) {
            return $this->user->name;
        }
        if ($this->attributes['name'] ?? null) {
            return $this->attributes['name'];
        }
        return $this->email ?? 'Tutor';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pets(): BelongsToMany
    {
        return $this->belongsToMany(Pet::class, 'pet_tutor')
            ->withPivot('is_primary', 'relationship', 'can_edit');
    }

    public function primaryPets(): BelongsToMany
    {
        return $this->belongsToMany(Pet::class, 'pet_tutor')
            ->wherePivot('is_primary', true);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function convenioSubscriptions(): HasMany
    {
        return $this->hasMany(ConvenioSubscription::class);
    }

    public function activeConvenioSubscriptionForPet(Pet $pet): ?ConvenioSubscription
    {
        return $this->convenioSubscriptions()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', now());
            })
            ->whereHas('coveredPets', fn($q) => $q->where('pet_id', $pet->id))
            ->first();
    }

    public function createdAtBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'created_at_branch_id');
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function portalSessions(): HasMany
    {
        return $this->hasMany(TutorPortalSession::class);
    }

    public function loginCodes(): HasMany
    {
        return $this->hasMany(TutorLoginCode::class);
    }

    public function portalNotifications(): HasMany
    {
        return $this->hasMany(TutorNotification::class);
    }

    public function accountEntries(): HasMany
    {
        return $this->hasMany(TutorAccountEntry::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(TutorContact::class);
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    public function customerGroups(): BelongsToMany
    {
        return $this->belongsToMany(CustomerGroup::class, 'customer_group_tutor')
            ->withPivot(['assigned_by', 'assigned_at'])
            ->withTimestamps();
    }

    public function accountBalance(?int $branchId = null): float
    {
        $query = $this->accountEntries();
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return round((float) $query->sum('signed_amount'), 2);
    }
}
