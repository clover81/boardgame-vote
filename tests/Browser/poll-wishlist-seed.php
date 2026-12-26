<?php

use App\Models\Game;
use App\Models\Player;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Listas «Me apetece jugar» para preparar una votación: Ana y Bea las
// comparten; la cuenta de «Amigo del catálogo» no (su lista no cuenta).
// El organizador marca su jugador con «¿Eres tú?» y Dixit es ideal para 3.
// Se crea al empezar esa prueba para no alterar las anteriores.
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
$player = fn (string $name) => Player::query()->where('created_by', $owner->id)->where('name', $name)->firstOrFail();
$game = fn (string $name) => Game::query()->where('name', $name)->firstOrFail();
$wish = function (User $account, array $games) use ($game) {
    foreach ($games as $name) {
        DB::table('game_wishlist_items')->insertOrIgnore([
            'user_id' => $account->id, 'game_id' => $game($name)->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
};

foreach (['Ana' => ['Azul', 'Cascadia'], 'Bea' => ['Azul']] as $name => $games) {
    $account = User::factory()->create(['profile_player_id' => $player($name)->id, 'share_wishlist' => true]);
    $wish($account, $games);
}

$private = User::query()->where('email', 'favoritos@example.test')->firstOrFail();
$private->forceFill(['share_wishlist' => false])->save();
$wish($private, ['Dixit', 'Zendo']);

// El organizador se marca con «¿Eres tú?»: su lista cuenta solo cuando
// su jugador participa.
$self = Player::create(['created_by' => $owner->id, 'name' => 'Organizador', 'is_active' => true]);
$owner->forceFill(['self_player_id' => $self->id])->save();
// Las pruebas anteriores pueden haber dejado juegos en su lista.
DB::table('game_wishlist_items')->where('user_id', $owner->id)->delete();
$wish($owner, ['Cascadia']);

// Dixit es ideal para 3: las coincidencias quedan en «Otros compatibles».
$game('Dixit')->idealPlayerCounts()->firstOrCreate(['player_count' => 3]);

echo json_encode(['ok' => true]);
