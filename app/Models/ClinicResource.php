<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClinicResource extends Model
{
    public const TYPES = [
        'consultorio' => 'Consultório',
        'surgery_center' => 'Centro Cirúrgico',
        'room' => 'Sala de Atendimento / Procedimento',
        'equipment' => 'Equipamento Compartilhado',
        'grooming_table' => 'Mesa / Box Banho & Tosa',
        'kennel' => 'Canil / Gatil / Internação',
        'other' => 'Outro Recurso',
    ];

    protected $fillable = [
        'branch_id',
        'name',
        'code',
        'type',
        'capacity',
        'description',
        'is_active',
    ];

    protected $casts = [
        'capacity' => 'integer',
        'is_active' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(ResourceBlock::class, 'clinic_resource_id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'resource_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }
}
