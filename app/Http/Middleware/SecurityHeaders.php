<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad básicas. No cambian nada visible: impiden que la
 * app se cargue dentro de otra web, que el navegador adivine tipos de
 * archivo y que se vuelva a entrar por HTTP una vez visitada por HTTPS.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $defaults = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // Permite abrir ventanas (WhatsApp, Google Calendar) sin aislarlas.
            'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
        ];

        if (app()->isProduction()) {
            $defaults['Strict-Transport-Security'] = 'max-age=31536000';
        }

        // Una respuesta que ya fija la suya (p. ej. no-referrer) la conserva.
        foreach ($defaults as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        return $response;
    }
}
