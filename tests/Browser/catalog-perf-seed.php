<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

// Catálogo grande para medir el rendimiento (catalog-perf.mjs): una cuenta
// por tamaño, con N juegos repartidos en tres colecciones públicas,
// jugadores ideales, modalidades, dificultad, partidas en un tercio y
// portadas distintas servidas por la propia app.
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')
    || DB::connection()->getDriverName() !== 'sqlite'
    || basename(DB::connection()->getDatabaseName()) !== 'browser.sqlite') {
    throw new RuntimeException('Se requiere la base SQLite temporal de las pruebas.');
}

$size = (int) ($argv[1] ?? 0);
if ($size < 1) {
    throw new RuntimeException('Indica el número de juegos.');
}

$email = "catalogo{$size}@example.test";
if (User::query()->where('email', $email)->exists()) {
    return;
}

$now = now();
$owner = User::factory()->create(['email' => $email, 'password' => Hash::make((string) getenv('BROWSER_PASSWORD'))]);
$owner->forceFill(['catalog_share_token' => "catalogo-{$size}"])->save();

$collections = [];
foreach (['Casa', 'Club', 'Viajes'] as $i => $name) {
    $collections[] = DB::table('game_collections')->insertGetId([
        'created_by' => $owner->id, 'name' => $name, 'is_default' => $i === 0, 'is_public' => true,
        'created_at' => $now, 'updated_at' => $now,
    ]);
}
$player = DB::table('players')->insertGetId(['created_by' => $owner->id, 'name' => 'Ana', 'color' => 'violet', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
$other = DB::table('players')->insertGetId(['created_by' => $owner->id, 'name' => 'Bea', 'color' => 'teal', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);

$words = ['Azul', 'Cascadia', 'Dixit', 'Zendo', 'Catan', 'Carcassonne', 'Wingspan', 'Ark', 'Terra', 'Mystic', 'Vale', 'Brass', 'Root', 'Everdell', 'Splendor', 'Patchwork', 'Hanabi', 'Codenames', 'Arnak', 'Spirit'];
$modes = [['competitive'], ['cooperative'], ['competitive', 'solo'], ['semi_cooperative'], []];
mt_srand($size);

DB::transaction(function () use ($size, $words, $modes, $collections, $player, $other, $owner, $now) {
    for ($i = 1; $i <= $size; $i++) {
        $min = mt_rand(1, 3);
        $max = $min + mt_rand(0, 4);
        $mode = $modes[$i % count($modes)];
        $game = DB::table('games')->insertGetId([
            'name' => $words[$i % count($words)].' '.$words[intdiv($i, count($words)) % count($words)]." {$i}",
            'image_url' => getenv('APP_URL')."/apple-touch-icon.png?portada={$i}",
            'min_players' => $min, 'max_players' => $max,
            'min_playtime' => 15 * mt_rand(1, 4), 'max_playtime' => 30 * mt_rand(2, 6),
            'complexity' => $i % 7 === 0 ? null : mt_rand(100, 450) / 100,
            'game_mode' => $mode[0] ?? 'competitive',
            'game_modes' => json_encode($mode),
            'short_description' => 'Un juego de mesa para medir el catálogo con muchas fichas.',
            'bgg_id' => $i % 3 === 0 ? 1000000 * $size + $i : null,
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('game_collection_game')->insert(['game_collection_id' => $collections[0], 'game_id' => $game, 'created_at' => $now, 'updated_at' => $now]);
        if ($i % 4 === 0) {
            DB::table('game_collection_game')->insert(['game_collection_id' => $collections[1 + $i % 2], 'game_id' => $game, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (range($min, min($max, $min + 1)) as $count) {
            DB::table('game_ideal_player_counts')->insert(['game_id' => $game, 'player_count' => $count, 'created_at' => $now, 'updated_at' => $now]);
        }
        if ($i % 3 === 0) {
            foreach (range(1, 1 + $i % 4) as $n) {
                $play = DB::table('plays')->insertGetId(['created_by' => $owner->id, 'game_id' => $game,
                    'played_at' => $now->copy()->subDays($i + $n)->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
                DB::table('play_player')->insert([['play_id' => $play, 'player_id' => $player, 'is_winner' => true], ['play_id' => $play, 'player_id' => $other, 'is_winner' => false]]);
            }
        }
    }
});
