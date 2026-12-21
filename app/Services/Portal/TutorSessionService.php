<?php

namespace App\Services\Portal;

use App\Models\Tutor;
use App\Models\TutorLoginCode;
use App\Models\TutorPortalSession;
use Illuminate\Http\Request;
use App\Support\SchemaCache as Schema;
use Symfony\Component\HttpFoundation\Cookie;

class TutorSessionService
{
    public function __construct(
        protected TutorPortalAuditLogger $audit
    ) {}

    public function cookieName(): string
    {
        return (string) config('portal.session.cookie_name', 'tutor_portal_session');
    }

    public function ttlDays(): int
    {
        return max(1, (int) config('portal.session.ttl_days', 30));
    }

    public function sameSite(): string
    {
        return (string) config('portal.session.same_site', 'lax');
    }

    public function isCookieSecure(Request $request): bool
    {
        $configured = config('session.secure');

        return $configured !== null ? (bool) $configured : $request->isSecure();
    }

    /**
     * Emite uma nova sessão persistente de 30 dias absolutos para o tutor.
     * Armazena somente o hash SHA-256 no banco e retorna o cookie HttpOnly pronto para envio.
     *
     * @return array{session: TutorPortalSession, cookie: Cookie, plain_token: string}
     */
    public function issue(Tutor $tutor, Request $request): array
    {
        $plainToken = bin2hex(random_bytes(32));
        $ttlDays = $this->ttlDays();
        $now = now();
        $expiresAt = $now->copy()->addDays($ttlDays);

        $attributes = [
            'tutor_id' => $tutor->id,
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => $expiresAt,
            'last_used_at' => $now,
        ];

        if (Schema::hasColumn('tutor_portal_sessions', 'ip_address')) {
            $attributes['ip_address'] = mb_substr((string) ($request->ip() ?? ''), 0, 45) ?: null;
        }
        if (Schema::hasColumn('tutor_portal_sessions', 'user_agent')) {
            $attributes['user_agent'] = mb_substr((string) ($request->userAgent() ?? ''), 0, 255) ?: null;
        }

        $session = TutorPortalSession::create($attributes);

        $cookie = cookie(
            $this->cookieName(),
            $plainToken,
            60 * 24 * $ttlDays,
            '/',
            config('session.domain'),
            $this->isCookieSecure($request),
            true,
            false,
            $this->sameSite()
        );

        $this->audit->log('portal_session_issued', $tutor, [
            'session_id' => $session->id,
            'expires_at' => $expiresAt->toIso8601String(),
        ], $request->ip());

        return [
            'session' => $session,
            'cookie' => $cookie,
            'plain_token' => $plainToken,
        ];
    }

    /**
     * Resolve uma sessão persistente ativa a partir do cookie da requisição.
     * Respeita a expiração absoluta (expires_at nunca é renovado).
     */
    public function resolveFromRequest(Request $request): ?TutorPortalSession
    {
        $plainToken = $request->cookie($this->cookieName());
        if (!is_string($plainToken) || strlen($plainToken) < 40) {
            return null;
        }

        return TutorPortalSession::with('tutor')
            ->where('token_hash', hash('sha256', $plainToken))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    /**
     * Cria o cookie de remoção com exatamente os mesmos parâmetros de segurança do cookie emitido.
     */
    public function forgetCookie(Request $request): Cookie
    {
        return Cookie::create(
            $this->cookieName(),
            '',
            time() - 3600,
            '/',
            config('session.domain'),
            $this->isCookieSecure($request),
            true,
            false,
            $this->sameSite()
        );
    }

    /**
     * Revoga uma sessão específica a partir do token em cookie.
     */
    public function revokeByPlainToken(?string $plainToken, string $reason = 'logout', ?string $ip = null): bool
    {
        if (!is_string($plainToken) || trim($plainToken) === '') {
            return false;
        }

        $session = TutorPortalSession::with('tutor')
            ->where('token_hash', hash('sha256', $plainToken))
            ->whereNull('revoked_at')
            ->first();

        if (!$session) {
            return false;
        }

        $session->forceFill(['revoked_at' => now()])->save();

        $this->audit->log('portal_session_revoked', $session->tutor, [
            'session_id' => $session->id,
            'reason' => $reason,
        ], $ip);

        return true;
    }

    /**
     * Revoga todas as sessões ativas de um tutor (ex.: comprometimento ou troca de WhatsApp).
     */
    public function revokeAllForTutor(Tutor $tutor, ?int $exceptSessionId = null, string $reason = 'security', ?string $ip = null): int
    {
        $query = TutorPortalSession::where('tutor_id', $tutor->id)
            ->whereNull('revoked_at');

        if ($exceptSessionId !== null) {
            $query->where('id', '!=', $exceptSessionId);
        }

        $count = $query->update(['revoked_at' => now()]);

        if ($count > 0) {
            $this->audit->log('portal_sessions_revoked_all', $tutor, [
                'revoked_count' => $count,
                'except_session_id' => $exceptSessionId,
                'reason' => $reason,
            ], $ip);
        }

        return $count;
    }

    /**
     * Remove códigos OTP e sessões já expirados/revogados antigos para higiene do banco.
     *
     * @return array{codes: int, sessions: int}
     */
    public function pruneExpired(?int $olderThanDays = null): array
    {
        $days = max(1, $olderThanDays ?? (int) config('portal.session.prune_after_days', 7));
        $cutoff = now()->subDays($days);

        $deletedCodes = TutorLoginCode::where(function ($q) use ($cutoff) {
            $q->where('expires_at', '<', $cutoff)
                ->orWhere(function ($sub) use ($cutoff) {
                    $sub->whereNotNull('consumed_at')->where('consumed_at', '<', $cutoff);
                });
        })->delete();

        $deletedSessions = TutorPortalSession::where(function ($q) use ($cutoff) {
            $q->where('expires_at', '<', $cutoff)
                ->orWhere(function ($sub) use ($cutoff) {
                    $sub->whereNotNull('revoked_at')->where('revoked_at', '<', $cutoff);
                });
        })->delete();

        return [
            'codes' => $deletedCodes,
            'sessions' => $deletedSessions,
        ];
    }
}
