<?php

use App\Models\Game;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

test('opening a poll requires at least two participants and one candidate game', function ($participants, $candidates, $canOpen) {
    $user = User::factory()->create();
    $poll = Poll::create([
        'created_by' => $user->id,
        'name' => 'Partida del domingo',
        'token' => 'MINIMUMTEST',
        'status' => 'draft',
    ]);
    for ($index = 0; $index < $participants; $index++) {
        $poll->participants()->create(['display_name' => 'Jugador '.$index]);
    }
    for ($index = 0; $index < $candidates; $index++) {
        $game = Game::create([
            'name' => 'Juego '.$index,
            'min_players' => 1,
            'max_players' => 4,
            'game_mode' => 'competitive',
            'is_active' => true,
        ]);
        $poll->candidates()->create(['game_id' => $game->id]);
    }

    $response = $this->actingAs($user)
        ->from(route('polls.show', $poll))
        ->patch(route('polls.open', $poll));

    $response->assertRedirect(route('polls.show', $poll));
    if ($canOpen) {
        $response->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Votación abierta correctamente.');
        expect($poll->fresh()->status)->toBe('open');
    } else {
        $response->assertSessionHasErrors([
            'poll' => 'La votación necesita al menos 2 participantes y 1 juego.',
        ]);
        expect($poll->fresh()->status)->toBe('draft');
    }
})->with([
    'one participant' => [1, 2, false],
    'one candidate' => [2, 1, true],
    'one of each' => [1, 1, false],
    'no participants' => [0, 2, false],
    'no candidates' => [2, 0, false],
    'exactly two of each' => [2, 2, true],
    'more than two of each' => [3, 3, true],
]);

test('a stale open request cannot overwrite a later poll status', function (string $status) {
    $owner = User::factory()->create();
    $stalePoll = Poll::create([
        'created_by' => $owner->id,
        'name' => 'Partida del domingo',
        'token' => 'STALEOPEN',
        'status' => 'draft',
    ]);
    $stalePoll->participants()->createMany([
        ['display_name' => 'Ana'],
        ['display_name' => 'Pablo'],
    ]);
    $game = Game::create(['name' => 'Parks', 'min_players' => 1, 'max_players' => 4]);
    $stalePoll->candidates()->create(['game_id' => $game->id]);

    // Simular una solicitud que resolvió su modelo antes del cambio de estado.
    Poll::query()->whereKey($stalePoll->id)->update(['status' => $status]);
    Route::bind('poll', fn () => $stalePoll);

    $showUrl = route('polls.show', $stalePoll);
    $this->actingAs($owner)
        ->from($showUrl)
        ->patch(route('polls.open', $stalePoll))
        ->assertRedirect($showUrl)
        ->assertSessionMissing('success');

    expect($stalePoll->fresh()->status)->toBe($status);
})->with(['open', 'closed']);

test('a change to the player range is shown and prevents opening a stale draft', function (int $min, int $max) {
    $this->withoutVite();
    $user = User::factory()->create();
    $poll = Poll::create([
        'created_by' => $user->id, 'name' => 'Borrador con dos jugadores',
        'token' => 'RANGECHECK', 'status' => 'draft',
    ]);
    $poll->participants()->createMany([['display_name' => 'Ana'], ['display_name' => 'Pablo']]);
    $game = Game::create(['name' => 'Juego con aforo', 'min_players' => 1, 'max_players' => 4]);
    $poll->candidates()->create(['game_id' => $game->id]);
    $showUrl = route('polls.show', $poll);

    $game->update(['min_players' => $min, 'max_players' => $max]);
    $error = '«Juego con aforo» no admite 2 jugadores.';

    $this->actingAs($user)->get($showUrl)
        ->assertInertia(fn (Assert $page) => $page->where('poll.opening_candidate_error', $error));

    $this->from($showUrl)->patch(route('polls.open', $poll))
        ->assertSessionHasErrors(['poll' => $error]);
    expect($poll->fresh()->status)->toBe('draft');

    $game->update(['min_players' => 1, 'max_players' => 4]);
    $this->patch(route('polls.open', $poll))->assertSessionHasNoErrors();
    expect($poll->fresh()->status)->toBe('open');
})->with([[1, 1], [3, 5]]);
