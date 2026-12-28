<?php

use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Play;
use App\Models\Player;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Partidas con expansión para editarlas cambiando de juego y volviendo:
// una competitiva y una cooperativa, cada una con otro juego de su tipo.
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
$vineyard = $game('Viñedos', 'competitive');
$tuscany = Expansion::create(['game_id' => $vineyard->id, 'name' => 'Toscana', 'is_active' => true]);
$game('Mercaderes', 'competitive');
$outbreak = $game('Brote', 'cooperative');
$lab = Expansion::create(['game_id' => $outbreak->id, 'name' => 'Laboratorio', 'is_active' => true]);
$game('Isla hundida', 'cooperative');

$record = function (Game $game, Expansion $expansion, array $players, array $extra = []) use ($owner): Play {
    $play = Play::create(['created_by' => $owner->id, 'game_id' => $game->id, 'expansion_id' => $expansion->id, 'played_at' => '2026-12-20', ...$extra]);
    foreach ($players as $id => $pivot) {
        $play->players()->attach($id, $pivot);
    }

    return $play;
};

echo json_encode([
    'competitive' => $record($vineyard, $tuscany, [
        $ana->id => ['is_winner' => true, 'score' => 31],
        $bea->id => ['is_winner' => false, 'score' => 24],
    ])->id,
    'cooperative' => $record($outbreak, $lab, [
        $ana->id => ['is_winner' => false, 'score' => null],
        $bea->id => ['is_winner' => false, 'score' => null],
    ], ['team_result' => 'won', 'team_score' => 12])->id,
    // Otra con expansión, para quitarla a propósito antes de cambiar.
    'removed' => $record($vineyard, $tuscany, [
        $ana->id => ['is_winner' => false, 'score' => null],
    ])->id,
]);
