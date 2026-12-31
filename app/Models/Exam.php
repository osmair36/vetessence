<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BranchScoped;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Exam extends Model
{
    use HasFactory, BranchScoped, SoftDeletes;

    protected $attributes = [
        'shared_with_tutor' => false,
    ];

    protected $fillable = [
        'pet_id', 'appointment_id', 'vet_id', 'type', 'status',
        'requested_date', 'result_date', 'result_file', 'result', 'lab_name', 'notes', 'branch_id',
        'shared_with_tutor', 'shared_at', 'shared_by',
    ];

    protected $casts = [
        'requested_date' => 'date',
        'result_date' => 'date',
        'shared_with_tutor' => 'boolean',
        'shared_at' => 'datetime',
    ];

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function vet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vet_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function examResult(): \Illuminate\Database\Eloquent\Relations\MorphOne
    {
        return $this->morphOne(PetExamResult::class, 'examable');
    }
}
