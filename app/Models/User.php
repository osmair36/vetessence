<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    protected string $guard_name = 'web';

    protected $fillable = [
        'name', 'email', 'password', 'role_id', 'job_title', 'avatar', 'phone', 'is_active', 'can_login',
        'branch_id', 'department_id', 'position_id', 'hire_date', 'contract_type',
        'is_veterinarian',
        'crmv', 'specialties', 'emergency_contact', 'emergency_phone',
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'can_login' => 'boolean',
        'is_veterinarian' => 'boolean',
        'hire_date' => 'date',
        'specialties' => 'array',
    ];

    public function canAuthenticate(): bool
    {
        if (!$this->is_active) {
            return false;
        }

        if (array_key_exists('can_login', $this->attributes) && $this->attributes['can_login'] !== null) {
            return (bool) $this->attributes['can_login'];
        }

        return true;
    }

    public function getFormattedCrmvAttribute(): ?string
    {
        $raw = trim((string) ($this->crmv ?? ''));
        if ($raw === '' || $raw === '-') {
            return null;
        }

        if (preg_match('/^CRMV/i', $raw)) {
            return $raw;
        }

        return 'CRMV ' . $raw;
    }

    public function getDisplayJobTitleAttribute(): ?string
    {
        $title = trim((string) ($this->job_title ?? ''));
        if ($title !== '') {
            return $title;
        }

        if ($this->relationLoaded('position') && $this->position) {
            return $this->position->name;
        }

        return null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(['super-admin']);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function tutor(): HasOne
    {
        return $this->hasOne(Tutor::class);
    }

    public function pets()
    {
        return $this->tutor ? $this->tutor->pets() : Pet::whereRaw('1=0');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Indica se o usuário pertence a uma conta de demonstração (config/demo.php).
     * Usado para impedir alteração de senha em ambiente de demo.
     */
    public function isDemoAccount(): bool
    {
        if (!config('demo.enabled')) {
            return false;
        }

        $emails = array_column((array) config('demo.accounts', []), 'email');

        return in_array($this->email, $emails, true);
    }

    public function hasRole($roles): bool
    {
        if ($roles instanceof \Illuminate\Support\Collection) {
            $roles = $roles->pluck('name')->toArray();
        } elseif (is_string($roles)) {
            $roles = [$roles];
        } elseif ($roles instanceof \Spatie\Permission\Models\Role) {
            $roles = [$roles->name];
        }
        if ($this->role && in_array($this->role->slug, $roles)) {
            return true;
        }
        return !empty(array_intersect($roles, $this->getRoleNames()->toArray()));
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'vet_id');
    }

    public function medicalRecords(): HasMany
    {
        return $this->hasMany(MedicalRecord::class, 'vet_id');
    }

    public function createdAppointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'created_by');
    }

    public function commissionRates(): HasMany
    {
        return $this->hasMany(CommissionRate::class);
    }

    public function commissionLogs(): HasMany
    {
        return $this->hasMany(CommissionLog::class);
    }
}
