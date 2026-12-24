<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Con el JIT de PHP 8.3 activo (modo «tracing»), la librería CBOR que lee las
 * claves de acceso llega a calcular mal la longitud de un campo justo cuando
 * el JIT compila ese bucle: `CBOR\Utils::binToInt("\x20")` devuelve 1568 en
 * lugar de 32. El alta o el acceso fallaban entonces de vez en cuando con
 * «Out of range. Expected: 1568, read: 32» o «Invalid credential format».
 *
 * Apagar el JIT solo en estas peticiones lo evita y no afecta al resto de la
 * app. Si el JIT no está activo, no cambia nada.
 */
class DisableJitForPasskeys
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('passkey.*') && self::jitEnabled()) {
            ini_set('opcache.jit', 'off');
        }

        return $next($request);
    }

    public static function jitEnabled(): bool
    {
        if (! function_exists('opcache_get_status')) {
            return false;
        }

        $status = @opcache_get_status(false);

        return is_array($status) && ($status['jit']['on'] ?? false) === true;
    }
}
