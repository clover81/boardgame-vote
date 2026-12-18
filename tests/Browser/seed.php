<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Player;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')
    || DB::connection()->getDriverName() !== 'sqlite'
    || DB::connection()->getDatabaseName() !== getenv('DB_DATABASE')
    || basename(DB::connection()->getDatabaseName()) !== 'browser.sqlite'
    || filesize(DB::connection()->getDatabaseName()) !== 0) {
    throw new RuntimeException('Se requiere una base SQLite temporal vacía.');
}

if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}

$owner = User::factory()->create([
    'email' => 'clover@example.test',
    'password' => Hash::make(getenv('BROWSER_PASSWORD')),
]);

$collection = GameCollection::create([
    'created_by' => $owner->id,
    'name' => 'Colección de prueba',
    'is_default' => true,
]);

foreach (['Ana', 'Bea'] as $name) {
    Player::create(['created_by' => $owner->id, 'name' => $name, 'is_active' => true]);
}

foreach (['Azul', 'Cascadia'] as $name) {
    $game = Game::create([
        'name' => $name,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]);
    $collection->games()->attach($game);
}
