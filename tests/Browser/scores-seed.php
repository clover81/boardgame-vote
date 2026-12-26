<?php

use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Datos de las puntuaciones desde una votación: un juego cooperativo y una
// votación cerrada con él y uno competitivo. Se crean al empezar la prueba
// para no alterar las pantallas que revisan las anteriores.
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
$cooperative = Game::create([
    'name' => 'Rescate en equipo',
    'min_players' => 1,
    'max_players' => 4,
    'game_mode' => 'cooperative',
    'image_url' => getenv('APP_URL').'/apple-touch-icon.png',
    'is_active' => true,
]);
GameCollection::query()->where('created_by', $owner->id)->firstOrFail()->games()->attach($cooperative);

$poll = Poll::create([
    'created_by' => $owner->id,
    'name' => 'Votación con puntos',
    'token' => 'PUNTOS1',
    'status' => 'closed',
]);
foreach ([Game::query()->where('name', 'Cascadia')->value('id'), $cooperative->id] as $gameId) {
    $poll->candidates()->create(['game_id' => $gameId]);
}

// Historial con puntos para las estadísticas de la ficha: Dixit (con una
// expansión aparte, ceros, negativos y una partida sin puntos) y el
// cooperativo con puntos del equipo.
$player = fn (string $name) => Player::query()->where('created_by', $owner->id)->where('name', $name)->firstOrFail();
[$ana, $bea] = [$player('Ana'), $player('Bea')];
$dixit = Game::query()->where('name', 'Dixit')->firstOrFail();
$odyssey = Expansion::create(['game_id' => $dixit->id, 'name' => 'Odisea', 'is_active' => true]);
$record = function (Game $game, string $date, array $scores, array $extra = []) use ($owner) {
    $play = Play::create(['created_by' => $owner->id, 'game_id' => $game->id, 'played_at' => $date, ...$extra]);
    foreach ($scores as $id => $score) {
        $play->players()->attach($id, ['score' => $score]);
    }
};
foreach ([
    ['2026-01-10', 18, 22], ['2026-02-07', 24, 19], ['2026-03-14', 0, 25],
    ['2026-04-11', 27, -3], ['2026-05-09', null, 21], ['2026-06-13', 31, 24.5], ['2026-07-11', 29, 31],
] as [$date, $anaScore, $beaScore]) {
    $record($dixit, $date, [$ana->id => $anaScore, $bea->id => $beaScore]);
}
$record($dixit, '2026-08-08', [$ana->id => 40, $bea->id => 36], ['expansion_id' => $odyssey->id]);
$record($dixit, '2026-09-12', [$ana->id => 35, $bea->id => 38], ['expansion_id' => $odyssey->id]);
foreach ([['2026-02-01', 'won', 12], ['2026-03-01', 'lost', 4], ['2026-04-01', 'won', 15], ['2026-05-01', 'lost', null]] as [$date, $result, $team]) {
    $record($cooperative, $date, [$ana->id => null, $bea->id => null], ['team_result' => $result, 'team_score' => $team]);
}

// Una sola jugadora con historial largo: 5 partidas antiguas de más de un
// millón y 60 recientes de pocos puntos (la media histórica queda por
// encima de la gráfica), y una expansión con números enormes.
$ledger = Game::create([
    'name' => 'Contabilidad',
    'min_players' => 1,
    'max_players' => 4,
    'game_mode' => 'competitive',
    'is_active' => true,
]);
GameCollection::query()->where('created_by', $owner->id)->firstOrFail()->games()->attach($ledger);
$audit = Expansion::create(['game_id' => $ledger->id, 'name' => 'Auditoría', 'is_active' => true]);
foreach (range(1, 5) as $n) {
    $record($ledger, '2024-0'.$n.'-01', [$ana->id => 1234567.5]);
}
foreach (range(0, 59) as $n) {
    $record($ledger, now()->parse('2025-01-01')->addDays($n * 5)->toDateString(), [$ana->id => 10 + $n % 7]);
}
foreach ([['2026-01-01', 98765432.1], ['2026-02-01', -98765432.1], ['2026-03-01', 5]] as [$date, $score]) {
    $record($ledger, $date, [$ana->id => $score], ['expansion_id' => $audit->id]);
}

echo json_encode(['poll' => $poll->id, 'dixit' => $dixit->id, 'cooperative' => $cooperative->id, 'ledger' => $ledger->id]);
