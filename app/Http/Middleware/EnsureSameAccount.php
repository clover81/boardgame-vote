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
 * con la cuenta nueva. Las peticiones de la app llevan la cuenta para la que
 * se pintó la página de origen (X-Clover-Account): todas las visitas de
 * Inertia y las peticiones fetch de la cuenta (avisos, «Me apetece jugar»).
 * Si no coincide con la de la sesión, no se ejecuta nada:
 *
 * - Inertia: se recarga la página con la cuenta actual y, si era un envío,
 *   con un aviso. Una navegación también se recarga, para que la cuenta de la
 *   página siempre sea la de su origen.
 * - JSON (fetch): 409 con el motivo, y la página avisa sin recargar.
 *
 * Sin la cabecera (versiones anteriores de la app, enlaces públicos) o sin
 * sesión iniciada no se cambia nada: inicio de sesión, claves de acceso y
 * enlaces de invitado siguen igual, y la falta de sesión la sigue gestionando
 * el middleware de autenticación.
 */
class EnsureSameAccount
{
    public const MESSAGE = 'Has cambiado de cuenta en otra pestaña. No se ha guardado nada: revisa la página con la cuenta actual antes de volver a intentarlo.';

    /** Motivo del 409 en JSON, para que el cliente lo distinga. */
    public const REASON = 'account_changed';

    public function handle(Request $request, Closure $next): Response
    {
        $expected = $request->header(GameWishlist::ACCOUNT_HEADER);
        $user = $request->user();

        if (
            ! is_string($expected)
            || ! ctype_digit($expected)
            || $user === null
            || (string) $user->getAuthIdentifier() === $expected
        ) {
            return $next($request);
        }

        if (! $request->header('X-Inertia')) {
            // Las peticiones fetch de la app piden JSON; una página normal
            // nunca lleva la cabecera, y si la llevara se deja como estaba.
            return $request->expectsJson()
                ? response()->json(['message' => self::MESSAGE, 'reason' => self::REASON], 409)
                : $next($request);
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

    /** Página desde la que se envió, si es de esta aplicación (mismo origen). */
    private function originUrl(Request $request): string
    {
        $referer = $request->headers->get('referer');
        $origin = $request->getSchemeAndHttpHost();

        if (is_string($referer) && ($referer === $origin || str_starts_with($referer, $origin.'/'))) {
            return $referer;
        }

        return route('dashboard');
    }
}
