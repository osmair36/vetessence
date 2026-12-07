<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserCanLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user && method_exists($user, 'canAuthenticate') && !$user->canAuthenticate()) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Usuário desativado ou sem permissão de acesso.'], 403);
            }

            return redirect()->route('login')
                ->withErrors(['email' => 'Sua conta foi desativada ou não possui permissão de acesso ao sistema.']);
        }

        return $next($request);
    }
}
