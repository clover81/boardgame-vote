<?php

require __DIR__.'/lib.php';

use App\Models\Meetup;
use App\Models\Poll;
use App\Support\MeetupPersonalLink;
use Illuminate\Support\Facades\DB;

$seed = seedData();
$owner = $seed['owners'][0];

// Una votación abierta de una sesión próxima.
$poll = Poll::query()->where('created_by', $owner['user'])->where('status', 'open')->orderBy('id')->firstOrFail();
$meetup = Meetup::findOrFail($poll->meetup_id);
$candidates = $poll->candidates()->pluck('id')->all();
$guests = $meetup->invitations()->get();
$base = fn ($guest) => '/invitation/'.$meetup->public_token.'/guest/'.$guest->id.'/'.MeetupPersonalLink::credential($meetup, $guest);
$participantOf = fn ($guest) => $poll->participants()->where('player_id', $guest->player_id)->value('id');

// 1. La misma persona vota 12 veces a la vez con órdenes distintos.
$guest = $guests->first();
$clients = [];
foreach (range(1, 12) as $i) {
    $c = new Client("guest$i");
    $c->send('GET', $base($guest));
    $clients[] = $c;
}
$handles = [];
foreach ($clients as $i => $c) {
    $order = $candidates;
    shuffle($order);
    $handles[] = $c->handle('POST', $base($guest).'/polls/'.$poll->id.'/vote', [
        'first_candidate_id' => $order[0], 'second_candidate_id' => $order[1], 'third_candidate_id' => $order[2],
    ]);
}
$results = run($handles);
$votes = DB::table('votes')->where('poll_participant_id', $participantOf($guest))->orderBy('position')->get();
report('Mismo invitado, 12 votos simultáneos', $votes->count() === 3 && $votes->pluck('position')->all() === [1, 2, 3]
    && $votes->pluck('poll_candidate_id')->unique()->count() === 3 && ! str_contains(statuses($results), '"500"'),
    'respuestas '.statuses($results).', votos guardados '.$votes->count().', máx '.round(max(array_column($results, 'time')), 2).'s');

// 2. Todos los invitados votan a la vez (dos ráfagas por invitado).
$handles = [];
$clients = [];
foreach ($guests as $g) {
    foreach ([1, 2] as $k) {
        $c = new Client('g'.$g->id);
        $c->send('GET', $base($g));
        $clients[] = [$c, $g];
    }
}
foreach ($clients as [$c, $g]) {
    $order = $candidates;
    shuffle($order);
    $handles[] = $c->handle('POST', $base($g).'/polls/'.$poll->id.'/vote', [
        'first_candidate_id' => $order[0], 'second_candidate_id' => $order[1], 'third_candidate_id' => $order[2],
    ]);
}
$results = run($handles);
$bad = 0;
foreach ($guests as $g) {
    $n = DB::table('votes')->where('poll_participant_id', $participantOf($g))->count();
    $bad += $n === 3 ? 0 : 1;
}
report('Todos los invitados a la vez ('.count($handles).' peticiones)', $bad === 0 && ! str_contains(statuses($results), '"500"'),
    'respuestas '.statuses($results).', invitados con voto incompleto '.$bad);

// 3. El organizador cierra mientras llegan votos.
$organizer = Client::login($owner['email']);
$handles = [];
foreach ($guests as $g) {
    $c = new Client('late'.$g->id);
    $c->send('GET', $base($g));
    $order = $candidates;
    shuffle($order);
    $handles[] = $c->handle('POST', $base($g).'/polls/'.$poll->id.'/vote', [
        'first_candidate_id' => $order[0], 'second_candidate_id' => $order[1], 'third_candidate_id' => $order[2],
    ]);
}
array_splice($handles, 3, 0, [$organizer->handle('PATCH', '/polls/'.$poll->id.'/close')]);
$results = run($handles);
$poll->refresh();
$incomplete = DB::table('poll_participants as pp')->where('pp.poll_id', $poll->id)
    ->whereRaw('(select count(*) from votes v where v.poll_participant_id = pp.id) not in (0, 3)')->count();
report('Cierre simultáneo con votos', $poll->status === 'closed' && $incomplete === 0 && ! str_contains(statuses($results), '"500"'),
    'estado '.$poll->status.', respuestas '.statuses($results).', votos a medias '.$incomplete);
