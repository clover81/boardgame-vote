<?php

require __DIR__.'/lib.php';

use App\Models\AvailabilityParticipant;
use App\Models\AvailabilityPoll;
use App\Support\Availability\AvailabilityPersonalLink;
use App\Support\Availability\AvailabilityPollPresenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// «Buscar fecha entre todos»: doble envío al crear, guardados simultáneos
// del mismo invitado, guardar mientras se cierra o se cambian los días, y
// doble conversión en sesión.

$seed = seedData();
$owner = $seed['owners'][0];
$h = inertiaHeaders();
$org = Client::login($owner['email']);
// El primer jugador es el propio organizador (self_player_id): va en la
// fila del organizador, no como invitado aparte.
$players = array_slice($owner['players'], 0, 6);
$guests = array_slice($players, 1);
$day = fn (int $plus) => now('Europe/Madrid')->addDays($plus)->toDateString();

$payload = fn (string $key) => [
    'name' => 'Fecha '.Str::random(4),
    'days' => [
        ['date' => $day(3), 'start' => '18:00', 'end' => '23:00'],
        ['date' => $day(4), 'start' => '17:00', 'end' => '01:00'],
    ],
    'player_ids' => $players,
    'include_self' => true,
    'submission_key' => $key,
];

$key = (string) Str::uuid();
$body = $payload($key);
$r = run(array_map(fn () => $org->copy()->handle('POST', '/availability', $body, $h), range(1, 6)));
$count = DB::table('availability_polls')->where('submission_key', $key)->count();
$poll = AvailabilityPoll::query()->where('submission_key', $key)->first();
report('Consulta enviada 6 veces con la misma clave', $count === 1
    && $poll !== null && $poll->participants()->count() === count($players),
    'filas '.$count.', participantes '.($poll?->participants()->count() ?? 0).', respuestas '.statuses($r).' '.outcome($org, $r[0], $h));

$windows = $poll->windows()->get()->values();
$guest = fn (int $i) => AvailabilityParticipant::query()->where('availability_poll_id', $poll->id)->where('player_id', $guests[$i])->firstOrFail();
$path = fn (AvailabilityParticipant $p) => parse_url(AvailabilityPersonalLink::url($poll, $p), PHP_URL_PATH);
$save = fn (int $from, int $to, int $version, int $revision, int $window = 0) => [
    'ranges' => [['window' => $windows[$window]->id, 'from' => $from, 'to' => $to, 'state' => 'yes']],
    'unavailable' => false, 'version' => $version, 'revision' => $revision,
];
$anon = new Client('invitado');
$back = fn (AvailabilityParticipant $p) => [...$h, 'Referer: '.AvailabilityPersonalLink::url($poll, $p)];
// Como un invitado de verdad: abre su página (sesión y token) antes de guardar.
$anon->send('GET', $path($guest(0)), [], $h);

// 1. Ocho pestañas del mismo invitado, todas con la versión 0: gana una sola
// y sus franjas quedan enteras, sin mezclarse con las de otra.
$ana = $guest(0);
$r = run(array_map(fn ($i) => $anon->copy()->handle('PUT', $path($ana), $save($i % 5, $i % 5 + 4, 0, 1), $back($ana)), range(0, 7)));
$ana->refresh();
$ranges = $ana->ranges()->get();
report('Mismo invitado guarda 8 veces a la vez con la misma versión', $ana->version === 1 && $ranges->count() === 1,
    'versión '.$ana->version.', franjas '.$ranges->count().', respuestas '.statuses($r));

// 2. Todos los invitados a la vez: cada uno con lo suyo.
$r = run(array_map(fn ($i) => $anon->copy()->handle('PUT', $path($guest($i)), $save(0, 6, 0, 1, 1), $h), range(1, 4)));
$done = AvailabilityParticipant::query()->where('availability_poll_id', $poll->id)->whereNotNull('responded_at')->count();
report('Cuatro invitados responden a la vez', $done === 5, 'respondidos '.$done.' de 5, respuestas '.statuses($r));

// 3. Guardar mientras se cierra: nada queda guardado después del cierre.
$bea = $guest(1);
$handles = array_map(fn ($i) => $anon->copy()->handle('PUT', $path($bea), $save(2, 8, 1, 1), $h), range(1, 5));
array_splice($handles, 2, 0, [$org->copy()->handle('PATCH', "/availability/{$poll->id}/close", [], $h)]);
$r = run($handles);
$poll->refresh();
$bea->refresh();
$late = $bea->responded_at !== null && $poll->closed_at !== null && $bea->responded_at->greaterThan($poll->closed_at);
report('Guardar mientras el organizador cierra', $poll->status === 'closed' && ! $late && $bea->version <= 2,
    'estado '.$poll->status.', versión '.$bea->version.', tardío '.($late ? 'sí' : 'no').', respuestas '.statuses($r));

// 4. Reabrir y cambiar los días mientras un invitado guarda: ninguna franja
// queda fuera de su día.
$org->send('PATCH', "/availability/{$poll->id}/reopen", [], $h);
$carlos = $guest(2);
$carlos->refresh();
$edit = [...$payload((string) Str::uuid()), 'name' => $poll->name, 'days' => [['date' => $day(3), 'start' => '20:00', 'end' => '22:00'], ['date' => $day(4), 'start' => '17:00', 'end' => '01:00']]];
unset($edit['submission_key']);
$handles = array_map(fn ($i) => $anon->copy()->handle('PUT', $path($carlos), $save(0, 10, $carlos->version, 1), $h), range(1, 4));
array_splice($handles, 1, 0, [$org->copy()->handle('PATCH', "/availability/{$poll->id}", $edit, $h)]);
$r = run($handles);
$outside = DB::table('availability_ranges')
    ->join('availability_windows', 'availability_windows.id', '=', 'availability_ranges.availability_window_id')
    ->where('availability_windows.availability_poll_id', $poll->id)
    ->where(fn ($q) => $q->whereColumn('availability_ranges.starts_at', '<', 'availability_windows.starts_at')
        ->orWhereColumn('availability_ranges.ends_at', '>', 'availability_windows.ends_at'))
    ->count();
report('Cambiar los días mientras un invitado guarda', $outside === 0 && $poll->fresh()->revision === 2,
    'franjas fuera '.$outside.', revisión '.$poll->fresh()->revision.', respuestas '.statuses($r));

// 5. Crear la sesión seis veces a la vez: una sola sesión, ligada a la consulta.
// La mejor opción, como la revisa el organizador en el resumen.
$best = (new AvailabilityPollPresenter($poll->fresh()))->options(1)[0];
$convert = ['option' => $best['key'], 'name' => 'Desde la consulta', 'player_ids' => $guests];
$before = DB::table('meetups')->count();
$r = run(array_map(fn () => $org->copy()->handle('POST', "/availability/{$poll->id}/convert", $convert, $h), range(1, 6)));
$poll->refresh();
$created = DB::table('meetups')->count() - $before;
$invitations = DB::table('meetup_invitations')->where('meetup_id', $poll->meetup_id)->count();
report('Crear la sesión 6 veces a la vez', $created === 1 && $poll->status === 'converted' && $invitations === count($guests),
    'sesiones nuevas '.$created.', invitados '.$invitations.', respuestas '.statuses($r).' '.outcome($org, $r[0], $h));
