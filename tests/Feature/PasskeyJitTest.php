<?php

use App\Http\Middleware\DisableJitForPasskeys;
use Symfony\Component\Process\Process;

/**
 * Con el JIT de PHP activo, la librería CBOR llegaba a leer mal una clave de
 * acceso justo cuando el JIT compilaba su bucle, y el alta o el acceso
 * fallaban de vez en cuando. Se ejecuta en un PHP aparte con el JIT
 * encendido, como en GitHub Actions.
 */
function runWithJit(bool $middleware): array
{
    $process = new Process(array_filter([
        PHP_BINARY,
        '-d', 'opcache.enable_cli=1',
        '-d', 'opcache.jit=1235',
        '-d', 'opcache.jit_buffer_size=64M',
        base_path('tests/Scripts/passkey-jit.php'),
        $middleware ? '--middleware' : null,
    ]));
    $process->mustRun();

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

test('las rutas de claves de acceso leen la clave sin fallos con el JIT activo', function () {
    // El fallo no sale en todas las ejecuciones: se repite varias veces.
    foreach (range(1, 3) as $attempt) {
        $result = runWithJit(middleware: true);

        if (! $result['jit_at_start']) {
            $this->markTestSkipped('Este PHP no tiene OPcache con JIT.');
        }

        expect($result['jit'])->toBe('off')
            ->and($result['failures'])->toBe(0);
    }
});

test('el middleware se aplica a todas las rutas de claves de acceso', function () {
    // Una petición cualquiera pasa al router los grupos de middleware.
    $this->get('/login');
    $router = app('router');
    $routes = collect($router->getRoutes()->getRoutesByName())
        ->filter(fn ($route, $name) => str_starts_with($name, 'passkey.'));

    expect($routes)->toHaveCount(7);
    $routes->each(fn ($route) => expect($router->gatherRouteMiddleware($route))
        ->toContain(DisableJitForPasskeys::class));
});
