<?php

// Intercalado determinista: una conexión aparte hace de «borrado en curso»
// (bloquea, borra y confirma) mientras llega la otra petición.
require __DIR__.'/lib.php';

use App\Models\Play;
use App\Support\PlayForm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$seed = seedData();
$owner = $seed['owners'][0];
$inertia = inertiaHeaders();
$org = Client::login($owner['email']);
$db = DB::connection()->getConfig();
$pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['database']}", $db['username'], $db['password']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$interleave = function (string $name, callable $lockAndDelete, $handle, callable $check) use ($pdo) {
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
    // Pendiente (A4): un borrado a mitad de la petición acaba en error 500.
    report($name, $status !== 500, 'HTTP '.$status.($status === 500 ? ' ('.trim($t[1] ?? '').')' : '').' '.$check(), 'A4');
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
    fn () => 'partidas '.DB::table('plays')->where('game_id', $game)->count());

// 2. Partida con una expansión que se está borrando.
$expansion = DB::table('expansions')->insertGetId(['game_id' => $owner['games'][0], 'name' => 'Exp borrar '.Str::random(4), 'is_active' => true, 'is_informational' => false, 'created_at' => now(), 'updated_at' => now()]);
$interleave('Partida con una expansión que se borra en ese momento',
    function ($pdo) use ($expansion) {
        $pdo->query("select id from expansions where id = $expansion for update")->fetchAll();
        $pdo->exec("delete from expansions where id = $expansion");
    },
    $org->handle('POST', '/plays', ['submission_key' => (string) Str::uuid(), 'game_ids' => [$owner['games'][0]], 'expansion_ids' => [$owner['games'][0] => $expansion], 'player_ids' => [$owner['players'][0]], 'played_at' => '2026-12-25'], $inertia),
    fn () => 'partidas '.DB::table('plays')->where('expansion_id', $expansion)->count());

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
    fn () => 'candidatos '.DB::table('poll_candidates')->where('poll_id', $pollId)->count());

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
    fn () => 'expansión de la partida '.json_encode(DB::table('plays')->where('id', $play->id)->value('expansion_id')));
