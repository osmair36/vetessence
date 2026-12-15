<?php

namespace App\Services\Portal;

use App\Models\AuditLog;
use App\Models\Tutor;
use Illuminate\Support\Facades\Schema;

class TutorPortalAuditLogger
{
    /**
     * Registra eventos de autenticação e sessão do Portal do Tutor na tabela audit_logs.
     * Nunca armazena códigos OTP nem tokens de sessão em texto puro.
     *
     * @param  array<string, mixed>  $context
     */
    public function log(string $action, ?Tutor $tutor = null, array $context = [], ?string $ipAddress = null): void
    {
        try {
            if (!Schema::hasTable('audit_logs')) {
                return;
            }

            // Bloqueio defensivo contra vazamento acidental de segredos em auditoria
            unset($context['code'], $context['otp'], $context['token'], $context['plain_token']);

            AuditLog::create([
                'user_id' => null,
                'model_type' => Tutor::class,
                'model_id' => $tutor?->id ?? 0,
                'action' => $action,
                'old_values' => [],
                'new_values' => $context,
                'ip_address' => $ipAddress ?? request()?->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Auditoria nunca deve quebrar o fluxo de autenticação
            report($e);
        }
    }
}
