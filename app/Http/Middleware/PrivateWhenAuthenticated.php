<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Páginas públicas que, con sesión, incluyen datos personales (como la lista
 * «Me apetece jugar»): ninguna caché intermedia ni del navegador las guarda.
 */
class PrivateWhenAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->user() !== null) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
