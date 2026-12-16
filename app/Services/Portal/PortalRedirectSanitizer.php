<?php

namespace App\Services\Portal;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Valida e normaliza destinos de redirecionamento pós-login OTP no Portal do Tutor.
 * Impede open redirect, rejeitando URLs externas, protocol-relative, caminhos inválidos
 * e rotas administrativas ou não protegidas pelo guard `tutor`.
 */
class PortalRedirectSanitizer
{
    /**
     * Rotas do Portal que nunca devem ser usadas como destino intended pós-login.
     *
     * @var array<int, string>
     */
    private const BLOCKED_ROUTE_NAMES = [
        'portal.home',
        'portal.login',
        'portal.login.code',
        'portal.login.verify',
        'portal.logout',
        'portal.register',
        'portal.password.request',
        'portal.password.reset',
    ];

    public function sanitize(?string $target, Request $request): ?string
    {
        if (!is_string($target)) {
            return null;
        }

        $target = trim($target);
        if ($target === '' || strlen($target) > 512) {
            return null;
        }

        // Bloqueia caracteres de controle, barras invertidas e tentativas de evasão
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $target) === 1) {
            return null;
        }

        // Bloqueia URLs protocol-relative (//evil.com)
        if (str_starts_with($target, '//')) {
            return null;
        }

        $parts = parse_url($target);
        if (!is_array($parts)) {
            return null;
        }

        // Bloqueia credenciais embutidas (user@host)
        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        // Se tiver esquema ou host, exige correspondência estrita com a mesma origem da requisição
        if (isset($parts['scheme']) || isset($parts['host'])) {
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            if (!in_array($scheme, ['http', 'https'], true)) {
                return null;
            }

            $host = strtolower((string) ($parts['host'] ?? ''));
            $requestHost = strtolower((string) $request->getHost());
            if ($host === '' || $host !== $requestHost) {
                return null;
            }

            if (isset($parts['port']) && (int) $parts['port'] !== (int) $request->getPort()) {
                return null;
            }
        }

        $path = (string) ($parts['path'] ?? '');
        if ($path === '' || !str_starts_with($path, '/portal/')) {
            return null;
        }

        // Bloqueia path traversal ou barras duplicadas
        if (str_contains($path, '..') || str_contains($path, '//')) {
            return null;
        }

        // Verifica se o caminho corresponde a uma rota GET autenticada real do Portal do Tutor
        try {
            $probe = Request::create($path, 'GET');
            $matched = Route::getRoutes()->match($probe);
        } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
            return null;
        }

        $routeName = (string) $matched->getName();
        if ($routeName === '' || !str_starts_with($routeName, 'portal.')) {
            return null;
        }

        if (in_array($routeName, self::BLOCKED_ROUTE_NAMES, true)) {
            return null;
        }

        $middlewares = $matched->gatherMiddleware();
        if (!in_array('auth:tutor', $middlewares, true)) {
            return null;
        }

        $query = isset($parts['query']) && is_string($parts['query']) ? $parts['query'] : '';

        return $query !== '' ? "{$path}?{$query}" : $path;
    }
}
