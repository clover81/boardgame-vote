<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\User;
use App\Support\MeetupPersonalLink;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Noche de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(2)->toDateString(),
        'status' => 'open',
        'has_second_game' => true,
    ]);
    $this->ana = $this->meetup->invitations()->create(['display_name' => 'Ana']);
    $this->miki = $this->meetup->invitations()->create([
        'display_name' => 'Nombre privado',
        'first_game' => 'yes',
        'second_game' => 'maybe',
        'comment' => 'Comentario privado',
        'responded_at' => now(),
    ]);
    $public = GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Juegos públicos']);
    $public->forceFill(['is_public' => true])->save();
    $private = GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Juegos privados']);
    $makeGame = fn (string $name) => Game::create([
        'name' => $name, 'min_players' => 1, 'max_players' => 6, 'min_playtime' => 30, 'is_active' => true,
    ]);
    $this->game = $makeGame('Alta tensión');
    $this->otherGame = $makeGame('Eternal Decks');
    $this->privateGame = $makeGame('Juego privado');
    $public->games()->attach([$this->game->id, $this->otherGame->id]);
    $private->games()->attach($this->privateGame);
    $this->guestUrl = MeetupPersonalLink::url($this->meetup, $this->ana);
    $this->suggestUrl = fn (int $slot, $guest = null) => route('meetups.public.guest.suggestions', [
        'token' => $this->meetup->public_token,
        'invitation' => ($guest ?? $this->ana)->id,
        'credential' => MeetupPersonalLink::credential($this->meetup, $this->ana),
        'slot' => $slot,
    ]);
    $this->confirmAna = fn () => $this->post($this->guestUrl.'/respond', [
        'first_game' => 'yes',
        'second_game' => 'maybe',
    ])->assertRedirect($this->guestUrl)->assertSessionHasNoErrors();
});

test('el progreso muestra cantidades por turno tras responder y el catálogo solo se carga al pedirlo', function () {
    $this->get($this->guestUrl)->assertInertia(fn (Assert $page) => $page
        ->where('attendanceProgress', null)
        ->where('suggestionSlots', [])
        ->missing('suggestionGames'));

    $headers = ['X-Inertia-Partial-Component' => 'meetups/public', 'X-Inertia-Partial-Data' => 'suggestionGames'];
    $this->get($this->guestUrl, $headers)
        ->assertInertia(fn (Assert $page) => $page->where('suggestionGames', []));

    ($this->confirmAna)();

    $this->get($this->guestUrl)
        ->assertInertia(fn (Assert $page) => $page
            ->where('attendanceProgress', [
                'responded' => 2,
                'total' => 2,
                'turns' => [
                    ['slot' => 1, 'confirmed' => 2, 'maybe' => 0],
                    ['slot' => 2, 'confirmed' => 0, 'maybe' => 2],
                ],
            ])
            // Ana va a las dos partidas: una sola lista que vale para ambas.
            ->has('suggestionSlots', 1)
            ->where('suggestionSlots.0.slot', 0)
            ->where('suggestionSlots.0.save_url', ($this->suggestUrl)(0))
            ->missing('suggestionGames'))
        ->assertDontSee('Nombre privado')
        ->assertDontSee('Comentario privado');

    $this->get($this->guestUrl, $headers)
        ->assertInertia(fn (Assert $page) => $page
            ->has('suggestionGames', 2)
            ->where('suggestionGames.0.id', $this->game->id))
        ->assertDontSee('Juego privado');
});

test('el catálogo de propuestas comparte las tarjetas públicas sin mostrar colecciones privadas ni ajenas', function () {
    $this->game->update([
        'short_description' => 'Un juego de estrategia.',
        'full_description' => 'Ficha extensa que se carga al abrir.',
        'bgg_url' => 'https://boardgamegeek.com/boardgame/2651',
        'youtube_url' => 'https://www.youtube.com/watch?v=example',
    ]);
    $private = $this->privateGame->collections()->sole();
    $this->game->collections()->attach($private->id);
    $foreign = GameCollection::forceCreate([
        'created_by' => User::factory()->create()->id, 'name' => 'Colección ajena', 'is_public' => true,
    ]);
    $this->game->collections()->attach($foreign->id);
    $this->owner->forceFill(['catalog_share_token' => 'catalogo-compartido'])->save();

    ($this->confirmAna)();

    $publicCards = $this->get('/catalog/catalogo-compartido')->viewData('page')['props']['games'];
    $suggestionCards = $this->get($this->guestUrl, [
        'X-Inertia-Partial-Component' => 'meetups/public',
        'X-Inertia-Partial-Data' => 'suggestionGames',
    ])->viewData('page')['props']['suggestionGames'];

    expect($suggestionCards)->toHaveCount(2);
    foreach ($suggestionCards as $index => $card) {
        expect($card)->toHaveKey('detail_url');
        unset($card['detail_url']);
        expect($card)->toEqual($publicCards[$index]);
    }
    expect($suggestionCards[0]['collections'])->toHaveCount(1)
        ->and($suggestionCards[0]['collections'][0]['name'])->toBe('Juegos públicos')
        ->and($suggestionCards[0])->not->toHaveKey('full_description');
});

test('la ficha se carga desde la invitación y respeta la visibilidad del catálogo', function () {
    $this->game->update([
        'short_description' => 'Descripción breve.',
        'full_description' => 'Descripción completa.',
        'bgg_id' => 2651,
        'youtube_url' => 'https://www.youtube.com/watch?v=example',
    ]);
    $detailUrl = fn (Game $game) => $this->guestUrl.'/suggestions/games/'.$game->id;

    $this->getJson($detailUrl($this->game))->assertNotFound();
    ($this->confirmAna)();

    $this->get($this->guestUrl, [
        'X-Inertia-Partial-Component' => 'meetups/public',
        'X-Inertia-Partial-Data' => 'suggestionGames',
    ])->assertInertia(fn (Assert $page) => $page
        ->where('suggestionGames.0.detail_url', parse_url($detailUrl($this->game), PHP_URL_PATH))
        ->missing('suggestionGames.0.full_description'));

    $this->getJson($detailUrl($this->game))->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertExactJson([
            'description' => 'Descripción completa.',
            'bgg_url' => 'https://boardgamegeek.com/boardgame/2651',
            'youtube_url' => 'https://www.youtube.com/watch?v=example',
        ]);
    $this->getJson($detailUrl($this->privateGame))->assertNotFound();
    $this->getJson(str_replace('/guest/'.$this->ana->id.'/', '/guest/'.$this->miki->id.'/', $detailUrl($this->game)))
        ->assertNotFound();
    $this->game->update(['is_active' => false]);
    $this->getJson($detailUrl($this->game))->assertNotFound();
});

test('quien va a las dos partidas propone una vez y vale para ambas', function () {
    ($this->confirmAna)();
    $this->from($this->guestUrl)->post(($this->suggestUrl)(0), ['game_ids' => [$this->game->id]])
        ->assertRedirect($this->guestUrl)->assertSessionHasNoErrors();
    $this->post(($this->suggestUrl)(0), [
        'game_ids' => [$this->otherGame->id, $this->game->id], 'original_ids' => [$this->game->id],
    ])->assertRedirect($this->guestUrl)->assertSessionHasNoErrors();

    $saved = fn () => $this->ana->suggestedGames()->orderBy('games.id')->get()
        ->groupBy('pivot.meetup_slot')->map(fn ($games) => $games->pluck('id')->all())->all();
    $both = [$this->game->id, $this->otherGame->id];
    expect($saved())->toBe([1 => $both, 2 => $both]);

    // Una lista guardada por partida antes de este cambio se ve unida y se iguala al guardar.
    $this->ana->suggestedGames()->wherePivot('meetup_slot', 1)->detach($this->otherGame->id);
    $this->get($this->guestUrl)
        ->assertInertia(fn (Assert $page) => $page->where('suggestionSlots.0.game_ids', $both));
    $this->post(($this->suggestUrl)(0), ['game_ids' => [$this->game->id], 'original_ids' => [$this->otherGame->id]])
        ->assertSessionHasErrors('original_ids');
    $this->post(($this->suggestUrl)(0), ['game_ids' => $both, 'original_ids' => $both])->assertSessionHasNoErrors();
    expect($saved())->toBe([1 => $both, 2 => $both]);

    $this->get(MeetupPersonalLink::url($this->meetup, $this->miki))
        ->assertInertia(fn (Assert $page) => $page->where('suggestionSlots.0.game_ids', []));

    $prepare = fn (int $slot) => route('polls.create', ['meetup_id' => $this->meetup->id, 'meetup_slot' => $slot]);
    // Lo propuesto para la segunda partida también cuenta en la primera, porque Ana va a las dos.
    $this->actingAs($this->owner)->get($prepare(1))
        ->assertInertia(fn (Assert $page) => $page->where('meetupSource.game_suggestions', [
            $this->game->id => ['Ana'],
            $this->otherGame->id => ['Ana'],
        ]));
    $this->get($prepare(2))
        ->assertInertia(fn (Assert $page) => $page->where('meetupSource.game_suggestions', [
            $this->game->id => ['Ana'],
            $this->otherGame->id => ['Ana'],
        ]));

    $poll = $this->meetup->polls()->create([
        'created_by' => $this->owner->id, 'name' => 'Segundo turno', 'token' => 'SUGGESTDRAFT',
        'status' => 'draft', 'meetup_slot' => 2,
    ]);
    $this->meetup->update(['status' => 'closed']);
    $this->get(route('polls.create', ['meetup_id' => $this->meetup->id, 'meetup_slot' => 2, 'propuestas' => '1']))
        ->assertRedirect(route('polls.show', ['poll' => $poll, 'from' => 'meetup', 'propuestas' => '1']).'#candidatos');
    $this->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page->where('poll.game_suggestions', [
            $this->game->id => ['Ana'],
            $this->otherGame->id => ['Ana'],
        ]));
});

test('un borrador admite propuestas de otras colecciones públicas del mismo turno', function () {
    ($this->confirmAna)();
    $this->post(($this->suggestUrl)(1), ['game_ids' => [$this->game->id]])->assertSessionHasNoErrors();
    // Quien solo va a la segunda partida no propone para la primera.
    $this->meetup->invitations()->create([
        'display_name' => 'Solo segunda', 'first_game' => 'no', 'second_game' => 'yes', 'responded_at' => now(),
    ])->suggestedGames()->attach($this->otherGame->id, ['meetup_slot' => 2]);

    $public = $this->game->collections()->sole();
    $private = $this->privateGame->collections()->sole();
    $poll = $this->meetup->polls()->create([
        'created_by' => $this->owner->id, 'name' => 'Primer turno', 'token' => 'PROPOSALDRAFT',
        'status' => 'draft', 'meetup_slot' => 1,
    ]);
    $poll->gameCollections()->attach($private->id);
    $this->actingAs($this->owner);

    $url = route('polls.show', ['poll' => $poll, 'from' => 'meetup', 'propuestas' => '1']);
    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('availableGames.0.id', $this->game->id)
        ->where('availableGames.0.in_poll_collections', false)
        ->where('availableGames.1.id', $this->privateGame->id)
        ->where('availableGames.1.in_poll_collections', true)
        ->has('availableGames', 2));

    $add = route('polls.candidates.store', $poll);
    $this->post($add, ['game_id' => $this->otherGame->id])->assertSessionHasErrors('game_id');

    $poll->update(['status' => 'open']);
    $this->post($add, ['game_id' => $this->game->id])->assertSessionHasErrors('game_id');
    $poll->update(['status' => 'draft']);

    $public->forceFill(['is_public' => false])->save();
    $this->post($add, ['game_id' => $this->game->id])->assertSessionHasErrors('game_id');
    expect($poll->gameCollections()->get()->modelKeys())->toBe([$private->id]);
    expect($poll->candidates()->count())->toBe(0);

    $public->forceFill(['is_public' => true])->save();
    $this->post($add, ['game_id' => $this->game->id])->assertSessionHasNoErrors();
    expect($poll->gameCollections()->get()->modelKeys())->toEqualCanonicalizing([$private->id, $public->id]);
    expect($poll->candidates()->pluck('game_id')->all())->toBe([$this->game->id]);
});

test('el organizador actualiza las propuestas por turno y ve cada juego una vez con sus autores', function () {
    ($this->confirmAna)();
    $this->post(($this->suggestUrl)(1), ['game_ids' => [$this->game->id, $this->otherGame->id]])
        ->assertSessionHasNoErrors();
    $this->post(($this->suggestUrl)(2), ['game_ids' => [$this->otherGame->id]])
        ->assertSessionHasNoErrors();
    $this->miki->suggestedGames()->withPivotValue('meetup_slot', 1)->attach($this->game->id);

    $url = route('meetups.show', $this->meetup);
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->actingAs($this->owner)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('gameProposals.1', [
            ['id' => $this->game->id, 'name' => 'Alta tensión', 'proposers' => ['Ana', 'Nombre privado']],
            ['id' => $this->otherGame->id, 'name' => 'Eternal Decks', 'proposers' => ['Ana']],
        ])
        ->where('gameProposals.2', [
            ['id' => $this->game->id, 'name' => 'Alta tensión', 'proposers' => ['Ana', 'Nombre privado']],
            ['id' => $this->otherGame->id, 'name' => 'Eternal Decks', 'proposers' => ['Ana']],
        ]));

    $this->miki->update(['first_game' => 'no']);
    $this->otherGame->update(['is_active' => false]);
    $this->get($url, [
        'X-Inertia-Partial-Component' => 'meetups/show',
        'X-Inertia-Partial-Data' => 'gameProposals',
    ])->assertInertia(fn (Assert $page) => $page
        ->where('gameProposals.1', [
            ['id' => $this->game->id, 'name' => 'Alta tensión', 'proposers' => ['Ana']],
        ])
        ->where('gameProposals.2', [
            ['id' => $this->game->id, 'name' => 'Alta tensión', 'proposers' => ['Ana', 'Nombre privado']],
        ]));

    // Sin segunda partida, lo que quedara propuesto para ella deja de contar.
    $this->otherGame->update(['is_active' => true]);
    $this->meetup->update(['has_second_game' => false]);
    $this->get($url, [
        'X-Inertia-Partial-Component' => 'meetups/show',
        'X-Inertia-Partial-Data' => 'gameProposals',
    ])->assertInertia(fn (Assert $page) => $page
        ->where('gameProposals.1', [
            ['id' => $this->game->id, 'name' => 'Alta tensión', 'proposers' => ['Ana']],
            ['id' => $this->otherGame->id, 'name' => 'Eternal Decks', 'proposers' => ['Ana']],
        ])
        ->missing('gameProposals.2'));
    $this->meetup->update(['has_second_game' => true]);

    $this->get(route('polls.create', ['meetup_id' => $this->meetup->id, 'meetup_slot' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetupSource.game_suggestions', [
                $this->game->id => ['Ana'],
                $this->otherGame->id => ['Ana'],
            ]));
});

test('cerrar las confirmaciones o vencer el plazo conserva las propuestas y bloquea los cambios', function (bool $expired) {
    ($this->confirmAna)();
    $this->post(($this->suggestUrl)(1), ['game_ids' => [$this->game->id]])
        ->assertRedirect($this->guestUrl)->assertSessionHasNoErrors();

    $this->meetup->update($expired ? ['response_deadline_at' => now()->subMinute()] : ['status' => 'closed']);

    $this->get($this->guestUrl, [
        'X-Inertia-Partial-Component' => 'meetups/public',
        'X-Inertia-Partial-Data' => 'meetup,attendanceProgress,suggestionSlots',
    ])->assertInertia(fn (Assert $page) => $page
        ->where('meetup.accepting_responses', false)
        ->where('attendanceProgress.turns.0.confirmed', 2)
        ->where('suggestionSlots.0.save_url', null)
        ->where('suggestionSlots.1.save_url', null)
        ->where('suggestionSlots.0.game_ids', [$this->game->id]));

    $this->withSession(['_previous.url' => url('/another-tab')])
        ->post(($this->suggestUrl)(1), ['game_ids' => [$this->otherGame->id]])
        ->assertRedirect($this->guestUrl)->assertSessionHasErrors('game_ids');
    $this->post(($this->suggestUrl)(1), ['game_ids' => []])
        ->assertRedirect($this->guestUrl)->assertSessionHasErrors('game_ids');
    expect($this->ana->suggestedGames()->pluck('games.id')->all())->toBe([$this->game->id]);

    $this->meetup->update(['status' => 'open', 'response_deadline_at' => null]);
    $this->post(($this->suggestUrl)(1), ['game_ids' => [$this->otherGame->id]])
        ->assertRedirect($this->guestUrl)->assertSessionHasNoErrors();
    expect($this->ana->suggestedGames()->pluck('games.id')->all())->toBe([$this->otherGame->id]);
})->with([
    'cierre manual' => [false],
    'plazo vencido' => [true],
]);

test('el guardado valida la invitación, la visibilidad y si el turno sigue abierto a propuestas', function () {
    $this->from($this->guestUrl)->post(($this->suggestUrl)(1), ['game_ids' => [$this->game->id]])
        ->assertSessionHasErrors('game_ids');
    ($this->confirmAna)();
    $this->from($this->guestUrl)->post(($this->suggestUrl)(1, $this->miki), ['game_ids' => [$this->game->id]])
        ->assertNotFound();
    $this->from($this->guestUrl)->post(($this->suggestUrl)(1), ['game_ids' => [$this->privateGame->id]])
        ->assertSessionHasErrors('game_ids');
    $this->meetup->polls()->create([
        'created_by' => $this->owner->id, 'name' => 'Primer turno', 'token' => 'SUGGESTOPEN',
        'status' => 'open', 'meetup_slot' => 1,
    ]);
    $this->from($this->guestUrl)->post(($this->suggestUrl)(1), ['game_ids' => [$this->game->id]])
        ->assertSessionHasErrors('game_ids');
    $this->get($this->guestUrl)
        ->assertInertia(fn (Assert $page) => $page
            ->where('suggestionSlots.0.save_url', null)
            ->where('suggestionSlots.1.save_url', ($this->suggestUrl)(2)));
    $this->assertDatabaseCount('meetup_game_suggestions', 0);
});

test('una selección antigua no borra ni sustituye propuestas recientes del mismo turno', function (bool $clear) {
    ($this->confirmAna)();
    $first = ($this->suggestUrl)(1);
    $this->from($this->guestUrl)->withHeader('X-Inertia', 'true');
    $this->post($first, ['original_ids' => [], 'game_ids' => [$this->game->id]])->assertSessionHasNoErrors();
    $this->post($first, [
        'original_ids' => [],
        'game_ids' => $clear ? [] : [$this->otherGame->id],
    ])->assertSessionHasErrors('original_ids');
    $this->assertDatabaseHas('meetup_game_suggestions', [
        'meetup_invitation_id' => $this->ana->id, 'meetup_slot' => 1, 'game_id' => $this->game->id,
    ]);
    $this->post(($this->suggestUrl)(2), ['original_ids' => [], 'game_ids' => [$this->game->id]])
        ->assertSessionHasNoErrors();
    $this->post($first, ['original_ids' => [$this->game->id], 'game_ids' => []])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('meetup_game_suggestions', 1);
    $this->assertDatabaseHas('meetup_game_suggestions', ['meetup_slot' => 2, 'game_id' => $this->game->id]);
})->with([true, false]);

test('repetir las mismas propuestas en otro orden es válido y no las duplica', function () {
    ($this->confirmAna)();
    $ids = [$this->otherGame->id, $this->game->id];
    $this->from($this->guestUrl)->withHeader('X-Inertia', 'true');
    $this->post(($this->suggestUrl)(1), ['original_ids' => [], 'game_ids' => $ids])->assertSessionHasNoErrors();
    $this->post(($this->suggestUrl)(1), ['original_ids' => [], 'game_ids' => array_reverse($ids)])
        ->assertSessionHasNoErrors();
    $this->assertDatabaseCount('meetup_game_suggestions', 2);
    $this->post(($this->suggestUrl)(1), ['original_ids' => $ids, 'game_ids' => []])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('meetup_game_suggestions', 0);
});

test('la invitación omite propuestas archivadas o retiradas del catálogo público', function (bool $archive) {
    ($this->confirmAna)();
    $ids = [$this->game->id, $this->otherGame->id];
    $this->post(($this->suggestUrl)(1), ['game_ids' => $ids])->assertSessionHasNoErrors();
    if ($archive) {
        $this->game->update(['is_active' => false]);
    } else {
        $this->game->collections()->detach();
    }

    $this->get($this->guestUrl)->assertInertia(fn (Assert $page) => $page
        ->where('suggestionSlots.0.game_ids', [$this->otherGame->id]));
    $this->from($this->guestUrl)->post(($this->suggestUrl)(1), ['original_ids' => $ids, 'game_ids' => []])
        ->assertSessionHasErrors('original_ids');
    $this->assertDatabaseCount('meetup_game_suggestions', 2);
})->with([true, false]);

test('una pestaña de Inertia sin selección original no puede eliminar propuestas', function () {
    ($this->confirmAna)();
    $this->post(($this->suggestUrl)(1), ['game_ids' => [$this->game->id]])->assertSessionHasNoErrors();
    $this->from($this->guestUrl)->withHeader('X-Inertia', 'true')
        ->post(($this->suggestUrl)(1), ['game_ids' => []])->assertSessionHasErrors('original_ids');
    $this->assertDatabaseCount('meetup_game_suggestions', 1);
});

test('los invitados ven cuántos proponen cada juego por turno, sin nombres', function () {
    ($this->confirmAna)();
    $this->post(($this->suggestUrl)(1), ['game_ids' => [$this->game->id]])->assertSessionHasNoErrors();
    $this->post(($this->suggestUrl)(2), ['game_ids' => [$this->game->id, $this->otherGame->id]])->assertSessionHasNoErrors();
    $this->miki->suggestedGames()->attach($this->game->id, ['meetup_slot' => 1]);
    $this->miki->suggestedGames()->attach($this->otherGame->id, ['meetup_slot' => 2]);

    // No cuentan: quien no va a ese turno, otra sesión ni juegos fuera del catálogo.
    $absent = $this->meetup->invitations()->create([
        'display_name' => 'Nombre ausente', 'first_game' => 'no', 'second_game' => 'no', 'responded_at' => now(),
    ]);
    $absent->suggestedGames()->attach($this->game->id, ['meetup_slot' => 1]);
    $this->miki->suggestedGames()->attach($this->privateGame->id, ['meetup_slot' => 1]);
    $other = Meetup::create([
        'created_by' => $this->owner->id, 'name' => 'Otra', 'status' => 'open',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
    ]);
    $other->invitations()->create(['display_name' => 'Ajeno', 'first_game' => 'yes', 'responded_at' => now()])
        ->suggestedGames()->attach($this->game->id, ['meetup_slot' => 1]);

    $this->get($this->guestUrl)
        ->assertInertia(fn (Assert $page) => $page
            // En la lista única cada invitado cuenta una vez aunque proponga en las dos.
            ->where('suggestionSlots.0.proposals', [
                (string) $this->game->id => 2,
                (string) $this->otherGame->id => 2,
            ]))
        ->assertDontSee('Nombre privado')
        ->assertDontSee('Nombre ausente');

    // Sin propuestas, un objeto vacío (no una lista).
    $this->post(($this->suggestUrl)(0), ['game_ids' => []])->assertSessionHasNoErrors();
    $this->miki->suggestedGames()->detach();
    $page = $this->get($this->guestUrl)->viewData('page');
    expect(json_encode($page['props']['suggestionSlots'][0]['proposals']))->toBe('{}');
});

test('el borrador solo ofrece actualizar mientras la sesión admite respuestas', function () {
    $poll = $this->meetup->polls()->create([
        'created_by' => $this->owner->id, 'name' => 'Primer turno', 'token' => 'REFRESHDRAFT',
        'status' => 'draft', 'meetup_slot' => 1,
    ]);
    $this->actingAs($this->owner);

    $this->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page->where('poll.meetup_accepts_responses', true));

    $this->meetup->update(['status' => 'closed']);
    $this->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page->where('poll.meetup_accepts_responses', false));

    $this->meetup->update(['status' => 'open']);
    $poll->update(['status' => 'open']);
    $this->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page->where('poll.meetup_accepts_responses', false));
});

test('la lista única solo aparece mientras las dos partidas admiten propuestas', function () {
    // Quien va a una sola partida sigue viendo solo esa.
    $this->post($this->guestUrl.'/respond', ['first_game' => 'yes', 'second_game' => 'no'])->assertSessionHasNoErrors();
    $this->get($this->guestUrl)->assertInertia(fn (Assert $page) => $page
        ->has('suggestionSlots', 1)->where('suggestionSlots.0.slot', 1));
    $this->post(($this->suggestUrl)(0), ['game_ids' => [$this->game->id]])->assertSessionHasErrors('game_ids');
    $this->post(($this->suggestUrl)(1), ['game_ids' => [$this->game->id]])->assertSessionHasNoErrors();

    // Si una partida ya cerró sus propuestas, vuelven las dos pestañas.
    ($this->confirmAna)();
    $this->meetup->polls()->create([
        'created_by' => $this->owner->id, 'name' => 'Primer turno', 'token' => 'BOTHCLOSED',
        'status' => 'open', 'meetup_slot' => 1,
    ]);
    $this->get($this->guestUrl)->assertInertia(fn (Assert $page) => $page
        ->has('suggestionSlots', 2)
        ->where('suggestionSlots.0.save_url', null)
        ->where('suggestionSlots.1.save_url', ($this->suggestUrl)(2)));
    $this->post(($this->suggestUrl)(0), ['game_ids' => [$this->game->id]])->assertSessionHasErrors('game_ids');
});
