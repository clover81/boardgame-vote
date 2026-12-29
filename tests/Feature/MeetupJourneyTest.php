<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Support\FriendInvitations;
use App\Support\MeetupJourney;
use App\Support\MeetupPersonalLink;
use App\Support\PollDecision;
use App\Support\WelcomePush;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();

    $this->players = collect(['Ana', 'Miki', 'Dani'])->map(fn ($name) => Player::create([
        'created_by' => $this->owner->id,
        'name' => $name,
        'is_active' => true,
    ]));

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'open',
    ]);

    // Ana y Miki vienen; Dani no.
    $this->guests = $this->players->map(fn (Player $player, int $i) => $this->meetup->invitations()->create([
        'player_id' => $player->id,
        'display_name' => $player->name,
        'first_game' => $i < 2 ? 'yes' : 'no',
        'responded_at' => now(),
    ]));

    $this->games = collect(['Azul', 'Cascadia'])->map(fn ($name) => Game::create([
        'name' => $name,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]));

    $this->url = fn (MeetupInvitation $guest, array $query = []) => MeetupPersonalLink::url($this->meetup, $guest)
        .($query === [] ? '' : '?'.http_build_query($query));
});

function journeyPoll(Meetup $meetup, array $players, array $games, string $status = 'open', array $attributes = []): Poll
{
    $poll = Poll::create([
        'created_by' => $meetup->created_by,
        'name' => $meetup->name.' · Juego 1',
        'token' => Str::upper(Str::random(10)),
        'status' => $status,
        'single_choice' => true,
        'ranking_slots' => 1,
        'meetup_id' => $meetup->id,
        'meetup_slot' => 1,
        ...$attributes,
    ]);

    foreach ($players as $player) {
        $poll->participants()->create(['player_id' => $player->id, 'display_name' => $player->name]);
    }

    foreach ($games as $game) {
        $poll->candidates()->create(['game_id' => $game->id]);
    }

    return $poll;
}

function journeyStatuses(): Closure
{
    return fn ($steps) => collect($steps)->pluck('status', 'key')->all();
}

test('el enlace personal empieza en la fase de asistencia con el resto bloqueado', function () {
    $this->get(($this->url)($this->guests[0]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/public')
            ->where('journey.phase', 'attendance')
            ->where('journey.current', 'attendance')
            ->where('journeyView.mode', 'attendance')
            ->where('journey.steps', fn ($steps) => collect($steps)->pluck('status', 'key')->all() === [
                'attendance' => 'current',
                'voting' => 'locked',
                'result' => 'locked',
                'play' => 'locked',
            ])
            ->where('journey.steps.1.url', null)
            ->where('journey.games', [])
        );
});

test('al cerrar la asistencia el invitado espera la votación en el mismo enlace', function () {
    $this->meetup->update(['status' => 'closed']);

    $this->get(($this->url)($this->guests[0], ['fase' => 'votacion']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/public')
            ->where('journey.phase', 'attendance')
            ->where('journey.steps.0.status', 'done')
            ->where('journey.steps.1.status', 'locked')
        );

    // Una votación en borrador todavía no se desbloquea.
    journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'draft');

    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/public')
            ->where('journey.current', 'attendance')
        );
});

test('cuando se abre la votación el mismo enlace muestra la votación y permite votar', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    $ana = $this->guests[0];
    $participant = $poll->participants()->where('player_id', $this->players[0]->id)->sole();

    $this->get(($this->url)($ana))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('poll.id', $poll->id)
            ->where('currentParticipantId', $participant->id)
            ->where('journey.phase', 'voting')
            ->where('journey.steps.1.status', 'current')
            ->where('voteUrl', route('meetups.public.guest.vote', [
                'token' => $this->meetup->public_token,
                'invitation' => $ana->id,
                'credential' => MeetupPersonalLink::credential($this->meetup, $ana),
                'poll' => $poll->id,
            ], false))
        );

    $candidate = $poll->candidates()->where('game_id', $this->games[1]->id)->sole();

    $this->post(route('meetups.public.guest.vote', [
        'token' => $this->meetup->public_token,
        'invitation' => $ana->id,
        'credential' => MeetupPersonalLink::credential($this->meetup, $ana),
        'poll' => $poll->id,
    ]), [
        'first_candidate_id' => $candidate->id,
        'single_choice' => true,
        'ranking_slots' => 1,
    ])->assertRedirect(($this->url)($ana, ['fase' => 'votacion']))
        ->assertSessionHas('success');

    expect($participant->votes()->pluck('poll_candidate_id')->all())->toBe([$candidate->id]);
});

test('el formulario no puede elegir participante ni votar en votaciones ajenas a la sesión', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    $ana = $this->guests[0];
    $dani = $this->guests[2];
    $candidate = $poll->candidates()->first();
    $params = fn (MeetupInvitation $guest, Poll $poll) => [
        'token' => $this->meetup->public_token,
        'invitation' => $guest->id,
        'credential' => MeetupPersonalLink::credential($this->meetup, $guest),
        'poll' => $poll->id,
    ];
    $vote = ['first_candidate_id' => $candidate->id];

    // Dani no participa en esta votación.
    $this->post(route('meetups.public.guest.vote', $params($dani, $poll)), $vote)->assertNotFound();

    // No se puede suplantar a otro participante: el voto siempre es de Ana.
    $miki = $poll->participants()->where('player_id', $this->players[1]->id)->sole();
    $this->post(route('meetups.public.guest.vote', $params($ana, $poll)), [
        ...$vote,
        'participant_id' => $miki->id,
    ])->assertSessionHasNoErrors();

    expect($miki->votes()->count())->toBe(0)
        ->and($poll->participants()->where('player_id', $this->players[0]->id)->sole()->votes()->count())->toBe(1);

    // Una votación sin relación con la sesión no es accesible.
    $foreign = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'open', [
        'meetup_id' => null,
        'meetup_slot' => null,
    ]);
    $this->post(route('meetups.public.guest.vote', $params($ana, $foreign)), [
        'first_candidate_id' => $foreign->candidates()->value('id'),
    ])->assertNotFound();

    // Con una credencial manipulada no hay acceso.
    $this->post(route('meetups.public.guest.vote', [...$params($ana, $poll), 'credential' => str_repeat('a', 64)]), $vote)
        ->assertNotFound();

    expect($poll->votes()->count())->toBe(1);
});

test('quien no participa no ve la votación abierta pero sí el resultado al cerrarse', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    $dani = $this->guests[2];

    $this->get(($this->url)($dani))
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/public')
            ->where('journey.phase', 'voting')
            ->where('journeyView.mode', 'waiting')
            ->where('journeyView.waiting.title', 'Votación en marcha')
        );

    $winner = $poll->candidates()->first();
    $poll->participants()->first()->votes()->create([
        'poll_id' => $poll->id,
        'poll_candidate_id' => $winner->id,
        'position' => 1,
    ]);
    $poll->update(['status' => 'closed']);

    $this->get(($this->url)($dani))
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('journey.phase', 'result')
            ->where('currentParticipantId', null)
            ->where('voteToken', null)
            ->where('poll.participants', [])
            ->where('results.0.candidate_id', $winner->id)
        );
});

test('quien aún no ha respondido puede apuntarse aunque la votación ya esté abierta', function () {
    journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    $dani = $this->guests[2];
    $dani->update(['first_game' => null, 'responded_at' => null]);

    // Con las confirmaciones abiertas, su enlace abre la asistencia, que no
    // se da por hecha, y la votación sigue a un toque.
    $this->get(($this->url)($dani))
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/public')
            ->where('journey.phase', 'attendance')
            ->where('journey.current', 'voting')
            ->where('journey.steps.0.status', 'current')
            ->where('journey.steps.1.status', 'current')
            ->where('journeyView.mode', 'attendance')
            ->where('meetup.accepting_responses', true)
        );

    $this->get(($this->url)($dani, ['fase' => 'votacion']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journey.phase', 'voting')
            ->where('journeyView.mode', 'waiting')
        );

    // Quien ya respondió sigue viendo la asistencia como hecha.
    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journey.phase', 'voting')
            ->where('journey.steps.0.status', 'done')
        );

    // Con las confirmaciones cerradas ya no hay nada que responder.
    $this->meetup->update(['status' => 'closed']);
    $this->get(($this->url)($dani))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journey.phase', 'voting')
            ->where('journey.steps.0.status', 'done')
            ->where('journeyView.mode', 'waiting')
        );
});

test('el enlace de voto clásico redirige al recorrido de la sesión', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    $participant = $poll->participants()->where('player_id', $this->players[1]->id)->sole();

    $this->get(route('vote.participant.show', [$poll->token, $participant->vote_token]))
        ->assertRedirect(($this->url)($this->guests[1], ['fase' => 'votacion']));

    // Un participante que no fue invitado a la sesión mantiene su enlace.
    $outsider = $poll->participants()->create(['display_name' => 'Invitada externa']);
    $this->get(route('vote.participant.show', [$poll->token, $outsider->vote_token]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('currentParticipantId', $outsider->id)
            ->missing('journey')
        );
});

test('cancelar retira el voto del enlace personal y conserva la votación independiente', function (int $slot, bool $tieBreak) {
    $this->meetup->update(['status' => 'closed', 'has_second_game' => true]);
    $players = $this->players->take(2)->all();
    $original = journeyPoll($this->meetup, $players, $this->games->all(), $tieBreak ? 'closed' : 'open', [
        'meetup_slot' => $slot,
    ]);
    $poll = $tieBreak ? journeyPoll($this->meetup, $players, $this->games->all(), 'open', [
        'meetup_id' => null,
        'meetup_slot' => null,
        'tie_break_for_poll_id' => $original->id,
    ]) : $original;

    $guest = $this->guests[0];
    $participant = $poll->participants()->where('player_id', $guest->player_id)->sole();
    [$first, $second] = $poll->candidates()->orderBy('id')->get()->all();
    $voteUrl = route('meetups.public.guest.vote', [
        ...MeetupJourney::routeParams($this->meetup, $guest),
        'poll' => $poll->id,
    ]);
    $this->post($voteUrl, ['first_candidate_id' => $first->id])->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->patch(route('meetups.cancel', $this->meetup))
        ->assertRedirect(route('meetups.show', $this->meetup));
    auth()->logout();

    foreach ([[], ['fase' => 'votacion', 'juego' => $slot]] as $query) {
        $this->get(($this->url)($guest, $query))->assertInertia(fn (Assert $page) => $page
            ->component('meetups/public')
            ->where('meetup.status', 'cancelled')
            ->where('journey.phase', 'attendance')
            ->where('journey.steps.1.status', 'locked')
            ->missing('voteUrl'));
    }

    // Un formulario que seguía abierto no debe sustituir el voto anterior.
    $this->post($voteUrl, ['first_candidate_id' => $second->id])
        ->assertRedirect(($this->url)($guest))
        ->assertSessionHasErrors('vote');
    expect($participant->votes()->sole()->poll_candidate_id)->toBe($first->id);

    $params = [$poll->token, $participant->vote_token];
    $this->get(route('vote.participant.show', $params))->assertInertia(fn (Assert $page) => $page
        ->component('vote/show')
        ->where('poll.id', $poll->id)
        ->missing('journey'));
    $this->post(route('vote.participant.store', $params), ['first_candidate_id' => $second->id])
        ->assertRedirect(route('vote.participant.show', $params))
        ->assertSessionHasNoErrors();
    expect($participant->votes()->sole()->poll_candidate_id)->toBe($second->id);
})->with([
    'primer juego' => [1, false],
    'segundo juego' => [2, false],
    'desempate del segundo juego' => [2, true],
]);

test('un desempate abierto aparece en el mismo enlace', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed');
    $round = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'open', [
        'meetup_id' => null,
        'meetup_slot' => null,
        'tie_break_for_poll_id' => $poll->id,
        'name' => 'Desempate',
    ]);

    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('poll.id', $round->id)
            ->where('journey.phase', 'voting')
            ->where('voteUrl', fn ($url) => str_ends_with($url, '/polls/'.$round->id.'/vote'))
        );

    $round->update(['status' => 'closed']);

    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('poll.id', $poll->id)
            ->where('journey.phase', 'result')
        );
});

test('en una cooperativa una marca individual antigua no muestra corona ni cambia el orden', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed');

    $play = Play::create([
        'created_by' => $this->owner->id,
        'poll_id' => $poll->id,
        'game_id' => $this->games[0]->id,
        'played_at' => $this->meetup->starts_on->toDateString(),
        'team_result' => 'lost',
    ]);
    $play->players()->attach([
        $this->players[0]->id => ['is_winner' => false],
        $this->players[1]->id => ['is_winner' => true],
    ]);

    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journeyView.plays.0.team_result', 'lost')
            ->where('journeyView.plays.0.players.0.name', $this->players[0]->name)
            ->where('journeyView.plays.0.players.0.is_winner', false)
            ->where('journeyView.plays.0.players.1.is_winner', false)
        );
});

test('al registrar la partida se desbloquea la fase final con ganadores', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed');

    $play = Play::create([
        'created_by' => $this->owner->id,
        'poll_id' => $poll->id,
        'game_id' => $this->games[0]->id,
        'played_at' => $this->meetup->starts_on->toDateString(),
    ]);
    $play->players()->attach([
        $this->players[0]->id => ['is_winner' => false],
        $this->players[1]->id => ['is_winner' => true],
    ]);

    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/public')
            ->where('journey.current', 'play')
            ->where('journeyView.mode', 'play')
            ->where('journey.steps', fn ($steps) => collect($steps)->pluck('status', 'key')->all() === [
                'attendance' => 'done',
                'voting' => 'done',
                'result' => 'done',
                'play' => 'done',
            ])
            ->where('journeyView.plays.0.game.name', 'Azul')
            ->where('journeyView.plays.0.players.0.name', 'Miki')
            ->where('journeyView.plays.0.players.0.is_winner', true)
            // Quien mira se reconoce entre los jugadores.
            ->where('journeyView.plays.0.players.0.is_you', false)
            ->where('journeyView.plays.0.players.1.is_you', true)
            ->where('journey.statistics_url', null)
        );

    // La cuenta del amigo va a sus estadísticas solo si se las comparten.
    $friend = User::factory()->create();
    $friend->forceFill([
        'profile_player_id' => $this->guests[0]->player_id,
        'group_statistics_player_id' => $this->guests[0]->player_id,
    ])->save();
    $this->actingAs($friend)->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page->where('journey.statistics_url', '/group/statistics'));
    $this->actingAs($friend)->get(($this->url)($this->guests[1]))
        ->assertInertia(fn (Assert $page) => $page->where('journey.statistics_url', null));
    $friend->forceFill(['group_statistics_player_id' => null])->save();
    $this->actingAs($friend->fresh())->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page->where('journey.statistics_url', null));
    auth()->logout();

    // Las fases anteriores siguen consultables desde el mismo enlace.
    $this->get(($this->url)($this->guests[0], ['fase' => 'asistencia']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/public')
            ->where('journey.phase', 'attendance')
            ->where('journey.current', 'play')
            ->where('journeyView.mode', 'attendance')
        );

    $this->get(($this->url)($this->guests[0], ['fase' => 'resultado']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('journey.phase', 'result')
        );
});

test('«¿Ya lo jugasteis?»: solo quien jugó recibe sus juegos, y su lista solo con sesión', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed');

    $play = Play::create([
        'created_by' => $this->owner->id,
        'poll_id' => $poll->id,
        'game_id' => $this->games[0]->id,
        'played_at' => $this->meetup->starts_on->toDateString(),
    ]);
    $play->players()->attach([
        $this->players[0]->id => ['is_winner' => true],
        $this->players[1]->id => ['is_winner' => false],
    ]);
    $played = $this->games[0]->id;

    // Sin sesión: los juegos que jugó, y la lista vive en el dispositivo.
    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journeyView.plays.0.game.id', $played)
            ->where('playedWishlist.game_ids', [$played])
            ->where('playedWishlist.ids', null)
            ->where('playedWishlist.url', fn ($url) => str_ends_with($url, '/me-apetece'))
        );

    // Quien no jugó no recibe la pregunta.
    $this->get(($this->url)($this->guests[2]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journeyView.mode', 'play')
            ->where('playedWishlist', null)
        );

    // Con sesión: solo dice si esos juegos están en su lista, nada más.
    $account = User::factory()->create();
    DB::table('game_wishlist_items')->insert([
        ['user_id' => $account->id, 'game_id' => $played, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $account->id, 'game_id' => $this->games[1]->id, 'created_at' => now(), 'updated_at' => now()],
    ]);
    $this->actingAs($account)->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page->where('playedWishlist.ids', [$played]));

    // Y puede quitarlo desde el mismo enlace.
    $this->actingAs($account)
        ->withHeader('X-Clover-Account', (string) $account->id)
        ->deleteJson(route('meetups.public.guest.wishlist.destroy', [
            'token' => $this->meetup->public_token,
            'invitation' => $this->guests[0]->id,
            'credential' => MeetupPersonalLink::credential($this->meetup, $this->guests[0]),
            'game' => $played,
        ]))
        ->assertOk();
    expect(DB::table('game_wishlist_items')->where('user_id', $account->id)->pluck('game_id')->all())
        ->toBe([$this->games[1]->id]);
});

test('al activar los avisos, quien tiene la votación pendiente recibe el recordatorio con su enlace', function () {
    journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    $this->meetup->update(['status' => 'closed']);

    expect(WelcomePush::pendingPayload([$this->players[0]->id]))->toMatchArray([
        'title' => 'Tienes pendiente: Sábado de juegos',
        'body' => 'La votación está abierta: elige a qué jugar.',
        'url' => MeetupJourney::phaseUrl($this->meetup->fresh(), $this->guests[0], 'voting'),
    ])
        // Dani no vino y no vota: nada pendiente.
        ->and(WelcomePush::pendingPayload([$this->players[2]->id]))->toBeNull();
});

test('una sesión sin votación salta de la asistencia a la partida', function () {
    $this->meetup->update(['status' => 'closed', 'skip_voting' => true]);

    $this->get(($this->url)($this->guests[0], ['fase' => 'votacion']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/public')
            ->where('journey.phase', 'attendance')
            ->where('journey.steps', fn ($steps) => collect($steps)->pluck('status', 'key')->all() === [
                'attendance' => 'done',
                'voting' => 'skipped',
                'result' => 'skipped',
                'play' => 'locked',
            ])
        );

    $play = Play::create([
        'created_by' => $this->owner->id,
        'game_id' => $this->games[1]->id,
        'meetup_id' => $this->meetup->id,
        'played_at' => $this->meetup->starts_on->toDateString(),
    ]);
    $play->players()->attach([$this->players[0]->id => ['is_winner' => true]]);

    // Otra partida suelta del mismo día, sin sesión, no cuenta.
    Play::create([
        'created_by' => $this->owner->id,
        'game_id' => $this->games[0]->id,
        'played_at' => $this->meetup->starts_on->toDateString(),
    ]);

    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journey.current', 'play')
            ->where('journeyView.mode', 'play')
            ->has('journeyView.plays', 1)
            ->where('journeyView.plays.0.game.name', 'Cascadia')
        );
});

test('dos sesiones sin votación el mismo día muestran cada una solo su partida', function () {
    $this->meetup->update(['status' => 'closed', 'skip_voting' => true]);
    $evening = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado por la tarde',
        'starts_on' => $this->meetup->starts_on->toDateString(),
        'status' => 'closed',
        'skip_voting' => true,
    ]);
    $eveningGuest = $evening->invitations()->create([
        'player_id' => $this->players[2]->id,
        'display_name' => 'Dani',
        'first_game' => 'yes',
        'responded_at' => now(),
    ]);

    GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Mis juegos'])
        ->games()->attach($this->games->pluck('id')->all());

    config(['mail.guest_notifications' => true, 'mail.default' => 'smtp']);
    Notification::fake();
    $this->players[0]->update(['contact_email' => 'ana@example.com']);
    $this->players[2]->update(['contact_email' => 'dani@example.com']);

    // Se registra desde cada sesión: el formulario lleva su fecha.
    $this->actingAs($this->owner)
        ->get(route('plays.create', ['meetup' => $evening->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetup.id', $evening->id)
            ->where('meetup.starts_on', $evening->starts_on->toDateString()));

    foreach ([[$this->meetup, $this->games[0], $this->players[0]], [$evening, $this->games[1], $this->players[2]]] as [$meetup, $game, $player]) {
        $this->post(route('plays.store'), [
            'game_ids' => [$game->id],
            'played_at' => $meetup->starts_on->toDateString(),
            'player_ids' => [$player->id],
            'winner_player_ids' => [$game->id => [$player->id]],
            'meetup_id' => $meetup->id,
        ])->assertRedirect(route('meetups.show', $meetup));
    }

    // Cada aviso va a la sesión de su partida, no a la primera del día.
    $sent = collect(Notification::sent(new AnonymousNotifiable, MeetupPhaseChanged::class))
        ->map(fn (MeetupPhaseChanged $notification) => $notification->email.' → '.$notification->toMail(new AnonymousNotifiable)->subject)
        ->sort()->values()->all();
    expect($sent)->toBe([
        'ana@example.com → Clover · Partida registrada en Sábado de juegos',
        'dani@example.com → Clover · Partida registrada en Sábado por la tarde',
    ]);

    expect(Play::where('meetup_id', $this->meetup->id)->pluck('game_id')->all())->toBe([$this->games[0]->id])
        ->and(Play::where('meetup_id', $evening->id)->pluck('game_id')->all())->toBe([$this->games[1]->id]);

    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('journeyView.plays', 1)
            ->where('journeyView.plays.0.game.name', 'Azul'));

    $this->get(MeetupPersonalLink::url($evening, $eveningGuest))
        ->assertInertia(fn (Assert $page) => $page
            ->has('journeyView.plays', 1)
            ->where('journeyView.plays.0.game.name', 'Cascadia'));
});

test('una partida solo se asocia a una sesión propia sin votación', function () {
    $other = User::factory()->create();
    $foreign = Meetup::create(['created_by' => $other->id, 'name' => 'Ajena', 'starts_on' => $this->meetup->starts_on->toDateString(), 'status' => 'open', 'skip_voting' => true]);
    $withVoting = $this->meetup; // skip_voting = false

    foreach ([$foreign, $withVoting] as $meetup) {
        $this->actingAs($this->owner)->post(route('plays.store'), [
            'game_ids' => [$this->games[0]->id],
            'played_at' => $meetup->starts_on->toDateString(),
            'player_ids' => [$this->players[0]->id],
            'meetup_id' => $meetup->id,
        ])->assertSessionHasErrors('meetup_id');
    }

    // Tampoco se ofrece en el formulario.
    $this->get(route('plays.create', ['meetup' => $foreign->id]))
        ->assertInertia(fn (Assert $page) => $page->where('meetup', null));

    expect(Play::count())->toBe(0);
});

test('el estado del recorrido cambia de huella al desbloquear una fase', function () {
    $ana = $this->guests[0];
    $statusUrl = route('meetups.public.guest.journey', [
        'token' => $this->meetup->public_token,
        'invitation' => $ana->id,
        'credential' => MeetupPersonalLink::credential($this->meetup, $ana),
    ]);

    $before = $this->getJson($statusUrl)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('current', 'attendance')
        ->json('signature');

    $this->meetup->update(['status' => 'closed']);
    journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());

    $after = $this->getJson($statusUrl)
        ->assertJsonPath('current', 'voting')
        ->json('signature');

    expect($after)->not->toBe($before);

    $this->getJson(str_replace(MeetupPersonalLink::credential($this->meetup, $ana), str_repeat('b', 64), $statusUrl))
        ->assertNotFound();
});

test('si solo participa en el segundo turno entra en él aunque los dos estén abiertos', function () {
    $this->meetup->update(['status' => 'closed', 'has_second_game' => true]);
    $dani = $this->guests[2];
    $dani->update(['second_game' => 'yes']);
    journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    $second = journeyPoll($this->meetup, $this->players->slice(1)->all(), $this->games->all(), 'open', [
        'meetup_slot' => 2,
    ]);

    $this->get(($this->url)($dani))->assertInertia(fn (Assert $page) => $page
        ->component('vote/show')
        ->where('journey.slot', 2)
        ->where('poll.id', $second->id));

    $this->get(($this->url)($dani, ['fase' => 'votacion', 'juego' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journey.slot', 1)
            ->where('journeyView.mode', 'waiting')
            ->missing('voteUrl'));
});

test('la segunda partida manual actualiza el enlace sin cambiar de fase', function () {
    $this->meetup->update(['status' => 'closed', 'skip_voting' => true, 'has_second_game' => true]);
    $guest = $this->guests[0];
    $url = route('meetups.public.guest.journey', MeetupJourney::routeParams($this->meetup, $guest));
    $signature = fn () => $this->getJson($url)->assertOk()->assertJsonPath('current', 'play')->json('signature');
    $register = fn (Game $game) => Play::create([
        'created_by' => $this->owner->id,
        'game_id' => $game->id,
        'meetup_id' => $this->meetup->id,
        'played_at' => $this->meetup->starts_on->toDateString(),
    ]);

    $register($this->games[0]);
    $before = $signature();
    $second = $register($this->games[1]);
    expect($signature())->not->toBe($before);
    $this->get(($this->url)($guest))->assertInertia(fn (Assert $page) => $page
        ->has('journeyView.plays', 2)
        ->where('journeyView.plays.1.id', $second->id));

    $second->update(['meetup_id' => null]);
    expect($signature())->toBe($before);
});

test('con dos juegos el invitado puede cambiar entre las votaciones de cada turno', function () {
    $this->meetup->update(['status' => 'closed', 'has_second_game' => true]);
    $this->guests[0]->update(['second_game' => 'yes']);
    $first = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed');
    $second = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'open', [
        'meetup_slot' => 2,
        'name' => 'Juego 2',
    ]);

    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('poll.id', $second->id)
            ->where('journey.slot', 2)
            ->where('journey.games', fn ($games) => collect($games)->pluck('state', 'slot')->all() === [
                1 => 'result',
                2 => 'voting',
            ])
        );

    $this->get(($this->url)($this->guests[0], ['fase' => 'resultado', 'juego' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('poll.id', $first->id)
            ->where('journey.phase', 'result')
            ->where('journey.slot', 1)
        );
});

test('con dos juegos el organizador cambia de juego en la vista previa de su sesión', function () {
    $this->meetup->update(['status' => 'closed', 'has_second_game' => true]);
    journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'open', [
        'meetup_slot' => 2,
        'name' => 'Juego 2',
    ]);

    $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journey.slot', 1)
            ->where('journey.games.1.url', '/meetups/'.$this->meetup->id.'?juego=2'));

    $this->get(route('meetups.show', [$this->meetup, 'juego' => 2]))
        ->assertInertia(fn (Assert $page) => $page->where('journey.slot', 2));
});

test('el organizador ve el recorrido de sus invitados sin enlaces personales', function () {
    $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('meetups/show')
            ->where('meetup.skip_voting', false)
            ->where('journey.current', 'attendance')
            ->where('journey.status_url', null)
            ->where('journey.home_url', null)
            ->where('journey.steps.0.url', null)
        );

    $this->meetup->update(['status' => 'draft']);

    $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('journey', null));
});

test('el organizador puede quitar y recuperar la votación de la sesión', function () {
    $this->actingAs($this->owner)
        ->patch(route('meetups.voting', $this->meetup), ['skip_voting' => true])
        ->assertRedirect(route('meetups.show', $this->meetup))
        ->assertSessionHas('success');

    expect($this->meetup->fresh()->skip_voting)->toBeTrue();

    $this->actingAs($this->owner)
        ->patch(route('meetups.voting', $this->meetup), ['skip_voting' => false])
        ->assertRedirect(route('meetups.show', $this->meetup));

    expect($this->meetup->fresh()->skip_voting)->toBeFalse();
});

test('no se puede quitar la votación si ya hay una abierta o cerrada', function () {
    journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());

    $this->actingAs($this->owner)
        ->from(route('meetups.show', $this->meetup))
        ->patch(route('meetups.voting', $this->meetup), ['skip_voting' => true])
        ->assertRedirect(route('meetups.show', $this->meetup))
        ->assertSessionHasErrors('skip_voting');

    expect($this->meetup->fresh()->skip_voting)->toBeFalse();
});

test('otra cuenta no puede cambiar la votación de una sesión ajena', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('meetups.voting', $this->meetup), ['skip_voting' => true])
        ->assertForbidden();

    $this->patch(route('meetups.voting', $this->meetup), ['skip_voting' => true]);

    expect($this->meetup->fresh()->skip_voting)->toBeFalse();
});

test('el resultado avisa del empate en lugar de dar un juego por elegido', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    [$azul, $cascadia] = $poll->candidates()->orderBy('id')->get()->all();
    [$ana, $miki] = $poll->participants()->orderBy('id')->get()->all();

    $ana->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $azul->id, 'position' => 1]);
    $miki->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $cascadia->id, 'position' => 1]);
    $poll->update(['status' => 'closed']);

    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journey.phase', 'result')
            ->where('journey.guest_name', 'Ana')
            ->where('journey.tied', true));

    // El organizador ve que le toca resolver el empate.
    $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('meetupPolls.0.is_tied', true));
    auth()->logout();

    $miki->votes()->delete();
    $miki->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $azul->id, 'position' => 1]);

    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page->where('journey.tied', false));
});

test('en Inicio, la cuenta del amigo ve si ya ha votado y se destaca lo que tiene pendiente', function () {
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    $friend = User::factory()->create();
    $friend->forceFill(['profile_player_id' => $this->players[1]->id])->save();

    $card = fn () => FriendInvitations::forUser($friend->fresh())[0];
    expect($card())->toMatchArray(['view' => 'poll', 'phase' => 'Votación abierta', 'action' => 'Votar', 'pending' => true]);

    $miki = $poll->participants()->where('player_id', $this->players[1]->id)->firstOrFail();
    $miki->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $poll->candidates()->firstOrFail()->id, 'position' => 1]);
    expect($card())->toMatchArray(['phase' => 'Votación abierta · Ya has votado', 'action' => 'Modificar voto', 'pending' => false]);

    // Cerrada la votación, ya no se ofrece votar: toca ver el resultado.
    $poll->update(['status' => 'closed']);
    expect($card())->toMatchArray(['view' => 'results', 'phase' => 'Juego elegido', 'action' => 'Ver resultado', 'pending' => false]);

    // La asistencia ya respondida tampoco queda pendiente.
    $poll->delete();
    expect($card())->toMatchArray(['view' => 'attendance', 'action' => 'Modificar asistencia', 'pending' => false]);
    $this->guests[1]->forceFill(['responded_at' => null])->save();
    expect($card())->toMatchArray(['action' => 'Confirmar asistencia', 'pending' => true]);
});

test('el organizador ve la fase en palabras y cuántos han votado en cada juego', function () {
    $this->meetup->update(['has_second_game' => true]);
    $label = fn () => MeetupJourney::forOrganizer($this->meetup->fresh())->phaseLabel();

    expect($label())->toBe('Confirmación abierta');

    $first = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    $second = journeyPoll($this->meetup, $this->players->all(), $this->games->all(), 'open', ['meetup_slot' => 2, 'name' => 'Juego 2']);
    $ana = $first->participants()->where('player_id', $this->players[0]->id)->firstOrFail();
    $ana->votes()->create(['poll_id' => $first->id, 'poll_candidate_id' => $first->candidates()->firstOrFail()->id, 'position' => 1]);

    expect($label())->toBe('Votación abierta')
        ->and(MeetupJourney::forOrganizer($this->meetup->fresh())->voteProgress())->toBe([
            ['slot' => 1, 'voted' => 1, 'total' => 2],
            ['slot' => 2, 'voted' => 0, 'total' => 3],
        ]);

    $this->actingAs($this->owner)->get('/meetups')->assertInertia(fn (Assert $page) => $page
        ->where('meetups.0.phase_label', 'Votación abierta')
        ->where('meetups.0.vote_progress.1.total', 3));

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('nextMeetup.phase_label', 'Votación abierta')
        ->where('nextMeetup.vote_progress.0.voted', 1)
        // En "En marcha", el juego 1 antes que el juego 2.
        ->where('openPolls.0.id', $first->id)
        ->where('openPolls.1.id', $second->id));

    // En la sesión, "Preparar los juegos" dice cuántos han votado en cada una.
    $this->actingAs($this->owner)->get('/meetups/'.$this->meetup->id)->assertInertia(fn (Assert $page) => $page
        ->where('meetupPolls.0.voted_count', 1)
        ->where('meetupPolls.1.voted_count', 0));

    $first->update(['status' => 'closed']);
    $second->update(['status' => 'closed']);
    expect($label())->toBe('Juego elegido');

    $this->actingAs($this->owner)->get('/meetups/'.$this->meetup->id)->assertInertia(fn (Assert $page) => $page
        ->where('meetupPolls.0.voted_count', null));

    $this->meetup->update(['status' => 'cancelled']);
    expect($label())->toBeNull();
});

test('con un juego elegido y otro empatado, el organizador ve el ganador y el empate pendiente', function () {
    $this->meetup->update(['has_second_game' => true]);
    $first = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed');
    $second = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed', ['meetup_slot' => 2, 'name' => 'Juego 2']);

    $vote = function (Poll $poll, int $player, int $game) {
        $poll->participants()->where('player_id', $this->players[$player]->id)->firstOrFail()->votes()->create([
            'poll_id' => $poll->id,
            'poll_candidate_id' => $poll->candidates()->where('game_id', $this->games[$game]->id)->value('id'),
            'position' => 1,
        ]);
    };
    // Juego 1: los dos a Azul. Juego 2: uno a cada juego.
    $vote($first, 0, 0);
    $vote($first, 1, 0);
    $vote($second, 0, 0);
    $vote($second, 1, 1);

    expect(PollDecision::outcome($first->fresh()))->toBe(['winner' => 'Azul', 'tied_games' => []])
        ->and(PollDecision::outcome($second->fresh()))->toBe(['winner' => null, 'tied_games' => ['Azul', 'Cascadia']]);

    $journey = MeetupJourney::forOrganizer($this->meetup->fresh());
    expect($journey->phaseLabel())->toBe('Empate pendiente')
        ->and(collect($journey->toArray()['games'])->pluck('tied', 'slot')->all())->toBe([1 => false, 2 => true]);

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('nextMeetup.polls.0.winner', 'Azul')
        ->where('nextMeetup.polls.1.tied_games', ['Azul', 'Cascadia'])
        ->where('pendingPlays', fn ($rows) => collect($rows)->sortBy('slot_label')->map(fn ($row) => [$row['slot_label'], $row['is_tied']])->values()->all()
            === [['Primera partida', false], ['Segunda partida', true]]));
});

test('el día después, la sesión con la partida pendiente sigue en Inicio y en la lista lo dice', function () {
    $this->meetup->update(['starts_on' => now('Europe/Madrid')->subDay()->toDateString()]);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed');
    $poll->participants()->where('player_id', $this->players[0]->id)->firstOrFail()->votes()->create([
        'poll_id' => $poll->id,
        'poll_candidate_id' => $poll->candidates()->where('game_id', $this->games[0]->id)->value('id'),
        'position' => 1,
    ]);
    $later = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'La siguiente',
        'starts_on' => now('Europe/Madrid')->addDays(5)->toDateString(),
        'status' => 'open',
    ]);

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('nextMeetup.id', $this->meetup->id)
        ->where('nextMeetup.has_passed', true)
        ->where('nextMeetup.polls.0.plays', [])
        ->where('upcomingMeetups.0.id', $later->id));
    $this->actingAs($this->owner)->get('/meetups')->assertInertia(fn (Assert $page) => $page
        ->where('meetups.1.id', $this->meetup->id)
        ->where('meetups.1.phase_label', 'Falta registrar partida'));

    // Registrada la partida, Inicio vuelve a la próxima y dice quién ganó.
    $play = Play::create(['game_id' => $this->games[0]->id, 'played_at' => $this->meetup->starts_on, 'created_by' => $this->owner->id, 'poll_id' => $poll->id]);
    $play->players()->attach($this->players[0]->id, ['is_winner' => true]);
    $play->players()->attach($this->players[1]->id, ['is_winner' => false]);

    expect(PollDecision::playSummaries($poll->fresh()))->toBe([['game' => 'Azul', 'winners' => ['Ana'], 'team_result' => null]]);

    // Desde una votación se pueden registrar varios juegos: salen todos.
    $second = Play::create(['game_id' => $this->games[1]->id, 'played_at' => $this->meetup->starts_on, 'created_by' => $this->owner->id, 'poll_id' => $poll->id]);
    $second->players()->attach($this->players[1]->id, ['is_winner' => true]);

    expect(PollDecision::playSummaries($poll->fresh()))->toBe([
        ['game' => 'Azul', 'winners' => ['Ana'], 'team_result' => null],
        ['game' => 'Cascadia', 'winners' => ['Miki'], 'team_result' => null],
    ]);
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('nextMeetup.id', $later->id));
    $this->actingAs($this->owner)->get('/meetups')->assertInertia(fn (Assert $page) => $page
        ->where('meetups.1.phase_label', 'Completada')
        ->where('meetups.1.played_count', 2));
});

test('el panel de la sesión indica si ya pasó su día', function () {
    $this->actingAs($this->owner)
        ->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('meetup.has_passed', false));

    $this->meetup->update(['starts_on' => now('Europe/Madrid')->subDay()->toDateString()]);

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('meetup.has_passed', true));

    $this->meetup->update(['starts_on' => now('Europe/Madrid')->toDateString()]);

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('meetup.has_passed', false));
});

test('pasado el día la sesión ya no se edita, pero aún puede pasar a sin votación', function () {
    $this->meetup->update(['starts_on' => now('Europe/Madrid')->subDay()->toDateString()]);

    $this->actingAs($this->owner)
        ->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetup.can_edit', false)
            ->where('meetup.can_change_voting_mode', true));

    $this->patch(route('meetups.voting', $this->meetup), ['skip_voting' => true])
        ->assertRedirect(route('meetups.show', $this->meetup));
    expect($this->meetup->fresh()->skip_voting)->toBeTrue();

    $this->meetup->update(['status' => 'cancelled']);
    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page->where('meetup.can_change_voting_mode', false));
});

test('sin votación, registrar al día siguiente desde Inicio cierra la sesión de ayer', function (bool $keepsMeetupDate) {
    $this->meetup->update(['starts_on' => now('Europe/Madrid')->subDay()->toDateString(), 'skip_voting' => true]);
    GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Mis juegos'])
        ->games()->attach($this->games->pluck('id')->all());

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('nextMeetup.id', $this->meetup->id)
        ->where('nextMeetup.has_passed', true)
        ->where('nextMeetup.skip_voting', true));

    // El botón de Inicio abre el formulario con el día de la sesión, no hoy.
    $this->get(route('plays.create', ['meetup' => $this->meetup->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetup.id', $this->meetup->id)
            ->where('meetup.starts_on', now('Europe/Madrid')->subDay()->toDateString()));

    // Aunque se cambie la fecha, la partida va con su sesión.
    $this->post(route('plays.store'), [
        'game_ids' => [$this->games[0]->id],
        'played_at' => $keepsMeetupDate ? $this->meetup->starts_on->toDateString() : now('Europe/Madrid')->toDateString(),
        'player_ids' => [$this->players[0]->id, $this->players[1]->id],
        'meetup_id' => $this->meetup->id,
    ])->assertRedirect(route('meetups.show', $this->meetup));

    expect(MeetupJourney::forOrganizer($this->meetup->fresh())->playPending())->toBeFalse();
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('nextMeetup', null));
})->with(['con el día de la sesión' => true, 'con la fecha de hoy' => false]);

test('pasado el día sin votación abierta, la sesión sigue pendiente hasta registrar lo jugado', function () {
    $this->meetup->update(['starts_on' => now('Europe/Madrid')->subDay()->toDateString()]);
    $draft = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'draft');
    GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Mis juegos'])
        ->games()->attach($this->games->pluck('id')->all());

    expect(MeetupJourney::forOrganizer($this->meetup->fresh())->playPending())->toBeTrue();
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('nextMeetup.id', $this->meetup->id)
        ->where('nextMeetup.has_passed', true)
        ->where('nextMeetup.polls.0.status', 'draft'));
    $this->get('/meetups')->assertInertia(fn (Assert $page) => $page
        ->where('meetups.0.phase_label', 'Falta registrar partida'));

    // El botón del siguiente paso la pasa a sin votación (con el borrador se puede).
    $this->patch(route('meetups.voting', $this->meetup), ['skip_voting' => true])
        ->assertSessionHasNoErrors();

    $this->post(route('plays.store'), [
        'game_ids' => [$this->games[0]->id],
        'played_at' => $this->meetup->starts_on->toDateString(),
        'player_ids' => [$this->players[0]->id, $this->players[1]->id],
        'meetup_id' => $this->meetup->id,
    ])->assertRedirect(route('meetups.show', $this->meetup));

    expect(MeetupJourney::forOrganizer($this->meetup->fresh())->playPending())->toBeFalse()
        ->and($draft->fresh()->status)->toBe('draft');
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('nextMeetup', null));
});

test('pasado el día sin votación abierta, cuenta quien confirmó cualquier partida programada', function (bool $hasSecondGame, ?string $first, ?string $second, ?string $dinner, bool $pending) {
    $this->meetup->update(['starts_on' => now('Europe/Madrid')->subDay()->toDateString(), 'has_second_game' => $hasSecondGame]);
    $this->meetup->invitations()->update([
        'first_game' => $first,
        'second_game' => $second,
        'dinner' => $dinner,
        'responded_at' => now(),
    ]);

    expect(MeetupJourney::forOrganizer($this->meetup->fresh())->playPending())->toBe($pending);
})->with([
    'solo la 1.ª partida' => [true, 'yes', 'no', null, true],
    'solo la 2.ª partida' => [true, 'no', 'yes', null, true],
    'las dos partidas' => [true, 'yes', 'yes', null, true],
    'solo la cena' => [true, 'no', 'no', 'yes', false],
    'nadie juega' => [true, 'no', 'no', 'no', false],
    '2.ª confirmada sin 2.ª partida programada' => [false, 'no', 'yes', null, false],
]);

test('una sesión pasada que sí votó no se marca pendiente por esta vía', function () {
    $this->meetup->update(['starts_on' => now('Europe/Madrid')->subDay()->toDateString()]);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed');
    Play::create(['game_id' => $this->games[0]->id, 'played_at' => $this->meetup->starts_on, 'created_by' => $this->owner->id, 'poll_id' => $poll->id]);

    expect(MeetupJourney::forOrganizer($this->meetup->fresh())->playPending())->toBeFalse();
});

test('con partidas sin votación registradas no se puede volver a la votación', function () {
    $this->meetup->update(['status' => 'closed', 'skip_voting' => true]);
    $play = Play::create(['game_id' => $this->games[0]->id, 'played_at' => $this->meetup->starts_on, 'created_by' => $this->owner->id, 'meetup_id' => $this->meetup->id]);

    $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetup.has_manual_plays', true)
            ->where('meetup.manual_plays', [['id' => $play->id, 'game' => $this->games[0]->name]]));

    $this->patch(route('meetups.voting', $this->meetup), ['skip_voting' => false])
        ->assertSessionHasErrors(['skip_voting' => 'Esta sesión tiene partidas registradas. Para volver a activar la votación, edítalas y desvincúlalas de la sesión. Se conservarán en tu historial.']);
    expect($this->meetup->fresh()->skip_voting)->toBeTrue();

    // La partida sigue en el recorrido de los invitados.
    $this->get(($this->url)($this->guests[0]))
        ->assertInertia(fn (Assert $page) => $page->has('journeyView.plays', 1));

    // Desvinculada (sin borrarla), sí.
    $play->update(['meetup_id' => null]);
    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetup.has_manual_plays', false)
            ->where('meetup.manual_plays', []));
    $this->patch(route('meetups.voting', $this->meetup), ['skip_voting' => false])
        ->assertSessionHasNoErrors();
    expect($this->meetup->fresh()->skip_voting)->toBeFalse();
});

test('si la sesión deja de ser sin votación mientras se registra, la partida no se vincula', function () {
    $this->meetup->update(['status' => 'closed', 'skip_voting' => true]);
    GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Mis juegos'])
        ->games()->attach($this->games->pluck('id')->all());

    // Justo después de validar la sesión, otra pestaña vuelve a la votación.
    $changed = false;
    DB::listen(function (QueryExecuted $query) use (&$changed) {
        if (! $changed && preg_match('/from [`"]?meetups[`"]?/', $query->sql) && str_contains($query->sql, 'skip_voting')) {
            $changed = true;
            DB::table('meetups')->where('id', $this->meetup->id)->update(['skip_voting' => false]);
        }
    });

    $this->actingAs($this->owner)->post(route('plays.store'), [
        'game_ids' => [$this->games[0]->id],
        'played_at' => $this->meetup->starts_on->toDateString(),
        'player_ids' => [$this->players[0]->id, $this->players[1]->id],
        'meetup_id' => $this->meetup->id,
    ])->assertSessionHasErrors(['meetup_id' => 'La sesión seleccionada no está disponible.']);

    expect($changed)->toBeTrue()
        ->and(Play::count())->toBe(0);
});

test('el resumen de una partida cooperativa da el resultado del equipo, no marcas individuales antiguas', function () {
    $this->meetup->update(['status' => 'closed', 'skip_voting' => true]);
    $won = Play::create(['game_id' => $this->games[0]->id, 'played_at' => $this->meetup->starts_on, 'created_by' => $this->owner->id, 'meetup_id' => $this->meetup->id, 'team_result' => 'won']);
    // Marca individual que quedó de antes de pasar a cooperativa.
    $won->players()->attach([$this->players[0]->id => ['is_winner' => true], $this->players[1]->id => ['is_winner' => false]]);
    $lost = Play::create(['game_id' => $this->games[1]->id, 'played_at' => $this->meetup->starts_on, 'created_by' => $this->owner->id, 'meetup_id' => $this->meetup->id, 'team_result' => 'lost']);
    $lost->players()->attach([$this->players[0]->id => ['is_winner' => false]]);
    $competitive = Play::create(['game_id' => $this->games[0]->id, 'played_at' => $this->meetup->starts_on, 'created_by' => $this->owner->id, 'meetup_id' => $this->meetup->id]);
    $competitive->players()->attach([$this->players[1]->id => ['is_winner' => true]]);

    expect(PollDecision::manualPlaySummaries($this->meetup->fresh()))->toBe([
        ['game' => $this->games[0]->name, 'winners' => [], 'team_result' => 'won'],
        ['game' => $this->games[1]->name, 'winners' => [], 'team_result' => 'lost'],
        ['game' => $this->games[0]->name, 'winners' => [$this->players[1]->name], 'team_result' => null],
    ]);
});

function journeyFirstChoices(Poll $poll, array $choices): void
{
    $candidates = $poll->candidates()->orderBy('id')->get();
    foreach ($poll->participants()->orderBy('id')->get() as $i => $participant) {
        $participant->votes()->create([
            'poll_id' => $poll->id,
            'poll_candidate_id' => $candidates[$choices[$i]]->id,
            'position' => 1,
        ]);
    }
}

test('el enlace detecta el cierre del desempate y el sorteo aunque siga en resultados', function () {
    $this->meetup->update(['status' => 'closed']);
    $players = $this->players->take(2)->all();
    $poll = journeyPoll($this->meetup, $players, $this->games->all(), 'closed');
    $round = journeyPoll($this->meetup, $players, $this->games->all(), 'draft', [
        'meetup_id' => null,
        'meetup_slot' => null,
        'tie_break_for_poll_id' => $poll->id,
    ]);

    $guest = $this->guests[0];
    $url = route('meetups.public.guest.journey', MeetupJourney::routeParams($this->meetup, $guest));
    $signature = fn () => $this->getJson($url)->assertOk()->assertJsonPath('current', 'result')->json('signature');

    journeyFirstChoices($poll, [0, 1]);
    $before = $signature();
    $round->update(['status' => 'open']);
    journeyFirstChoices($round, [0, 1]);

    $round->update(['status' => 'closed']);
    $tied = $signature();
    expect($tied)->not->toBe($before);
    $this->get(($this->url)($guest))->assertInertia(fn (Assert $page) => $page
        ->where('journey.signature', $tied)
        ->where('journey.tied', true));

    $this->actingAs($this->owner)->post(route('polls.tie-break.draw', $poll))->assertSessionHasNoErrors();
    auth()->logout();

    $decided = $signature();
    expect($decided)->not->toBe($tied);
    expect($signature())->toBe($decided);
    $this->get(($this->url)($guest))->assertInertia(fn (Assert $page) => $page
        ->where('journey.signature', $decided)
        ->where('journey.tied', false));
});

test('la etiqueta y los dos turnos reutilizan el recuento de cada votación cerrada', function () {
    $this->meetup->update(['status' => 'closed', 'has_second_game' => true]);
    foreach ([1, 2] as $slot) {
        $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed', [
            'meetup_slot' => $slot,
        ]);
        journeyFirstChoices($poll, $slot === 1 ? [0, 1] : [0, 0]);
    }

    $journey = MeetupJourney::forOrganizer($this->meetup);
    $counts = 0;
    DB::listen(function (QueryExecuted $query) use (&$counts) {
        if (str_contains(strtolower($query->sql), 'as first_votes')) {
            $counts++;
        }
    });

    $journey->signature();
    expect($counts)->toBe(0);
    $data = $journey->toArray();
    expect($data['phase_label'])->toBe('Empate pendiente')
        ->and($data['tied'])->toBeTrue()
        ->and(array_column($data['games'], 'tied'))->toBe([true, false])
        ->and($counts)->toBe(2);
});

test('inicio y resúmenes compartidos excluyen a los jugadores de otro organizador', function (bool $manual) {
    $friend = User::factory()->create();
    $friend->forceFill([
        'profile_player_id' => $this->players[0]->id,
        'group_statistics_player_id' => $this->players[0]->id,
    ])->save();
    $other = User::factory()->create();
    $foreign = Player::create(['created_by' => $other->id, 'name' => 'Jugador ajeno', 'is_active' => true]);
    $this->meetup->update(['skip_voting' => $manual]);
    $poll = $manual ? null : journeyPoll($this->meetup, [$this->players[0]], [$this->games[0]], 'closed');
    $data = [
        'played_at' => now()->toDateString(),
        'meetup_id' => $this->meetup->id,
        'poll_id' => $poll?->id,
    ];
    $play = Play::create([...$data, 'created_by' => $this->owner->id, 'game_id' => $this->games[0]->id]);
    $play->players()->attach([$this->players[0]->id, $foreign->id], ['is_winner' => true]);
    Play::create([...$data, 'created_by' => $other->id, 'game_id' => $this->games[1]->id]);

    $summaries = $poll === null
        ? PollDecision::manualPlaySummaries($this->meetup)
        : PollDecision::playSummaries($poll);
    expect($summaries)->toBe([['game' => 'Azul', 'winners' => ['Ana'], 'team_result' => null]]);

    $this->actingAs($friend)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('friend.group_plays', 1)
        ->has('friend.group_plays.0.players', 1)
        ->where('friend.group_plays.0.players.0.id', $this->players[0]->id)
        ->where('friend.group_plays.0.players.0.is_winner', true));
})->with([true, false]);

test('dos pestañas de la invitación no sustituyen el voto sin revisar la preferencia actual', function () {
    $this->meetup->update(['status' => 'closed']);
    $poll = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    $guest = $this->guests[0];
    $url = $this->get(($this->url)($guest))->inertiaProps('voteUrl');
    $ids = $poll->candidates()->orderBy('id')->pluck('id');
    $this->withHeader('X-Inertia', 'true');
    $this->post($url, ['original_vote' => [], 'first_candidate_id' => $ids[0]])->assertSessionHasNoErrors();
    $this->post($url, ['original_vote' => [], 'first_candidate_id' => $ids[1]])
        ->assertSessionHasErrors('original_vote');
    $participant = $poll->participants()->where('player_id', $this->players[0]->id)->sole();
    expect($participant->votes()->pluck('poll_candidate_id')->all())->toBe([$ids[0]]);
});

test('con las dos votaciones abiertas entra en la que aún le falta votar y lo marca', function () {
    $this->meetup->update(['status' => 'closed', 'has_second_game' => true]);
    $ana = $this->guests[0];
    $ana->update(['second_game' => 'yes']);
    $first = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all());
    $second = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'open', [
        'meetup_slot' => 2,
        'name' => 'Juego 2',
    ]);
    $needsVote = fn ($games) => collect($games)->pluck('needs_vote', 'slot')->all();

    $this->get(($this->url)($ana))->assertInertia(fn (Assert $page) => $page
        ->where('journey.slot', 1)
        ->where('journey.games', fn ($games) => $needsVote($games) === [1 => true, 2 => true]));

    // Ana vota el juego 1: su enlace pasa al juego 2, que es lo que le falta.
    $participant = $first->participants()->where('player_id', $ana->player_id)->firstOrFail();
    $participant->votes()->create([
        'poll_id' => $first->id,
        'poll_candidate_id' => $first->candidates()->value('id'),
        'position' => 1,
    ]);

    $this->get(($this->url)($ana))->assertInertia(fn (Assert $page) => $page
        ->where('journey.slot', 2)
        ->where('poll.id', $second->id)
        ->where('journey.games', fn ($games) => $needsVote($games) === [1 => false, 2 => true]
            && collect($games)->pluck('voted', 'slot')->all() === [1 => true, 2 => false]));

    // El organizador no tiene voto pendiente en la vista previa.
    $this->actingAs($this->owner)
        ->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journey.games', fn ($games) => $needsVote($games) === [1 => false, 2 => false]));
});

test('con los dos resultados cada juego dice cuál ganó y quien respondió lo sabe el enlace', function () {
    $this->meetup->update(['status' => 'closed', 'has_second_game' => true]);
    $ana = $this->guests[0];
    $ana->update(['second_game' => 'yes']);
    $first = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed');
    $second = journeyPoll($this->meetup, $this->players->take(2)->all(), $this->games->all(), 'closed', [
        'meetup_slot' => 2,
        'name' => 'Juego 2',
    ]);
    journeyFirstChoices($first, [0, 0]);
    journeyFirstChoices($second, [1, 1]);

    $this->get(($this->url)($ana))->assertInertia(fn (Assert $page) => $page
        ->where('journey.responded', true)
        ->where('journey.games', fn ($games) => collect($games)->pluck('winner', 'slot')->all() === [
            1 => 'Azul',
            2 => 'Cascadia',
        ]));
});
