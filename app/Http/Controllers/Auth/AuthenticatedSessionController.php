<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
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
    public function create(Request $request)
    {
        // Nunca herdar um destino pendente do Portal do Tutor ou Loja Pública no login da Área da Equipe.
        $intended = $request->session()->get('url.intended');
        if (is_string($intended) && $this->sanitizeStaffIntendedUrl($intended, $request) === null) {
            $request->session()->forget('url.intended');
        }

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

        $rawIntended = $request->session()->pull('url.intended');
        $safeIntended = $this->sanitizeStaffIntendedUrl(is_string($rawIntended) ? $rawIntended : null, $request);

        $request->session()->regenerate();

        // Remove qualquer cookie/token antigo de "lembrar-me" e gera token exclusivo de sessão por aba/janela
        $user = Auth::guard('web')->user();
        if ($user && !empty($user->remember_token)) {
            $user->forceFill(['remember_token' => null])->save();
        }
        Cookie::queue(Cookie::forget(Auth::guard('web')->getRecallerName()));
        $request->session()->put('tab_guard_token', Str::random(40));
        $request->session()->put('tab_guard_pending_seed', true);

        return $safeIntended !== null
            ? redirect()->to($safeIntended)
            : redirect()->to(RouteServiceProvider::HOME);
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

        return redirect()->route('home');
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

    /**
     * Garante que o login da Área da Equipe jamais redirecione para rotas do Portal do Tutor,
     * páginas públicas ou hosts externos — aceitando apenas destinos administrativos válidos.
     */
    protected function sanitizeStaffIntendedUrl(?string $intended, Request $request): ?string
    {
        if ($intended === null) {
            return null;
        }

        $intended = trim($intended);
        if ($intended === '') {
            return null;
        }

        $parsed = parse_url($intended);
        if ($parsed === false) {
            return null;
        }

        if (isset($parsed['host'])) {
            $requestHost = strtolower((string) $request->getHost());
            $intendedHost = strtolower((string) $parsed['host']);
            if ($intendedHost !== $requestHost) {
                return null;
            }
        }

        $path = '/' . ltrim((string) ($parsed['path'] ?? '/'), '/');
        $normalizedPath = rtrim(strtolower($path), '/') ?: '/';

        $blockedPrefixes = [
            '/portal',
            '/loja',
            '/login',
            '/logout',
            '/forgot-password',
            '/reset-password',
            '/servicos',
            '/a-clinica',
            '/contato',
            '/instalar-app',
            '/offline',
            '/pwa',
        ];

        if ($normalizedPath === '/') {
            return null;
        }

        foreach ($blockedPrefixes as $prefix) {
            if ($normalizedPath === $prefix || str_starts_with($normalizedPath, $prefix . '/')) {
                return null;
            }
        }

        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';

        return $path . $query;
    }
}
