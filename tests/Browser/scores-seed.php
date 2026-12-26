<?php

use App\Models\Game;
use App\Models\GameCollection;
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

echo json_encode(['poll' => $poll->id]);
