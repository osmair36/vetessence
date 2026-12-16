<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Impede cache em navegador, proxies compartilhados ou Service Worker para
 * páginas autenticadas, dados clínicos, documentos, faturas, carrinho e fluxos de sessão do Portal do Tutor.
 */
class PortalNoStoreHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (
            $request->is('portal')
            || $request->is('portal/*')
            || $request->is('loja/carrinho')
            || $request->is('loja/carrinho/*')
        ) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        return $response;
    }
}
