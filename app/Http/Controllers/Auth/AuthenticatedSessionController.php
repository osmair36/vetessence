<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Tutor;
use App\Models\TutorPortalSession;
use App\Providers\RouteServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     *
     * @param  \App\Http\Requests\Auth\LoginRequest  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(LoginRequest $request)
    {
        $request->authenticate();

        // Trocar do Portal do Tutor para uma conta de equipe revoga o acesso persistente do tutor.
        $tutorSessions = app(\App\Services\Portal\TutorSessionService::class);
        $tutorToken = $request->cookie($tutorSessions->cookieName());
        if (is_string($tutorToken) && $tutorToken !== '') {
            $tutorSessions->revokeByPlainToken($tutorToken, 'staff_login_switch', $request->ip());
            Cookie::queue($tutorSessions->forgetCookie($request));
        }
        if (Auth::guard('tutor')->check()) {
            Auth::guard('tutor')->logout();
        }
        $request->session()->forget('tutor_portal_session_id');

        $request->session()->regenerate();

        // Remove qualquer cookie/token antigo de "lembrar-me" e gera token exclusivo de sessão por aba/janela
        $user = Auth::guard('web')->user();
        if ($user && !empty($user->remember_token)) {
            $user->forceFill(['remember_token' => null])->save();
        }
        Cookie::queue(Cookie::forget(Auth::guard('web')->getRecallerName()));
        $request->session()->put('tab_guard_token', Str::random(40));
        $request->session()->put('tab_guard_pending_seed', true);

        return redirect()->intended(RouteServiceProvider::HOME);
    }

    /**
     * Destroy an authenticated session.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Request $request)
    {
        $this->performFullLogout($request);

        return redirect()->route('login');
    }

    /**
     * Encerra a sessão automaticamente quando o usuário fechou a aba ou navegador e retornou ao sistema.
     */
    public function tabLogout(Request $request)
    {
        $this->performFullLogout($request);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'redirect' => route('login'),
            ]);
        }

        return redirect()->route('login');
    }

    protected function performFullLogout(Request $request): void
    {
        $recallerName = Auth::guard('web')->getRecallerName();
        $user = Auth::guard('web')->user();
        if ($user && !empty($user->remember_token)) {
            $user->forceFill(['remember_token' => null])->save();
        }

        Auth::guard('web')->logout();
        if (Auth::guard('tutor')->check()) {
            Auth::guard('tutor')->logout();
        }

        $tutorSessions = app(\App\Services\Portal\TutorSessionService::class);
        $tutorToken = $request->cookie($tutorSessions->cookieName());
        if (is_string($tutorToken) && $tutorToken !== '') {
            $tutorSessions->revokeByPlainToken($tutorToken, 'full_logout', $request->ip());
            Cookie::queue($tutorSessions->forgetCookie($request));
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Cookie::queue(Cookie::forget($recallerName));
    }
}
