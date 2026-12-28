<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// Cuentas recién creadas, sin colecciones ni jugadores, y un juego de BGG
// que ya está en el catálogo de otra cuenta. Cada ejecución crea las suyas,
// así la prueba pasa sola o dentro de la batería.
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')
    || DB::connection()->getDriverName() !== 'sqlite'
    || DB::connection()->getDatabaseName() !== getenv('DB_DATABASE')
    || basename(DB::connection()->getDatabaseName()) !== 'browser.sqlite') {
    throw new RuntimeException('Se requiere la base SQLite temporal de las pruebas.');
}

$account = fn (string $name): User => User::factory()->create([
    'name' => $name,
    'email' => Str::lower(Str::random(10)).'@example.test',
    'password' => Hash::make(getenv('BROWSER_PASSWORD')),
]);

$owner = User::query()->where('email', 'clover@example.test')->firstOrFail();
$bggId = 800000 + random_int(1, 99999);
$catalogGame = Game::create([
    'name' => "Ficha compartida {$bggId}",
    'bgg_id' => $bggId,
    'min_players' => 2,
    'max_players' => 4,
    'is_active' => true,
]);
$catalogGame->collections()->attach(
    GameCollection::query()->where('created_by', $owner->id)->firstOrFail()
);

echo json_encode([
    'manual' => $account('Nora Nueva')->email,
    'catalog' => $account('Nico Nuevo')->email,
    'catalogGame' => ['id' => $catalogGame->id, 'name' => $catalogGame->name, 'bggId' => $bggId],
]);
