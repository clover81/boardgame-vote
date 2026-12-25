<?php

use App\Models\Poll;
use App\Models\User;

test('WhatsApp distingue los dos enlaces personales de una sesion', function () {
    $this->withoutVite();

    $owner = User::factory()->create();

    $first = Poll::create([
        'created_by' => $owner->id,
        'name' => 'Mari partida',
        'token' => 'PRIMERJUEGO',
        'status' => 'open',
    ]);

    $second = Poll::create([
        'created_by' => $owner->id,
        'name' => 'Mari partida · Juego 2',
        'token' => 'SEGUNDOJUEGO',
        'status' => 'open',
        'parent_poll_id' => $first->id,
    ]);

    $firstParticipant = $first->participants()->create([
        'display_name' => 'Ana',
        'vote_token' => str_repeat('a', 40),
    ]);

    $secondParticipant = $second->participants()->create([
        'display_name' => 'Ana',
        'vote_token' => str_repeat('b', 40),
    ]);

    $coverTag = 'property="og:image" content="'.asset('images/catalog-shelf-comic.webp').'"';

    $this->get(route('vote.participant.show', [
        $first->token, $firstParticipant->vote_token,
    ]))
        ->assertOk()
        ->assertSee(
            'property="og:title" content="🎲 Mari partida · Primera partida"',
            false
        )
        ->assertSee('Primera partida: vota y consulta', false)
        ->assertSee($coverTag, false)
        ->assertSee('name="robots" content="noindex, nofollow"', false);

    $secondUrl = route('vote.participant.show', [
        $second->token, $secondParticipant->vote_token,
    ]);

    $this->get(route('vote.participant.short', $secondParticipant->vote_token))
        ->assertRedirect($secondUrl);

    $this->get($secondUrl)
        ->assertOk()
        ->assertSee(
            'property="og:title" content="🎲 Mari partida · Segunda partida"',
            false
        )
        ->assertSee(
            'property="og:description" content="Segunda partida: vota y consulta los juegos y sus tutoriales."',
            false
        )
        ->assertSee($coverTag, false);

    $second->update(['status' => 'closed']);

    $this->get($secondUrl)
        ->assertOk()
        ->assertSee(
            'Segunda partida: consulta los resultados y los tutoriales.',
            false
        )
        ->assertSee($coverTag, false);
});

test('una votacion individual conserva su titulo propio', function () {
    $this->withoutVite();

    $poll = Poll::create([
        'created_by' => User::factory()->create()->id,
        'name' => 'Noche de juegos',
        'token' => 'VOTACIONINDIVIDUAL',
        'status' => 'open',
    ]);

    $participant = $poll->participants()->create([
        'display_name' => 'Bea',
        'vote_token' => str_repeat('c', 40),
    ]);

    $this->get(route('vote.participant.show', [
        $poll->token, $participant->vote_token,
    ]))
        ->assertOk()
        ->assertSee(
            'property="og:title" content="🎲 Noche de juegos"',
            false
        );
});
