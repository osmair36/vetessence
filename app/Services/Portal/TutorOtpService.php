<?php

namespace App\Services\Portal;

use App\Models\Tutor;
use App\Models\TutorLoginCode;
use App\Services\Notification\NotificationService;
use App\Services\Notification\WhatsApp\CloudApiProvider;
use App\Services\Notification\WhatsApp\MetaWhatsAppTemplateService;
use App\Services\Notification\WhatsApp\WhatsAppPhoneNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use App\Support\SchemaCache as Schema;

class TutorOtpService
{
    public const GENERIC_SENT_MESSAGE = 'Se este WhatsApp corresponder a um cadastro único ativo, enviaremos um código de 6 dígitos em instantes.';

    public function __construct(
        protected TutorPortalAuditLogger $audit
    ) {}

    public function request(string $rawPhone, string $ip): OtpRequestResult
    {
        $normalized = WhatsAppPhoneNormalizer::normalize($rawPhone);
        $masked = $this->maskPhone($normalized ?? $rawPhone);

        $ipMax = (int) config('portal.otp.rate_limit_ip_max', 10);
        $ipDecay = (int) config('portal.otp.rate_limit_ip_decay', 60);
        $phoneMax = (int) config('portal.otp.rate_limit_phone_max', 3);
        $phoneDecay = (int) config('portal.otp.rate_limit_phone_decay', 60);

        $ipKey = 'tutor-otp-req-ip:' . hash('sha256', $ip);
        $phoneKey = 'tutor-otp-req-phone:' . hash('sha256', $normalized ?? trim($rawPhone));

        if (RateLimiter::tooManyAttempts($ipKey, $ipMax) || RateLimiter::tooManyAttempts($phoneKey, $phoneMax)) {
            $retryAfter = max(
                RateLimiter::availableIn($ipKey),
                RateLimiter::availableIn($phoneKey),
                1
            );

            $this->audit->log('portal_otp_rate_limited', null, [
                'stage' => 'request',
                'phone_hash' => $normalized ? hash('sha256', $normalized) : null,
                'retry_after' => $retryAfter,
            ], $ip);

            return new OtpRequestResult(
                OtpRequestResult::STATUS_RATE_LIMITED,
                "Muitas solicitações em sequência. Aguarde {$retryAfter} segundo(s) para pedir um novo código.",
                $masked,
                $retryAfter
            );
        }

        RateLimiter::hit($ipKey, $ipDecay);
        RateLimiter::hit($phoneKey, $phoneDecay);

        if (!$normalized) {
            $this->audit->log('portal_otp_requested', null, [
                'matched' => false,
                'reason' => 'invalid_phone',
            ], $ip);

            return new OtpRequestResult(
                OtpRequestResult::STATUS_ACCEPTED,
                self::GENERIC_SENT_MESSAGE,
                $masked,
                (int) config('portal.otp.resend_cooldown_seconds', 60)
            );
        }

        $phoneHash = hash('sha256', $normalized);
        $matches = $this->findTutorsByNormalizedPhone($normalized);

        if ($matches->count() > 1) {
            // Nunca autenticar automaticamente quando mais de um tutor compartilha o mesmo telefone.
            $this->audit->log('portal_otp_ambiguous_phone', null, [
                'phone_hash' => $phoneHash,
                'matches_count' => $matches->count(),
            ], $ip);

            return new OtpRequestResult(
                OtpRequestResult::STATUS_ACCEPTED,
                self::GENERIC_SENT_MESSAGE,
                $masked,
                (int) config('portal.otp.resend_cooldown_seconds', 60)
            );
        }

        if ($matches->count() === 0) {
            $this->audit->log('portal_otp_requested', null, [
                'matched' => false,
                'phone_hash' => $phoneHash,
            ], $ip);

            return new OtpRequestResult(
                OtpRequestResult::STATUS_ACCEPTED,
                self::GENERIC_SENT_MESSAGE,
                $masked,
                (int) config('portal.otp.resend_cooldown_seconds', 60)
            );
        }

        /** @var Tutor $tutor */
        $tutor = $matches->first();
        $now = now();
        $cooldown = (int) config('portal.otp.resend_cooldown_seconds', 60);

        $latestRecent = TutorLoginCode::where('tutor_id', $tutor->id)
            ->where('created_at', '>=', $now->copy()->subSeconds($cooldown))
            ->latest('id')
            ->first();

        if ($latestRecent) {
            $elapsed = (int) $latestRecent->created_at->diffInSeconds($now);
            $remaining = max(1, $cooldown - $elapsed);

            $this->audit->log('portal_otp_resend_cooldown', $tutor, [
                'phone_hash' => $phoneHash,
                'retry_after' => $remaining,
            ], $ip);

            return new OtpRequestResult(
                OtpRequestResult::STATUS_ACCEPTED,
                self::GENERIC_SENT_MESSAGE,
                $masked,
                $remaining
            );
        }

        $ttlMinutes = max(1, (int) config('portal.otp.ttl_minutes', 5));
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $loginCode = DB::transaction(function () use ($tutor, $phoneHash, $code, $now, $ttlMinutes) {
            // Invalida quaisquer códigos anteriores ainda abertos deste tutor.
            TutorLoginCode::where('tutor_id', $tutor->id)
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

        $dispatch = $this->dispatchCodeViaWhatsApp($normalized, $code, $ttlMinutes);

        if (!$dispatch['success']) {
            // Invalida imediatamente o código se o provedor falhar: nunca simular envio bem-sucedido.
            TutorLoginCode::whereKey($loginCode->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            $this->audit->log('portal_otp_send_failed', $tutor, [
                'phone_hash' => $phoneHash,
                'provider' => $dispatch['provider'],
                'error' => mb_substr((string) $dispatch['error'], 0, 250),
            ], $ip);

            report(new \RuntimeException('Falha ao enviar OTP do Portal do Tutor via WhatsApp (' . $dispatch['provider'] . '): ' . $dispatch['error']));

            return new OtpRequestResult(
                OtpRequestResult::STATUS_DELIVERY_FAILED,
                'Não foi possível enviar o código pelo WhatsApp no momento. Tente novamente em instantes ou contate a clínica.',
                $masked,
                0
            );
        }

        $this->audit->log('portal_otp_sent', $tutor, [
            'phone_hash' => $phoneHash,
            'provider' => $dispatch['provider'],
            'expires_at' => $loginCode->expires_at->toIso8601String(),
        ], $ip);

        return new OtpRequestResult(
            OtpRequestResult::STATUS_ACCEPTED,
            self::GENERIC_SENT_MESSAGE,
            $masked,
            $cooldown
        );
    }

    public function verify(string $rawPhone, string $code, string $ip): ?Tutor
    {
        $normalized = WhatsAppPhoneNormalizer::normalize($rawPhone);
        if (!$normalized) {
            return null;
        }

        $cleanCode = preg_replace('/\D+/', '', $code) ?? '';
        if (strlen($cleanCode) !== 6) {
            return null;
        }

        $phoneHash = hash('sha256', $normalized);
        $lockoutSeconds = (int) config('portal.otp.lockout_seconds', 300);
        $verifyPhoneMax = (int) config('portal.otp.verify_rate_limit_phone_max', 5);
        $verifyIpMax = (int) config('portal.otp.verify_rate_limit_ip_max', 20);
        $maxAttempts = max(1, (int) config('portal.otp.max_attempts', 5));

        $phoneKey = 'tutor-otp-ver-phone:' . $phoneHash;
        $ipKey = 'tutor-otp-ver-ip:' . hash('sha256', $ip);

        if (RateLimiter::tooManyAttempts($phoneKey, $verifyPhoneMax) || RateLimiter::tooManyAttempts($ipKey, $verifyIpMax)) {
            $this->audit->log('portal_otp_rate_limited', null, [
                'stage' => 'verify',
                'phone_hash' => $phoneHash,
            ], $ip);

            return null;
        }

        RateLimiter::hit($phoneKey, $lockoutSeconds);
        RateLimiter::hit($ipKey, $lockoutSeconds);

        // Garante que o telefone continua vinculado a exatamente 1 tutor no momento da validação.
        $currentMatches = $this->findTutorsByNormalizedPhone($normalized);
        if ($currentMatches->count() !== 1) {
            $this->audit->log('portal_otp_failed', null, [
                'phone_hash' => $phoneHash,
                'reason' => $currentMatches->count() > 1 ? 'ambiguous_phone' : 'phone_unlinked',
            ], $ip);

            return null;
        }

        /** @var Tutor $expectedTutor */
        $expectedTutor = $currentMatches->first();

        $verifiedTutor = DB::transaction(function () use ($phoneHash, $cleanCode, $expectedTutor, $maxAttempts, $ip) {
            $candidates = TutorLoginCode::query()
                ->where('phone_hash', $phoneHash)
                ->where('tutor_id', $expectedTutor->id)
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

                    $this->audit->log('portal_otp_failed', $expectedTutor, [
                        'phone_hash' => $phoneHash,
                        'reason' => 'invalid_code',
                        'attempts' => $fresh?->attempts ?? ($candidate->attempts + 1),
                    ], $ip);

                    return null;
                }

                // Consumo estritamente atômico: somente uma requisição concorrente pode consumir este código.
                $affected = TutorLoginCode::whereKey($candidate->id)
                    ->whereNull('consumed_at')
                    ->where('expires_at', '>', now())
                    ->where('attempts', '<', $maxAttempts)
                    ->update([
                        'attempts' => DB::raw('attempts + 1'),
                        'consumed_at' => now(),
                    ]);

                if ($affected !== 1) {
                    $this->audit->log('portal_otp_failed', $expectedTutor, [
                        'phone_hash' => $phoneHash,
                        'reason' => 'already_consumed',
                    ], $ip);

                    return null;
                }

                // Invalida quaisquer outros códigos pendentes deste tutor.
                TutorLoginCode::where('tutor_id', $expectedTutor->id)
                    ->whereNull('consumed_at')
                    ->update(['consumed_at' => now()]);

                return $expectedTutor;
            }

            $this->audit->log('portal_otp_failed', $expectedTutor, [
                'phone_hash' => $phoneHash,
                'reason' => 'expired_or_missing',
            ], $ip);

            return null;
        });

        if ($verifiedTutor) {
            RateLimiter::clear($phoneKey);

            $this->audit->log('portal_otp_verified', $verifiedTutor, [
                'phone_hash' => $phoneHash,
            ], $ip);
        }

        return $verifiedTutor;
    }

    /**
     * Localiza tutores cujo telefone principal (e opcionalmente secundário) normalizado coincide exatamente.
     * Funciona com telefones salvos com ou sem máscara: "(44) 99910-2641", "44999102641", "+55 44 99910-2641".
     *
     * @return Collection<int, Tutor>
     */
    public function findTutorsByNormalizedPhone(string $normalized): Collection
    {
        $allowSecondary = (bool) config('portal.whatsapp.allow_secondary_phone', true);
        $hasNormalizedCol = Schema::hasColumn('tutors', 'phone_normalized');
        $hasSecondaryCol = Schema::hasColumn('tutors', 'phone_secondary_normalized');

        if ($hasNormalizedCol) {
            $indexedMatches = Tutor::query()
                ->where(function ($q) use ($normalized, $allowSecondary, $hasSecondaryCol) {
                    $q->where('phone_normalized', $normalized);
                    if ($allowSecondary && $hasSecondaryCol) {
                        $q->orWhere('phone_secondary_normalized', $normalized);
                    }
                })
                ->get();

            // Fallback seguro apenas para registros legados ainda sem coluna normalizada preenchida.
            $unindexedCandidates = Tutor::query()
                ->where(function ($q) use ($allowSecondary, $hasSecondaryCol) {
                    $q->where(function ($sub) {
                        $sub->whereNull('phone_normalized')->whereNotNull('phone')->where('phone', '!=', '');
                    });
                    if ($allowSecondary && $hasSecondaryCol) {
                        $q->orWhere(function ($sub) {
                            $sub->whereNull('phone_secondary_normalized')->whereNotNull('phone_secondary')->where('phone_secondary', '!=', '');
                        });
                    }
                })
                ->get()
                ->filter(fn (Tutor $t) => $this->tutorMatchesNormalizedPhone($t, $normalized, $allowSecondary));

            return $indexedMatches->merge($unindexedCandidates)->unique('id')->values();
        }

        // Fallback caso a migration de índices ainda não tenha sido executada.
        return Tutor::query()
            ->where(function ($q) use ($allowSecondary) {
                $q->whereNotNull('phone');
                if ($allowSecondary) {
                    $q->orWhereNotNull('phone_secondary');
                }
            })
            ->get()
            ->filter(fn (Tutor $t) => $this->tutorMatchesNormalizedPhone($t, $normalized, $allowSecondary))
            ->values();
    }

    protected function tutorMatchesNormalizedPhone(Tutor $tutor, string $normalized, bool $allowSecondary): bool
    {
        if (WhatsAppPhoneNormalizer::normalize($tutor->phone) === $normalized) {
            return true;
        }

        if ($allowSecondary && WhatsAppPhoneNormalizer::normalize($tutor->phone_secondary) === $normalized) {
            return true;
        }

        return false;
    }

    /**
     * Envia um código OTP para um telefone já normalizado (reutilizado por login e troca segura de WhatsApp).
     *
     * @return array{success: bool, provider: string, error: ?string}
     */
    public function sendOtpToPhone(string $normalizedPhone, string $code, int $ttlMinutes): array
    {
        return $this->dispatchCodeViaWhatsApp($normalizedPhone, $code, $ttlMinutes);
    }

    /**
     * Envia o código OTP pelo provedor WhatsApp configurado, sem jamais simular entrega.
     *
     * @return array{success: bool, provider: string, error: ?string}
     */
    protected function dispatchCodeViaWhatsApp(string $normalizedPhone, string $code, int $ttlMinutes): array
    {
        $notifications = app(NotificationService::class);
        $provider = $notifications->resolveWhatsAppProvider();

        if (!$provider) {
            return [
                'success' => false,
                'provider' => 'none',
                'error' => 'Nenhum provedor de WhatsApp configurado em Configurações > Notificações.',
            ];
        }

        if ($provider instanceof CloudApiProvider) {
            if (!$provider->usesTemplates()) {
                return [
                    'success' => false,
                    'provider' => $provider->getName(),
                    'error' => 'Ative o modo de templates na WhatsApp Cloud API e configure o template aprovado de autenticação.',
                ];
            }

            $templateName = $this->resolveOtpTemplateName();
            $result = $provider->sendAuthenticationOtpTemplate(
                $normalizedPhone,
                $templateName,
                $code,
                $provider->getDefaultLanguage()
            );

            return [
                'success' => $result->success,
                'provider' => $result->provider,
                'error' => $result->error,
            ];
        }

        $clinicName = function_exists('branding') ? (branding('clinic_name') ?: 'Amigo Bicho') : 'Amigo Bicho';
        $message = "Seu código de acesso ao Portal {$clinicName} é {$code}. Ele expira em {$ttlMinutes} minutos. Não compartilhe este código.";

        $result = $provider->send($clinicName, $normalizedPhone, $message);

        return [
            'success' => $result->success,
            'provider' => $result->provider,
            'error' => $result->error,
        ];
    }

    public function resolveOtpTemplateName(): string
    {
        $configured = trim((string) notification_config('whatsapp_otp_template', ''));
        if ($configured !== '') {
            return $configured;
        }

        try {
            $registry = app(MetaWhatsAppTemplateService::class)->getRegistry();
            $metaName = trim((string) ($registry['tutor_login_otp']['meta_name'] ?? ''));
            if ($metaName !== '') {
                return $metaName;
            }
        } catch (\Throwable $e) {
            // fallback para default
        }

        return (string) config('portal.whatsapp.otp_template_default', 'tutor_login_otp');
    }

    /**
     * Mascara o número para exibição segura na tela (ex.: "(44) *****-2641").
     */
    public function maskPhone(?string $rawOrNormalized): string
    {
        $digits = preg_replace('/\D+/', '', (string) ($rawOrNormalized ?? '')) ?? '';
        if ($digits === '') {
            return 'WhatsApp informado';
        }

        if (str_starts_with($digits, '55') && in_array(strlen($digits), [12, 13], true)) {
            $local = substr($digits, 2);
            $ddd = substr($local, 0, 2);
            $last4 = substr($local, -4);

            return "({$ddd}) *****-{$last4}";
        }

        if (strlen($digits) >= 6) {
            $last4 = substr($digits, -4);

            return '*****-' . $last4;
        }

        return 'WhatsApp informado';
    }
}
