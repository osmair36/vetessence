<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFeatureEnabled
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (!feature_enabled($feature, true)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Funcionalidade desativada.'], 404);
            }

            return redirect()->route('dashboard')
                ->with('warning', 'Esta funcionalidade está desativada nas configurações do sistema.');
        }

        return $next($request);
    }
}
