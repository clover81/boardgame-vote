<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Play;
use App\Models\Player;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Partidas propias para descargar el historial: una competitiva con
// ganadora y puntos, y una cooperativa con cero puntos del equipo y sin
// resultado. Así la prueba no depende de lo que dejen las anteriores.
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')
    || DB::connection()->getDriverName() !== 'sqlite'
    || DB::connection()->getDatabaseName() !== getenv('DB_DATABASE')
    || basename(DB::connection()->getDatabaseName()) !== 'browser.sqlite') {
    throw new RuntimeException('Se requiere la base SQLite temporal de las pruebas.');
}

$owner = User::query()->where('email', 'clover@example.test')->firstOrFail();
$collection = GameCollection::query()->where('created_by', $owner->id)->firstOrFail();
$player = fn (string $name) => Player::query()->where('created_by', $owner->id)->where('name', $name)->firstOrFail();
[$ana, $bea] = [$player('Ana'), $player('Bea')];

$game = function (string $name, string $mode) use ($collection): Game {
    $game = Game::create(['name' => $name, 'min_players' => 1, 'max_players' => 4, 'game_mode' => $mode, 'is_active' => true]);
    $collection->games()->attach($game);

    return $game;
};

$competitive = Play::create(['created_by' => $owner->id, 'game_id' => $game('Historial competitivo', 'competitive')->id, 'played_at' => '2026-12-21']);
$competitive->players()->attach([$ana->id => ['is_winner' => true, 'score' => 12.5], $bea->id => ['is_winner' => false, 'score' => 0]]);

$cooperative = Play::create(['created_by' => $owner->id, 'game_id' => $game('Historial cooperativo', 'cooperative')->id, 'played_at' => '2026-12-22', 'team_score' => 0]);
$cooperative->players()->attach([$ana->id => ['is_winner' => false], $bea->id => ['is_winner' => false]]);

echo json_encode(['competitive' => $competitive->id, 'cooperative' => $cooperative->id]);
