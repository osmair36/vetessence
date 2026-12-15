<?php

namespace App\Http\Middleware;

use App\Models\TutorPortalSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RestoreTutorPortalSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->cookie('tutor_portal_session');
        $persistentSession = null;

        if (is_string($plainToken) && strlen($plainToken) >= 40) {
            $persistentSession = TutorPortalSession::with('tutor')
                ->where('token_hash', hash('sha256', $plainToken))
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->first();
        }

        if (Auth::guard('tutor')->check()) {
            $currentTutor = Auth::guard('tutor')->user();

            // A expiração é absoluta: atividade contínua não prolonga os 30 dias.
            if (!$persistentSession || !$currentTutor || $persistentSession->tutor_id !== $currentTutor->id) {
                Auth::guard('tutor')->logout();

                return redirect()->route('portal.login')->withCookie(cookie()->forget('tutor_portal_session'));
            }

            $persistentSession->forceFill(['last_used_at' => now()])->save();

            return $next($request);
        }

        if ($persistentSession && $persistentSession->tutor) {
            // Um cookie do Portal não pode coexistir com uma sessão administrativa.
            Auth::guard('web')->logout();
            Auth::guard('tutor')->login($persistentSession->tutor);
            $request->session()->regenerate();
            $persistentSession->forceFill(['last_used_at' => now()])->save();
        }

        return $next($request);
    }
}
