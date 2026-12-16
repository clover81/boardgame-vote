<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Services\GroupPlayerStatisticsService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->game = Game::create(['name' => 'Azul', 'min_players' => 1, 'max_players' => 4, 'game_mode' => 'competitive', 'is_active' => true]);
    $this->player = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);

    $meetup = fn (string $name, array $extra = []) => Meetup::create([
        'created_by' => $this->owner->id,
        'name' => $name,
        'starts_on' => now('Europe/Madrid')->toDateString(),
        'status' => 'closed',
        'skip_voting' => true,
        ...$extra,
    ]);
    $this->morning = $meetup('Sábado por la mañana');
    $this->evening = $meetup('Sábado por la tarde');
    $this->withVoting = $meetup('Con votación', ['skip_voting' => false]);
    $this->foreign = Meetup::create(['created_by' => User::factory()->create()->id, 'name' => 'Ajena', 'starts_on' => now('Europe/Madrid')->toDateString(), 'status' => 'closed', 'skip_voting' => true]);

    $this->play = Play::create(['game_id' => $this->game->id, 'played_at' => now('Europe/Madrid')->toDateString(), 'created_by' => $this->owner->id, 'meetup_id' => $this->morning->id]);
    $this->play->players()->attach($this->player->id, ['is_winner' => true]);

    $this->payload = fn (array $extra = []) => [
        'game_id' => $this->game->id,
        'played_at' => now('Europe/Madrid')->toDateString(),
        'player_ids' => [$this->player->id],
        'winner_player_ids' => [$this->player->id],
        ...$extra,
    ];
});

test('una partida manual muestra su quedada y las compatibles para cambiarla', function () {
    $this->actingAs($this->owner)->get(route('plays.edit', $this->play))
        ->assertInertia(fn (Assert $page) => $page
            ->where('play.is_manual', true)
            ->where('play.meetup_id', $this->morning->id)
            ->where('meetupOptions', fn ($options) => collect($options)->pluck('id')->sort()->values()->all()
                === collect([$this->morning->id, $this->evening->id])->sort()->values()->all()));
});

test('se puede cambiar de quedada, desvincular y conservarla al editar otra cosa', function () {
    $this->actingAs($this->owner);

    $this->put(route('plays.update', $this->play), ($this->payload)(['meetup_id' => $this->evening->id]))
        ->assertSessionHasNoErrors();
    expect($this->play->fresh()->meetup_id)->toBe($this->evening->id);

    // Un cliente que no envía el campo no la pierde.
    $this->put(route('plays.update', $this->play), ($this->payload)(['notes' => 'Revancha']))
        ->assertSessionHasNoErrors();
    expect($this->play->fresh())->meetup_id->toBe($this->evening->id)->notes->toBe('Revancha');

    $this->put(route('plays.update', $this->play), ($this->payload)(['meetup_id' => null]))
        ->assertSessionHasNoErrors();
    expect($this->play->fresh()->meetup_id)->toBeNull();
});

test('solo se elige una quedada propia y sin votación', function (string $which) {
    $this->actingAs($this->owner)
        ->put(route('plays.update', $this->play), ($this->payload)(['meetup_id' => $this->{$which}->id]))
        ->assertSessionHasErrors(['meetup_id' => 'La quedada seleccionada no está disponible.']);

    expect($this->play->fresh()->meetup_id)->toBe($this->morning->id);
})->with(['withVoting', 'foreign']);

test('la quedada actual se conserva aunque ya no sea elegible', function () {
    // Ya no entraría en la lista (más de 30 días), pero sigue siendo la suya.
    $this->morning->update(['starts_on' => now('Europe/Madrid')->subDays(60)->toDateString()]);

    $this->actingAs($this->owner)->get(route('plays.edit', $this->play))
        ->assertInertia(fn (Assert $page) => $page->where('meetupOptions.0.id', $this->evening->id)
            ->where('meetupOptions.1.id', $this->morning->id));

    $this->put(route('plays.update', $this->play), ($this->payload)(['meetup_id' => $this->morning->id]))
        ->assertSessionHasNoErrors();
    expect($this->play->fresh()->meetup_id)->toBe($this->morning->id);
});

test('una partida de votación conserva su vinculación', function () {
    $poll = Poll::create(['created_by' => $this->owner->id, 'name' => 'Votación', 'token' => 'EDITPOLLPLAY', 'status' => 'closed']);
    $this->play->update(['poll_id' => $poll->id, 'meetup_id' => null]);

    $this->actingAs($this->owner)->get(route('plays.edit', $this->play))
        ->assertInertia(fn (Assert $page) => $page->where('play.is_manual', false)->where('meetupOptions', []));

    $this->put(route('plays.update', $this->play), ($this->payload)(['meetup_id' => $this->evening->id]))
        ->assertSessionHasErrors(['meetup_id' => 'Esta partida es de una votación: su quedada no se cambia.']);

    $this->put(route('plays.update', $this->play), ($this->payload)(['meetup_id' => null]))
        ->assertSessionHasNoErrors();
    expect($this->play->fresh())->poll_id->toBe($poll->id)->meetup_id->toBeNull();
});

test('una ficha antigua no deshace correcciones de la partida ni del historial', function (string $change) {
    $edit = route('plays.edit', $this->play);
    $update = route('plays.update', $this->play);
    $version = $this->actingAs($this->owner)->get($edit)->inertiaProps('play.version');
    $other = Player::create(['created_by' => $this->owner->id, 'name' => 'Luis', 'is_active' => true]);

    match ($change) {
        'ganador' => $this->play->players()->updateExistingPivot($this->player->id, ['is_winner' => false]),
        'participantes' => $this->play->players()->attach($other->id),
        'quedada' => $this->play->update(['meetup_id' => $this->evening->id]),
        'notas' => $this->play->update(['notes' => 'Corrección posterior']),
    };

    $this->from($edit)->withHeader('X-Inertia', 'true')->put($update, ($this->payload)([
        'play_version' => $version,
        'notes' => 'Edición antigua',
        'meetup_id' => $this->morning->id,
    ]))->assertSessionHasErrors('play_version');

    $current = $this->play->fresh();
    expect($current->notes)->toBe($change === 'notas' ? 'Corrección posterior' : null)
        ->and($current->meetup_id)->toBe($change === 'quedada' ? $this->evening->id : $this->morning->id)
        ->and($current->players)->toHaveCount($change === 'participantes' ? 2 : 1);
    $ranking = app(GroupPlayerStatisticsService::class)->summarize($this->player)['ranking'];
    expect($ranking[0]['wins'])->toBe($change === 'ganador' ? 0 : 1)
        ->and($ranking[0]['win_rate'])->toBe($change === 'ganador' ? null : 100);
})->with(['ganador', 'participantes', 'quedada', 'notas']);

test('una edición actual permite actualizar el ganador y la quedada', function () {
    $edit = route('plays.edit', $this->play);
    $version = $this->actingAs($this->owner)->get($edit)->inertiaProps('play.version');
    $this->from($edit)->withHeader('X-Inertia', 'true')
        ->put(route('plays.update', $this->play), ($this->payload)([
            'play_version' => $version,
            'winner_player_ids' => [],
            'meetup_id' => $this->evening->id,
        ]))->assertSessionHasNoErrors();
    expect($this->play->fresh()->meetup_id)->toBe($this->evening->id)
        ->and((bool) $this->play->players()->sole()->pivot->is_winner)->toBeFalse();
});

test('la edición de Inertia exige una versión antes de guardar', function () {
    $this->actingAs($this->owner)->from(route('plays.edit', $this->play))->withHeader('X-Inertia', 'true')
        ->put(route('plays.update', $this->play), ($this->payload)(['notes' => 'Anterior']))
        ->assertSessionHasErrors('play_version');
    expect($this->play->fresh()->notes)->toBeNull();
});
