<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Impede cache em navegador, proxies compartilhados ou Service Worker para
 * rotas autenticadas do Portal do Tutor, carrinho e páginas públicas que
 * renderizam token CSRF ou estado dependente de sessão (layouts.public).
 *
 * Exceção intencional: /offline é página estática pública sem CSRF nem sessão.
 */
class PortalNoStoreHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if ($request->is('offline')) {
            return $response;
        }

        if (
            $request->is('/')
            || $request->is('loja')
            || $request->is('loja/*')
            || $request->is('instalar-app')
            || $request->is('portal')
            || $request->is('portal/*')
        ) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        return $response;
    }
}
