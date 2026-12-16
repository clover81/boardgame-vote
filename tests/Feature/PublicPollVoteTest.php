<?php

use App\Models\Game;
use App\Models\Poll;
use App\Models\User;
use App\Notifications\PollVoteReceived;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $owner = User::factory()->create();
    $this->poll = Poll::create([
        'created_by' => $owner->id,
        'name' => 'Votación abierta',
        'token' => 'PUBLICVOTE',
        'status' => 'open',
    ]);
    $this->otherPoll = Poll::create([
        'created_by' => $owner->id,
        'name' => 'Otra votación',
        'token' => 'OTHERVOTE',
        'status' => 'open',
    ]);
    $this->candidates = collect(['White Castle', 'Heat', 'Dune'])
        ->map(function ($name) {
            $game = Game::create([
                'name' => $name,
                'min_players' => 1,
                'max_players' => 4,
                'game_mode' => 'competitive',
            ]);

            return $this->poll->candidates()->create(['game_id' => $game->id]);
        });
    $this->participant = $this->poll->participants()->create(['display_name' => 'Ana']);
    $this->payload = [
        'first_candidate_id' => $this->candidates[0]->id,
        'second_candidate_id' => $this->candidates[1]->id,
    ];
    $this->voteUrl = route('vote.participant.store', [
        'token' => $this->poll->token,
        'voteToken' => $this->participant->vote_token,
    ]);
    $this->publicUrl = route('vote.participant.show', [
        'token' => $this->poll->token,
        'voteToken' => $this->participant->vote_token,
    ]);
    $this->participant->votes()->createMany([
        ['poll_id' => $this->poll->id, 'poll_candidate_id' => $this->candidates[0]->id, 'position' => 1],
        ['poll_id' => $this->poll->id, 'poll_candidate_id' => $this->candidates[1]->id, 'position' => 2],
    ]);
    $this->originalVotes = $this->participant->votes()->orderBy('position')->get()->toArray();
});

test('la votación pública distingue los dos juegos de la sesión', function () {
    $this->withoutVite();

    // Una votación individual no debe mostrar "Juego 1 de 2".
    $this->get($this->publicUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('poll.session_position', null)
        );

    $second = Poll::create([
        'created_by' => $this->poll->created_by,
        'name' => 'Juego 2',
        'token' => 'PUBLICGAME2',
        'status' => 'open',
        'parent_poll_id' => $this->poll->id,
    ]);

    $firstCandidate = $second->candidates()->create([
        'game_id' => $this->candidates[0]->game_id,
    ]);

    $participant = $second->participants()->create([
        'display_name' => 'Ana',
    ]);

    $this->get($this->publicUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.session_position', 1)
            ->where('linkedSession.is_tied', false)
        );

    $this->get(route('vote.participant.show', [
        'token' => $second->token,
        'voteToken' => $participant->vote_token,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.session_position', 2)
        );

    $second->update(['single_choice' => true]);
    $otherCandidate = $second->candidates()->create(['game_id' => $this->candidates[1]->game_id]);
    $otherParticipant = $second->participants()->create(['display_name' => 'Luis']);

    $participant->votes()->create([
        'poll_id' => $second->id,
        'poll_candidate_id' => $firstCandidate->id,
        'position' => 1,
    ]);
    $otherParticipant->votes()->create([
        'poll_id' => $second->id,
        'poll_candidate_id' => $otherCandidate->id,
        'position' => 1,
    ]);
    $second->update(['status' => 'closed']);

    $this->get($this->publicUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('linkedSession.status', 'closed')
            ->where('linkedSession.is_tied', true)
            ->where('linkedSession.candidates.0.is_winner', false)
            ->where('linkedSession.candidates.1.is_winner', false)
        );
});

test('a public vote stores both choices with the poll and participant IDs', function () {
    $this->participant->votes()->delete();

    $this->from($this->publicUrl)->post($this->voteUrl, $this->payload)
        ->assertRedirect($this->publicUrl)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Voto guardado correctamente.');

    $this->assertDatabaseCount('votes', 2);

    foreach ([1, 2] as $position) {
        $this->assertDatabaseHas('votes', [
            'poll_id' => $this->poll->id,
            'poll_participant_id' => $this->participant->id,
            'poll_candidate_id' => $this->candidates[$position - 1]->id,
            'position' => $position,
        ]);
    }

    $this->withoutVite();
    $this->actingAs($this->poll->creator)->get(route('polls.show', $this->poll))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.required_votes', 2)
            ->where('poll.voted_participants_count', 1)
            ->where('poll.participants.0.has_voted', true)
        );
});

test('the organizer gets one email per first complete vote and a closing reminder on the last one', function () {
    config(['mail.poll_vote_notifications' => true]);
    Notification::fake();
    $owner = $this->poll->creator;
    $this->participant->votes()->where('position', 2)->delete();
    $other = $this->poll->participants()->create(['display_name' => 'Bea']);
    $otherUrl = route('vote.participant.store', [$this->poll->token, $other->vote_token]);

    $this->post($this->voteUrl, $this->payload)->assertSessionHasNoErrors();
    $this->post($this->voteUrl, $this->payload)->assertSessionHasNoErrors();
    $this->post($otherUrl, $this->payload)->assertSessionHasNoErrors();

    $sent = Notification::sent($owner, PollVoteReceived::class);
    expect($sent)->toHaveCount(2);
    expect($sent[0]->playerName)->toBe('Ana')
        ->and($sent[0]->completed)->toBe(1)
        ->and($sent[0]->total)->toBe(2);
    expect($sent[1]->playerName)->toBe('Bea')
        ->and($sent[1]->completed)->toBe(2)
        ->and($sent[1]->toMail($owner)->subject)->toBe('Ya puedes cerrar: Votación abierta');
});

test('changing a vote replaces both choices without changing another participants votes', function () {
    $otherParticipant = $this->poll->participants()->create(['display_name' => 'Bea']);
    $otherVote = $otherParticipant->votes()->create([
        'poll_id' => $this->poll->id,
        'poll_candidate_id' => $this->candidates[0]->id,
        'position' => 1,
    ]);
    $payload = array_replace($this->payload, [
        'first_candidate_id' => (string) $this->candidates[1]->id,
        'second_candidate_id' => (string) $this->candidates[2]->id,
    ]);

    // Repeating the same submission must not create duplicate votes.
    foreach ([1, 2] as $attempt) {
        $this->from($this->publicUrl)->post($this->voteUrl, $payload)
            ->assertRedirect($this->publicUrl)
            ->assertSessionHasNoErrors();
    }

    expect($this->participant->votes()->orderBy('position')->pluck('poll_candidate_id')->all())
        ->toBe([$this->candidates[1]->id, $this->candidates[2]->id]);
    $this->assertDatabaseCount('votes', 3);
    $this->assertDatabaseHas('votes', $otherVote->getAttributes());
});

test('closed and draft polls reject votes without removing earlier choices', function ($status) {
    $this->poll->update(['status' => $status]);

    $response = $this->from(route('login'))->post($this->voteUrl, $this->payload)
        ->assertRedirect($this->publicUrl)
        ->assertSessionHasErrors(['vote' => 'La votación ya no está abierta.'])
        ->assertCookie(config('session.cookie'));

    $sessionCookie = $response->getCookie(config('session.cookie'), false);
    $this->withoutVite();
    $this->withUnencryptedCookie($sessionCookie->getName(), $sessionCookie->getValue())
        ->get($this->publicUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('poll.status', $status)
            ->where('errors.vote', 'La votación ya no está abierta.')
        );

    expect($this->participant->votes()->orderBy('position')->get()->toArray())->toBe($this->originalVotes);
})->with(['closed', 'draft']);

test('foreign or nonexistent participants return not found without changing votes', function ($foreign) {
    $voteToken = $foreign
        ? $this->otherPoll->participants()->create(['display_name' => 'Otro participante'])->vote_token
        : str_repeat('x', 40);

    $voteUrl = route('vote.participant.store', [
        'token' => $this->poll->token,
        'voteToken' => $voteToken,
    ]);

    $this->from($this->publicUrl)->post($voteUrl, $this->payload)
        ->assertNotFound();

    expect($this->participant->votes()->orderBy('position')->get()->toArray())->toBe($this->originalVotes);
})->with(['foreign participant' => [true], 'nonexistent participant' => [false]]);

test('foreign or nonexistent candidates return not found without changing votes', function ($field, $foreign) {
    $candidateId = $foreign
        ? $this->otherPoll->candidates()->create(['game_id' => $this->candidates[0]->game_id])->id
        : $this->candidates->last()->id + 1000;

    $this->from($this->publicUrl)->post($this->voteUrl, array_replace($this->payload, [
        $field => $candidateId,
    ]))
        ->assertUnprocessable();

    expect($this->participant->votes()->orderBy('position')->get()->toArray())->toBe($this->originalVotes);
})->with([
    'foreign first choice' => ['first_candidate_id', true],
    'foreign second choice' => ['second_candidate_id', true],
    'nonexistent first choice' => ['first_candidate_id', false],
    'nonexistent second choice' => ['second_candidate_id', false],
]);

test('both choices must be different and invalid submissions preserve earlier votes', function ($firstAsString, $secondAsString) {
    $candidateId = $this->payload['first_candidate_id'];
    $payload = array_replace($this->payload, [
        'first_candidate_id' => $firstAsString ? (string) $candidateId : $candidateId,
        'second_candidate_id' => $secondAsString ? (string) $candidateId : $candidateId,
    ]);

    $this->from($this->publicUrl)->post($this->voteUrl, $payload)
        ->assertRedirect($this->publicUrl)
        ->assertSessionHasErrors([
            'second_candidate_id' => 'La primera y segunda opción deben ser distintas.',
        ]);

    expect($this->participant->votes()->orderBy('position')->get()->toArray())->toBe($this->originalVotes);
})->with([
    'integer IDs' => [false, false],
    'string IDs' => [true, true],
    'integer first and string second' => [false, true],
    'string first and integer second' => [true, false],
]);

test('a vote for an unknown token returns not found', function () {
    $voteUrl = route('vote.participant.store', [
        'token' => 'TOKENQUE_NO_EXISTE',
        'voteToken' => $this->participant->vote_token,
    ]);

    $this->post($voteUrl, $this->payload)->assertNotFound();

    expect($this->participant->votes()->orderBy('position')->get()->toArray())->toBe($this->originalVotes);
});

test('a poll without candidates rejects voting before validating choices and preserves other votes', function () {
    $otherCandidate = $this->otherPoll->candidates()->create([
        'game_id' => $this->candidates[0]->game_id,
    ]);
    $otherParticipant = $this->otherPoll->participants()->create(['display_name' => 'Bea']);
    $otherVote = $otherParticipant->votes()->create([
        'poll_id' => $this->otherPoll->id,
        'poll_candidate_id' => $otherCandidate->id,
        'position' => 1,
    ]);
    $this->poll->candidates()->delete();

    $this->from(route('login'))->post($this->voteUrl, [])
        ->assertRedirect($this->publicUrl)
        ->assertSessionHasErrors(['vote' => 'La votación no tiene juegos candidatos.']);

    $this->assertDatabaseCount('votes', 1);
    $this->assertDatabaseHas('votes', $otherVote->getAttributes());
});

test('a poll with one candidate stores only the first choice even on resubmission', function ($secondChoice) {
    $this->poll->candidates()->whereKeyNot($this->candidates[0]->id)->delete();
    $payload = $this->payload;

    if ($secondChoice === 'omitted') {
        unset($payload['second_candidate_id']);
    } else {
        $payload['second_candidate_id'] = match ($secondChoice) {
            'null' => null,
            'same' => $this->candidates[0]->id,
            'unused' => $this->candidates[2]->id,
        };
    }

    foreach ([1, 2] as $attempt) {
        $this->from($this->publicUrl)->post($this->voteUrl, $payload)
            ->assertRedirect($this->publicUrl)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Voto guardado correctamente.');
    }

    $this->assertDatabaseCount('votes', 1);
    $this->assertDatabaseHas('votes', [
        'poll_id' => $this->poll->id,
        'poll_participant_id' => $this->participant->id,
        'poll_candidate_id' => $this->candidates[0]->id,
        'position' => 1,
    ]);

    $this->withoutVite();
    $this->actingAs($this->poll->creator)->get(route('polls.show', $this->poll))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.required_votes', 1)
            ->where('poll.voted_participants_count', 1)
            ->where('poll.participants.0.has_voted', true)
        );
})->with(['omitted', 'null', 'same', 'unused']);

test('a poll with multiple candidates still requires a second choice', function ($omitSecondChoice) {
    $payload = $this->payload;

    if ($omitSecondChoice) {
        unset($payload['second_candidate_id']);
    } else {
        $payload['second_candidate_id'] = null;
    }

    $this->from($this->publicUrl)->post($this->voteUrl, $payload)
        ->assertRedirect($this->publicUrl)
        ->assertSessionHasErrors('second_candidate_id');

    expect($this->participant->votes()->orderBy('position')->get()->toArray())->toBe($this->originalVotes);
})->with(['omitted' => [true], 'null' => [false]]);

test('a single candidate poll still rejects a first choice from another poll', function () {
    $this->poll->candidates()->whereKeyNot($this->candidates[0]->id)->delete();
    $foreignCandidate = $this->otherPoll->candidates()->create(['game_id' => $this->candidates[0]->game_id]);
    $originalVotes = $this->participant->votes()->get()->toArray();

    $this->from($this->publicUrl)->post($this->voteUrl, [
        'first_candidate_id' => $foreignCandidate->id,
    ])
        ->assertUnprocessable();

    expect($this->participant->votes()->get()->toArray())->toBe($originalVotes);
});

test('after confirming votes the participant link is stable and a reload keeps both choices', function () {
    // Una procedencia diferente no debe decidir a dónde redirige el POST.
    $this->from('/games')->post($this->voteUrl, [
        'first_candidate_id' => $this->candidates[1]->id,
        'second_candidate_id' => $this->candidates[2]->id,
    ])
        ->assertRedirect($this->publicUrl)
        ->assertSessionHasNoErrors();

    $this->withoutVite();
    $this->get($this->publicUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vote/show')
            ->where('currentParticipantId', $this->participant->id)
            ->where('poll.participants.0.votes.0.candidate_id', $this->candidates[1]->id)
            ->where('poll.participants.0.votes.0.position', 1)
            ->where('poll.participants.0.votes.1.candidate_id', $this->candidates[2]->id)
            ->where('poll.participants.0.votes.1.position', 2)
        );
});

test('a single-choice poll with several candidates stores one vote and counts it in the results', function () {
    $this->poll->update(['single_choice' => true]);

    $this->post($this->voteUrl, [
        'first_candidate_id' => $this->candidates[2]->id,
    ])->assertRedirect($this->publicUrl)->assertSessionHasNoErrors();

    $this->assertDatabaseCount('votes', 1);
    $this->assertDatabaseHas('votes', [
        'poll_id' => $this->poll->id,
        'poll_participant_id' => $this->participant->id,
        'poll_candidate_id' => $this->candidates[2]->id,
        'position' => 1,
    ]);

    $this->withoutVite();
    $this->actingAs($this->poll->creator)->get(route('polls.show', $this->poll))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.required_vote_count', 1)
            ->where('poll.voted_participants_count', 1)
        );

    $this->poll->update(['status' => 'closed']);
    $this->get($this->publicUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.single_choice', true)
            ->where('poll.has_clear_winner', true)
            ->where('results.0.candidate_id', $this->candidates[2]->id)
            ->where('results.0.points', 1)
        );
});

test('the owner can change the voting mode before the first vote without replacing the links', function ($status) {
    $this->poll->update(['status' => $status]);
    $this->participant->votes()->delete();
    $modeUrl = route('polls.voting-mode.update', $this->poll);

    $this->actingAs($this->poll->creator)
        ->patch($modeUrl, ['single_choice' => true])
        ->assertRedirect(route('polls.show', $this->poll))
        ->assertSessionHasNoErrors();

    expect($this->poll->refresh()->single_choice)->toBeTrue()
        ->and($this->poll->status)->toBe($status)
        ->and($this->poll->token)->toBe('PUBLICVOTE')
        ->and($this->participant->fresh()->vote_token)->toBe($this->participant->vote_token);
    expect($this->poll->candidates()->count())->toBe(3);

    $this->poll->update(['status' => 'open']);
    $this->from(route('login'))->post($this->voteUrl, $this->payload + ['single_choice' => false])
        ->assertRedirect($this->publicUrl)
        ->assertSessionHasErrors('vote');
    $this->assertDatabaseCount('votes', 0);

    $this->post($this->voteUrl, [
        'first_candidate_id' => $this->candidates[0]->id,
        'single_choice' => true,
    ])->assertRedirect($this->publicUrl)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('votes', 1);

    $this->from(route('polls.show', $this->poll))
        ->patch($modeUrl, ['single_choice' => false])
        ->assertSessionHasErrors('poll');
    expect($this->poll->refresh()->single_choice)->toBeTrue();
})->with(['draft', 'open']);

test('a closed poll and a poll owned by someone else cannot have their voting mode changed', function () {
    $this->participant->votes()->delete();
    $this->poll->update(['status' => 'closed']);
    $modeUrl = route('polls.voting-mode.update', $this->poll);

    $this->actingAs(User::factory()->create())
        ->patch($modeUrl, ['single_choice' => true])
        ->assertForbidden();

    $this->actingAs($this->poll->creator)
        ->from(route('polls.show', $this->poll))
        ->patch($modeUrl, ['single_choice' => true])
        ->assertSessionHasErrors('poll');

    expect($this->poll->refresh()->single_choice)->toBeFalse();
});

test('un voto antiguo no sustituye un orden de preferencias más reciente', function () {
    $old = [1 => $this->candidates[0]->id, 2 => $this->candidates[1]->id];
    $this->from($this->publicUrl)->withHeader('X-Inertia', 'true');
    $this->post($this->voteUrl, [
        'original_vote' => $old,
        'first_candidate_id' => $old[2],
        'second_candidate_id' => $old[1],
    ])->assertSessionHasNoErrors();

    $new = [...$this->payload, 'first_candidate_id' => $this->candidates[2]->id];
    $this->post($this->voteUrl, [...$new, 'original_vote' => $old])->assertSessionHasErrors('original_vote');
    expect($this->participant->votes()->orderBy('position')->pluck('poll_candidate_id')->all())
        ->toBe([$old[2], $old[1]]);
    $this->post($this->voteUrl, [...$new, 'original_vote' => [1 => $old[2], 2 => $old[1]]])
        ->assertSessionHasNoErrors();
    expect($this->participant->votes()->orderBy('position')->pluck('poll_candidate_id')->all())
        ->toBe([$this->candidates[2]->id, $old[2]]);
});

test('un reintento idéntico conserva los registros del voto original', function () {
    $this->from($this->publicUrl)->withHeader('X-Inertia', 'true')
        ->post($this->voteUrl, [...$this->payload, 'original_vote' => []])
        ->assertSessionHasNoErrors()->assertSessionHas('success');
    expect($this->participant->votes()->orderBy('position')->get()->toArray())->toBe($this->originalVotes);
});

test('un formulario de Inertia sin estado inicial no reemplaza el voto', function () {
    $this->from($this->publicUrl)->withHeader('X-Inertia', 'true')
        ->post($this->voteUrl, [...$this->payload, 'first_candidate_id' => $this->candidates[2]->id])
        ->assertSessionHasErrors('original_vote');
    expect($this->participant->votes()->orderBy('position')->get()->toArray())->toBe($this->originalVotes);
});
