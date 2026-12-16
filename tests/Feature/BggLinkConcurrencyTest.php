<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggService;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->collection = GameCollection::create([
        'created_by' => $this->user->id,
        'name' => 'Mi colección',
    ]);
    $this->game = Game::create([
        'name' => 'Juego manual',
        'min_players' => 2,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $this->game->collections()->attach($this->collection);
    $this->linkUrl = route('games.bgg-link.store', [$this->game, 371942]);
    $this->returnUrl = route('games.edit', $this->game);
    $this->from($this->returnUrl);
    $this->data = [
        'id' => 371942,
        'name' => 'The White Castle',
        'year_published' => 2023,
        'image_url' => 'https://example.com/imported.jpg',
        'min_players' => 1,
        'max_players' => 4,
        'min_playtime' => 30,
        'max_playtime' => 60,
        'complexity' => 3.08,
        'bgg_url' => 'https://boardgamegeek.com/boardgame/371942',
    ];
});

test('linking preserves manual values saved while BGG was being queried', function () {
    $this->mock(BggService::class)->shouldReceive('gameForLink')->once()->with(371942)
        ->andReturnUsing(function () {
            $this->game->fresh()->update([
                'image_url' => 'https://example.com/manual.jpg',
                'min_playtime' => 90,
                'complexity' => 2.5,
            ]);

            return $this->data;
        });

    $this->actingAs($this->user)->post($this->linkUrl)
        ->assertRedirect($this->returnUrl)->assertSessionHasNoErrors();

    $game = $this->game->fresh();
    expect($game->bgg_id)->toBe(371942)
        ->and($game->image_url)->toBe('https://example.com/manual.jpg')
        ->and($game->min_playtime)->toBe(90)
        ->and($game->max_playtime)->toBeNull()
        ->and($game->complexity)->toBe('2.50');
});

test('linking rechecks permissions after BGG returns', function (bool $shared) {
    $before = $this->game->fresh()->getAttributes();
    $this->mock(BggService::class)->shouldReceive('gameForLink')->once()->with(371942)
        ->andReturnUsing(function () use ($shared) {
            if ($shared) {
                $other = GameCollection::create([
                    'created_by' => User::factory()->create()->id,
                    'name' => 'Colección ajena',
                ]);
                $this->game->collections()->attach($other);
            } else {
                $this->game->collections()->detach($this->collection);
            }

            return $this->data;
        });

    $this->actingAs($this->user)->post($this->linkUrl)->assertForbidden();

    expect($this->game->fresh()->getAttributes())->toBe($before);
})->with([
    'now shared' => true,
    'membership removed' => false,
]);

test('linking rejects a different BGG association saved during the request', function () {
    $this->mock(BggService::class)->shouldReceive('gameForLink')->once()->with(371942)
        ->andReturnUsing(function () {
            $this->game->fresh()->update([
                'bgg_id' => 1001,
                'bgg_url' => 'https://boardgamegeek.com/boardgame/1001',
            ]);

            return $this->data;
        });

    $this->actingAs($this->user)->post($this->linkUrl)
        ->assertRedirect($this->returnUrl)->assertSessionHasErrors('bgg_link');

    expect($this->game->fresh()->bgg_id)->toBe(1001)
        ->and($this->game->fresh()->bgg_url)->toBe('https://boardgamegeek.com/boardgame/1001');
});

test('linking rechecks whether another game claimed the BGG ID', function () {
    $before = $this->game->fresh()->getAttributes();
    $this->mock(BggService::class)->shouldReceive('gameForLink')->once()->with(371942)
        ->andReturnUsing(function () {
            Game::create([
                'name' => 'Otra ficha',
                'bgg_id' => 371942,
                'min_players' => 1,
                'max_players' => 4,
                'game_mode' => 'competitive',
            ]);

            return $this->data;
        });

    $this->actingAs($this->user)->post($this->linkUrl)
        ->assertRedirect($this->returnUrl)->assertSessionHasErrors('bgg_link');

    expect($this->game->fresh()->getAttributes())->toBe($before);
    $this->assertDatabaseCount('games', 2);
});

test('linking still allows an intentional relink when the association has not changed', function () {
    $this->game->update(['bgg_id' => 1001]);
    $this->mock(BggService::class)->shouldReceive('gameForLink')->once()->with(371942)
        ->andReturn($this->data);

    $this->actingAs($this->user)->post($this->linkUrl)
        ->assertRedirect($this->returnUrl)->assertSessionHasNoErrors();

    expect($this->game->fresh()->bgg_id)->toBe(371942);
});

test('la vinculación desde el editor no acepta una ficha cambiada durante la consulta', function () {
    $this->withoutVite();
    $version = $this->actingAs($this->user)->get($this->returnUrl)->inertiaProps('editVersion');
    $this->mock(BggService::class)->shouldReceive('gameForLink')->once()->with(371942)
        ->andReturnUsing(function () {
            $this->game->fresh()->update(['name' => 'Nombre actualizado']);

            return $this->data;
        });

    $this->post($this->linkUrl, ['edit_version' => $version])->assertSessionHasErrors('bgg_link');
    expect($this->game->fresh()->name)->toBe('Nombre actualizado')
        ->and($this->game->fresh()->bgg_id)->toBeNull();
});

test('la versión devuelta por BGG no incorpora una edición posterior al guardado', function () {
    $this->withoutVite();
    $version = $this->actingAs($this->user)->get($this->returnUrl)->inertiaProps('editVersion');
    $this->mock(BggService::class)->shouldReceive('gameForLink')->once()->with(371942)->andReturn($this->data);
    $this->post($this->linkUrl, ['edit_version' => $version])->assertSessionHasNoErrors();

    $linked = $this->game->fresh()->editVersion();
    expect($linked)->not->toBe($version);
    $this->game->fresh()->update(['name' => 'Cambio antes de la redirección']);
    $page = $this->get($this->returnUrl);
    expect($page->inertiaProps('linkedEditVersion'))->toBe($linked)
        ->and($page->inertiaProps('editVersion'))->not->toBe($linked);

    $this->put(route('games.update', $this->game), [
        'name' => 'Formulario antiguo',
        'min_players' => 2,
        'max_players' => 4,
        'game_modes' => ['competitive'],
        'ideal_player_counts' => [],
        'original_collection_ids' => [$this->collection->id],
        'collection_ids' => [$this->collection->id],
        'edit_version' => $linked,
    ])->assertSessionHasErrors('edit_version');

    expect($this->game->fresh()->name)->toBe('Cambio antes de la redirección');
});
