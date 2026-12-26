<?php

use App\Actions\Plays\RecordPlays;
use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Support\PlayForm;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/*
 * A4: un juego o una expansión que se borra justo después de las
 * comprobaciones iniciales y antes de guardar. Antes, la clave foránea
 * fallaba al guardar (error 500); ahora se vuelve al formulario con una
 * explicación y no queda nada a medias. La prueba con conexiones MySQL
 * independientes está en tests/Concurrency/interleave.php.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
    $this->collection = GameCollection::create(['created_by' => $this->user->id, 'name' => 'Mía', 'is_default' => true]);
    $this->game = Game::create(['name' => 'Azul', 'min_players' => 1, 'max_players' => 4, 'game_mode' => 'competitive', 'is_active' => true]);
    $this->collection->games()->attach($this->game->id);
    $this->expansion = Expansion::create(['game_id' => $this->game->id, 'name' => 'Pabellón', 'is_active' => true, 'is_informational' => false]);
    $this->player = Player::create(['created_by' => $this->user->id, 'name' => 'Ana', 'is_active' => true]);
    $this->actingAs($this->user);

    // Otra petición confirma el borrado justo cuando esta, ya hechas sus
    // comprobaciones previas, empieza a guardar.
    $this->deleteWhenSaving = function (string $table, int $id) {
        $done = false;
        Event::listen(TransactionBeginning::class, function () use (&$done, $table, $id) {
            if ($done) {
                return;
            }
            $done = true;
            if ($table === 'games') {
                DB::table('game_collection_game')->where('game_id', $id)->delete();
                DB::table('expansions')->where('game_id', $id)->delete();
            }
            DB::table($table)->where('id', $id)->delete();
        });
    };
});

test('registrar una partida de un juego que se borra a la vez se explica', function () {
    ($this->deleteWhenSaving)('games', $this->game->id);

    $this->from(route('plays.create'))->post(route('plays.store'), [
        'game_ids' => [$this->game->id],
        'player_ids' => [$this->player->id],
        'played_at' => '2026-12-01',
        'submission_key' => (string) Str::uuid(),
    ])->assertRedirect(route('plays.create'))->assertSessionHasErrors(['game_ids' => RecordPlays::GAME_GONE]);

    expect(Play::count())->toBe(0);
});

test('registrar una partida con una expansión que se borra a la vez se explica', function () {
    ($this->deleteWhenSaving)('expansions', $this->expansion->id);

    $this->from(route('plays.create'))->post(route('plays.store'), [
        'game_ids' => [$this->game->id],
        'expansion_ids' => [$this->game->id => $this->expansion->id],
        'player_ids' => [$this->player->id],
        'played_at' => '2026-12-01',
        'submission_key' => (string) Str::uuid(),
    ])->assertRedirect(route('plays.create'))->assertSessionHasErrors(['expansion_ids' => RecordPlays::EXPANSION_GONE]);

    expect(Play::count())->toBe(0);
});

test('editar una partida hacia una expansión que se borra a la vez se explica y no la cambia', function () {
    $play = Play::create(['created_by' => $this->user->id, 'game_id' => $this->game->id, 'played_at' => '2026-12-01']);
    $play->players()->attach($this->player->id);
    ($this->deleteWhenSaving)('expansions', $this->expansion->id);

    $this->from(route('plays.edit', $play))->put(route('plays.update', $play), [
        'play_version' => PlayForm::editVersion($play->fresh()),
        'game_id' => $this->game->id,
        'expansion_id' => $this->expansion->id,
        'played_at' => '2026-12-01',
        'player_ids' => [$this->player->id],
    ])->assertRedirect(route('plays.edit', $play))->assertSessionHasErrors('expansion_id');

    expect($play->fresh()->expansion_id)->toBeNull();
});

test('añadir a una votación un juego que se borra a la vez se explica', function () {
    $poll = Poll::create(['created_by' => $this->user->id, 'name' => 'Viernes', 'token' => Str::random(32), 'status' => 'draft',
        'single_choice' => false, 'ranking_slots' => 3, 'scoring_version' => 2]);
    $poll->gameCollections()->attach($this->collection->id);
    ($this->deleteWhenSaving)('games', $this->game->id);

    $this->from(route('polls.show', $poll))->post(route('polls.candidates.store', $poll), ['game_id' => $this->game->id])
        ->assertRedirect(route('polls.show', $poll))->assertSessionHasErrors('game_id');

    expect($poll->candidates()->count())->toBe(0);
});
