<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Poll;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();

    $collection = GameCollection::create([
        'created_by' => $this->owner->id,
        'name' => 'Colección',
        'is_default' => true,
    ]);
    $game = Game::create([
        'name' => 'Coloma',
        'min_players' => 1,
        'max_players' => 6,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]);
    $collection->games()->attach($game->id);

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'open',
    ]);

    $this->poll = Poll::create([
        'created_by' => $this->owner->id,
        'name' => 'Primer juego',
        'token' => 'OPENGUARD01',
        'status' => 'draft',
        'ranking_slots' => 1,
        'single_choice' => true,
        'meetup_id' => $this->meetup->id,
        'meetup_slot' => 1,
    ]);
    $this->poll->gameCollections()->attach($collection->id);
    $this->poll->candidates()->create(['game_id' => $game->id]);
    foreach (['Ana', 'Miki'] as $name) {
        $this->poll->participants()->create(['display_name' => $name]);
    }
});

test('se abre una votación en borrador de una quedada con votación', function () {
    $this->actingAs($this->owner)
        ->patch(route('polls.open', $this->poll))
        ->assertSessionHasNoErrors();

    expect($this->poll->fresh()->status)->toBe('open');
});

test('no se abre una votación si su quedada no puede tenerla', function (array $changes, string $message) {
    $this->meetup->update($changes);

    $this->actingAs($this->owner)
        ->get(route('polls.show', $this->poll))
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.opening_meetup_error', $message));

    $this->patch(route('polls.open', $this->poll))
        ->assertSessionHasErrors(['poll' => $message]);

    expect($this->poll->fresh()->status)->toBe('draft');
})->with([
    'sin votación' => [
        ['skip_voting' => true],
        'Esta quedada está marcada sin votación. Activa la votación en la quedada para poder abrirla.',
    ],
    'cancelada' => [['status' => 'cancelled'], 'La partida está cancelada.'],
    'fecha pasada' => [
        ['starts_on' => now('Europe/Madrid')->subDay()->toDateString()],
        'Ya ha pasado la fecha de la partida.',
    ],
]);

test('el segundo juego no se abre si ya no está programado', function () {
    $this->poll->update(['meetup_slot' => 2]);

    $this->actingAs($this->owner)
        ->patch(route('polls.open', $this->poll))
        ->assertSessionHasErrors(['poll' => 'La segunda partida ya no está programada.']);

    expect($this->poll->fresh()->status)->toBe('draft');
});

test('al volver a activar la votación el borrador ya se puede abrir', function () {
    $this->actingAs($this->owner);

    $this->patch(route('meetups.voting', $this->meetup), ['skip_voting' => true])
        ->assertSessionHasNoErrors();
    $this->patch(route('polls.open', $this->poll))->assertSessionHasErrors('poll');

    $this->patch(route('meetups.voting', $this->meetup), ['skip_voting' => false])
        ->assertSessionHasNoErrors();
    $this->patch(route('polls.open', $this->poll))->assertSessionHasNoErrors();

    expect($this->poll->fresh()->status)->toBe('open');
});
