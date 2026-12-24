<?php

// Lo lanza PasskeyJitTest en un PHP aparte con el JIT activado. Lee muchas
// veces la misma clave pública COSE, como al dar de alta o entrar con una
// clave de acceso, y cuenta las lecturas que fallan. Con «--middleware» pasa
// antes por DisableJitForPasskeys en una petición a passkey.store.

use App\Http\Middleware\DisableJitForPasskeys;
use CBOR\Decoder;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;
use Webauthn\StringStream;

require __DIR__.'/../../vendor/autoload.php';

$jitAtStart = DisableJitForPasskeys::jitEnabled();

if (in_array('--middleware', $argv, true)) {
    $request = Request::create('/user/passkeys', 'POST');
    $route = (new Route(['POST'], 'user/passkeys', []))->name('passkey.store');
    $request->setRouteResolver(fn () => $route);
    (new DisableJitForPasskeys)->handle($request, fn () => new Response);
}

$key = hex2bin('a5010203262001215820b4291b3e1a04d627fe641b24b8ae46ae3b2d846e50ebc525df8711b1acedd3dd22582018cae5aa845dfa2de7b3c2169bc7947bcc660171690a5234679ba4038a99bfe5');
$failures = 0;
for ($i = 0; $i < 2000; $i++) {
    try {
        Decoder::create()->decode(new StringStream($key));
    } catch (Throwable) {
        $failures++;
    }
}

echo json_encode(['jit_at_start' => $jitAtStart, 'jit' => ini_get('opcache.jit'), 'failures' => $failures]);
