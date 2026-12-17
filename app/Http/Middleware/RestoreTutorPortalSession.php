<?php

namespace App\Http\Middleware;

use App\Services\Portal\TutorPortalAuditLogger;
use App\Services\Portal\TutorSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RestoreTutorPortalSession
{
    public function __construct(
        protected TutorSessionService $sessions,
        protected TutorPortalAuditLogger $audit
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $cookieName = $this->sessions->cookieName();
        $hasCookie = is_string($request->cookie($cookieName)) && $request->cookie($cookieName) !== '';
        $persistentSession = $hasCookie ? $this->sessions->resolveFromRequest($request) : null;

        if (Auth::guard('tutor')->check()) {
            $currentTutor = Auth::guard('tutor')->user();
            $boundSessionId = $request->session()->get('tutor_portal_session_id');

            // Permite actingAs($tutor, 'tutor') apenas em testes automatizados quando não há cookie nem sessão vinculada.
            if (!$hasCookie && $boundSessionId === null && app()->runningUnitTests()) {
                return $next($request);
            }

            // A expiração é absoluta: atividade contínua não prolonga os 30 dias.
            if (
                !$persistentSession
                || !$currentTutor
                || $persistentSession->tutor_id !== $currentTutor->id
                || ($boundSessionId !== null && (int) $boundSessionId !== (int) $persistentSession->id)
            ) {
                Auth::guard('tutor')->logout();
                $request->session()->forget('tutor_portal_session_id');
                $request->session()->regenerateToken();

                $this->audit->log('portal_session_invalidated', $currentTutor, [
                    'reason' => !$persistentSession ? 'expired_or_revoked' : 'tutor_mismatch',
                ], $request->ip());

                return redirect()->route('portal.login')
                    ->withCookie($this->sessions->forgetCookie($request));
            }

            $request->attributes->set('tutor_portal_session', $persistentSession);

            if ($persistentSession->last_used_at === null || $persistentSession->last_used_at->lt(now()->subMinutes(5))) {
                $persistentSession->forceFill(['last_used_at' => now()])->save();
            }

            return $next($request);
        }

        if ($persistentSession && $persistentSession->tutor) {
            // Um cookie do Portal não pode coexistir com uma sessão administrativa.
            if (Auth::guard('web')->check()) {
                Auth::guard('web')->logout();
            }

            Auth::guard('tutor')->login($persistentSession->tutor);
            $request->session()->regenerate();
            $request->session()->put('tutor_portal_session_id', $persistentSession->id);
            $persistentSession->forceFill(['last_used_at' => now()])->save();

            $this->audit->log('portal_session_restored', $persistentSession->tutor, [
                'session_id' => $persistentSession->id,
            ], $request->ip());

            return $next($request);
        }

        // Cookie inválido, expirado ou revogado: limpa para evitar reutilização.
        if ($hasCookie) {
            $response = $next($request);
            $response->headers->setCookie($this->sessions->forgetCookie($request));

            return $response;
        }

        return $next($request);
    }
}
