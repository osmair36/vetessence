<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use App\Traits\HasPhoto;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pet extends Model
{
    use HasFactory, HasPhoto;

    public const INACTIVATION_REASONS = [
        'falecimento' => 'Falecimento / Óbito',
        'transferencia' => 'Transferência / Mudança',
        'doacao' => 'Doação / Novo Tutor',
        'outro' => 'Outro motivo',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Pet $pet) {
            $pet->tutors()->detach();
        });

        static::updated(function (Pet $pet) {
            $becameInactive = $pet->wasChanged('is_active') && !$pet->is_active;
            $notificationsMuted = $pet->wasChanged('notifications_disabled') && $pet->notifications_disabled;

            if ($becameInactive || $notificationsMuted) {
                $pet->cancelOpenNotifications(
                    $becameInactive
                        ? 'Ficha do animal inativada (' . ($pet->inactivation_reason_label ?: 'baixa') . ')'
                        : 'Notificações desativadas para este animal'
                );
            }

            if ($pet->wasChanged('is_active') || $pet->wasChanged('notifications_disabled')) {
                \Illuminate\Support\Facades\Cache::forget('vaccination_center_dashboard_stats');
            }
        });
    }

    public const PORTAL_REVIEW_APPROVED = 'approved';
    public const PORTAL_REVIEW_PENDING = 'pending_review';

    protected $fillable = [
        'name', 'species', 'breed', 'breed_default_id', 'gender', 'is_neutered', 'is_aggressive',
        'birth_date', 'weight', 'color', 'microchip_number', 'microchip_date', 'rg_number', 'rg_issuer',
        'coat', 'size', 'is_active', 'notifications_disabled', 'inactivated_at', 'inactivation_reason',
        'inactivation_notes', 'notes', 'portal_notes', 'pathologies', 'surgical_history',
        'photo', 'created_at_branch_id',
        'created_via_portal', 'portal_review_status', 'portal_reviewed_by', 'portal_reviewed_at',
        'deactivated_by_tutor_at',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'microchip_date' => 'date',
        'weight' => 'decimal:3',
        'is_active' => 'boolean',
        'notifications_disabled' => 'boolean',
        'inactivated_at' => 'datetime',
        'is_neutered' => 'boolean',
        'is_aggressive' => 'boolean',
        'created_via_portal' => 'boolean',
        'portal_reviewed_at' => 'datetime',
        'deactivated_by_tutor_at' => 'datetime',
    ];

    public function tutors(): BelongsToMany
    {
        return $this->belongsToMany(Tutor::class, 'pet_tutor')
            ->withPivot('is_primary', 'relationship', 'can_edit');
    }

    public function tutor(): BelongsToMany
    {
        return $this->tutors();
    }

    public function getTutorAttribute(): ?Tutor
    {
        return $this->tutors->first();
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function medicalRecords(): HasMany
    {
        return $this->hasMany(MedicalRecord::class);
    }

    public function vaccinations(): HasMany
    {
        return $this->hasMany(Vaccination::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(VaccinationReminder::class)->orderByDesc('id');
    }

    public function birthdayReminders(): HasMany
    {
        return $this->hasMany(VaccinationReminder::class)
            ->where('category', VaccinationReminder::CATEGORY_BIRTHDAY)
            ->orderByDesc('id');
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }

    public function surgeries(): HasMany
    {
        return $this->hasMany(Surgery::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function convenioPets(): HasMany
    {
        return $this->hasMany(ConvenioPet::class);
    }

    public function breedRelation(): BelongsTo
    {
        return $this->belongsTo(BreedDefault::class, 'breed_default_id');
    }

    public function createdAtBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'created_at_branch_id');
    }

    public function weightRecords(): HasMany
    {
        return $this->hasMany(WeightRecord::class);
    }

    public function latestWeightRecord(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(WeightRecord::class)->ofMany(['measurement_date' => 'max', 'id' => 'max']);
    }

    public function parasiteControls(): HasMany
    {
        return $this->hasMany(ParasiteControl::class);
    }

    public function laboratoryOrders(): HasMany
    {
        return $this->hasMany(LaboratoryOrder::class);
    }

    public function imagingExams(): HasMany
    {
        return $this->hasMany(ImagingExam::class);
    }

    public function examResults(): HasMany
    {
        return $this->hasMany(PetExamResult::class);
    }

    public function examAttachments(): HasMany
    {
        return $this->hasMany(PetExamAttachment::class);
    }

    public function hospitalizations(): HasMany
    {
        return $this->hasMany(Hospitalization::class);
    }

    public function healthCertificates(): HasMany
    {
        return $this->hasMany(HealthCertificate::class);
    }

    public function deathRecords(): HasMany
    {
        return $this->hasMany(PetDeathRecord::class);
    }

    public function scopeNotifiable($query)
    {
        $query->where('is_active', true);

        if (\App\Support\SchemaCache::hasColumn('pets', 'notifications_disabled')) {
            $query->where(function ($q) {
                $q->where('notifications_disabled', false)->orWhereNull('notifications_disabled');
            });
        }

        return $query;
    }

    public function canReceiveNotifications(): bool
    {
        return (bool) $this->is_active && !(bool) ($this->notifications_disabled ?? false);
    }

    public function getInactivationReasonLabelAttribute(): ?string
    {
        if (empty($this->inactivation_reason)) {
            return null;
        }

        return self::INACTIVATION_REASONS[$this->inactivation_reason] ?? ucfirst((string) $this->inactivation_reason);
    }

    public function getFormattedWeightAttribute(): ?string
    {
        if ($this->weight === null || $this->weight === '') {
            return null;
        }

        return number_format((float) $this->weight, 3, ',', '.') . ' kg';
    }

    public function cancelOpenNotifications(string $reason = 'Ficha do animal inativada'): int
    {
        if (!\App\Support\SchemaCache::hasTable('vaccination_reminders')) {
            return 0;
        }

        return VaccinationReminder::where('pet_id', $this->id)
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

    public function deactivate(string $reason = 'falecimento', ?string $notes = null, bool $disableNotifications = true): void
    {
        $payload = ['is_active' => false];

        if (\App\Support\SchemaCache::hasColumn('pets', 'notifications_disabled')) {
            $payload['notifications_disabled'] = $disableNotifications;
        }
        if (\App\Support\SchemaCache::hasColumn('pets', 'inactivated_at')) {
            $payload['inactivated_at'] = now();
        }
        if (\App\Support\SchemaCache::hasColumn('pets', 'inactivation_reason')) {
            $payload['inactivation_reason'] = $reason;
        }
        if (\App\Support\SchemaCache::hasColumn('pets', 'inactivation_notes')) {
            $payload['inactivation_notes'] = $notes;
        }

        $this->update($payload);
        $this->cancelOpenNotifications('Ficha do animal inativada (' . ($this->inactivation_reason_label ?: $reason) . ')');
        \Illuminate\Support\Facades\Cache::forget('vaccination_center_dashboard_stats');
    }

    public function reactivate(): void
    {
        $payload = ['is_active' => true];

        if (\App\Support\SchemaCache::hasColumn('pets', 'notifications_disabled')) {
            $payload['notifications_disabled'] = false;
        }
        if (\App\Support\SchemaCache::hasColumn('pets', 'inactivated_at')) {
            $payload['inactivated_at'] = null;
        }
        if (\App\Support\SchemaCache::hasColumn('pets', 'inactivation_reason')) {
            $payload['inactivation_reason'] = null;
        }
        if (\App\Support\SchemaCache::hasColumn('pets', 'inactivation_notes')) {
            $payload['inactivation_notes'] = null;
        }

        $this->update($payload);
        \Illuminate\Support\Facades\Cache::forget('vaccination_center_dashboard_stats');
    }

    public function portalReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'portal_reviewed_by');
    }

    public function isPendingPortalReview(): bool
    {
        return ($this->portal_review_status ?? self::PORTAL_REVIEW_APPROVED) === self::PORTAL_REVIEW_PENDING;
    }

    public function getLatestWeightAttribute(): ?float
    {
        if ($this->relationLoaded('latestWeightRecord')) {
            $latest = $this->getRelation('latestWeightRecord');
            if ($latest && $latest->weight !== null) {
                return (float) $latest->weight;
            }
        }

        if ($this->relationLoaded('weightRecords') && $this->weightRecords->isNotEmpty()) {
            $latest = $this->weightRecords->sortByDesc(fn ($r) => ($r->measurement_date?->format('Y-m-d') ?? '0000-00-00') . '-' . str_pad((string) $r->id, 10, '0', STR_PAD_LEFT))->first();
            if ($latest && $latest->weight !== null) {
                return (float) $latest->weight;
            }
        }

        return $this->weight !== null ? (float) $this->weight : null;
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (!$this->photo) {
            return null;
        }

        if (str_starts_with($this->photo, 'private:')) {
            if (\Illuminate\Support\Facades\Auth::guard('tutor')->check()) {
                return route('portal.pets.photo', $this->id);
            }
            if (\Illuminate\Support\Facades\Auth::guard('web')->check()) {
                return route('pets.photo', $this->id);
            }
            return null;
        }

        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($this->photo)) {
            return asset('storage/' . $this->photo);
        }

        return null;
    }

    public static function translateSpecies(?string $species): string
    {
        $raw = trim((string) ($species ?? ''));
        if ($raw === '') {
            return '-';
        }

        $key = mb_strtolower($raw);
        $map = [
            'canine' => 'Canino',
            'canino' => 'Canino',
            'canina' => 'Canino',
            'cao' => 'Canino',
            'cão' => 'Canino',
            'dog' => 'Canino',
            'feline' => 'Felino',
            'felino' => 'Felino',
            'felina' => 'Felino',
            'gato' => 'Felino',
            'cat' => 'Felino',
            'avian' => 'Ave',
            'bird' => 'Ave',
            'ave' => 'Ave',
            'aves' => 'Ave',
            'equine' => 'Equino',
            'equino' => 'Equino',
            'equina' => 'Equino',
            'bovine' => 'Bovino',
            'ovine' => 'Ovino',
            'caprine' => 'Caprino',
            'swine' => 'Suíno',
            'lagomorph' => 'Coelho',
            'rodent' => 'Roedor',
            'reptile' => 'Réptil',
            'amphibian' => 'Anfíbio',
            'fish' => 'Peixe',
            'exotic' => 'Exótico',
            'other' => 'Outro',
            'all' => 'Todas',
        ];

        if (isset($map[$key])) {
            return $map[$key];
        }

        $fromConfig = config('species.' . $key);
        if (is_string($fromConfig) && $fromConfig !== '') {
            return $fromConfig;
        }

        return ucfirst($raw);
    }

    public static function translateGender(?string $gender): string
    {
        $raw = trim((string) ($gender ?? ''));
        if ($raw === '') {
            return '-';
        }

        return match (mb_strtolower($raw)) {
            'male', 'macho', 'm' => 'Macho',
            'female', 'femea', 'fêmea', 'f' => 'Fêmea',
            default => ucfirst($raw),
        };
    }

    public function getSpeciesLabelAttribute(): string
    {
        return static::translateSpecies($this->species);
    }

    public function getGenderLabelAttribute(): string
    {
        return static::translateGender($this->gender);
    }

    public function getSizeLabelAttribute(): string
    {
        return match (mb_strtolower(trim((string) ($this->size ?? '')))) {
            'mini', 'toy' => 'Mini',
            'small', 'pequeno' => 'Pequeno',
            'medium', 'medio', 'médio' => 'Médio',
            'large', 'grande' => 'Grande',
            'giant', 'gigante' => 'Gigante',
            '' => '-',
            default => ucfirst((string) $this->size),
        };
    }

    public function getAgeMonthsAttribute(): int
    {
        if (!$this->birth_date) {
            return 0;
        }

        $birth = $this->birth_date->copy()->startOfDay();
        $today = now()->startOfDay();

        if ($birth->gt($today)) {
            return 0;
        }

        return (int) floor($birth->diffInMonths($today));
    }

    public function getAgeAttribute(): ?string
    {
        return $this->formatAge();
    }

    public function formatAge(?\Carbon\CarbonInterface $referenceDate = null): ?string
    {
        return static::formatAgeFromBirthDate($this->birth_date, $referenceDate);
    }

    public static function formatAgeFromBirthDate($birthDate, ?\Carbon\CarbonInterface $referenceDate = null): ?string
    {
        if (empty($birthDate)) {
            return null;
        }

        try {
            $birth = $birthDate instanceof \Carbon\CarbonInterface
                ? \Carbon\Carbon::instance($birthDate)->startOfDay()
                : \Carbon\Carbon::parse($birthDate)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }

        $today = $referenceDate
            ? \Carbon\Carbon::instance($referenceDate)->startOfDay()
            : now()->startOfDay();

        if ($birth->gt($today)) {
            return null;
        }

        $diff = $birth->diff($today);
        $years = (int) $diff->y;
        $months = (int) $diff->m;
        $days = (int) $diff->d;

        if ($years > 0 && $months > 0) {
            return sprintf(
                '%d %s e %d %s',
                $years,
                $years === 1 ? 'ano' : 'anos',
                $months,
                $months === 1 ? 'mês' : 'meses'
            );
        }

        if ($years > 0) {
            return sprintf('%d %s', $years, $years === 1 ? 'ano' : 'anos');
        }

        if ($months > 0) {
            return sprintf('%d %s', $months, $months === 1 ? 'mês' : 'meses');
        }

        if ($days > 0) {
            return sprintf('%d %s', $days, $days === 1 ? 'dia' : 'dias');
        }

        return 'Recém-nascido';
    }
}
