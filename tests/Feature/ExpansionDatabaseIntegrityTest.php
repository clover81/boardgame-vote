<?php

use App\Models\Game;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Restricciones compuestas de producción verificadas con MySQL.');
    }

    $owner = User::factory()->create();
    $this->game = Game::create(['name' => 'Juego A', 'min_players' => 1, 'max_players' => 4]);
    $this->otherGame = Game::create(['name' => 'Juego B', 'min_players' => 1, 'max_players' => 4]);
    $this->expansion = $this->game->expansions()->create(['name' => 'Expansión A']);
    $this->otherExpansion = $this->otherGame->expansions()->create(['name' => 'Expansión B']);
    $poll = Poll::create([
        'created_by' => $owner->id,
        'name' => 'Votación de prueba',
        'token' => Str::random(40),
        'status' => 'open',
    ]);
    $this->row = fn (string $table): array => [
        'game_id' => $this->game->id,
        'expansion_id' => $this->expansion->id,
        ...($table === 'plays'
            ? ['created_by' => $owner->id, 'played_at' => '2026-12-08']
            : ['poll_id' => $poll->id]),
    ];
});

test('la base de datos acepta la expansion correcta y permite desvincularla', function (string $table) {
    $id = DB::table($table)->insertGetId(($this->row)($table));
    $this->assertDatabaseHas($table, ['id' => $id, 'expansion_id' => $this->expansion->id]);
    DB::table($table)->where('id', $id)->update(['expansion_id' => null]);
    $this->assertDatabaseHas($table, ['id' => $id, 'game_id' => $this->game->id, 'expansion_id' => null]);
})->with(['plays', 'poll_candidates']);

test('la base de datos rechaza insertar una expansion de otro juego', function (string $table) {
    $row = array_replace(($this->row)($table), ['expansion_id' => $this->otherExpansion->id]);
    expect(fn () => DB::table($table)->insert($row))->toThrow(QueryException::class, $table.'_expansion_game_fk');
    $this->assertDatabaseCount($table, 0);
})->with(['plays', 'poll_candidates']);

test('la base de datos impide cambiar el juego o la expansion de forma incoherente', function (string $table) {
    $id = DB::table($table)->insertGetId(($this->row)($table));
    expect(fn () => DB::table($table)->where('id', $id)->update(['game_id' => $this->otherGame->id]))
        ->toThrow(QueryException::class, $table.'_expansion_game_fk');
    expect(fn () => DB::table($table)->where('id', $id)->update(['expansion_id' => $this->otherExpansion->id]))
        ->toThrow(QueryException::class, $table.'_expansion_game_fk');
    $this->assertDatabaseHas($table, ['id' => $id, ...($this->row)($table)]);
})->with(['plays', 'poll_candidates']);

test('no se puede trasladar ni borrar directamente una expansion utilizada', function (string $table) {
    $id = DB::table($table)->insertGetId(($this->row)($table));
    expect(fn () => DB::table('expansions')->where('id', $this->expansion->id)->update(['game_id' => $this->otherGame->id]))
        ->toThrow(QueryException::class, $table.'_expansion_game_fk');
    expect(fn () => DB::table('expansions')->where('id', $this->expansion->id)->delete())
        ->toThrow(QueryException::class, $table.'_expansion_game_fk');
    $this->assertDatabaseHas($table, ['id' => $id, 'expansion_id' => $this->expansion->id]);

    DB::table($table)->where('id', $id)->update(['expansion_id' => null]);
    DB::table('expansions')->where('id', $this->expansion->id)->delete();
    $this->assertDatabaseMissing('expansions', ['id' => $this->expansion->id]);
    $this->assertDatabaseHas($table, ['id' => $id, 'game_id' => $this->game->id, 'expansion_id' => null]);
})->with(['plays', 'poll_candidates']);
