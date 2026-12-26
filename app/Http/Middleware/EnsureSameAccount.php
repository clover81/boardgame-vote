<?php

namespace App\Http\Middleware;

use App\Support\GameWishlist;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una pestaña abierta con una cuenta no debe actuar con otra.
 *
 * Las cookies de sesión son comunes a todas las pestañas: si en otra se cierra
 * sesión y se entra con otra cuenta, un formulario abierto antes se enviaría
 * con la cuenta nueva. Cada visita de Inertia lleva la cuenta para la que se
 * pintó la página de origen (X-Clover-Account). Si no coincide con la de la
 * sesión, no se ejecuta nada: se recarga la página con la cuenta actual y,
 * si era un envío, con un aviso.
 *
 * Las visitas de lectura también se comprueban: así una recarga en segundo
 * plano nunca cambia en silencio la cuenta de una página ya abierta, y la
 * cuenta de la página siempre es la de su origen.
 *
 * Sin la cabecera (versiones anteriores de la app, peticiones que no son de
 * Inertia) o sin sesión iniciada no se cambia nada: inicio de sesión, claves
 * de acceso y enlaces públicos siguen igual, y la falta de sesión la sigue
 * gestionando el middleware de autenticación.
 */
class EnsureSameAccount
{
    public const MESSAGE = 'Has cambiado de cuenta en otra pestaña. No se ha guardado nada: revisa la página con la cuenta actual antes de volver a intentarlo.';

    public function handle(Request $request, Closure $next): Response
    {
        $expected = $request->header(GameWishlist::ACCOUNT_HEADER);
        $user = $request->user();

        if (
            ! $request->header('X-Inertia')
            || ! is_string($expected)
            || ! ctype_digit($expected)
            || $user === null
            || (string) $user->getAuthIdentifier() === $expected
        ) {
            return $next($request);
        }

        if ($request->isMethod('GET')) {
            // Una precarga (al pasar por un enlace) no escribe nada: recargar
            // abriría una página que no se ha pulsado. Al pulsarla se muestra
            // con la cuenta actual.
            if ($request->header('Purpose') === 'prefetch') {
                return $next($request);
            }

            return Inertia::location($request->fullUrl());
        }

        $request->session()->flash('error', self::MESSAGE);

        return Inertia::location($this->originUrl($request));
    }

    /** Página desde la que se envió, si es de esta aplicación. */
    private function originUrl(Request $request): string
    {
        $referer = $request->headers->get('referer');

        if (is_string($referer) && parse_url($referer, PHP_URL_HOST) === $request->getHost()) {
            return $referer;
        }

        return route('dashboard');
    }
}
