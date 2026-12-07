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

    protected static function booted(): void
    {
        static::deleting(function (Pet $pet) {
            $pet->tutors()->detach();
        });
    }

    protected $fillable = [
        'name', 'species', 'breed', 'breed_default_id', 'gender', 'is_neutered', 'is_aggressive',
        'birth_date', 'weight', 'color', 'microchip_number', 'microchip_date', 'rg_number', 'rg_issuer',
        'coat', 'size', 'is_active', 'notes', 'pathologies', 'surgical_history', 'photo', 'created_at_branch_id',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'microchip_date' => 'date',
        'weight' => 'decimal:2',
        'is_active' => 'boolean',
        'is_neutered' => 'boolean',
        'is_aggressive' => 'boolean',
    ];

    public function tutors(): BelongsToMany
    {
        return $this->belongsToMany(Tutor::class, 'pet_tutor')
            ->withPivot('is_primary', 'relationship');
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
