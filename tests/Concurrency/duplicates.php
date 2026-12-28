<?php

require __DIR__.'/lib.php';
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$seed = seedData();
$owner = $seed['owners'][0];
$h = inertiaHeaders();
$org = Client::login($owner['email']);
$name = 'Doble '.Str::random(4);
$playerKey = (string) Str::uuid();
$r = run(array_map(fn () => $org->copy()->handle('POST', '/players', ['name' => $name, 'color' => 'violet', 'submission_key' => $playerKey], $h), range(1, 3)));
report('Mismo jugador enviado 3 veces a la vez', DB::table('players')->where('name', $name)->count() === 1
    && collect($r)->every(fn ($response) => $response['status'] === 302), 'filas '.DB::table('players')->where('name', $name)->count().', respuestas '.statuses($r));
$r = $org->send('POST', '/players', ['name' => $name, 'color' => 'violet', 'submission_key' => $playerKey], $h);
report('Reintento del mismo envío más tarde', DB::table('players')->where('name', $name)->count() === 1 && $r['status'] === 302, 'filas '.DB::table('players')->where('name', $name)->count());
$r = $org->send('POST', '/players', ['name' => $name, 'color' => 'violet', 'submission_key' => (string) Str::uuid()], $h);
report('Otro jugador con el mismo nombre (otro formulario)', DB::table('players')->where('name', $name)->count() === 2, 'filas '.DB::table('players')->where('name', $name)->count());
$key = (string) Str::uuid();
$payload = ['submission_key' => $key, 'name' => 'Votación doble', 'collection_ids' => [$owner['collections'][0]], 'candidate_ids' => array_slice($owner['games'], 0, 3), 'player_ids' => array_slice($owner['players'], 0, 4)];
$r = run(array_map(fn () => $org->copy()->handle('POST', '/polls', $payload, $h), range(1, 6)));
report('Votación enviada 6 veces con la misma clave', DB::table('polls')->where('submission_key', $key)->count() === 1, 'filas '.DB::table('polls')->where('submission_key', $key)->count().', respuestas '.statuses($r).' '.outcome($org, $r[0], $h));

// Alta rápida desde dos formularios de sesión a la vez (misma sesión, otra
// clave cada uno, cada envío repetido): cada respuesta trae el jugador de su
// propia clave, nunca el de la otra pestaña.
$quick = 'Rápido '.Str::random(4);
$keys = [(string) Str::uuid(), (string) Str::uuid()];
$jsonHeaders = ['Accept: application/json', 'X-Clover-Account: '.$owner['user']];
$order = [0, 1, 0, 1, 1, 0];
$r = run(array_map(fn ($i) => $org->copy()->handle('POST', '/players', ['name' => $quick, 'submission_key' => $keys[$i]], $jsonHeaders), $order));
$ids = DB::table('players')->where('name', $quick)->pluck('id', 'submission_key');
$mixed = collect($r)->filter(fn ($response, $n) => $response['status'] !== 200
    || (json_decode($response['body'], true)['player']['id'] ?? null) !== ($ids[$keys[$order[$n]]] ?? false))->count();
report('Alta rápida desde dos formularios a la vez, con reenvíos', $ids->count() === 2 && $mixed === 0,
    'filas '.$ids->count().', respuestas '.statuses($r).', con otro jugador o sin él '.$mixed);
