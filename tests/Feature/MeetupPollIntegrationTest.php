<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();

    $this->players = collect(['Ana', 'Miki', 'Dani', 'Alejo'])
        ->map(fn ($name) => Player::create([
            'created_by' => $this->owner->id,
            'name' => $name,
            'is_active' => true,
        ]));

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'open',
        'has_second_game' => true,
        'has_dinner' => true,
    ]);

    $answers = [
        ['yes', 'yes'],
        ['yes', 'no'],
        ['maybe', 'yes'],
        ['no', 'maybe'],
    ];

    foreach ($this->players as $i => $player) {
        $this->meetup->invitations()->create([
            'player_id' => $player->id,
            'display_name' => $player->name,
            'first_game' => $answers[$i][0],
            'second_game' => $answers[$i][1],
            'dinner' => 'yes',
            'responded_at' => now(),
        ]);
    }

    $this->collection = GameCollection::create([
        'created_by' => $this->owner->id,
        'name' => 'Colección de prueba',
        'is_default' => true,
    ]);

    $this->game = Game::create([
        'name' => 'Juego de prueba',
        'min_players' => 1,
        'max_players' => 6,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]);

    $this->collection->games()->attach($this->game->id);

    $this->payload = [
        'name' => 'Sábado de juegos · Juego 1',
        'collection_ids' => [$this->collection->id],
        'candidate_ids' => [$this->game->id],
        'player_ids' => [
            $this->players[0]->id,
            $this->players[1]->id,
        ],
        'meetup_id' => $this->meetup->id,
        'meetup_slot' => 1,
        'submission_key' => (string) Str::uuid(),
    ];
});

test('la primera partida preselecciona solo asistentes confirmados', function () {
    $this->actingAs($this->owner)
        ->get(route('polls.create', [
            'meetup_id' => $this->meetup->id,
            'meetup_slot' => 1,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('polls/create')
            ->where('meetupSource.id', $this->meetup->id)
            ->where('meetupSource.slot', 1)
            ->where('meetupSource.player_ids', [
                $this->players[0]->id,
                $this->players[1]->id,
            ])
        );
});

test('la segunda partida utiliza sus propias confirmaciones', function () {
    $this->actingAs($this->owner)
        ->get(route('polls.create', [
            'meetup_id' => $this->meetup->id,
            'meetup_slot' => 2,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetupSource.player_ids', [
                $this->players[0]->id,
                $this->players[2]->id,
            ])
        );
});

test('los jugadores inactivos no se preseleccionan', function () {
    $this->players[1]->update(['is_active' => false]);

    $this->actingAs($this->owner)
        ->get(route('polls.create', [
            'meetup_id' => $this->meetup->id,
            'meetup_slot' => 1,
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetupSource.player_ids', [
                $this->players[0]->id,
            ])
        );
});

test('crear una votacion la vincula con su partida', function () {
    $this->actingAs($this->owner)
        ->post(route('polls.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $poll = Poll::sole();

    expect($poll->meetup_id)->toBe($this->meetup->id)
        ->and($poll->meetup_slot)->toBe(1)
        ->and($poll->status)->toBe('draft');

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->has('meetupPolls', 1)
            ->where('meetupPolls.0.id', $poll->id)
        );
});

test('el panel de la sesión distingue qué turno tiene una partida registrada', function () {
    $polls = collect([1, 2])->map(fn (int $slot) => $this->meetup->polls()->create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos · Juego '.$slot,
        'token' => (string) Str::uuid(),
        'status' => 'closed',
        'meetup_slot' => $slot,
    ]));
    [$first, $second] = $polls->all();
    $meetupPath = route('meetups.show', [
        'meetup' => $this->meetup,
        'focus' => 'preparar-juegos',
    ], false).'#preparar-juegos';

    $this->actingAs($this->owner)
        ->get(route('plays.create-from-poll', $first))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('meetup_return_url', null));

    $this->get(route('plays.create-from-poll', ['poll' => $first, 'from' => 'meetup']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('meetup_return_url', $meetupPath));

    $this->post(route('plays.store', ['from' => 'meetup']), [
        'poll_id' => $first->id,
        'game_ids' => [$this->game->id],
        'player_ids' => [$this->players[0]->id, $this->players[1]->id],
        'played_at' => now()->toDateString(),
    ])->assertSessionHasNoErrors()
        ->assertRedirect($meetupPath);

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetupPolls.0.id', $first->id)
            ->where('meetupPolls.0.has_registered_play', true)
            ->where('meetupPolls.0.plays.0.game', $this->game->name)
            ->where('meetupPolls.1.plays', [])
            ->where('meetupPolls.1.id', $second->id)
            ->where('meetupPolls.1.has_registered_play', false)
        );
});

test('guardar desde otra pestaña abre la votación existente sin sobrescribirla', function (int $slot) {
    $payload = [...$this->payload, 'meetup_slot' => $slot];

    $this->actingAs($this->owner)
        ->post(route('polls.store'), $payload)
        ->assertSessionHasNoErrors();

    $poll = Poll::sole();

    $this->post(route('polls.store'), [
        ...$payload,
        'name' => 'Otro nombre desde una pestaña antigua',
        'submission_key' => (string) Str::uuid(),
    ])->assertRedirect(route('polls.show', $poll))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', [
            'type' => 'info',
            'message' => 'Esta partida ya tenía una votación. Se ha conservado la que estaba guardada.',
        ]);

    $this->assertDatabaseCount('polls', 1);
    expect($poll->fresh()->name)->toBe($payload['name']);
})->with([1, 2]);

test('un enlace de preparación antiguo abre la votación que ya existe para esa partida', function (int $slot) {
    $this->actingAs($this->owner)
        ->post(route('polls.store'), [
            ...$this->payload,
            'meetup_slot' => $slot,
        ])
        ->assertSessionHasNoErrors();

    $poll = Poll::sole();
    $preparationUrl = route('polls.create', [
        'meetup_id' => $this->meetup->id,
        'meetup_slot' => $slot,
    ]);

    $this->get($preparationUrl)
        ->assertRedirect(route('polls.show', $poll));

    $this->meetup->update(['status' => 'cancelled']);
    $this->get($preparationUrl)
        ->assertRedirect(route('polls.show', $poll));

    $this->assertDatabaseCount('polls', 1);

    $this->actingAs(User::factory()->create())
        ->get($preparationUrl)
        ->assertNotFound();
})->with([1, 2]);

test('reintentar el mismo formulario no duplica la votacion', function () {
    $this->actingAs($this->owner)
        ->post(route('polls.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $this->post(route('polls.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('polls', 1);
});

test('las dos votaciones se vinculan si la primera sigue en borrador', function () {
    $this->actingAs($this->owner)
        ->post(route('polls.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $first = Poll::sole();

    $this->get(route('polls.create', [
        'meetup_id' => $this->meetup->id,
        'meetup_slot' => 2,
    ]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('parentPoll.id', $first->id)
            ->where('meetupSource.player_ids', [
                $this->players[0]->id,
                $this->players[2]->id,
            ])
        );

    $this->post(route('polls.store'), [
        ...$this->payload,
        'name' => 'Sábado de juegos · Juego 2',
        'meetup_slot' => 2,
        'parent_poll_id' => $first->id,
        'submission_key' => (string) Str::uuid(),
        'player_ids' => [
            $this->players[0]->id,
            $this->players[2]->id,
        ],
    ])->assertSessionHasNoErrors();

    $second = $first->secondGamePoll()->sole();

    expect($second->meetup_id)->toBe($this->meetup->id)
        ->and($second->meetup_slot)->toBe(2);

    expect($second->participants()->pluck('player_id')->all())
        ->toEqualCanonicalizing([
            $this->players[0]->id,
            $this->players[2]->id,
        ]);
});

test('la segunda partida puede prepararse independientemente cuando la primera ya esta abierta', function () {
    $this->meetup->update(['status' => 'closed']);
    $this->actingAs($this->owner)
        ->post(route('polls.store', ['from' => 'meetup']), $this->payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('polls.show', ['poll' => Poll::sole(), 'from' => 'meetup']));

    $first = Poll::sole();
    $secondPreparationUrl = route('polls.create', [
        'meetup_id' => $this->meetup->id,
        'meetup_slot' => 2,
    ], false);

    $this->get(route('polls.index', ['search' => $first->name]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('polls.0.id', $first->id)
            ->where('polls.0.session_position', 1)
            ->where('polls.0.can_prepare_second_game', false)
            ->where('polls.0.prepare_second_meetup_game_url', $secondPreparationUrl)
        );

    foreach (['draft', 'open', 'closed'] as $status) {
        $first->update(['status' => $status]);
        $this->get(route('polls.show', $first))
            ->assertInertia(fn (Assert $page) => $page
                ->where('poll.prepare_second_meetup_game_url', $secondPreparationUrl)
            );
    }

    $this->meetup->update(['status' => 'cancelled']);
    $this->get(route('polls.show', $first))
        ->assertInertia(fn (Assert $page) => $page->where('poll.prepare_second_meetup_game_url', null));
    $this->meetup->update(['status' => 'closed']);

    $first->update(['status' => 'open']);

    $this->get(route('polls.create', [
        'meetup_id' => $this->meetup->id,
        'meetup_slot' => 2,
    ]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('parentPoll', null)
            ->where('meetupSource.slot', 2)
        );

    $this->post(route('polls.store'), [
        ...$this->payload,
        'name' => 'Sábado de juegos · Juego 2',
        'player_ids' => [$this->players[0]->id, $this->players[2]->id],
        'meetup_slot' => 2,
        'submission_key' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();

    $second = Poll::where('meetup_slot', 2)->sole();

    expect($second->parent_poll_id)->toBeNull()
        ->and($second->meetup_id)->toBe($this->meetup->id);

    $second->update(['status' => 'open']);

    $this->get(route('polls.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('polls', 2)
            ->where('polls', fn ($polls) => $polls->pluck('session_position', 'id')->all() == [
                $first->id => 1,
                $second->id => 2,
            ])
        );

    foreach ([1 => $first, 2 => $second] as $position => $poll) {
        $other = $position === 1 ? $second : $first;
        $this->get(route('polls.index', ['search' => $poll->name]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('polls.0.id', $poll->id)
                ->where('polls.0.linked_poll_id', $other->id)
                ->where('polls.0.linked_poll_status', 'open')
            );

        $this->get(route('polls.show', $poll))
            ->assertInertia(fn (Assert $page) => $page
                ->where('poll.session_position', $position)
                ->where('poll.linked_poll.id', $other->id)
                ->where('poll.linked_poll.status', 'open')
                ->where('poll.prepare_second_meetup_game_url', null)
            );

        $participant = $poll->participants()->where('player_id', $this->players[0]->id)->firstOrFail();
        $personalUrls[$position] = route('vote.participant.show', [$poll->token, $participant->vote_token]);
        $candidate = $poll->candidates()->sole();
        $participant->votes()->create([
            'poll_id' => $poll->id,
            'poll_candidate_id' => $candidate->id,
            'position' => 1,
        ]);
        $voteTokens[$position] = $participant->vote_token;

        // El enlace de voto clásico lleva a la misma votación dentro del
        // enlace personal de la sesión.
        $this->get($personalUrls[$position])
            ->assertRedirectContains('/invitation/'.$this->meetup->public_token.'/guest/');

        $this->followingRedirects()->get($personalUrls[$position])
            ->assertInertia(fn (Assert $page) => $page
                ->component('vote/show')
                ->where('poll.id', $poll->id)
                ->where('poll.session_position', $position)
                ->where('linkedSession', null)
                ->where('journey.phase', 'voting')
                ->where('journey.slot', $position)
            );
    }

    $first->update(['status' => 'closed']);
    $this->followingRedirects()->get($personalUrls[1])
        ->assertInertia(fn (Assert $page) => $page->where('linkedSession', null));

    $second->update(['status' => 'closed']);
    foreach ([1 => $second, 2 => $first] as $position => $other) {
        $otherPosition = $other->meetup_slot;
        $this->followingRedirects()->get($personalUrls[$position])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('linkedSession.session_position', $otherPosition)
                ->where('linkedSession.name', $other->name)
                ->where('linkedSession.status', 'closed')
                ->where('linkedSession.candidates.0.is_winner', true)
            )
            ->assertDontSee($voteTokens[$otherPosition], false);
    }

    $firstGameOnly = $first->participants()->where('player_id', $this->players[1]->id)->firstOrFail();
    $this->followingRedirects()->get(route('vote.participant.show', [$first->token, $firstGameOnly->vote_token]))
        ->assertInertia(fn (Assert $page) => $page->where('linkedSession', null));
});

test('una partida con un solo juego no muestra numeración de sesión', function () {
    $this->meetup->update(['has_second_game' => false]);
    $this->actingAs($this->owner)->post(route('polls.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $poll = Poll::sole();
    $this->get(route('polls.index'))
        ->assertInertia(fn (Assert $page) => $page->where('polls.0.session_position', null));
    $this->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page->where('poll.session_position', null));
});

test('otra cuenta no puede preparar una votacion de una partida ajena', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('polls.create', [
            'meetup_id' => $this->meetup->id,
            'meetup_slot' => 1,
        ]))
        ->assertNotFound();
});

test('la preparación obsoleta vuelve a la partida y explica el motivo', function (string $change, int $slot, string $reason) {
    $this->meetup->update(match ($change) {
        'cancelled' => ['status' => 'cancelled'],
        'past' => ['starts_on' => now('Europe/Madrid')->subDay()->toDateString()],
        'single_game' => ['has_second_game' => false],
    });

    $preparationUrl = route('polls.create', [
        'meetup_id' => $this->meetup->id,
        'meetup_slot' => $slot,
    ]);
    $meetupUrl = route('meetups.show', $this->meetup).'#preparar-juegos';

    $this->actingAs($this->owner)
        ->get($preparationUrl)
        ->assertRedirect($meetupUrl)
        ->assertSessionHas('error', $reason);

    $this->from($preparationUrl)
        ->post(route('polls.store'), [...$this->payload, 'meetup_slot' => $slot])
        ->assertRedirect($meetupUrl)
        ->assertSessionHas('error', $reason)
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('polls', 0);
})->with([
    ['cancelled', 1, 'La partida está cancelada.'],
    ['past', 1, 'Ya ha pasado la fecha de la partida.'],
    ['single_game', 2, 'La segunda partida ya no está programada.'],
]);

test('cambiar la asistencia no modifica una votacion creada', function () {
    $this->actingAs($this->owner)
        ->post(route('polls.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $poll = Poll::sole();

    $this->meetup->invitations()
        ->where('player_id', $this->players[0]->id)
        ->update(['first_game' => 'no']);

    expect($poll->participants()->pluck('player_id')->all())
        ->toEqualCanonicalizing($this->payload['player_ids']);
});

test('una votacion normal no necesita pertenecer a una partida', function () {
    $payload = $this->payload;

    unset($payload['meetup_id'], $payload['meetup_slot']);

    $this->actingAs($this->owner)
        ->post(route('polls.store'), $payload)
        ->assertSessionHasNoErrors();

    $poll = Poll::sole();
    expect($poll->meetup_id)->toBeNull();

    $this->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page->where('poll.meetup_attendance', null));
});

test('la ficha muestra diferencias actuales sin modificar una votacion preparada', function () {
    $this->actingAs($this->owner)
        ->post(route('polls.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $poll = Poll::sole();

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetupPolls.0.participants_count', 2)
            ->where('meetupPolls.0.confirmed_not_in_poll', [])
            ->where('meetupPolls.0.poll_not_confirmed', [])
            ->missing('meetupPolls.0.participants')
        );

    $this->meetup->invitations()
        ->where('player_id', $this->players[1]->id)
        ->update(['first_game' => 'no']);
    $this->meetup->invitations()
        ->where('player_id', $this->players[2]->id)
        ->update(['first_game' => 'yes']);

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetupPolls.0.participants_count', 2)
            ->where('meetupPolls.0.confirmed_not_in_poll', ['Dani'])
            ->where('meetupPolls.0.poll_not_confirmed', ['Miki'])
        );

    expect($poll->participants()->pluck('player_id')->all())
        ->toEqualCanonicalizing([$this->players[0]->id, $this->players[1]->id]);
    expect($poll->fresh()->status)->toBe('draft');

    foreach (['draft', 'open'] as $status) {
        $poll->update(['status' => $status]);

        $this->get(route('polls.show', $poll))
            ->assertInertia(fn (Assert $page) => $page
                ->where('poll.meetup_attendance.confirmed_not_in_poll', ['Dani'])
                ->where('poll.meetup_attendance.poll_not_confirmed', ['Miki'])
            );
    }

    $poll->update(['status' => 'closed']);
    $this->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page->where('poll.meetup_attendance', null));
});

test('el organizador puede añadir a un confirmado al borrador conservando los enlaces', function () {
    $this->actingAs($this->owner)
        ->post(route('polls.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $poll = Poll::sole();
    $existingTokens = $poll->participants()->pluck('vote_token', 'id')->all();
    $guest = $this->meetup->invitations()->where('player_id', $this->players[2]->id)->sole();
    $guest->update(['first_game' => 'yes']);
    $url = route('polls.confirmed-guests.store', [$poll, $guest->id]);

    $this->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.addable_meetup_guests', [['id' => $guest->id, 'display_name' => 'Dani']])
            ->where('poll.meetup_guest_addition_error', null)
        );

    $this->post($url)->assertRedirect(route('polls.show', $poll))->assertSessionHasNoErrors();
    $this->post($url.'?from=meetup')
        ->assertRedirect(route('polls.show', ['poll' => $poll, 'from' => 'meetup']))
        ->assertSessionHasNoErrors();

    expect($poll->participants()->count())->toBe(3)
        ->and($poll->participants()->whereIn('id', array_keys($existingTokens))->pluck('vote_token', 'id')->all())->toBe($existingTokens)
        ->and($poll->participants()->where('player_id', $guest->player_id)->sole()->vote_token)->not->toBeEmpty()
        ->and($poll->fresh()->status)->toBe('draft');

    $this->actingAs(User::factory()->create())->post($url)->assertForbidden();
});

test('la incorporación al borrador respeta la confirmación, el rango del juego y el estado', function (string $block) {
    $this->actingAs($this->owner)->post(route('polls.store'), $this->payload)->assertSessionHasNoErrors();
    $poll = Poll::sole();
    $guest = $this->meetup->invitations()->where('player_id', $this->players[2]->id)->sole();

    if ($block !== 'not_confirmed') {
        $guest->update(['first_game' => 'yes']);
    }
    if ($block === 'capacity') {
        $this->game->update(['max_players' => 2]);
        $this->get(route('polls.show', $poll))
            ->assertInertia(fn (Assert $page) => $page
                ->where('poll.meetup_guest_addition_error', '«Juego de prueba» no admite 3 jugadores.')
            );
    }
    if ($block === 'closed') {
        $poll->update(['status' => 'closed']);
    }

    $this->post(route('polls.confirmed-guests.store', [$poll, $guest->id]))
        ->assertSessionHasErrors('poll');

    expect($poll->participants()->count())->toBe(2);
})->with(['not_confirmed', 'capacity', 'closed']);

test('las diferencias respetan el turno y la disponibilidad de los jugadores', function () {
    $this->actingAs($this->owner)
        ->post(route('polls.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $first = Poll::sole();
    $this->post(route('polls.store'), [
        ...$this->payload,
        'name' => 'Sábado de juegos · Juego 2',
        'meetup_slot' => 2,
        'parent_poll_id' => $first->id,
        'submission_key' => (string) Str::uuid(),
        'player_ids' => [$this->players[0]->id, $this->players[2]->id],
    ])->assertSessionHasNoErrors();

    $this->players[2]->update(['is_active' => false]);

    $this->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetupPolls.0.confirmed_not_in_poll', [])
            ->where('meetupPolls.0.poll_not_confirmed', [])
            ->where('meetupPolls.1.meetup_slot', 2)
            ->where('meetupPolls.1.confirmed_not_in_poll', [])
            ->where('meetupPolls.1.poll_not_confirmed', ['Dani'])
            ->where('meetupPolls.1.participants_count', 2)
        );

    $second = Poll::where('meetup_slot', 2)->sole();
    $this->get(route('polls.show', $second))
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.meetup_attendance.confirmed_not_in_poll', [])
            ->where('poll.meetup_attendance.poll_not_confirmed', ['Dani'])
        );
});

test('retirar a un jugador del borrador conserva su invitación y permite incorporar a otro', function () {
    $this->actingAs($this->owner)
        ->post(route('polls.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $poll = Poll::sole();
    $remaining = $poll->participants()->where('player_id', $this->players[0]->id)->sole();
    $leaving = $poll->participants()->where('player_id', $this->players[1]->id)->sole();
    $invitation = $this->meetup->invitations()->where('player_id', $leaving->player_id)->sole();
    $invitation->update(['first_game' => 'no']);
    $newGuest = $this->meetup->invitations()->where('player_id', $this->players[2]->id)->sole();
    $newGuest->update(['first_game' => 'yes']);

    $this->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page->where('canRemoveParticipants', true));
    $this->delete(route('polls.participants.destroy', [$poll, $leaving->id]))
        ->assertRedirect(route('polls.show', $poll))->assertSessionHasNoErrors();

    expect($invitation->fresh()->first_game)->toBe('no')
        ->and($poll->participants()->sole()->vote_token)->toBe($remaining->vote_token);

    $this->from(route('polls.show', $poll))->patch(route('polls.open', $poll))
        ->assertSessionHasErrors('poll');
    expect($poll->fresh()->status)->toBe('draft');

    $this->post(route('polls.confirmed-guests.store', [$poll, $newGuest->id]))
        ->assertSessionHasNoErrors();
    $this->patch(route('polls.open', $poll))->assertSessionHasNoErrors();

    expect($poll->fresh()->status)->toBe('open');
    $this->delete(route('polls.participants.destroy', [$poll, $remaining->id]))
        ->assertSessionHasErrors('poll');
    expect($remaining->fresh())->not->toBeNull();
});

test('el borrador muestra todos los candidatos incompatibles antes de abrir o añadir un invitado', function () {
    $this->actingAs($this->owner)->post(route('polls.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $poll = Poll::sole();
    $guest = $this->meetup->invitations()->where('player_id', $this->players[2]->id)->sole();
    $guest->update(['first_game' => 'yes']);
    $this->game->update(['max_players' => 1]);

    $compatibleGame = Game::create(['name' => 'Juego compatible', 'min_players' => 2, 'max_players' => 3]);
    $poll->candidates()->create(['game_id' => $compatibleGame->id]);
    $anotherGame = Game::create(['name' => 'Otro juego', 'min_players' => 4, 'max_players' => 6]);
    $anotherCandidate = $poll->candidates()->create(['game_id' => $anotherGame->id]);
    $onlyTwoGame = Game::create(['name' => 'Solo dos', 'min_players' => 1, 'max_players' => 2]);
    $onlyTwoCandidate = $poll->candidates()->create(['game_id' => $onlyTwoGame->id]);

    $firstCandidate = $poll->candidates()->where('game_id', $this->game->id)->sole();
    $show = route('polls.show', $poll);
    $openingError = '«Juego de prueba» y «Otro juego» no admiten 2 jugadores.';
    $additionError = '«Juego de prueba», «Otro juego» y «Solo dos» no admiten 3 jugadores.';

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('poll.opening_candidate_error', $openingError)
        ->where('poll.meetup_guest_addition_error', $additionError)
        ->where('poll.opening_incompatible_candidate_ids', [$firstCandidate->id, $anotherCandidate->id])
        ->where('poll.addition_incompatible_candidate_ids', [$firstCandidate->id, $anotherCandidate->id, $onlyTwoCandidate->id])
    );
    $this->from($show)->patch(route('polls.open', $poll))
        ->assertSessionHasErrors(['poll' => $openingError]);
    $this->from($show)->post(route('polls.confirmed-guests.store', [$poll, $guest->id]))
        ->assertSessionHasErrors(['poll' => $additionError]);

    expect($poll->fresh()->status)->toBe('draft')
        ->and($poll->participants()->count())->toBe(2);

    $this->delete(route('polls.candidates.destroy', [$poll, $firstCandidate->id]))->assertSessionHasNoErrors();
    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('poll.opening_candidate_error', '«Otro juego» no admite 2 jugadores.')
        ->where('poll.meetup_guest_addition_error', '«Otro juego» y «Solo dos» no admiten 3 jugadores.')
        ->where('poll.opening_incompatible_candidate_ids', [$anotherCandidate->id])
        ->where('poll.addition_incompatible_candidate_ids', [$anotherCandidate->id, $onlyTwoCandidate->id])
    );
});

test('el panel cuenta la partida del desempate y muestra al ganador del turno', function () {
    $poll = $this->meetup->polls()->create([
        'created_by' => $this->owner->id,
        'name' => 'Primer turno',
        'token' => (string) Str::uuid(),
        'status' => 'closed',
        'meetup_slot' => 1,
    ]);
    $round = Poll::create([
        'created_by' => $this->owner->id,
        'name' => 'Desempate',
        'token' => (string) Str::uuid(),
        'status' => 'closed',
        'tie_break_for_poll_id' => $poll->id,
        'single_choice' => true,
        'ranking_slots' => 1,
    ]);
    $play = Play::create([
        'created_by' => $this->owner->id,
        'poll_id' => $round->id,
        'game_id' => $this->game->id,
        'played_at' => now()->toDateString(),
    ]);
    $play->players()->attach($this->players[0]->id, ['is_winner' => true]);

    $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->has('meetupPolls', 1)
            ->where('meetupPolls.0.id', $poll->id)
            ->where('meetupPolls.0.has_registered_play', true)
            ->has('meetupPolls.0.plays', 1)
            ->where('meetupPolls.0.plays.0.game', $this->game->name)
            ->where('meetupPolls.0.plays.0.winners', ['Ana'])
            ->missing('meetupPolls.0.created_by'));

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('nextMeetup.polls.0.id', $poll->id)
        ->where('nextMeetup.polls.0.has_registered_play', true)
        ->where('nextMeetup.polls.0.plays.0.game', $this->game->name)
        ->where('nextMeetup.polls.0.plays.0.winners', ['Ana'])
        ->missing('nextMeetup.polls.0.created_by'));
});
