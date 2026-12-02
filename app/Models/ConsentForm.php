<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\BranchScoped;
use Illuminate\Support\Str;

class ConsentForm extends Model
{
    use HasFactory, BranchScoped;

    protected $fillable = [
        'consent_number', 'pet_id', 'tutor_id', 'appointment_id', 'consent_template_id',
        'signed_content', 'client_name', 'client_document', 'veterinarian_id', 'witness_id',
        'signed_at', 'signature_data', 'status', 'notes', 'branch_id',
    ];

    protected $casts = ['signed_at' => 'datetime'];

    protected static function booted()
    {
        static::creating(function ($f) {
            if (empty($f->client_name)) {
                $f->client_name = $f->tutor_id ? (Tutor::find($f->tutor_id)?->name ?? 'Tutor Não Informado') : 'Tutor Não Informado';
            }
        });
    }

    public static function generateNumber(): string
    {
        $prefix = 'CON-' . date('Ymd') . '-';
        $last = self::withoutGlobalScopes()
            ->where('consent_number', 'like', $prefix . '%')
            ->orderByDesc('consent_number')
            ->value('consent_number');

        $nextSeq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    public function pet(): BelongsTo { return $this->belongsTo(Pet::class); }
    public function tutor(): BelongsTo { return $this->belongsTo(Tutor::class); }
    public function appointment(): BelongsTo { return $this->belongsTo(Appointment::class); }
    public function template(): BelongsTo { return $this->belongsTo(ConsentTemplate::class, 'consent_template_id'); }
    public function veterinarian(): BelongsTo { return $this->belongsTo(User::class, 'veterinarian_id'); }
    public function witness(): BelongsTo { return $this->belongsTo(User::class, 'witness_id'); }
}
