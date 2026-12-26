<?php

require __DIR__.'/lib.php';
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$seed = seedData();
$owner = $seed['owners'][0];
$h = inertiaHeaders();
$org = Client::login($owner['email']);
$name = 'Doble '.Str::random(4);
$r = run(array_map(fn () => $org->copy()->handle('POST', '/players', ['name' => $name, 'color' => 'violet'], $h), range(1, 3)));
report('Mismo jugador creado 3 veces a la vez', DB::table('players')->where('name', $name)->count() === 1, 'filas '.DB::table('players')->where('name', $name)->count().', respuestas '.statuses($r), 'A8');
$r = $org->send('POST', '/players', ['name' => $name, 'color' => 'violet'], $h);
report('Jugador con el mismo nombre más tarde', true, 'filas '.DB::table('players')->where('name', $name)->count().' (no hay regla de nombre único)');
$key = (string) Str::uuid();
$payload = ['submission_key' => $key, 'name' => 'Votación doble', 'collection_ids' => [$owner['collections'][0]], 'candidate_ids' => array_slice($owner['games'], 0, 3), 'player_ids' => array_slice($owner['players'], 0, 4)];
$r = run(array_map(fn () => $org->copy()->handle('POST', '/polls', $payload, $h), range(1, 6)));
report('Votación enviada 6 veces con la misma clave', DB::table('polls')->where('submission_key', $key)->count() === 1, 'filas '.DB::table('polls')->where('submission_key', $key)->count().', respuestas '.statuses($r).' '.outcome($org, $r[0], $h));
