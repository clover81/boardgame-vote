<?php

require __DIR__.'/lib.php';

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Play;
use App\Models\Poll;
use App\Support\PlayForm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$seed = seedData();
$owner = $seed['owners'][0];
$players = array_slice($owner['players'], 0, 4);
$inertia = ['X-Inertia: true', 'X-Inertia-Version: '.(app(HandleInertiaRequests::class)->version(request()) ?? '')];
$sessions = array_map(fn () => Client::login($owner['email']), range(1, 8));
$burst = function (callable $make) use ($sessions) {
    $handles = [];
    foreach ($sessions as $i => $s) {
        $handles[] = $make($s, $i);
    }

    return run($handles);
};
$no500 = fn ($r) => ! str_contains(statuses($r), '"500"');

// 1. El mismo formulario enviado 8 veces a la vez.
$key = (string) Str::uuid();
$game = $owner['games'][10];
$r = $burst(fn ($s) => $s->handle('POST', '/plays', [
    'submission_key' => $key, 'game_ids' => [$game], 'player_ids' => $players, 'played_at' => '2026-12-20',
    'scores' => [$game => [$players[0] => 10, $players[1] => 7]],
], $inertia));
$n = Play::where('submission_key', $key)->count();
report('Partida manual enviada 8 veces', $n === 1 && $no500($r), 'partidas '.$n.', respuestas '.statuses($r));

// 2. Registrar 8 veces a la vez la partida de una votación cerrada.
$poll = Poll::query()->where('created_by', $owner['user'])->where('status', 'closed')->whereDoesntHave('plays')->first();
if ($poll === null) {
    $poll = Poll::query()->where('created_by', $owner['user'])->where('status', 'open')->first();
    $poll->update(['status' => 'closed']);
}
$pollGame = $poll->candidates()->value('game_id');
$r = $burst(fn ($s) => $s->handle('POST', '/plays', [
    'poll_id' => $poll->id, 'game_ids' => [$pollGame], 'player_ids' => $players, 'played_at' => '2026-12-21',
], $inertia));
$n = Play::where('poll_id', $poll->id)->count();
report('Partida de votación registrada 8 veces', $n === 1 && $no500($r), 'partidas '.$n.', respuestas '.statuses($r));

// 3. Ocho ediciones simultáneas con la misma versión.
$play = Play::where('submission_key', $key)->firstOrFail();
$version = PlayForm::editVersion($play);
$r = $burst(fn ($s, $i) => $s->handle('PUT', '/plays/'.$play->id, [
    'play_version' => $version, 'game_id' => $game, 'played_at' => '2026-12-20', 'player_ids' => $players,
    'notes' => 'edición '.$i, 'scores' => [$players[0] => $i],
], $inertia));
$play->refresh();
$applied = collect($r)->filter(fn ($x) => $x['status'] === 302 || $x['status'] === 303)->count();
report('Ocho ediciones con la misma versión', $no500($r) && str_starts_with((string) $play->notes, 'edición '),
    'respuestas '.statuses($r).', notas finales «'.$play->notes.'», puntos '.$play->players()->where('player_id', $players[0])->value('score'));
// Cuántas se aplicaron de verdad: la versión cambia en cada guardado.
$errors = 0;
foreach ($sessions as $s) {
    $page = $s->send('GET', '/plays/'.$play->id.'/edit', [], $inertia);
}
DB::enableQueryLog();

// 4. Borrar un juego mientras se registra una partida de ese juego.
$victim = $owner['games'][590];
DB::table('plays')->where('game_id', $victim)->delete();
$handles = [];
foreach ($sessions as $i => $s) {
    $handles[] = $i % 2
        ? $s->handle('DELETE', '/games/'.$victim, [], $inertia)
        : $s->handle('POST', '/plays', ['submission_key' => (string) Str::uuid(), 'game_ids' => [$victim], 'player_ids' => $players, 'played_at' => '2026-12-22'], $inertia);
}
$r = run($handles);
$exists = DB::table('games')->where('id', $victim)->exists();
$plays = DB::table('plays')->where('game_id', $victim)->count();
report('Borrar juego y registrar partida a la vez', $no500($r) && ($exists || $plays === 0),
    'respuestas '.statuses($r).', juego existe '.json_encode($exists).', partidas '.$plays);

// 5. Borrar una expansión mientras se registra una partida con ella.
$expansion = DB::table('expansions')->whereIn('game_id', array_slice($owner['games'], 0, 600))
    ->whereNotExists(fn ($q) => $q->from('plays')->whereColumn('plays.expansion_id', 'expansions.id'))->first();
$handles = [];
foreach ($sessions as $i => $s) {
    $handles[] = $i % 2
        ? $s->handle('DELETE', '/games/'.$expansion->game_id.'/expansions/'.$expansion->id, [], $inertia)
        : $s->handle('POST', '/plays', ['submission_key' => (string) Str::uuid(), 'game_ids' => [$expansion->game_id],
            'expansion_ids' => [$expansion->game_id => $expansion->id], 'player_ids' => $players, 'played_at' => '2026-12-22'], $inertia);
}
$r = run($handles);
$exists = DB::table('expansions')->where('id', $expansion->id)->exists();
$plays = DB::table('plays')->where('expansion_id', $expansion->id)->count();
report('Borrar expansión y registrar partida con ella', $no500($r) && ($exists || $plays === 0),
    'respuestas '.statuses($r).', expansión existe '.json_encode($exists).', partidas con ella '.$plays);

// 6. Editar y borrar la misma partida a la vez, en 10 partidas seguidas:
//    una sola carrera solo choca de vez en cuando.
$all = [];
$survivors = 0;
foreach (range(1, 10) as $round) {
    $play = Play::where('created_by', $owner['user'])->whereNull('poll_id')->orderByDesc('id')->skip(3)->firstOrFail();
    $version = PlayForm::editVersion($play);
    $handles = [];
    foreach ($sessions as $i => $s) {
        $handles[] = $i % 2
            ? $s->handle('DELETE', '/plays/'.$play->id, [], $inertia)
            : $s->handle('PUT', '/plays/'.$play->id, ['play_version' => $version, 'game_id' => $play->game_id, 'played_at' => '2026-01-01',
                'player_ids' => $play->players()->pluck('players.id')->all()], $inertia);
    }
    $all = [...$all, ...run($handles)];
    $survivors += (int) DB::table('plays')->where('id', $play->id)->exists();
}
$orphans = DB::table('play_player')->whereNotExists(fn ($q) => $q->from('plays')->whereColumn('plays.id', 'play_player.play_id'))->count();
report('Editar y borrar la misma partida (10 veces)', $no500($all) && $orphans === 0 && $survivors === 0,
    'respuestas '.statuses($all).', partidas que siguen '.$survivors.', filas huérfanas '.$orphans);

// 7. Mismo juego añadido a una colección 8 veces a la vez.
$fresh = DB::table('games')->whereNotIn('id', function ($q) use ($owner) {
    $q->from('game_collection_game')->whereIn('game_collection_id', $owner['collections'])->select('game_id');
})->value('id');
$r = $burst(fn ($s) => $s->handle('POST', '/games/'.$fresh.'/collections/attach', ['collection_ids' => [$owner['collections'][0]]], $inertia));
$n = DB::table('game_collection_game')->where('game_id', $fresh)->where('game_collection_id', $owner['collections'][0])->count();
report('Añadir el mismo juego a la colección 8 veces', $n <= 1 && $no500($r), 'filas '.$n.', respuestas '.statuses($r));

// 8. Dos colecciones marcadas como predeterminadas a la vez.
$r = $burst(fn ($s, $i) => $s->handle('PATCH', '/collections/'.$owner['collections'][$i % 2 ? 1 : 2].'/default', [], $inertia));
$n = DB::table('game_collections')->where('created_by', $owner['user'])->where('is_default', true)->count();
report('Cambiar la colección predeterminada a la vez', $n === 1 && $no500($r), 'predeterminadas '.$n.', respuestas '.statuses($r));
