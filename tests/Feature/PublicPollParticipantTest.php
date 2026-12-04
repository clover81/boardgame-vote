<?php

use App\Models\Game;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->poll = Poll::create([
        'created_by' => User::factory()->create()->id,
        'name' => 'Enlace personal',
        'token' => 'PERSONAL',
        'status' => 'open',
    ]);
    $this->participant = $this->poll->participants()->create([
        'display_name' => 'Alejandro',
        'vote_token' => str_repeat('a', 40),
    ]);
    $game = Game::create([
        'name' => 'Sky Team',
        'min_players' => 2,
        'max_players' => 2,
        'game_mode' => 'cooperative',
        'short_description' => 'Aterriza en equipo.',
    ]);
    $this->secondGame = Game::create([
        'name' => 'Heat',
        'min_players' => 1,
        'max_players' => 6,
        'game_mode' => 'competitive',
    ]);
    $this->candidate = $this->poll->candidates()->create([
        'game_id' => $game->id,
        'note' => 'Primera partida',
    ]);
    $this->participant->votes()->create([
        'poll_id' => $this->poll->id,
        'poll_candidate_id' => $this->candidate->id,
        'position' => 1,
    ]);
    $this->personalUrl = route('vote.participant.show', [$this->poll->token, $this->participant->vote_token]);
    $this->voteUrl = route('vote.participant.store', [$this->poll->token, $this->participant->vote_token]);
    $this->originalVotes = $this->participant->votes()->get()->toArray();
});

test('the short voting link opens the same personal ballot', function () {
    $short = route('vote.participant.short', $this->participant->vote_token);

    expect(parse_url($short, PHP_URL_PATH))->toBe('/vota/'.$this->participant->vote_token)
        ->and(strlen($short))->toBeLessThan(strlen($this->personalUrl));
    $this->get($short)->assertRedirect($this->personalUrl)
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(route('vote.participant.short', str_repeat('b', 40)))->assertNotFound();
});

test('el resultado compartido abre la clasificación y los tutoriales sin datos personales', function () {
    $this->poll->update(['status' => 'closed']);
    $this->candidate->game->update(['youtube_url' => 'https://www.youtube.com/watch?v=example']);
    $url = URL::signedRoute('vote.results.show', ['token' => $this->poll->token], absolute: false);

    $this->get($url)->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('property="og:url" content="'.url($url).'"', false)
        ->assertSee('property="og:image" content="'.asset('images/catalog-shelf-comic.webp').'"', false)
        ->assertDontSee($this->participant->vote_token)
        ->assertDontSee($this->participant->display_name)
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('poll.status', 'closed')
            ->where('poll.participants', [])
            ->where('poll.candidates.0.note', null)
            ->where('poll.candidates.0.game.youtube_url', 'https://www.youtube.com/watch?v=example')
            ->where('currentParticipantId', null)
            ->where('voteToken', null)
            ->where('results.0.game.name', 'Sky Team'));

    $other = User::factory()->create();
    $this->actingAs($other)->get(route('polls.show', $this->poll))->assertForbidden();
    $this->actingAs(User::query()->findOrFail($this->poll->created_by))->get(route('polls.show', $this->poll))
        ->assertInertia(fn (Assert $page) => $page->where('sharedResultsUrl', $url));

    $this->get(route('vote.results.show', ['token' => $this->poll->token]))->assertForbidden();
    $this->get($url.'0')->assertForbidden();
    $this->post($url)->assertMethodNotAllowed();

    $this->poll->update(['status' => 'open']);
    $this->get($url)->assertNotFound();
    $this->get(route('polls.show', $this->poll))
        ->assertInertia(fn (Assert $page) => $page->where('sharedResultsUrl', null));
});

test('a draft vote link shows a waiting message in its link preview', function () {
    $this->poll->update(['status' => 'draft']);

    $this->get($this->personalUrl)
        ->assertOk()
        ->assertSee('property="og:description" content="La votación aún no está abierta. Podrás votar desde este enlace."', false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('poll.status', 'draft')
        );
});

test('a personal link stores one vote for its participant regardless of the submitted participant ID', function ($secondChoice) {
    $otherParticipant = $this->poll->participants()->create(['display_name' => 'Ana']);
    $otherVote = $otherParticipant->votes()->create([
        'poll_id' => $this->poll->id,
        'poll_candidate_id' => $this->candidate->id,
        'position' => 1,
    ]);
    $payload = [
        'participant_id' => $otherParticipant->id,
        'first_candidate_id' => (string) $this->candidate->id,
    ];
    if ($secondChoice !== 'omitted') {
        $payload['second_candidate_id'] = $secondChoice === 'same' ? $this->candidate->id : null;
    }

    foreach ([1, 2] as $attempt) {
        $this->from($this->personalUrl)->post($this->voteUrl, $payload)
            ->assertRedirect($this->personalUrl)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Voto guardado correctamente.');
    }

    $this->assertDatabaseCount('votes', 2);
    $this->assertDatabaseHas('votes', [
        'poll_id' => $this->poll->id,
        'poll_participant_id' => $this->participant->id,
        'poll_candidate_id' => $this->candidate->id,
        'position' => 1,
    ]);
    $this->assertDatabaseHas('votes', $otherVote->getAttributes());
})->with(['omitted', 'null', 'same']);

test('a personal link replaces both choices without requiring a participant ID in the payload', function () {
    $secondCandidate = $this->poll->candidates()->create(['game_id' => $this->secondGame->id]);

    foreach ([1, 2] as $attempt) {
        $this->from($this->personalUrl)->post($this->voteUrl, [
            'first_candidate_id' => (string) $secondCandidate->id,
            'second_candidate_id' => (string) $this->candidate->id,
        ])->assertRedirect($this->personalUrl)->assertSessionHasNoErrors();
    }

    $this->assertDatabaseCount('votes', 2);
    foreach ([$secondCandidate, $this->candidate] as $index => $candidate) {
        $this->assertDatabaseHas('votes', [
            'poll_id' => $this->poll->id,
            'poll_participant_id' => $this->participant->id,
            'poll_candidate_id' => $candidate->id,
            'position' => $index + 1,
        ]);
    }
});

test('invalid choices on a personal link preserve the previous ballot', function ($payload, $errorField) {
    $this->poll->candidates()->create(['game_id' => $this->secondGame->id]);
    $payload = array_replace(['first_candidate_id' => $this->candidate->id], $payload);
    if (($payload['second_candidate_id'] ?? null) === 'same') {
        $payload['second_candidate_id'] = (string) $this->candidate->id;
    }

    $this->from($this->personalUrl)->post($this->voteUrl, $payload)
        ->assertRedirect($this->personalUrl)->assertSessionHasErrors($errorField);

    expect($this->participant->votes()->get()->toArray())->toBe($this->originalVotes);
})->with([
    'missing first' => [['first_candidate_id' => null], 'first_candidate_id'],
    'invalid first' => [['first_candidate_id' => 'bad'], 'first_candidate_id'],
    'missing second' => [[], 'second_candidate_id'],
    'null second' => [['second_candidate_id' => null], 'second_candidate_id'],
    'invalid second' => [['second_candidate_id' => 'bad'], 'second_candidate_id'],
    'same choice' => [['second_candidate_id' => 'same'], 'second_candidate_id'],
]);

test('personal voting rejects candidates outside the poll without changing votes', function ($field, $foreign) {
    $secondCandidate = $this->poll->candidates()->create(['game_id' => $this->secondGame->id]);
    $otherPoll = Poll::create([
        'created_by' => $this->poll->created_by,
        'name' => 'Otra votación',
        'token' => 'FOREIGN',
        'status' => 'open',
    ]);
    $foreignCandidate = $otherPoll->candidates()->create(['game_id' => $this->candidate->game_id]);
    $payload = [
        'first_candidate_id' => $this->candidate->id,
        'second_candidate_id' => $secondCandidate->id,
    ];
    $payload[$field] = $foreign ? $foreignCandidate->id : $foreignCandidate->id + 1000;

    $this->post($this->voteUrl, $payload)->assertStatus(422);

    expect($this->participant->votes()->get()->toArray())->toBe($this->originalVotes);
})->with([
    'foreign first' => ['first_candidate_id', true],
    'unknown first' => ['first_candidate_id', false],
    'foreign second' => ['second_candidate_id', true],
    'unknown second' => ['second_candidate_id', false],
]);

test('personal voting rejects closed and draft polls without changing votes', function ($status) {
    $this->poll->update(['status' => $status]);

    $this->from($this->personalUrl)->post($this->voteUrl, ['first_candidate_id' => $this->candidate->id])
        ->assertRedirect($this->personalUrl)
        ->assertSessionHasErrors(['vote' => 'La votación ya no está abierta.']);

    expect($this->participant->votes()->get()->toArray())->toBe($this->originalVotes);
})->with(['closed', 'draft']);

test('personal voting rejects invalid poll and participant tokens without changing votes', function ($token, $voteToken, $status = 'open') {
    $this->poll->update(['status' => $status]);

    $this->post(route('vote.participant.store', [$token, $voteToken]), [
        'first_candidate_id' => $this->candidate->id,
    ])->assertNotFound();

    expect($this->participant->votes()->get()->toArray())->toBe($this->originalVotes);
})->with([
    'unknown poll' => ['UNKNOWN', str_repeat('a', 40)],
    'unknown participant' => ['PERSONAL', str_repeat('b', 40)],
    'closed poll with unknown participant' => ['PERSONAL', str_repeat('b', 40), 'closed'],
    'draft poll with unknown participant' => ['PERSONAL', str_repeat('b', 40), 'draft'],
]);

test('a personal link identifies its participant and preserves the public page data', function ($status) {
    $this->poll->update(['status' => $status]);

    $this->get(route('vote.participant.show', [$this->poll->token, $this->participant->vote_token]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('currentParticipantId', $this->participant->id)
            ->where('voteToken', $this->participant->vote_token)
            ->where('poll.participants.0.votes.0.candidate_id', $this->candidate->id)
            ->where('poll.candidates.0.note', 'Primera partida')
            ->where('poll.candidates.0.game.short_description', 'Aterriza en equipo.')
            ->where('poll.candidates.0.history.total_plays', 0)
            ->where('poll.has_clear_winner', $status === 'closed')
            ->has('results', $status === 'closed' ? 1 : 0)
        );
})->with(['open', 'closed']);

test('personal links show group names without revealing other participants votes', function ($name, $status) {
    $this->poll->update(['status' => $status]);
    $ana = $this->poll->participants()->create([
        'display_name' => 'Ana',
        'vote_token' => str_repeat('b', 40),
    ]);
    $secondCandidate = $this->poll->candidates()->create(['game_id' => $this->secondGame->id]);
    $this->participant->votes()->create([
        'poll_id' => $this->poll->id,
        'poll_candidate_id' => $secondCandidate->id,
        'position' => 2,
    ]);
    $ana->votes()->createMany([
        ['poll_id' => $this->poll->id, 'poll_candidate_id' => $secondCandidate->id, 'position' => 1],
        ['poll_id' => $this->poll->id, 'poll_candidate_id' => $this->candidate->id, 'position' => 2],
    ]);

    $participant = $name === 'Ana' ? $ana : $this->participant;
    $otherParticipant = $name === 'Ana' ? $this->participant : $ana;
    $votesBefore = $this->poll->votes()->orderBy('id')->get()->toArray();
    $expectedVotes = $participant->votes()->get()->map(fn ($vote) => [
        'candidate_id' => $vote->poll_candidate_id,
        'position' => $vote->position,
    ])->all();

    $response = $this->get(route('vote.participant.show', [$this->poll->token, $participant->vote_token]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('currentParticipantId', $participant->id)
            ->where('voteToken', $participant->vote_token)
            ->where('poll.participants', function ($participants) use ($participant, $expectedVotes) {
                $visible = collect($participants);
                $own = $visible->firstWhere('id', $participant->id);

                return $visible->count() === 2
                    && $own !== null
                    && $own['display_name'] === $participant->display_name
                    && $own['votes'] === $expectedVotes
                    && $visible->every(function ($entry) use ($participant) {
                        return array_diff(
                            array_keys($entry),
                            ['id', 'display_name', 'color', 'votes']
                        ) === []
                        && (
                            $entry['id'] === $participant->id
                            || $entry['votes'] === []
                        );
                    });
            })
            ->has('poll.candidates', 2)
            ->where('poll.candidates.0.history.participants', function ($history) use ($participant, $otherParticipant) {
                $players = collect($history);

                return $players->count() === 2
                    && $players->pluck('display_name', 'participant_id')->all() == [
                        $participant->id => $participant->display_name,
                        $otherParticipant->id => $otherParticipant->display_name,
                    ];
            })
            ->where('poll.candidates.1.history.participants', function ($history) use ($participant, $otherParticipant) {
                $players = collect($history);

                return $players->count() === 2
                    && $players->pluck('display_name', 'participant_id')->all() == [
                        $participant->id => $participant->display_name,
                        $otherParticipant->id => $otherParticipant->display_name,
                    ];
            })
            ->has('results', $status === 'closed' ? 2 : 0)
        );

    $response->assertDontSee($otherParticipant->vote_token, false);
    expect($this->poll->votes()->orderBy('id')->get()->toArray())->toBe($votesBefore);

    if ($status === 'closed') {
        foreach ($response->inertiaProps('results') as $result) {
            expect($result['first_votes'])->toBe(1)
                ->and($result['second_votes'])->toBe(1);
        }
    }
})->with([
    'Alejandro open' => ['Alejandro', 'open'],
    'Ana open' => ['Ana', 'open'],
    'Alejandro closed' => ['Alejandro', 'closed'],
    'Ana closed' => ['Ana', 'closed'],
]);

test('a personal link rejects unknown poll and participant tokens', function ($token, $voteToken) {
    $url = route('vote.participant.show', [$token, $voteToken]);

    $this->get($url)
        ->assertNotFound()
        ->assertSee('Enlace de votación no disponible')
        ->assertSee('tu enlace personal');

    $this->getJson($url)
        ->assertNotFound()
        ->assertJsonStructure(['message']);
})->with([
    'unknown poll' => ['UNKNOWN', str_repeat('a', 40)],
    'unknown participant' => ['PERSONAL', str_repeat('b', 40)],
]);

test('a personal link cannot use the token of a participant from another poll', function () {
    $otherPoll = Poll::create([
        'created_by' => $this->poll->created_by,
        'name' => 'Otra votación',
        'token' => 'OTHERPERSONAL',
        'status' => 'open',
    ]);

    $this->get(route('vote.participant.show', [$otherPoll->token, $this->participant->vote_token]))
        ->assertNotFound();

    $this->get('/vote/'.$this->poll->token)
        ->assertNotFound()
        ->assertSee('Enlace de votación no disponible')
        ->assertSee('tu enlace personal');
});


test('el enlace de votacion publica muestra el color guardado sin exponer datos privados del jugador', function () {
    $player = \App\Models\Player::create([
        'created_by' => $this->poll->created_by,
        'name' => 'Miki',
        'color' => 'yellow',
        'is_active' => true,
    ]);
    $this->participant->update(['player_id' => $player->id, 'display_name' => 'Miki']);

    $this->get($this->personalUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('poll.participants.0.display_name', 'Miki')
            ->where('poll.participants.0.color', 'yellow')
            ->where('poll.candidates.0.history.participants.0.display_name', 'Miki')
        );
});


test('el enlace personal conserva todos los juegos y tutoriales al cerrar', function () {
    $this->candidate->game->update([
        'youtube_url' => 'https://www.youtube.com/watch?v=video-prueba',
    ]);

    $secondCandidate = $this->poll->candidates()->create([
        'game_id' => $this->secondGame->id,
    ]);

    $this->participant->votes()->create([
        'poll_id' => $this->poll->id,
        'poll_candidate_id' => $secondCandidate->id,
        'position' => 2,
    ]);

    foreach (['open', 'closed'] as $status) {
        $this->poll->update(['status' => $status]);

        $response = $this->get($this->personalUrl)->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->has('poll.candidates', 2)
            ->where('poll.candidates.0.game.youtube_url',
                'https://www.youtube.com/watch?v=video-prueba')
            ->where('poll.candidates.0.game.short_description',
                'Aterriza en equipo.')
            ->where('poll.candidates.1.game.name', 'Heat')
            ->where('poll.candidates.1.game.youtube_url', null)
            ->where('poll.participants.0.votes.1.position', 2)
            ->has('results', $status === 'closed' ? 2 : 0)
        );
    }

    expect($this->participant->votes()->count())->toBe(2);
});

test('una votacion cerrada sin votos mantiene los juegos consultables', function () {
    $this->participant->votes()->delete();

    $this->poll->update(['status' => 'closed']);

    $this->get($this->personalUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->has('poll.candidates', 1)
            ->where('poll.candidates.0.game.name', 'Sky Team')
            ->has('results', 0)
        );
});


test('la consulta publica enlaza los juegos de ambas votaciones sin compartir otros tokens', function () {
    $this->secondGame->update([
        'youtube_url' => 'https://www.youtube.com/watch?v=tutorial-prueba',
    ]);

    $linked = Poll::create([
        'created_by' => $this->poll->created_by,
        'name' => 'Segundo juego de la sesión',
        'token' => 'SEGUNDAVOTACION',
        'status' => 'closed',
        'single_choice' => true,
        'parent_poll_id' => $this->poll->id,
    ]);

    $candidate = $linked->candidates()->create([
        'game_id' => $this->secondGame->id,
    ]);

    $otherParticipant = $linked->participants()->create([
        'display_name' => 'Otra participante',
    ]);

    $otherParticipant->votes()->create([
        'poll_id' => $linked->id,
        'poll_candidate_id' => $candidate->id,
        'position' => 1,
    ]);

    $this->get($this->personalUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('linkedSession.session_position', 2)
            ->where('linkedSession.name', 'Segundo juego de la sesión')
            ->where('linkedSession.candidates.0.game.name', 'Heat')
            ->where('linkedSession.candidates.0.game.youtube_url',
                'https://www.youtube.com/watch?v=tutorial-prueba')
            ->where('linkedSession.candidates.0.is_winner', true)
        )
        ->assertDontSee($otherParticipant->vote_token, false);

    // Desde la segunda votación se consultan los juegos de la primera.
    $otherUrl = route('vote.participant.show', [
        $linked->token,
        $otherParticipant->vote_token,
    ]);

    $this->get($otherUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('linkedSession.session_position', 1)
            ->where('linkedSession.candidates.0.game.name', 'Sky Team')
        )
        ->assertDontSee($this->participant->vote_token, false);
});

test('una votacion vinculada en borrador no se expone publicamente', function () {
    Poll::create([
        'created_by' => $this->poll->created_by,
        'name' => 'Juego en preparación',
        'token' => 'BORRADOVINCULADO',
        'status' => 'draft',
        'parent_poll_id' => $this->poll->id,
    ]);

    $this->get($this->personalUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('linkedSession', null)
        );
});


test('el ganador de la otra votacion aparece primero en la consulta publica', function () {
    $linked = Poll::create([
        'created_by' => $this->poll->created_by,
        'name' => 'Segunda votación',
        'token' => 'SEGUNDAVOTACIONORDEN',
        'status' => 'closed',
        'single_choice' => true,
        'parent_poll_id' => $this->poll->id,
    ]);

    $first = $linked->candidates()->create([
        'game_id' => $this->secondGame->id,
    ]);
    $winner = $linked->candidates()->create([
        'game_id' => $this->candidate->game_id,
    ]);

    $participant = $linked->participants()->create([
        'display_name' => 'Ana',
    ]);
    $participant->votes()->create([
        'poll_id' => $linked->id,
        'poll_candidate_id' => $winner->id,
        'position' => 1,
    ]);

    $this->get($this->personalUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('linkedSession.candidates.0.id', $winner->id)
            ->where('linkedSession.candidates.0.is_winner', true)
            ->where('linkedSession.candidates.0.game.name', 'Sky Team')
            ->where('linkedSession.candidates.1.id', $first->id)
            ->where('linkedSession.candidates.1.is_winner', false)
            ->where('linkedSession.candidates.1.game.name', 'Heat')
        );
});

test('la otra votacion destaca el ganador definitivo del desempate', function () {
    $linked = Poll::create([
        'created_by' => $this->poll->created_by,
        'name' => 'Segunda partida con empate',
        'token' => 'SEGUNDOCONDESEMPATE',
        'status' => 'closed',
        'ranking_slots' => 1,
        'single_choice' => true,
        'parent_poll_id' => $this->poll->id,
    ]);

    $first = $linked->candidates()->create([
        'game_id' => $this->candidate->game_id,
    ]);

    $second = $linked->candidates()->create([
        'game_id' => $this->secondGame->id,
    ]);

    // Empate original: un voto para cada juego.
    foreach ([$first, $second] as $index => $candidate) {
        $participant = $linked->participants()->create([
            'display_name' => 'Jugador ' . ($index + 1),
        ]);

        $participant->votes()->create([
            'poll_id' => $linked->id,
            'poll_candidate_id' => $candidate->id,
            'position' => 1,
        ]);
    }

    $round = Poll::create([
        'created_by' => $this->poll->created_by,
        'name' => 'Desempate de la segunda partida',
        'token' => 'RONDADESEMPATE',
        'status' => 'closed',
        'ranking_slots' => 1,
        'single_choice' => true,
        'tie_break_for_poll_id' => $linked->id,
    ]);

    $round->candidates()->create([
        'game_id' => $this->candidate->game_id,
    ]);

    $winningCandidate = $round->candidates()->create([
        'game_id' => $this->secondGame->id,
    ]);

    $voter = $round->participants()->create([
        'display_name' => 'Votante de desempate',
    ]);

    $voter->votes()->create([
        'poll_id' => $round->id,
        'poll_candidate_id' => $winningCandidate->id,
        'position' => 1,
    ]);

    $this->get($this->personalUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->has('linkedSession.candidates', 2)
            ->where('linkedSession.candidates.0.id', $second->id)
            ->where('linkedSession.candidates.0.is_winner', true)
            ->where('linkedSession.candidates.0.game.name', 'Heat')
            ->where('linkedSession.candidates.1.id', $first->id)
            ->where('linkedSession.candidates.1.is_winner', false)
        );
});

test('el organizador conserva el color guardado aunque cambie el nombre', function () {
    $owner = User::findOrFail($this->poll->created_by);

    $player = \App\Models\Player::create([
        'created_by' => $owner->id,
        'name' => 'Nombre actual',
        'color' => 'teal',
        'is_active' => true,
    ]);

    $this->participant->update([
        'player_id' => $player->id,
        'display_name' => 'Nombre anterior',
    ]);

    $this->get($this->personalUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.participants.0.color', 'teal')
            ->where('poll.participants.0.display_name', 'Nombre anterior')
        );

    $this->actingAs($owner)
        ->get(route('polls.show', $this->poll))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('polls/show')
            ->where('poll.participants.0.color', 'teal')
            ->where('poll.participants.0.display_name', 'Nombre anterior')
        );
});

test('los enlaces personales protegen sus respuestas frente a caches y referencias externas', function ($status) {
    $this->poll->update(['status' => $status]);

    $response = $this->get($this->personalUrl)
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $cacheControl = $response->headers->get('Cache-Control');

    expect($cacheControl)
        ->toContain('private')
        ->toContain('no-store');
})->with(['draft', 'open', 'closed']);

test('el envio de votos tambien protege el enlace personal', function () {
    $response = $this->post($this->voteUrl, [
        'first_candidate_id' => $this->candidate->id,
    ])
        ->assertRedirect($this->personalUrl)
        ->assertSessionHasNoErrors()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect($response->headers->get('Cache-Control'))
        ->toContain('private')
        ->toContain('no-store');
});

test('los envios publicos masivos se limitan sin bloquear las consultas', function () {
    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.10',
    ]);

    $invalidUrl = route('vote.participant.store', [
        'UNKNOWN',
        $this->participant->vote_token,
    ]);

    $payload = [
        'first_candidate_id' => $this->candidate->id,
    ];

    for ($attempt = 0; $attempt < 60; $attempt++) {
        $this->postJson($invalidUrl, $payload)
            ->assertNotFound();
    }

    $this->postJson($this->voteUrl, $payload)
        ->assertStatus(429)
        ->assertHeader('Retry-After');

    expect($this->participant->votes()->get()->toArray())
        ->toBe($this->originalVotes);

    // La consulta de la votacion sigue disponible.
    $this->get($this->personalUrl)->assertOk();

    // Otra direccion IP conserva su propio limite.
    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.11',
    ]);

    $this->post($this->voteUrl, $payload)
        ->assertRedirect($this->personalUrl)
        ->assertSessionHasNoErrors();

    // Una vez transcurrido el limite, la IP original
    // puede volver a enviar votos.
    $this->travel(61)->seconds();

    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.10',
    ]);

    $this->post($this->voteUrl, $payload)
        ->assertRedirect($this->personalUrl)
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('votes', 1);
});
