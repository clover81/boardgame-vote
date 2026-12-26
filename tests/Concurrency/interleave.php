<?php

// Intercalado determinista: una conexión aparte hace de «borrado en curso»
// (bloquea, borra y confirma) mientras llega la otra petición.
require __DIR__.'/lib.php';

use App\Models\Play;
use App\Support\PlayForm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

$seed = seedData();
$owner = $seed['owners'][0];
$inertia = inertiaHeaders();
$org = Client::login($owner['email']);
$db = DB::connection()->getConfig();
$pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['database']}", $db['username'], $db['password']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// $ok decide con el estado HTTP y la base ya confirmada; sin él, basta con
// no dar error 500.
$interleave = function (string $name, callable $lockAndDelete, $handle, callable $check, ?callable $ok = null) use ($pdo) {
    $pdo->beginTransaction();
    $lockAndDelete($pdo);
    $multi = curl_multi_init();
    curl_multi_add_handle($multi, $handle);
    $start = microtime(true);
    while (microtime(true) - $start < 1.0) {
        curl_multi_exec($multi, $active);
        usleep(10000);
    }
    $pdo->commit();
    do {
        curl_multi_exec($multi, $active);
        curl_multi_select($multi, 0.1);
    } while ($active);
    $raw = curl_multi_getcontent($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    preg_match('/<title>([^<]*)/', (string) $raw, $t);
    // Un borrado a mitad de la petición se explica (vuelta al formulario con
    // el error), nunca un error 500 ni datos a medias.
    report($name, $ok ? $ok($status) : $status !== 500, 'HTTP '.$status.($status === 500 ? ' ('.trim($t[1] ?? '').')' : '').' '.$check());
};

// 1. Partida nueva de un juego que se está borrando.
$game = DB::table('games')->insertGetId(['name' => 'Para borrar '.Str::random(4), 'min_players' => 1, 'max_players' => 4, 'game_mode' => 'competitive', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
DB::table('game_collection_game')->insert(['game_collection_id' => $owner['collections'][0], 'game_id' => $game, 'created_at' => now(), 'updated_at' => now()]);
$interleave('Partida de un juego que se borra en ese momento',
    function ($pdo) use ($game) {
        $pdo->query("select id from games where id = $game for update")->fetchAll();
        $pdo->exec("delete from game_collection_game where game_id = $game");
        $pdo->exec("delete from games where id = $game");
    },
    $org->handle('POST', '/plays', ['submission_key' => (string) Str::uuid(), 'game_ids' => [$game], 'player_ids' => [$owner['players'][0]], 'played_at' => '2026-12-25'], $inertia),
    fn () => 'partidas '.DB::table('plays')->where('game_id', $game)->count(),
    fn (int $status) => in_array($status, [302, 303], true) && ! DB::table('plays')->where('game_id', $game)->exists()
        && ! DB::table('games')->where('id', $game)->exists());

// 2. Partida con una expansión que se está borrando.
$expansion = DB::table('expansions')->insertGetId(['game_id' => $owner['games'][0], 'name' => 'Exp borrar '.Str::random(4), 'is_active' => true, 'is_informational' => false, 'created_at' => now(), 'updated_at' => now()]);
$interleave('Partida con una expansión que se borra en ese momento',
    function ($pdo) use ($expansion) {
        $pdo->query("select id from expansions where id = $expansion for update")->fetchAll();
        $pdo->exec("delete from expansions where id = $expansion");
    },
    $org->handle('POST', '/plays', ['submission_key' => (string) Str::uuid(), 'game_ids' => [$owner['games'][0]], 'expansion_ids' => [$owner['games'][0] => $expansion], 'player_ids' => [$owner['players'][0]], 'played_at' => '2026-12-25'], $inertia),
    fn () => 'partidas '.DB::table('plays')->where('expansion_id', $expansion)->count(),
    fn (int $status) => in_array($status, [302, 303], true) && ! DB::table('plays')->where('expansion_id', $expansion)->exists()
        && ! DB::table('expansions')->where('id', $expansion)->exists());

// 3. Candidato de un juego que se está borrando.
$game = DB::table('games')->insertGetId(['name' => 'Para borrar '.Str::random(4), 'min_players' => 1, 'max_players' => 8, 'game_mode' => 'competitive', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
DB::table('game_collection_game')->insert(['game_collection_id' => $owner['collections'][0], 'game_id' => $game, 'created_at' => now(), 'updated_at' => now()]);
$pollId = DB::table('polls')->insertGetId(['created_by' => $owner['user'], 'name' => 'Intercalado '.Str::random(4), 'token' => Str::random(32), 'status' => 'open',
    'single_choice' => false, 'ranking_slots' => 3, 'scoring_version' => 2, 'created_at' => now(), 'updated_at' => now()]);
DB::table('poll_game_collection')->insert(['poll_id' => $pollId, 'game_collection_id' => $owner['collections'][0], 'created_at' => now(), 'updated_at' => now()]);
$interleave('Candidato de un juego que se borra en ese momento',
    function ($pdo) use ($game) {
        $pdo->query("select id from games where id = $game for update")->fetchAll();
        $pdo->exec("delete from game_collection_game where game_id = $game");
        $pdo->exec("delete from games where id = $game");
    },
    $org->handle('POST', '/polls/'.$pollId.'/candidates', ['game_id' => $game], $inertia),
    fn () => 'candidatos '.DB::table('poll_candidates')->where('poll_id', $pollId)->count(),
    fn (int $status) => in_array($status, [302, 303], true) && ! DB::table('poll_candidates')->where('poll_id', $pollId)->exists());

// 4. Editar una partida cambiando a una expansión que se está borrando.
$play = DB::table('plays')->where('created_by', $owner['user'])->whereNull('poll_id')->where('game_id', $owner['games'][0])->first()
    ?? DB::table('plays')->where('created_by', $owner['user'])->whereNull('poll_id')->first();
$expansion = DB::table('expansions')->insertGetId(['game_id' => $play->game_id, 'name' => 'Exp borrar '.Str::random(4), 'is_active' => true, 'is_informational' => false, 'created_at' => now(), 'updated_at' => now()]);
$model = Play::find($play->id);
$interleave('Editar partida hacia una expansión que se borra',
    function ($pdo) use ($expansion) {
        $pdo->query("select id from expansions where id = $expansion for update")->fetchAll();
        $pdo->exec("delete from expansions where id = $expansion");
    },
    $org->handle('PUT', '/plays/'.$play->id, ['play_version' => PlayForm::editVersion($model), 'game_id' => $play->game_id, 'expansion_id' => $expansion,
        'played_at' => $play->played_at, 'player_ids' => $model->players()->pluck('players.id')->all()], $inertia),
    fn () => 'expansión de la partida '.json_encode(DB::table('plays')->where('id', $play->id)->value('expansion_id')),
    fn (int $status) => in_array($status, [302, 303], true)
        && DB::table('plays')->where('id', $play->id)->value('expansion_id') === $play->expansion_id);

// 5. Eliminar una cuenta mientras otra petición añade un juego a su única
// colección, todavía vacía. La otra conexión inserta sin confirmar: al
// comprobar qué se perdería aún no se ve, y antes el borrado en cascada se
// lo llevaba en cuanto se confirmaba. Nunca debe perderse ese juego.
$email = 'borrar-'.Str::lower(Str::random(6)).'@concurrency.test';
$user = DB::table('users')->insertGetId(['name' => 'Cuenta para borrar', 'email' => $email, 'password' => Hash::make('password'),
    'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
$collection = DB::table('game_collections')->insertGetId(['created_by' => $user, 'name' => 'Vacía', 'is_default' => true, 'is_public' => false,
    'bgg_sync_status' => 'idle', 'created_at' => now(), 'updated_at' => now()]);
$game = $owner['games'][0];
$account = Client::login($email);
$interleave('Eliminar la cuenta mientras se añade un juego a su colección vacía',
    function ($pdo) use ($collection, $game) {
        $pdo->exec("insert into game_collection_game (game_collection_id, game_id, created_at, updated_at) values ($collection, $game, now(), now())");
    },
    $account->handle('DELETE', '/settings/profile', ['password' => 'password'], $inertia),
    fn () => 'cuenta '.(DB::table('users')->where('id', $user)->exists() ? 'conservada' : 'eliminada')
        .', juego en la colección '.DB::table('game_collection_game')->where('game_collection_id', $collection)->count(),
    fn (int $status) => $status !== 500
        && DB::table('users')->where('id', $user)->exists()
        && DB::table('game_collection_game')->where('game_collection_id', $collection)->where('game_id', $game)->exists());
