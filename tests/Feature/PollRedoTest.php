<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Poll;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Quedada de prueba',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'open',
    ]);
    $this->poll = Poll::create([
        'created_by' => $this->owner->id, 'name' => 'Quedada de prueba · Juego 1',
        'token' => 'REDO-TEST-ONE', 'status' => 'open', 'single_choice' => true,
        'meetup_id' => $this->meetup->id, 'meetup_slot' => 1,
    ]);
});

test('rehacer borra la votación y vuelve a preparar la quedada', function () {
    $this->actingAs($this->owner)
        ->delete(route('polls.destroy', $this->poll), ['redo' => true, 'confirmation' => 'ELIMINAR'])
        ->assertRedirect(route('meetups.show', ['meetup' => $this->meetup->id, 'focus' => 'preparar-juegos']).'#preparar-juegos')
        ->assertSessionHas('success', 'Votación borrada. Prepárala de nuevo cuando quieras.');

    $this->assertDatabaseMissing('polls', ['id' => $this->poll->id]);
    $this->assertDatabaseHas('meetups', ['id' => $this->meetup->id]);
});

test('la página de la votación ofrece rehacer solo si se puede', function () {
    $this->actingAs($this->owner)->get(route('polls.show', $this->poll))
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.redo.block_reason', null)
            ->where('poll.redo.requires_word', true));

    $game = Game::create(['name' => 'Juego', 'min_players' => 1, 'max_players' => 4]);
    Play::create(['created_by' => $this->owner->id, 'poll_id' => $this->poll->id, 'game_id' => $game->id, 'played_at' => now()->toDateString()]);

    $this->actingAs($this->owner)->get(route('polls.show', $this->poll))
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.redo.block_reason', 'Ya tiene una partida registrada, así que se conserva.'));
});

test('una votación sin quedada no ofrece rehacer', function () {
    $this->poll->update(['meetup_id' => null, 'meetup_slot' => null]);

    $this->actingAs($this->owner)->get(route('polls.show', $this->poll))
        ->assertInertia(fn (Assert $page) => $page->where('poll.redo', null));
});
