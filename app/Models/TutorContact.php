<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TutorContact extends Model
{
    public const CHANNEL_PHONE = 'phone';
    public const CHANNEL_WHATSAPP = 'whatsapp';
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_IN_PERSON = 'in_person';
    public const CHANNEL_PORTAL = 'portal';
    public const CHANNEL_OTHER = 'other';

    public const CATEGORY_RELATIONSHIP = 'relationship';
    public const CATEGORY_BUDGET = 'budget';
    public const CATEGORY_COMMERCIAL_FOLLOWUP = 'commercial_followup';
    public const CATEGORY_BILLING = 'billing';
    public const CATEGORY_REACTIVATION = 'reactivation';
    public const CATEGORY_FEEDBACK = 'feedback';
    public const CATEGORY_OTHER = 'other';

    protected $fillable = [
        'tutor_id',
        'branch_id',
        'user_id',
        'channel',
        'direction',
        'category',
        'subject',
        'summary',
        'outcome',
        'next_follow_up_at',
        'contacted_at',
    ];

    protected $casts = [
        'next_follow_up_at' => 'datetime',
        'contacted_at' => 'datetime',
    ];

    public function tutor(): BelongsTo
    {
        return $this->belongsTo(Tutor::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function channelLabel(): string
    {
        return match ($this->channel) {
            self::CHANNEL_PHONE => 'Telefone',
            self::CHANNEL_WHATSAPP => 'WhatsApp',
            self::CHANNEL_EMAIL => 'E-mail',
            self::CHANNEL_IN_PERSON => 'Balcão / Presencial',
            self::CHANNEL_PORTAL => 'Portal do Tutor',
            default => 'Outro',
        };
    }

    public function categoryLabel(): string
    {
        return match ($this->category) {
            self::CATEGORY_RELATIONSHIP => 'Relacionamento',
            self::CATEGORY_BUDGET => 'Orçamento',
            self::CATEGORY_COMMERCIAL_FOLLOWUP => 'Follow-up Comercial',
            self::CATEGORY_BILLING => 'Cobrança / Financeiro',
            self::CATEGORY_REACTIVATION => 'Reativação',
            self::CATEGORY_FEEDBACK => 'Feedback / Pós-venda',
            default => 'Outro',
        };
    }

    public function outcomeLabel(): string
    {
        return match ($this->outcome) {
            'completed' => 'Concluído',
            'no_answer' => 'Sem retorno',
            'follow_up_needed' => 'Agendar retorno',
            'converted' => 'Convertido',
            'declined' => 'Recusado',
            default => 'Registrado',
        };
    }
}
