<?php

require __DIR__.'/lib.php';
use App\Models\Game;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// Primer juego de una cuenta sin colecciones: varias pestañas lo envían a
// la vez, a veces mientras otra crea una colección a mano. Cada petición
// va por su propia conexión MySQL (un proceso del servidor por petición).
$h = inertiaHeaders();
$password = Hash::make('password');

$newAccount = function () use ($password): array {
    $email = 'primera-'.Str::lower(Str::random(8)).'@example.test';
    $id = DB::table('users')->insertGetId([
        'name' => 'Cuenta nueva', 'email' => $email, 'email_verified_at' => now(),
        'password' => $password, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$id, Client::login($email)];
};

$game = fn (string $name): array => [
    'name' => $name, 'min_players' => 2, 'max_players' => 4,
    'game_modes' => ['competitive'], 'ideal_player_counts' => [2], 'first_collection' => 1,
];

$collectionsOf = fn (int $userId) => DB::table('game_collections')->where('created_by', $userId)->get(['id', 'name']);
$gamesIn = fn (int $collectionId) => DB::table('game_collection_game')->where('game_collection_id', $collectionId)->count();
$no500 = fn (array $responses): bool => collect($responses)->every(fn ($r) => $r['status'] > 0 && $r['status'] < 500);

// 1. Seis pestañas guardan a la vez su primer juego, en varias cuentas.
$problems = [];
$all = [];
foreach (range(1, 8) as $round) {
    [$userId, $client] = $newAccount();
    $r = run(array_map(fn ($i) => $client->copy()->handle('POST', '/games', $game("Primero $round-$i"), $h), range(1, 6)));
    $all = [...$all, ...$r];
    $collections = $collectionsOf($userId);
    if ($collections->count() !== 1 || $collections[0]->name !== 'Mi colección'
        || $gamesIn($collections[0]->id) !== 6 || ! collect($r)->every(fn ($x) => $x['status'] === 302)) {
        $problems[] = "ronda $round: colecciones {$collections->count()}, juegos "
            .($collections->isEmpty() ? 0 : $gamesIn($collections[0]->id)).', respuestas '.statuses($r).' '.outcome($client, $r[0], $h);
    }
}
report('Primer juego desde 6 pestañas a la vez (8 cuentas)', $problems === [] && $no500($all),
    $problems === [] ? 'una colección con los 6 juegos en cada cuenta; respuestas '.statuses($all) : implode(' · ', $problems));

// 2. Mientras tres pestañas guardan el primer juego, otra crea «Casa».
//    Cada juego acaba en «Mi colección» o se rechaza pidiendo elegir; nunca
//    queda un juego sin colección ni una colección repetida.
$problems = [];
$all = [];
foreach (range(1, 8) as $round) {
    [$userId, $client] = $newAccount();
    $handles = array_map(fn ($i) => $client->copy()->handle('POST', '/games', $game("Con casa $round-$i"), $h), range(1, 3));
    array_splice($handles, $round % 4, 0, [$client->copy()->handle('POST', '/collections', ['name' => 'Casa'], $h)]);
    $r = run($handles);
    $all = [...$all, ...$r];
    $collections = $collectionsOf($userId)->pluck('name')->sort()->values()->all();
    $saved = DB::table('games')->where('name', 'like', "Con casa $round-%")->pluck('id');
    $orphans = $saved->filter(fn ($id) => ! DB::table('game_collection_game')->where('game_id', $id)->exists())->count();
    $mine = $collectionsOf($userId)->firstWhere('name', 'Mi colección');
    if (! in_array('Casa', $collections, true) || count($collections) !== count(array_unique($collections))
        || $orphans !== 0 || $saved->count() !== ($mine ? $gamesIn($mine->id) : 0)) {
        $problems[] = "ronda $round: colecciones ".implode('/', $collections).", juegos {$saved->count()}, sin colección $orphans";
    }
}
report('Primer juego mientras otra pestaña crea una colección', $problems === [] && $no500($all),
    $problems === [] ? 'sin juegos sueltos ni colecciones repetidas; respuestas '.statuses($all) : implode(' · ', $problems));

// 3. Un juego que ya está en el catálogo, añadido desde dos pestañas a la
//    vez que se guarda otro juego nuevo.
$problems = [];
$all = [];
foreach (range(1, 8) as $round) {
    [$userId, $client] = $newAccount();
    $catalog = Game::create(['name' => "Catálogo $round ".Str::random(4), 'bgg_id' => 700000 + random_int(1, 99999) * 10 + $round, 'min_players' => 2, 'max_players' => 4, 'is_active' => true]);
    $r = run([
        $client->copy()->handle('POST', "/games/{$catalog->id}/collections/attach", ['collection_ids' => [], 'first_collection' => 1], $h),
        $client->copy()->handle('POST', "/games/{$catalog->id}/collections/attach", ['collection_ids' => [], 'first_collection' => 1], $h),
        $client->copy()->handle('POST', '/games', $game("Junto al catálogo $round"), $h),
    ]);
    $all = [...$all, ...$r];
    $collections = $collectionsOf($userId);
    if ($collections->count() !== 1 || $gamesIn($collections[0]->id) !== 2 || ! collect($r)->every(fn ($x) => $x['status'] === 302)) {
        $problems[] = "ronda $round: colecciones {$collections->count()}, juegos "
            .($collections->isEmpty() ? 0 : $gamesIn($collections[0]->id)).', respuestas '.statuses($r).' '.outcome($client, $r[0], $h);
    }
}
report('Juego del catálogo desde dos pestañas y otro nuevo a la vez', $problems === [] && $no500($all),
    $problems === [] ? 'una colección con los dos juegos; respuestas '.statuses($all) : implode(' · ', $problems));
