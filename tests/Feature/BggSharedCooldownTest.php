<?php

use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggCollectionService;
use App\Services\BggExpansionImporter;
use App\Services\BggRequestCooldown;
use App\Services\BggRetryCooldown;
use App\Services\BggService;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->freezeSecond();
    config([
        'services.bgg.token' => 'ci-test-token',
        'services.bgg.base_url' => 'https://boardgamegeek.com/xmlapi2',
    ]);
    Http::preventStrayRequests();
});

test('una limitación real de BGG bloquea las consultas de otras colecciones y del buscador', function () {
    Http::fake(['*' => Http::response('', 429, ['Retry-After' => '1800'])]);

    expect(fn () => app(BggCollectionService::class)->preview('usuario-a'))
        ->toThrow(RuntimeException::class, 'HTTP 429');
    expect(app(BggRequestCooldown::class)->secondsRemaining())->toBe(1800);

    expect(fn () => app(BggCollectionService::class)->preview('usuario-b'))
        ->toThrow(RuntimeException::class, 'HTTP 429');
    expect(fn () => app(BggService::class)->search('juego sin caché'))
        ->toThrow(RuntimeException::class, 'HTTP 429');
    Http::assertSentCount(1);
});

test('la fecha HTTP de Retry-After se respeta sin acortar la espera existente', function () {
    $guard = app(BggRequestCooldown::class);
    $guard->observe(new Response(new PsrResponse(429, [
        'Retry-After' => now()->addHour()->toRfc7231String(),
    ])));
    expect($guard->secondsRemaining())->toBe(3600);

    $guard->observe(new Response(new PsrResponse(429, ['Retry-After' => '30'])));
    expect($guard->secondsRemaining())->toBe(3600);
});

test('una cabecera ausente o inválida conserva la espera preventiva', function (?string $header) {
    $guard = app(BggRequestCooldown::class);
    $guard->observe(new Response(new PsrResponse(429, $header === null ? [] : ['Retry-After' => $header])));

    expect($guard->secondsRemaining())->toBe(900);
})->with([[null], ['inválida'], ['30'], ['0']]);

test('el bloqueo local no prolonga una espera compartida y se libera al vencer', function () {
    $guard = app(BggRequestCooldown::class);
    $guard->observe(new Response(new PsrResponse(429)));
    $collection = GameCollection::forceCreate([
        'created_by' => User::factory()->create()->id,
        'name' => 'Otra colección',
        'bgg_username' => 'usuario-b',
    ]);
    $retry = app(BggRetryCooldown::class);

    $this->travel(890)->seconds();
    expect($retry->secondsRemaining($collection))->toBe(10)
        ->and($retry->register($collection))->toBe(10);

    $this->travel(10)->seconds();
    expect($guard->secondsRemaining())->toBe(0)
        ->and($retry->secondsRemaining($collection))->toBe(0);
    $guard->ensureAvailable();
});

test('las respuestas correctas no activan ni eliminan un bloqueo existente', function () {
    $guard = app(BggRequestCooldown::class);
    $guard->observe(new Response(new PsrResponse(202)));
    expect($guard->secondsRemaining())->toBe(0);
    $guard->observe(new Response(new PsrResponse(429)));
    $guard->observe(new Response(new PsrResponse(200)));
    expect($guard->secondsRemaining())->toBe(900);
});

test('las consultas de detalles de expansiones respetan y activan el bloqueo compartido', function () {
    $collection = GameCollection::forceCreate([
        'created_by' => User::factory()->create()->id,
        'name' => 'Colección de expansiones',
        'bgg_username' => 'usuario-expansiones',
    ]);
    $preview = [
        'games' => [],
        'expansions' => [['bgg_id' => 2001, 'name' => 'Expansión nueva']],
    ];
    $importer = app(BggExpansionImporter::class);
    $guard = app(BggRequestCooldown::class);
    Http::fake(['*' => Http::response('', 429, ['Retry-After' => '1800'])]);

    // Un bloqueo previo debe impedir incluso la primera consulta de detalles.
    $guard->observe(new Response(new PsrResponse(429)));
    expect(fn () => $importer->run($collection, false, $preview))
        ->toThrow(RuntimeException::class, 'HTTP 429');
    Http::assertNothingSent();

    $this->travel(900)->seconds();
    expect(fn () => $importer->run($collection, false, $preview))
        ->toThrow(RuntimeException::class, 'HTTP 429');
    expect($guard->secondsRemaining())->toBe(1800);

    expect(fn () => app(BggService::class)->search('juego sin caché'))
        ->toThrow(RuntimeException::class, 'HTTP 429');
    expect(fn () => $importer->run($collection, false, $preview))
        ->toThrow(RuntimeException::class, 'HTTP 429');
    Http::assertSentCount(1);
    $this->assertDatabaseCount('expansions', 0);
});
