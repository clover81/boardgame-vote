<?php

use App\Actions\Plays\UpdatePlay;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Support\PlayForm;
use App\Support\PlayScores;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $collection = GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Casa']);
    $game = fn (string $name, string $mode) => Game::create([
        'name' => $name, 'min_players' => 1, 'max_players' => 5, 'game_mode' => $mode, 'is_active' => true,
    ]);
    $this->azul = $game('Azul', 'competitive');
    $this->cascadia = $game('Cascadia', 'competitive');
    $this->pandemic = $game('Pandemic', 'cooperative');
    $collection->games()->attach([$this->azul->id, $this->cascadia->id, $this->pandemic->id]);
    [$this->ana, $this->bea, $this->cris] = collect(['Ana', 'Bea', 'Cris'])
        ->map(fn ($name) => Player::create(['created_by' => $this->owner->id, 'name' => $name, 'is_active' => true]))
        ->all();

    $this->store = fn (array $extra = []) => $this->actingAs($this->owner)->post(route('plays.store'), [
        'submission_key' => (string) Str::uuid(),
        'game_ids' => [$this->azul->id],
        'player_ids' => [$this->ana->id, $this->bea->id],
        'played_at' => '2026-12-20',
        ...$extra,
    ]);
    $this->scoresOf = fn (Play $play) => DB::table('play_player')->where('play_id', $play->id)
        ->orderBy('player_id')->pluck('score', 'player_id')
        ->map(fn ($score) => $score === null ? null : (float) $score)->all();
});

test('registering without scores works exactly as before', function () {
    ($this->store)(['winner_player_ids' => [$this->azul->id => [$this->ana->id]]])->assertSessionHasNoErrors();

    $play = Play::sole();
    expect(($this->scoresOf)($play))->toBe([$this->ana->id => null, $this->bea->id => null])
        ->and($play->team_score)->toBeNull();
});

test('zero, negative, decimal and missing scores are kept apart and do not decide the winner', function () {
    ($this->store)([
        'player_ids' => [$this->ana->id, $this->bea->id, $this->cris->id],
        'scores' => [$this->azul->id => [
            $this->ana->id => '0',
            $this->bea->id => '-12.5',
            $this->cris->id => null,
        ]],
        'winner_player_ids' => [$this->azul->id => [$this->bea->id]],
    ])->assertSessionHasNoErrors();

    $play = Play::sole();
    expect(($this->scoresOf)($play))->toBe([$this->ana->id => 0.0, $this->bea->id => -12.5, $this->cris->id => null])
        ->and($play->players()->wherePivot('is_winner', true)->pluck('players.id')->all())->toBe([$this->bea->id]);

    // Sin ganadores marcados, los puntos no eligen a nadie.
    ($this->store)(['scores' => [$this->azul->id => [$this->ana->id => 99, $this->bea->id => 1.25]]])->assertSessionHasNoErrors();
    $second = Play::query()->latest('id')->first();
    expect($second->players()->wherePivot('is_winner', true)->count())->toBe(0)
        ->and(($this->scoresOf)($second))->toBe([$this->ana->id => 99.0, $this->bea->id => 1.25]);
});

test('invalid scores are rejected', function (mixed $score) {
    ($this->store)(['scores' => [$this->azul->id => [$this->ana->id => $score]]])->assertSessionHasErrors();
    expect(Play::count())->toBe(0);
})->with(['texto' => 'diez', 'tres decimales' => '1.234', 'demasiado grande' => '100000000', 'coma' => '3,5']);

test('scores must belong to a selected game and to its participants', function () {
    ($this->store)(['scores' => [$this->cascadia->id => [$this->ana->id => 5]]])->assertSessionHasErrors('scores');
    ($this->store)(['scores' => [$this->azul->id => [$this->cris->id => 5]]])->assertSessionHasErrors('scores');
    $foreign = Player::create(['created_by' => User::factory()->create()->id, 'name' => 'Ajena', 'is_active' => true]);
    ($this->store)(['scores' => [$this->azul->id => [$foreign->id => 5]]])->assertSessionHasErrors('scores');
    expect(Play::count())->toBe(0);
});

test('cooperative games take one optional team score, independent of the result', function () {
    ($this->store)([
        'game_ids' => [$this->pandemic->id],
        'team_results' => [$this->pandemic->id => 'lost'],
        'team_scores' => [$this->pandemic->id => '-3.75'],
    ])->assertSessionHasNoErrors();
    $play = Play::sole();
    expect($play->team_result)->toBe('lost')->and((float) $play->team_score)->toBe(-3.75);

    // Puntuación sin resultado, y nunca individual ni en competitivos.
    ($this->store)(['game_ids' => [$this->pandemic->id], 'team_scores' => [$this->pandemic->id => 0]])->assertSessionHasNoErrors();
    expect(Play::query()->latest('id')->first()->team_score)->toBe('0.00');
    ($this->store)(['game_ids' => [$this->pandemic->id], 'scores' => [$this->pandemic->id => [$this->ana->id => 4]]])->assertSessionHasErrors('scores');
    ($this->store)(['team_scores' => [$this->azul->id => 4]])->assertSessionHasErrors('team_scores');
    expect(Play::count())->toBe(2);
});

test('a retried manual submission does not duplicate the play nor its scores', function () {
    $key = (string) Str::uuid();
    $payload = ['submission_key' => $key, 'scores' => [$this->azul->id => [$this->ana->id => 10]]];
    ($this->store)($payload)->assertSessionHasNoErrors();
    ($this->store)([...$payload, 'scores' => [$this->azul->id => [$this->ana->id => 50]]])
        ->assertSessionHas('success', 'Esta partida ya estaba registrada. No se ha duplicado.');

    expect(Play::count())->toBe(1)
        ->and(($this->scoresOf)(Play::sole()))->toBe([$this->ana->id => 10.0, $this->bea->id => null]);
});

test('each game registered from a poll keeps its own scores', function () {
    $poll = Poll::create(['created_by' => $this->owner->id, 'name' => 'Viernes', 'token' => 'SCORES1', 'status' => 'closed']);
    $this->actingAs($this->owner)->post(route('plays.store'), [
        'poll_id' => $poll->id,
        'game_ids' => [$this->azul->id, $this->pandemic->id],
        'player_ids' => [$this->ana->id, $this->bea->id],
        'played_at' => '2026-12-20',
        'scores' => [$this->azul->id => [$this->ana->id => 40, $this->bea->id => 38]],
        'team_scores' => [$this->pandemic->id => 12],
    ])->assertSessionHasNoErrors();

    $azul = Play::where('game_id', $this->azul->id)->sole();
    $pandemic = Play::where('game_id', $this->pandemic->id)->sole();
    expect(($this->scoresOf)($azul))->toBe([$this->ana->id => 40.0, $this->bea->id => 38.0])
        ->and($azul->team_score)->toBeNull()
        ->and(($this->scoresOf)($pandemic))->toBe([$this->ana->id => null, $this->bea->id => null])
        ->and((float) $pandemic->team_score)->toBe(12.0);
});

describe('editing', function () {
    beforeEach(function () {
        ($this->store)(['scores' => [$this->azul->id => [$this->ana->id => '7.5', $this->bea->id => 0]]]);
        $this->play = Play::sole();
        $this->version = fn () => PlayForm::editVersion(Play::with('players')->findOrFail($this->play->id));
        $this->update = fn (array $extra = []) => $this->actingAs($this->owner)->put(route('plays.update', $this->play), [
            'play_version' => ($this->version)(),
            'game_id' => $this->azul->id,
            'played_at' => '2026-12-20',
            'player_ids' => [$this->ana->id, $this->bea->id],
            ...$extra,
        ]);
    });

    test('the edit form brings the saved scores', function () {
        $this->actingAs($this->owner)->get(route('plays.edit', $this->play))
            ->assertInertia(fn (Assert $page) => $page
                ->where('play.scores', [(string) $this->ana->id => 7.5, (string) $this->bea->id => 0])
                ->where('play.team_score', null));
    });

    test('scores can be changed, cleared and are kept when not sent', function () {
        ($this->update)(['scores' => [$this->ana->id => -1, $this->bea->id => null]])->assertSessionHasNoErrors();
        expect(($this->scoresOf)($this->play))->toBe([$this->ana->id => -1.0, $this->bea->id => null]);

        // Un cliente sin el campo no las pierde.
        ($this->update)(['notes' => 'Revancha'])->assertSessionHasNoErrors();
        expect(($this->scoresOf)($this->play))->toBe([$this->ana->id => -1.0, $this->bea->id => null]);
    });

    test('removing a participant removes its score', function () {
        ($this->update)(['player_ids' => [$this->ana->id]])->assertSessionHasNoErrors();
        expect(($this->scoresOf)($this->play))->toBe([$this->ana->id => 7.5]);

        ($this->update)(['player_ids' => [$this->ana->id], 'scores' => [$this->bea->id => 3]])->assertSessionHasErrors('scores');
    });

    test('changing the game never carries the scores over', function () {
        ($this->update)(['game_id' => $this->cascadia->id])->assertSessionHasNoErrors();
        expect(($this->scoresOf)($this->play))->toBe([$this->ana->id => null, $this->bea->id => null]);

        ($this->update)(['game_id' => $this->pandemic->id, 'team_score' => 5])->assertSessionHasNoErrors();
        expect((float) $this->play->fresh()->team_score)->toBe(5.0);
        ($this->update)(['game_id' => $this->azul->id])->assertSessionHasNoErrors();
        expect($this->play->fresh()->team_score)->toBeNull();
        ($this->update)(['team_score' => 5])->assertSessionHasErrors('team_score');
    });

    test('a concurrent change of the scores is detected through play_version', function () {
        $stale = ($this->version)();
        DB::table('play_player')->where('play_id', $this->play->id)->where('player_id', $this->bea->id)->update(['score' => 9]);

        ($this->update)(['play_version' => $stale, 'scores' => [$this->ana->id => 1]])->assertSessionHasErrors('play_version');
        expect(($this->scoresOf)($this->play))->toBe([$this->ana->id => 7.5, $this->bea->id => 9.0]);
    });
});

describe('reclassified games', function () {
    beforeEach(function () {
        $this->edit = fn (Play $play, array $extra = []) => $this->actingAs($this->owner)->put(route('plays.update', $play), [
            'play_version' => PlayForm::editVersion(Play::with('players')->findOrFail($play->id)),
            'game_id' => $play->game_id,
            'played_at' => '2026-12-20',
            'player_ids' => [$this->ana->id, $this->bea->id],
            ...$extra,
        ]);
        $this->modeOf = fn (Play $play) => $this->actingAs($this->owner)->get(route('plays.edit', $play))
            ->viewData('page')['props']['play']['saved_team_mode'];
    });

    test('individual scores survive when the game becomes cooperative', function (mixed $anaScore) {
        ($this->store)(['scores' => [$this->azul->id => [$this->ana->id => $anaScore, $this->bea->id => 4]]])->assertSessionHasNoErrors();
        $play = Play::sole();
        $this->azul->update(['game_mode' => 'cooperative']);

        // Cambiar solo notas o fecha (sin enviar puntos) no los borra.
        ($this->edit)($play, ['notes' => 'Revancha', 'played_at' => '2026-12-21'])->assertSessionHasNoErrors();
        expect(($this->scoresOf)($play))->toBe([$this->ana->id => (float) $anaScore, $this->bea->id => 4.0]);

        // Ni enviándolos como hace el formulario, ni quitando a otra persona.
        ($this->edit)($play, ['team_mode' => false, 'scores' => [$this->ana->id => $anaScore, $this->bea->id => 4]])->assertSessionHasNoErrors();
        ($this->edit)($play, ['player_ids' => [$this->ana->id], 'team_mode' => false])->assertSessionHasNoErrors();
        expect(($this->scoresOf)($play))->toBe([$this->ana->id => (float) $anaScore])
            ->and($play->fresh()->team_score)->toBeNull();

        // El formulario se abre en modo individual, por lo ya registrado.
        expect(($this->modeOf)($play))->toBeFalse();
    })->with(['con puntos' => 9, 'con un cero' => 0]);

    test('a team score keeps the team mode when the game becomes competitive', function (mixed $teamScore) {
        ($this->store)([
            'game_ids' => [$this->pandemic->id],
            'team_scores' => [$this->pandemic->id => $teamScore],
        ])->assertSessionHasNoErrors();
        $play = Play::sole();
        expect($play->team_result)->toBeNull();
        $this->pandemic->update(['game_mode' => 'competitive']);

        ($this->edit)($play, ['notes' => 'Casi', 'player_ids' => [$this->ana->id]])->assertSessionHasNoErrors();
        expect(PlayScores::canonical($play->fresh()->team_score))->toBe((string) $teamScore);

        ($this->edit)($play, ['team_mode' => true, 'team_result' => 'lost', 'team_score' => $teamScore])->assertSessionHasNoErrors();
        expect(PlayScores::canonical($play->fresh()->team_score))->toBe((string) $teamScore)
            ->and($play->fresh()->team_result)->toBe('lost');
        expect(($this->modeOf)($play))->toBeTrue();
    })->with(['con puntos' => 15, 'con un cero' => 0]);

    test('saved individual winners keep the play individual when the game becomes cooperative', function () {
        ($this->store)(['winner_player_ids' => [$this->azul->id => [$this->bea->id]]])->assertSessionHasNoErrors();
        $play = Play::sole();
        $this->azul->update(['game_mode' => 'cooperative']);

        // No se puede mezclar con una puntuación del equipo...
        ($this->edit)($play, ['team_mode' => false, 'team_score' => 12])->assertSessionHasErrors('team_score');
        ($this->edit)($play, ['team_mode' => true, 'team_result' => 'won'])->assertSessionHasErrors('play_version');
        // ...y cambiar notas no oculta ni borra la victoria.
        ($this->edit)($play, ['team_mode' => false, 'notes' => 'Corrección', 'winner_player_ids' => [$this->bea->id]])->assertSessionHasNoErrors();
        expect($play->players()->wherePivot('is_winner', true)->pluck('players.id')->all())->toBe([$this->bea->id])
            ->and($play->fresh()->team_score)->toBeNull()
            ->and($play->fresh()->team_result)->toBeNull()
            ->and(($this->modeOf)($play))->toBeFalse();
    });

    test('a team result wins over old individual winner marks', function () {
        ($this->store)(['game_ids' => [$this->pandemic->id], 'team_results' => [$this->pandemic->id => 'lost']])->assertSessionHasNoErrors();
        $play = Play::sole();
        DB::table('play_player')->where('play_id', $play->id)->where('player_id', $this->ana->id)->update(['is_winner' => true]);

        expect(($this->modeOf)($play))->toBeTrue();
    });

    test('a form opened before the game was reclassified is asked to reload', function () {
        ($this->store)(['game_ids' => [$this->cascadia->id]])->assertSessionHasNoErrors();
        $play = Play::sole();
        // Sin resultados guardados, la modalidad es la del juego: si cambia
        // con el formulario abierto, no se guarda a ciegas.
        $this->cascadia->update(['game_mode' => 'cooperative']);
        ($this->edit)($play, ['team_mode' => false, 'scores' => [$this->ana->id => 3]])
            ->assertSessionHasErrors(['play_version' => 'La modalidad de Cascadia ha cambiado mientras editabas. Recarga la ficha antes de guardar.']);
        expect(($this->scoresOf)($play))->toBe([$this->ana->id => null, $this->bea->id => null]);

        ($this->edit)($play, ['team_mode' => true, 'team_score' => 3])->assertSessionHasNoErrors();
        expect((float) $play->fresh()->team_score)->toBe(3.0)
            ->and(($this->modeOf)($play))->toBeTrue();
    });

    test('scores kept without being sent never overwrite a concurrent change', function () {
        ($this->store)(['scores' => [$this->azul->id => [$this->ana->id => 1]]])->assertSessionHasNoErrors();
        $play = Play::sole();
        $staleVersion = PlayForm::editVersion(Play::with('players')->findOrFail($play->id));

        // Otra pestaña cambia los puntos.
        ($this->edit)($play, ['scores' => [$this->ana->id => 50]])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->put(route('plays.update', $play), [
            'play_version' => $staleVersion,
            'game_id' => $this->azul->id, 'played_at' => '2026-12-20',
            'player_ids' => [$this->ana->id, $this->bea->id], 'notes' => 'Desde la ficha vieja',
        ])->assertSessionHasErrors('play_version');
        expect(($this->scoresOf)($play))->toBe([$this->ana->id => 50.0, $this->bea->id => null])
            ->and($play->fresh()->notes)->toBeNull();
    });

    test('out of range and badly written scores get a clear message', function () {
        ($this->store)(['scores' => [$this->azul->id => [$this->ana->id => '100000000']]])
            ->assertSessionHasErrors(['scores.'.$this->azul->id.'.'.$this->ana->id => 'La puntuación debe estar entre -99.999.999,99 y 99.999.999,99.']);
        ($this->store)(['scores' => [$this->azul->id => [$this->ana->id => '1.234']]])
            ->assertSessionHasErrors(['scores.'.$this->azul->id.'.'.$this->ana->id => 'La puntuación admite como mucho 2 decimales.']);
    });
});

test('saving uses the freshly locked play, not a stale copy of the request', function () {
    ($this->store)(['scores' => [$this->azul->id => [$this->ana->id => 5]]])->assertSessionHasNoErrors();
    $stale = Play::sole();

    // Otro cambio llega después de que la petición leyera la partida.
    DB::table('plays')->where('id', $stale->id)->update(['notes' => 'De otra pestaña', 'played_at' => '2026-12-01']);
    expect(Play::findOrFail($stale->id)->notes)->toBe('De otra pestaña');

    // Sin play_version (clientes antiguos): lo pedido se escribe aunque la
    // copia de la petición crea que ya estaba así.
    app(UpdatePlay::class)->handle($this->owner->id, $stale, [
        'game_id' => $this->azul->id,
        'played_at' => '2026-12-20',
        'player_ids' => [$this->ana->id, $this->bea->id],
        'notes' => null,
    ]);

    $fresh = $stale->fresh();
    expect($fresh->notes)->toBeNull()
        ->and($fresh->played_at->format('Y-m-d'))->toBe('2026-12-20')
        ->and(($this->scoresOf)($fresh))->toBe([$this->ana->id => 5.0, $this->bea->id => null])
        // La instancia de la petición queda como lo guardado.
        ->and($stale->notes)->toBeNull()
        ->and($stale->played_at->format('Y-m-d'))->toBe('2026-12-20');
});

describe('display', function () {
    beforeEach(function () {
        ($this->store)(['scores' => [$this->azul->id => [$this->ana->id => '42.5', $this->bea->id => 0]]]);
        ($this->store)(['game_ids' => [$this->pandemic->id], 'team_results' => [$this->pandemic->id => 'won'], 'team_scores' => [$this->pandemic->id => -2]]);
        ($this->store)(['game_ids' => [$this->cascadia->id]]);
        $this->azulPlay = Play::where('game_id', $this->azul->id)->sole();
    });

    test('history shows scores, zero and team score apart from plays without them', function () {
        $this->actingAs($this->owner)->get(route('plays.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('plays', fn ($plays) => collect($plays)->mapWithKeys(fn ($play) => [$play['game']['name'] => [
                    $play['team_score'],
                    collect($play['players'])->pluck('score', 'name')->all(),
                ]])->all() === [
                    'Cascadia' => [null, ['Ana' => null, 'Bea' => null]],
                    'Pandemic' => [-2, ['Ana' => null, 'Bea' => null]],
                    'Azul' => [null, ['Ana' => 42.5, 'Bea' => 0]],
                ]));
    });

    test('game and player pages show the scores of each play', function () {
        $this->actingAs($this->owner)->get(route('games.show', $this->azul))
            ->assertInertia(fn (Assert $page) => $page
                ->where('history.plays.0.players', fn ($players) => collect($players)->pluck('score', 'name')->all() === ['Ana' => 42.5, 'Bea' => 0]));

        $this->actingAs($this->owner)->get(route('players.show', $this->ana))
            ->assertInertia(fn (Assert $page) => $page
                ->where('recent_plays', fn ($plays) => collect($plays)->mapWithKeys(fn ($play) => [$play['game']['name'] => [
                    $play['team_score'], collect($play['players'])->firstWhere('name', 'Ana')['score'],
                ]])->all() === ['Cascadia' => [null, null], 'Pandemic' => [-2, null], 'Azul' => [null, 42.5]]));
    });

    test('the group view shows scores only to friends who can already see the plays', function () {
        $friend = User::factory()->create(['profile_player_id' => $this->ana->id, 'group_statistics_player_id' => $this->ana->id]);
        $this->actingAs($friend)->get(route('group.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('plays.data', fn ($plays) => collect($plays)->firstWhere('id', $this->azulPlay->id)['players'][0]['score'] === 42.5));

        // Sin permiso para ver el grupo, tampoco ve sus puntos.
        $friend->forceFill(['group_statistics_player_id' => null])->save();
        $response = $this->actingAs($friend->fresh())->get(route('group.index'));
        expect($response->status())->not->toBe(200);
        expect($response->getContent())->not->toContain('42.5');
    });

    test('the poll page shows the scores of its registered plays', function () {
        $poll = Poll::create(['created_by' => $this->owner->id, 'name' => 'Viernes', 'token' => 'SCORES2', 'status' => 'closed']);
        $this->actingAs($this->owner)->post(route('plays.store'), [
            'poll_id' => $poll->id, 'game_ids' => [$this->azul->id], 'player_ids' => [$this->ana->id],
            'played_at' => '2026-12-20', 'scores' => [$this->azul->id => [$this->ana->id => 7]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->get(route('polls.show', $poll))
            ->assertInertia(fn (Assert $page) => $page->where('poll.plays.0.players.0.score', 7));
    });
});
