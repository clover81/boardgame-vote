<?php

use App\Jobs\GenerateGameDescription;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    config()->set('services.game_descriptions.enabled', true);
    Queue::fake();

    $this->path = base_path('bgg_descripciones_completas.json');
    $this->backup = is_file($this->path) ? file_get_contents($this->path) : null;

    $collection = GameCollection::create(['created_by' => User::factory()->create()->id, 'name' => 'Mi colección']);

    // Cada entrada del JSON con su juego en la colección, pendiente de IA.
    $this->entry = function (int $n, array $game = []) use ($collection): array {
        $description = "Descripción original de BGG del juego número {$n}.";
        $model = Game::create([
            'bgg_id' => 1000 + $n,
            'name' => "Juego {$n}",
            'min_players' => 2,
            'max_players' => 4,
            'short_description' => Str::limit($description, 240),
            'description_source' => 'bgg',
            'is_active' => true,
            ...$game,
        ]);
        $collection->games()->attach($model->id);

        return [
            'id' => $model->id,
            'bgg_id' => 1000 + $n,
            'name' => "Juego {$n}",
            'description_bgg' => $description,
            'short_description_current' => Str::limit($description, 240),
        ];
    };
});

afterEach(function () {
    @unlink($this->path);
    if ($this->backup !== null) {
        file_put_contents($this->path, $this->backup);
    }
});

test('con --limit=1 encola el primer apto sin consultar todo el archivo', function () {
    $items = collect(range(1, 250))->map(fn (int $n) => ($this->entry)($n))->all();
    file_put_contents($this->path, json_encode($items));

    DB::enableQueryLog();
    $this->artisan('games:descriptions-queue', ['--limit' => 1, '--apply' => true])
        ->expectsOutputToContain('Juegos aptos seleccionados: 1')
        ->assertSuccessful();
    $gameQueries = collect(DB::getQueryLog())->filter(fn (array $q) => preg_match('/from [`"]games[`"]/', $q['query']) === 1);

    expect($gameQueries)->toHaveCount(1);
    Queue::assertPushed(GenerateGameDescription::class, 1);
    Queue::assertPushed(GenerateGameDescription::class, fn ($job) => $job->gameId === $items[0]['id']);
});

test('se salta los juegos no aptos y sigue en el bloque siguiente hasta el límite', function () {
    $items = [
        ($this->entry)(1, ['full_description' => 'Ya generada']),
        ($this->entry)(2, ['is_active' => false]),
        ($this->entry)(3, ['name' => 'Renombrado']),
        ($this->entry)(4, ['description_source' => 'manual']),
        ...collect(range(5, 105))->map(fn (int $n) => ($this->entry)($n, ['short_description' => 'Editado a mano']))->all(),
        ($this->entry)(106),
        ($this->entry)(107),
        ($this->entry)(108),
    ];
    file_put_contents($this->path, json_encode($items));

    $this->artisan('games:descriptions-queue', ['--limit' => 2, '--apply' => true])->assertSuccessful();

    Queue::assertPushed(GenerateGameDescription::class, 2);
    foreach ([$items[105], $items[106]] as $item) {
        Queue::assertPushed(GenerateGameDescription::class, fn ($job) => $job->gameId === $item['id']);
    }
});

test('una entrada inválida al final del archivo impide enviar nada', function () {
    file_put_contents($this->path, json_encode([($this->entry)(1), 'no es un juego']));

    $this->artisan('games:descriptions-queue', ['--limit' => 1, '--apply' => true])
        ->expectsOutputToContain('El JSON de BGG contiene un juego con datos inválidos.')
        ->assertFailed();

    Queue::assertNothingPushed();
});

test('un juego que falló hace poco se aparta y se sigue con el siguiente', function () {
    $items = collect(range(1, 3))->map(fn (int $n) => ($this->entry)($n))->all();
    file_put_contents($this->path, json_encode($items));

    // El primero falla de forma definitiva.
    $failing = new GenerateGameDescription($items[0]['id'], $items[0]['bgg_id'], 'x');
    $failing->failed(new RuntimeException('OpenAI HTTP 400'));

    $this->artisan('games:descriptions-queue', ['--limit' => 1, '--apply' => true])
        ->expectsOutputToContain('Omitidos por un fallo reciente: 1')
        ->assertSuccessful();
    Queue::assertPushed(GenerateGameDescription::class, fn ($job) => $job->gameId === $items[1]['id']);
    Queue::assertNotPushed(GenerateGameDescription::class, fn ($job) => $job->gameId === $items[0]['id']);

    // Pasado el plazo, vuelve a intentarse.
    $this->travel(GenerateGameDescription::FAILED_GAME_SECONDS + 1)->seconds();
    Queue::fake();
    $this->artisan('games:descriptions-queue', ['--limit' => 1, '--apply' => true])->assertSuccessful();
    Queue::assertPushed(GenerateGameDescription::class, fn ($job) => $job->gameId === $items[0]['id']);
});
