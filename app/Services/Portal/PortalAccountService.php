<?php

namespace App\Services\Portal;

use App\Models\Tutor;
use App\Models\TutorLoginCode;
use App\Models\TutorPortalSession;
use App\Services\Notification\WhatsApp\WhatsAppPhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Cookie;

class PortalAccountService
{
    private const PHONE_CHANGE_HASH_PREFIX = 'phone_change:';

    public function __construct(
        protected TutorOtpService $otpService,
        protected TutorSessionService $sessionService,
        protected TutorPortalAuditLogger $audit,
        protected PortalNotificationService $notifications
    ) {}

    /**
     * Atualiza apenas os dados cadastrais e de endereço permitidos ao tutor.
     * Campos sensíveis de identificação civil (nome, CPF, RG) permanecem protegidos pela clínica.
     */
    public function updateProfile(Tutor $tutor, array $validated, ?string $ip = null): Tutor
    {
        $allowedKeys = [
            'email',
            'birth_date',
            'profession',
            'zipcode',
            'address',
            'number',
            'complement',
            'neighborhood',
            'city',
            'state',
        ];

        $payload = [];
        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $validated)) {
                $val = $validated[$key];
                $payload[$key] = is_string($val) ? (trim($val) !== '' ? trim($val) : null) : $val;
            }
        }

        if (isset($payload['state']) && is_string($payload['state'])) {
            $payload['state'] = strtoupper($payload['state']);
        }

        $tutor->fill($payload);
        $dirtyFields = array_keys($tutor->getDirty());
        $tutor->save();

        if (!empty($dirtyFields)) {
            $this->audit->log('portal_account_updated', $tutor, [
                'updated_fields' => $dirtyFields,
            ], $ip);
        }

        return $tutor->refresh();
    }

    /**
     * Lista sessões persistentes ativas do tutor, ordenadas da mais recente para a mais antiga.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function listActiveSessions(Tutor $tutor, ?TutorPortalSession $currentSession = null): Collection
    {
        return TutorPortalSession::query()
            ->where('tutor_id', $tutor->id)
            ->active()
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (TutorPortalSession $session) use ($currentSession) {
                return [
                    'id' => $session->id,
                    'is_current' => $currentSession !== null && $currentSession->id === $session->id,
                    'device_label' => $this->formatDeviceLabel($session->user_agent),
                    'ip_address' => $session->ip_address ?: 'Não registrado',
                    'created_at' => $session->created_at,
                    'last_used_at' => $session->last_used_at ?? $session->created_at,
                    'expires_at' => $session->expires_at,
                ];
            });
    }

    /**
     * Revoga uma sessão específica, garantindo posse estrita do tutor autenticado.
     */
    public function revokeSession(Tutor $tutor, int $sessionId, ?string $ip = null): bool
    {
        $session = TutorPortalSession::findOrFail($sessionId);

        if ((int) $session->tutor_id !== (int) $tutor->id) {
            abort(403, 'Você não tem permissão para encerrar esta sessão.');
        }

        if ($session->revoked_at !== null) {
            return false;
        }

        $session->forceFill(['revoked_at' => now()])->save();

        $this->audit->log('portal_session_revoked', $tutor, [
            'session_id' => $session->id,
            'reason' => 'user_revoked_single',
        ], $ip);

        return true;
    }

    /**
     * Revoga todas as outras sessões ativas do tutor, preservando a sessão atual.
     */
    public function revokeOtherSessions(Tutor $tutor, ?int $currentSessionId, ?string $ip = null): int
    {
        return $this->sessionService->revokeAllForTutor(
            $tutor,
            $currentSessionId,
            'user_revoked_others',
            $ip
        );
    }

    /**
     * Inicia a troca segura de WhatsApp enviando um código OTP de 6 dígitos para o NOVO número.
     *
     * @return array{ok: bool, message: string, masked_phone?: string, retry_after?: int}
     */
    public function requestPhoneChangeOtp(Tutor $tutor, string $rawNewPhone, string $ip): array
    {
        $normalized = WhatsAppPhoneNormalizer::normalize($rawNewPhone);
        if (!$normalized) {
            return [
                'ok' => false,
                'message' => 'Informe um número de WhatsApp válido com DDD (ex.: (44) 99999-9999).',
            ];
        }

        $currentNormalized = WhatsAppPhoneNormalizer::normalize($tutor->phone);
        if ($currentNormalized !== null && $normalized === $currentNormalized) {
            return [
                'ok' => false,
                'message' => 'O número informado já é o seu WhatsApp principal cadastrado.',
            ];
        }

        $tutorKey = 'portal-phone-change-tutor:' . $tutor->id;
        $ipKey = 'portal-phone-change-ip:' . hash('sha256', $ip);
        $maxReq = (int) config('portal.otp.rate_limit_phone_max', 3);
        $decay = (int) config('portal.otp.rate_limit_phone_decay', 60);

        if (RateLimiter::tooManyAttempts($tutorKey, $maxReq) || RateLimiter::tooManyAttempts($ipKey, $maxReq * 3)) {
            $retryAfter = max(RateLimiter::availableIn($tutorKey), RateLimiter::availableIn($ipKey), 1);

            return [
                'ok' => false,
                'message' => "Muitas tentativas de alteração. Aguarde {$retryAfter} segundo(s) para tentar novamente.",
                'retry_after' => $retryAfter,
            ];
        }

        RateLimiter::hit($tutorKey, $decay);
        RateLimiter::hit($ipKey, $decay);

        // Garante que nenhum outro tutor já usa este número.
        $conflicting = $this->otpService->findTutorsByNormalizedPhone($normalized)
            ->reject(fn (Tutor $other) => (int) $other->id === (int) $tutor->id);

        if ($conflicting->isNotEmpty()) {
            $this->audit->log('portal_phone_change_conflict', $tutor, [
                'new_phone_hash' => hash('sha256', $normalized),
            ], $ip);

            return [
                'ok' => false,
                'message' => 'Não foi possível vincular este número. Verifique se está correto ou contate a clínica.',
            ];
        }

        $phoneHash = $this->phoneChangeHash($normalized);
        $ttlMinutes = max(1, (int) config('portal.otp.ttl_minutes', 5));
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $now = now();

        $loginCode = DB::transaction(function () use ($tutor, $phoneHash, $code, $now, $ttlMinutes) {
            TutorLoginCode::where('tutor_id', $tutor->id)
                ->where('phone_hash', $phoneHash)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => $now]);

            return TutorLoginCode::create([
                'tutor_id' => $tutor->id,
                'phone_hash' => $phoneHash,
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'expires_at' => $now->copy()->addMinutes($ttlMinutes),
            ]);
        });

        $dispatch = $this->otpService->sendOtpToPhone($normalized, $code, $ttlMinutes);

        if (!$dispatch['success']) {
            TutorLoginCode::whereKey($loginCode->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            $this->audit->log('portal_phone_change_send_failed', $tutor, [
                'new_phone_hash' => hash('sha256', $normalized),
                'provider' => $dispatch['provider'],
            ], $ip);

            return [
                'ok' => false,
                'message' => 'Não foi possível enviar o código de verificação pelo WhatsApp no momento. Tente novamente em instantes.',
            ];
        }

        $masked = $this->otpService->maskPhone($normalized);

        $this->audit->log('portal_phone_change_requested', $tutor, [
            'new_phone_hash' => hash('sha256', $normalized),
            'provider' => $dispatch['provider'],
        ], $ip);

        return [
            'ok' => true,
            'message' => "Enviamos um código de 6 dígitos para {$masked}. Informe-o abaixo para confirmar a alteração.",
            'masked_phone' => $masked,
            'retry_after' => (int) config('portal.otp.resend_cooldown_seconds', 60),
        ];
    }

    /**
     * Valida o código OTP no novo número, atualiza o WhatsApp do tutor,
     * revoga TODAS as sessões antigas e emite uma nova sessão persistente para o dispositivo atual.
     *
     * @return array{ok: bool, message: string, cookie?: Cookie}
     */
    public function confirmPhoneChange(Tutor $tutor, string $rawNewPhone, string $code, Request $request): array
    {
        $normalized = WhatsAppPhoneNormalizer::normalize($rawNewPhone);
        $cleanCode = preg_replace('/\D+/', '', $code) ?? '';

        if (!$normalized || strlen($cleanCode) !== 6) {
            return [
                'ok' => false,
                'message' => 'Informe um número válido e o código de 6 dígitos recebido no novo WhatsApp.',
            ];
        }

        $phoneHash = $this->phoneChangeHash($normalized);
        $maxAttempts = max(1, (int) config('portal.otp.max_attempts', 5));
        $ip = (string) ($request->ip() ?? '');

        $oldPhoneHash = $tutor->phone_normalized
            ? hash('sha256', $tutor->phone_normalized)
            : null;

        $verified = DB::transaction(function () use ($tutor, $normalized, $rawNewPhone, $phoneHash, $cleanCode, $maxAttempts, $ip) {
            $conflicting = $this->otpService->findTutorsByNormalizedPhone($normalized)
                ->reject(fn (Tutor $other) => (int) $other->id === (int) $tutor->id);

            if ($conflicting->isNotEmpty()) {
                return 'conflict';
            }

            $candidates = TutorLoginCode::query()
                ->where('tutor_id', $tutor->id)
                ->where('phone_hash', $phoneHash)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->limit(3)
                ->get();

            foreach ($candidates as $candidate) {
                if ($candidate->attempts >= $maxAttempts) {
                    TutorLoginCode::whereKey($candidate->id)
                        ->whereNull('consumed_at')
                        ->update(['consumed_at' => now()]);
                    continue;
                }

                if (!Hash::check($cleanCode, $candidate->code_hash)) {
                    TutorLoginCode::whereKey($candidate->id)
                        ->whereNull('consumed_at')
                        ->increment('attempts');

                    $fresh = TutorLoginCode::find($candidate->id);
                    if ($fresh && $fresh->attempts >= $maxAttempts && $fresh->consumed_at === null) {
                        $fresh->forceFill(['consumed_at' => now()])->save();
                    }

                    $this->audit->log('portal_phone_change_failed', $tutor, [
                        'reason' => 'invalid_code',
                    ], $ip);

                    return 'invalid';
                }

                $affected = TutorLoginCode::whereKey($candidate->id)
                    ->whereNull('consumed_at')
                    ->where('expires_at', '>', now())
                    ->where('attempts', '<', $maxAttempts)
                    ->update([
                        'attempts' => DB::raw('attempts + 1'),
                        'consumed_at' => now(),
                    ]);

                if ($affected !== 1) {
                    return 'invalid';
                }

                // Invalida quaisquer outros códigos pendentes deste tutor.
                TutorLoginCode::where('tutor_id', $tutor->id)
                    ->whereNull('consumed_at')
                    ->update(['consumed_at' => now()]);

                // Atualiza o telefone (phone_normalized é atualizado no Tutor::saving()).
                $tutor->phone = $this->formatBrazilianDisplayPhone($normalized, $rawNewPhone);
                $tutor->save();

                return 'ok';
            }

            return 'invalid';
        });

        if ($verified === 'conflict') {
            return [
                'ok' => false,
                'message' => 'Este número não está mais disponível para vinculação. Contate a clínica.',
            ];
        }

        if ($verified !== 'ok') {
            return [
                'ok' => false,
                'message' => 'Código inválido, expirado ou excedeu o limite de tentativas. Solicite um novo código.',
            ];
        }

        // Revoga TODAS as sessões antigas por segurança e emite nova sessão para o dispositivo atual.
        $this->sessionService->revokeAllForTutor($tutor, null, 'phone_changed', $ip);
        $issued = $this->sessionService->issue($tutor, $request);

        $this->audit->log('portal_phone_changed', $tutor, [
            'old_phone_hash' => $oldPhoneHash,
            'new_phone_hash' => hash('sha256', $normalized),
            'new_session_id' => $issued['session']->id,
        ], $ip);

        $this->notifications->notify(
            $tutor,
            'security',
            'WhatsApp de acesso alterado',
            'Seu número de WhatsApp foi atualizado para ' . $this->otpService->maskPhone($normalized) . ' e todas as sessões anteriores foram encerradas por segurança.',
            [
                'action_url' => route('portal.account.show'),
                'action_label' => 'Ver minha conta',
                'idempotency_key' => 'phone_changed:' . $tutor->id . ':' . now()->timestamp,
                'bypass_preference' => true,
            ]
        );

        return [
            'ok' => true,
            'message' => 'WhatsApp atualizado com sucesso! Por segurança, todas as outras sessões foram encerradas.',
            'cookie' => $issued['cookie'],
        ];
    }

    protected function phoneChangeHash(string $normalizedPhone): string
    {
        return hash('sha256', self::PHONE_CHANGE_HASH_PREFIX . $normalizedPhone);
    }

    protected function formatBrazilianDisplayPhone(string $normalized, string $fallback): string
    {
        if (str_starts_with($normalized, '55') && strlen($normalized) === 13) {
            $local = substr($normalized, 2);
            return sprintf('(%s) %s-%s', substr($local, 0, 2), substr($local, 2, 5), substr($local, 7, 4));
        }

        if (str_starts_with($normalized, '55') && strlen($normalized) === 12) {
            $local = substr($normalized, 2);
            return sprintf('(%s) %s-%s', substr($local, 0, 2), substr($local, 2, 4), substr($local, 6, 4));
        }

        return trim($fallback) !== '' ? trim($fallback) : $normalized;
    }

    protected function formatDeviceLabel(?string $userAgent): string
    {
        $ua = trim((string) ($userAgent ?? ''));
        if ($ua === '') {
            return 'Dispositivo desconhecido';
        }

        $browser = match (true) {
            str_contains($ua, 'WhatsApp') => 'WhatsApp (navegador interno)',
            str_contains($ua, 'Edg/') => 'Microsoft Edge',
            str_contains($ua, 'Chrome/') && !str_contains($ua, 'Edg/') => 'Google Chrome',
            str_contains($ua, 'Firefox/') => 'Mozilla Firefox',
            str_contains($ua, 'Safari/') && !str_contains($ua, 'Chrome/') => 'Safari',
            default => 'Navegador Web',
        };

        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iPhone / iPad',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Sistema desconhecido',
        };

        return "{$browser} · {$os}";
    }
}
