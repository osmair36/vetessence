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
        if (!Auth::guard('tutor')->check()) {
            $plainToken = $request->cookie('tutor_portal_session');
            if (is_string($plainToken) && strlen($plainToken) >= 40) {
                $session = TutorPortalSession::with('tutor')
                    ->where('token_hash', hash('sha256', $plainToken))
                    ->whereNull('revoked_at')
                    ->where('expires_at', '>', now())
                    ->first();

                if ($session && $session->tutor) {
                    // Um cookie do Portal não pode coexistir com uma sessão administrativa.
                    Auth::guard('web')->logout();
                    Auth::guard('tutor')->login($session->tutor);
                    $request->session()->regenerate();
                    $session->forceFill(['last_used_at' => now()])->save();
                }
            }
        }

        return $next($request);
    }
}
