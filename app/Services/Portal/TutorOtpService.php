<?php

namespace App\Services\Portal;

use App\Models\Tutor;
use App\Models\TutorLoginCode;
use App\Services\Notification\NotificationService;
use App\Services\Notification\WhatsApp\CloudApiProvider;
use App\Services\Notification\WhatsApp\WhatsAppPhoneNormalizer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class TutorOtpService
{
    public function request(string $rawPhone, string $ip): void
    {
        $normalized = WhatsAppPhoneNormalizer::normalize($rawPhone);
        $key = 'tutor-otp-request:'.hash('sha256', ($normalized ?? $rawPhone).'|'.$ip);
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return;
        }
        RateLimiter::hit($key, 60);

        if (!$normalized) {
            return;
        }

        // Busca candidatos pelo sufixo do número e valida a normalização em PHP.
        // Isso evita carregar a tabela inteira de tutores em cada solicitação.
        $suffix = substr($normalized, -8);
        $candidates = Tutor::query()
            ->where('phone', 'like', '%'.$suffix)
            ->orWhere('phone_secondary', 'like', '%'.$suffix)
            ->limit(100)
            ->get();

        if ($candidates->count() >= 100) {
            return;
        }

        $matches = $candidates->filter(function (Tutor $tutor) use ($normalized) {
            return in_array($normalized, array_filter([
                WhatsAppPhoneNormalizer::normalize($tutor->phone),
                WhatsAppPhoneNormalizer::normalize($tutor->phone_secondary),
            ]), true);
        });

        // Nunca escolher arbitrariamente quando um telefone estiver associado a mais de um tutor.
        if ($matches->count() !== 1) {
            return;
        }

        /** @var Tutor $tutor */
        $tutor = $matches->first();
        $now = now();
        $phoneHash = hash('sha256', $normalized);

        $recent = TutorLoginCode::where('tutor_id', $tutor->id)
            ->where('created_at', '>=', $now->copy()->subSeconds(60))
            ->exists();
        if ($recent) {
            return;
        }

        TutorLoginCode::where('tutor_id', $tutor->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => $now]);

        $code = (string) random_int(100000, 999999);
        TutorLoginCode::create([
            'tutor_id' => $tutor->id,
            'phone_hash' => $phoneHash,
            'code_hash' => Hash::make($code),
            'expires_at' => $now->copy()->addMinutes(5),
        ]);

        $notifications = app(NotificationService::class);
        $provider = $notifications->resolveWhatsAppProvider();

        // A Cloud API exige template aprovado quando a empresa inicia a conversa.
        if ($provider instanceof CloudApiProvider && !$provider->usesTemplates()) {
            TutorLoginCode::where('tutor_id', $tutor->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);
            report(new \\RuntimeException('Ative os templates da WhatsApp Cloud API e configure o template de autenticação aprovado em whatsapp_otp_template.'));
            return;
        }

        $message = 'Seu código de acesso ao Portal Amigo Bicho é '.$code.'. Ele expira em 5 minutos. Se você não solicitou, ignore esta mensagem.';
        $result = $notifications->sendWhatsAppTemplate(
            $normalized,
            (string) notification_config('whatsapp_otp_template', 'tutor_login_otp'),
            [$code],
            $message
        );

        if (!$result->success) {
            TutorLoginCode::where('tutor_id', $tutor->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);
            report(new \RuntimeException('Falha ao enviar código de acesso do Portal do Tutor pelo provedor WhatsApp: '.$result->error));
        }
    }

    public function verify(string $rawPhone, string $code, string $ip): ?Tutor
    {
        $normalized = WhatsAppPhoneNormalizer::normalize($rawPhone);
        if (!$normalized) {
            return null;
        }

        $key = 'tutor-otp-verify:'.hash('sha256', $normalized.'|'.$ip);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return null;
        }
        RateLimiter::hit($key, 300);

        $phoneHash = hash('sha256', $normalized);
        $candidates = TutorLoginCode::with('tutor')
            ->where('phone_hash', $phoneHash)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->limit(3)
            ->get();

        foreach ($candidates as $candidate) {
            if ($candidate->attempts >= 5 || !$candidate->tutor) {
                continue;
            }

            // O telefone precisa continuar vinculado ao tutor no momento da validação.
            $currentPhones = [
                WhatsAppPhoneNormalizer::normalize($candidate->tutor->phone),
                WhatsAppPhoneNormalizer::normalize($candidate->tutor->phone_secondary),
            ];
            if (!in_array($normalized, $currentPhones, true)) {
                $candidate->forceFill(['consumed_at' => now()])->save();
                continue;
            }

            $candidate->increment('attempts');
            if (!Hash::check($code, $candidate->code_hash)) {
                continue;
            }

            $candidate->forceFill(['consumed_at' => now()])->save();
            RateLimiter::clear($key);
            return $candidate->tutor;
        }

        return null;
    }
}
