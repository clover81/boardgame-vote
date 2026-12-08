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
    $this->firstPoll = Poll::create([
        'created_by' => $owner->id,
        'name' => 'Primera votación',
        'token' => Str::random(40),
        'status' => 'open',
    ]);
    $this->secondPoll = Poll::create([
        'created_by' => $owner->id,
        'name' => 'Segunda votación',
        'token' => Str::random(40),
        'status' => 'open',
    ]);

    $game = Game::create([
        'name' => 'Primer juego',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);
    $otherGame = Game::create([
        'name' => 'Segundo juego',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);

    $this->firstCandidate = $this->firstPoll->candidates()->create(['game_id' => $game->id]);
    $this->secondCandidate = $this->secondPoll->candidates()->create(['game_id' => $otherGame->id]);
    $this->firstParticipant = $this->firstPoll->participants()->create(['display_name' => 'Ana']);
    $this->secondParticipant = $this->secondPoll->participants()->create(['display_name' => 'Luis']);
    $this->vote = [
        'poll_id' => $this->firstPoll->id,
        'poll_participant_id' => $this->firstParticipant->id,
        'poll_candidate_id' => $this->firstCandidate->id,
        'position' => 1,
    ];
});

test('MySQL permite votos coherentes y conserva su actualización', function () {
    $id = DB::table('votes')->insertGetId($this->vote);

    DB::table('votes')->where('id', $id)->update(['position' => 2]);

    $this->assertDatabaseHas('votes', [...$this->vote, 'id' => $id, 'position' => 2]);
});

test('MySQL rechaza insertar un voto con referencias de otra votación', function (string $field, string $constraint) {
    $otherId = match ($field) {
        'poll_participant_id' => $this->secondParticipant->id,
        'poll_candidate_id' => $this->secondCandidate->id,
    };

    expect(fn () => DB::table('votes')->insert([...$this->vote, $field => $otherId]))
        ->toThrow(QueryException::class, $constraint);

    $this->assertDatabaseCount('votes', 0);
})->with([
    'participante ajeno' => ['poll_participant_id', 'votes_participant_poll_fk'],
    'candidato ajeno' => ['poll_candidate_id', 'votes_candidate_poll_fk'],
]);

test('MySQL rechaza cambiar un voto para asociarlo a otra votación', function (string $field, string $constraint) {
    $id = DB::table('votes')->insertGetId($this->vote);
    $otherId = match ($field) {
        'poll_participant_id' => $this->secondParticipant->id,
        'poll_candidate_id' => $this->secondCandidate->id,
    };

    expect(fn () => DB::table('votes')->where('id', $id)->update([$field => $otherId]))
        ->toThrow(QueryException::class, $constraint);

    $this->assertDatabaseHas('votes', [...$this->vote, 'id' => $id]);
})->with([
    'participante ajeno' => ['poll_participant_id', 'votes_participant_poll_fk'],
    'candidato ajeno' => ['poll_candidate_id', 'votes_candidate_poll_fk'],
]);

test('MySQL impide cambiar la votación de una referencia que tiene votos', function (string $table, string $constraint) {
    DB::table('votes')->insert($this->vote);
    $id = $table === 'poll_participants' ? $this->firstParticipant->id : $this->firstCandidate->id;

    expect(fn () => DB::table($table)->where('id', $id)->update(['poll_id' => $this->secondPoll->id]))
        ->toThrow(QueryException::class, $constraint);

    $this->assertDatabaseHas($table, ['id' => $id, 'poll_id' => $this->firstPoll->id]);
    $this->assertDatabaseHas('votes', $this->vote);
})->with([
    'participante' => ['poll_participants', 'votes_participant_poll_fk'],
    'candidato' => ['poll_candidates', 'votes_candidate_poll_fk'],
]);

test('MySQL conserva las eliminaciones en cascada y no afecta a otras votaciones', function (string $table) {
    $id = DB::table('votes')->insertGetId($this->vote);
    $otherVote = DB::table('votes')->insertGetId([
        'poll_id' => $this->secondPoll->id,
        'poll_participant_id' => $this->secondParticipant->id,
        'poll_candidate_id' => $this->secondCandidate->id,
        'position' => 1,
    ]);

    $target = match ($table) {
        'polls' => $this->firstPoll->id,
        'poll_participants' => $this->firstParticipant->id,
        'poll_candidates' => $this->firstCandidate->id,
    };

    DB::table($table)->where('id', $target)->delete();

    $this->assertDatabaseMissing('votes', ['id' => $id]);
    $this->assertDatabaseHas('votes', ['id' => $otherVote]);
})->with(['polls', 'poll_participants', 'poll_candidates']);
