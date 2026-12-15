<?php

use App\Jobs\GenerateGameDescription;
use App\Jobs\Middleware\WaitWhileDescriptionsPaused;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\GameDescriptionGenerator;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Str;

beforeEach(function () {
    config()->set('services.game_descriptions.enabled', true);

    $this->owner = User::factory()->create();

    $this->collection = GameCollection::create([
        'created_by' => $this->owner->id,
        'name' => 'Mi colección',
    ]);

    $this->game = Game::create([
        'bgg_id' => 987654,
        'name' => 'Juego de prueba',
        'min_players' => 2,
        'max_players' => 4,
        'short_description' => 'Original BGG',
        'description_source' => 'bgg',
        'is_active' => true,
    ]);
});

test('no consume IA si el juego ya no pertenece a ninguna colección', function () {
    $generator = $this->mock(GameDescriptionGenerator::class);
    $generator->shouldNotReceive('generate');

    (new GenerateGameDescription(
        $this->game->id, 987654, 'Original BGG',
        $this->owner->id
    ))->handle($generator);

    expect($this->game->fresh()->full_description)->toBeNull();
});

test('no consume IA para una colección de otro propietario', function () {
    $other = GameCollection::create([
        'created_by' => User::factory()->create()->id,
        'name' => 'Otra colección',
    ]);

    $other->games()->attach($this->game->id);

    $generator = $this->mock(GameDescriptionGenerator::class);
    $generator->shouldNotReceive('generate');

    (new GenerateGameDescription(
        $this->game->id, 987654, 'Original BGG',
        $this->owner->id
    ))->handle($generator);

    expect($this->game->fresh()->description_source)->toBe('bgg');
});

test('genera y guarda para un juego que sigue en mi colección', function () {
    $this->collection->games()->attach($this->game->id);

    $generator = $this->mock(GameDescriptionGenerator::class);
    $generator->shouldReceive('generate')->once()->andReturn([
        'short_description' => 'Resumen en español',
        'full_description' => 'Descripción completa en español',
    ]);

    (new GenerateGameDescription(
        $this->game->id, 987654, 'Original BGG',
        $this->owner->id
    ))->handle($generator);

    $game = $this->game->fresh();

    expect($game->description_source)->toBe('generated')
        ->and($game->short_description)->toBe('Resumen en español')
        ->and($game->full_description)->toBe('Descripción completa en español');
});

test('no guarda si se retira el juego mientras responde la IA', function () {
    $this->collection->games()->attach($this->game->id);

    $generator = $this->mock(GameDescriptionGenerator::class);
    $generator->shouldReceive('generate')->once()->andReturnUsing(
        function () {
            $this->collection->games()->detach($this->game->id);

            return [
                'short_description' => 'Resumen generado',
                'full_description' => 'Descripción generada',
            ];
        }
    );

    (new GenerateGameDescription(
        $this->game->id, 987654, 'Original BGG',
        $this->owner->id
    ))->handle($generator);

    expect($this->game->fresh()->description_source)->toBe('bgg')
        ->and($this->game->fresh()->full_description)->toBeNull();
});

test('los trabajos antiguos siguen funcionando si el juego pertenece a una colección', function () {
    $this->collection->games()->attach($this->game->id);

    $generator = $this->mock(GameDescriptionGenerator::class);
    $generator->shouldReceive('generate')->once()->andReturn([
        'short_description' => 'Resumen generado',
        'full_description' => 'Descripción generada',
    ]);

    (new GenerateGameDescription(
        $this->game->id, 987654, 'Original BGG'
    ))->handle($generator);

    expect($this->game->fresh()->description_source)->toBe('generated');
});

test('un trabajo antiguo serializado sin ownerId sigue funcionando', function () {
    $this->collection->games()->attach($this->game->id);

    $generator = $this->mock(GameDescriptionGenerator::class);
    $generator->shouldReceive('generate')->once()->andReturn([
        'short_description' => 'Resumen español',
        'full_description' => 'Descripción completa española',
    ]);

    $job = new GenerateGameDescription(
        $this->game->id,
        987654,
        'Original BGG'
    );

    // Simular un trabajo guardado antes de existir ownerId.
    unset($job->ownerId);

    $restored = unserialize(serialize($job), [
        'allowed_classes' => true,
    ]);

    $restored->handle($generator);

    expect($this->game->fresh()->description_source)
        ->toBe('generated');
});

test('un trabajo retirado no consume cuota del limitador', function () {
    $job = new GenerateGameDescription(
        $this->game->id,
        987654,
        'Original BGG',
        $this->owner->id
    );

    expect($job->middleware())->toBe([]);
});

test('un trabajo valido espera la pausa y conserva el limitador', function () {
    $this->collection->games()->attach($this->game->id);

    $job = new GenerateGameDescription(
        $this->game->id,
        987654,
        'Original BGG',
        $this->owner->id
    );

    $middleware = $job->middleware();

    // La espera (IA desactivada, en pausa o tras un 429) va antes que el
    // limitador preventivo.
    expect($middleware)->toHaveCount(2)
        ->and($middleware[0])->toBeInstanceOf(
            WaitWhileDescriptionsPaused::class
        )
        ->and($middleware[1])->toBeInstanceOf(
            RateLimited::class
        );
});

test('un trabajo antiguo retirado tampoco consume cuota', function () {
    $job = new GenerateGameDescription(
        $this->game->id,
        987654,
        'Original BGG'
    );

    unset($job->ownerId);

    $restored = unserialize(serialize($job));

    expect($restored->middleware())->toBe([]);
});

test('un resumen BGG sustituido antes de ejecutar no consume cuota ni llama a la IA', function () {
    $this->collection->games()->attach($this->game->id);
    $job = new GenerateGameDescription($this->game->id, 987654, 'Original BGG', $this->owner->id);
    $this->game->update(['short_description' => 'Nuevo texto BGG']);
    $generator = $this->mock(GameDescriptionGenerator::class);
    $generator->shouldNotReceive('generate');

    expect($job->middleware())->toBe([]);
    $job->handle($generator);
    expect($this->game->fresh()->short_description)->toBe('Nuevo texto BGG');
});

test('la respuesta de IA no sobrescribe cambios realizados durante la petición', function (array $changes) {
    $this->collection->games()->attach($this->game->id);
    $generator = $this->mock(GameDescriptionGenerator::class);
    $generator->shouldReceive('generate')->once()->andReturnUsing(function () use ($changes) {
        $this->game->update($changes);

        return ['short_description' => 'Generado', 'full_description' => 'Respuesta antigua'];
    });

    (new GenerateGameDescription($this->game->id, 987654, 'Original BGG', $this->owner->id))->handle($generator);
    $this->assertDatabaseHas('games', ['id' => $this->game->id, 'full_description' => null, ...$changes]);
    expect($this->game->fresh()->short_description)->toBe($changes['short_description'] ?? 'Original BGG');
})->with([
    'nombre' => [['name' => 'Nuevo título']],
    'mayúsculas' => [['short_description' => 'ORIGINAL BGG']],
    'edición manual' => [['description_source' => 'manual', 'short_description' => 'Mi texto']],
    'otro juego BGG' => [['bgg_id' => 987655]],
]);

test('un texto largo sigue siendo válido con el resumen de 240 caracteres del importador', function () {
    $description = str_repeat('Descripción de BGG. ', 22);
    $this->collection->games()->attach($this->game->id);
    $this->game->update(['short_description' => Str::limit($description, 240)]);
    $generator = $this->mock(GameDescriptionGenerator::class);
    $generator->shouldReceive('generate')->once()->with($this->game->name, $description)
        ->andReturn(['short_description' => 'Resumen', 'full_description' => 'Completa']);

    (new GenerateGameDescription($this->game->id, 987654, $description))->handle($generator);
    expect($this->game->fresh()->full_description)->toBe('Completa');
});
