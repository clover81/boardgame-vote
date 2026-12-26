<?php

use App\Models\Meetup;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Datos extra del recorrido de registro: una sesión sin votación de hace
// dos días, para asociarle la partida. Se crea al empezar esa prueba (y no
// en seed.php) para no alterar las pantallas que revisan las anteriores.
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
$meetup = Meetup::create([
    'created_by' => $owner->id,
    'name' => 'Sesión sin votación',
    'starts_on' => now('Europe/Madrid')->subDays(2)->toDateString(),
    'first_game_time' => '18:00',
    'status' => 'closed',
    'skip_voting' => true,
    'notify_by_email' => false,
]);

echo json_encode(['meetup' => $meetup->id, 'starts_on' => $meetup->starts_on->toDateString()]);
