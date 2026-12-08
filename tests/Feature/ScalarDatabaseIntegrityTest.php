<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Restricciones CHECK específicas de MySQL.');
    }

    $owner = User::factory()->create();
    $game = Game::create(['name' => 'Juego de prueba', 'min_players' => 1, 'max_players' => 4]);
    $collection = GameCollection::create(['created_by' => $owner->id, 'name' => 'Colección']);
    $meetup = Meetup::create([
        'created_by' => $owner->id,
        'name' => 'Quedada',
        'starts_on' => '2026-12-20',
        'has_second_game' => true,
    ]);
    $invitation = $meetup->invitations()->create(['display_name' => 'Ana']);
    $poll = Poll::create([
        'created_by' => $owner->id,
        'name' => 'Votación',
        'token' => 'SCALAR-CHECKS',
        'status' => 'draft',
        'ranking_slots' => 2,
    ]);
    $participant = $poll->participants()->create(['display_name' => 'Ana']);
    $candidate = $poll->candidates()->create(['game_id' => $game->id]);
    $vote = $participant->votes()->create([
        'poll_id' => $poll->id,
        'poll_candidate_id' => $candidate->id,
        'position' => 1,
    ]);
    $play = Play::create([
        'created_by' => $owner->id,
        'game_id' => $game->id,
        'played_at' => '2026-12-08',
    ]);
    $suggestion = ['meetup_invitation_id' => $invitation->id, 'game_id' => $game->id, 'meetup_slot' => 1];
    DB::table('meetup_game_suggestions')->insert($suggestion);

    $this->keys = [
        'votes' => ['id' => $vote->id],
        'polls' => ['id' => $poll->id],
        'plays' => ['id' => $play->id],
        'game_collections' => ['id' => $collection->id],
        'meetups' => ['id' => $meetup->id],
        'meetup_game_suggestions' => $suggestion,
    ];
    $this->voteAttributes = [
        'poll_id' => $poll->id,
        'poll_participant_id' => $poll->participants()->create(['display_name' => 'Luis'])->id,
        'poll_candidate_id' => $candidate->id,
        'position' => 4,
    ];
});

test('MySQL rechaza modificaciones fuera del dominio y conserva el dato anterior', function (string $table, string $column, int|string $invalid, string $constraint) {
    $row = DB::table($table)->where($this->keys[$table]);
    $before = $row->value($column);

    try {
        $row->update([$column => $invalid]);
        $this->fail('MySQL ha aceptado un valor inválido.');
    } catch (QueryException $e) {
        expect((int) ($e->errorInfo[1] ?? 0))->toBe(3819)
            ->and($e->getMessage())->toContain($constraint);
    }

    expect($row->value($column))->toBe($before);
})->with([
    'posición cero' => ['votes', 'position', 0, 'votes_position_check'],
    'cuarta preferencia' => ['votes', 'position', 4, 'votes_position_check'],
    'cero preferencias' => ['polls', 'ranking_slots', 0, 'polls_ranking_slots_check'],
    'cuatro preferencias' => ['polls', 'ranking_slots', 4, 'polls_ranking_slots_check'],
    'resultado desconocido' => ['plays', 'team_result', 'draw', 'plays_team_result_check'],
    'estado BGG desconocido' => ['game_collections', 'bgg_sync_status', 'unknown', 'collections_bgg_status_check'],
    'estado de quedada desconocido' => ['meetups', 'status', 'unknown', 'meetups_status_check'],
    'sesión cero' => ['meetup_game_suggestions', 'meetup_slot', 0, 'suggestions_slot_check'],
    'tercera sesión' => ['meetup_game_suggestions', 'meetup_slot', 3, 'suggestions_slot_check'],
]);

test('MySQL rechaza una cuarta preferencia también al insertar directamente', function () {
    try {
        DB::table('votes')->insert($this->voteAttributes);
        $this->fail('MySQL ha aceptado una cuarta preferencia.');
    } catch (QueryException $e) {
        expect((int) ($e->errorInfo[1] ?? 0))->toBe(3819)
            ->and($e->getMessage())->toContain('votes_position_check');
    }

    $this->assertDatabaseCount('votes', 1);
});

test('MySQL permite los valores válidos y los nulos históricos', function () {
    $valid = [
        'votes' => ['position', [1, 2, 3]],
        'polls' => ['ranking_slots', [1, 2, 3, null]],
        'plays' => ['team_result', ['won', 'lost', null]],
        'game_collections' => ['bgg_sync_status', ['pending', 'running', 'completed', 'failed', 'idle']],
        'meetups' => ['status', ['open', 'closed', 'cancelled', 'draft']],
        'meetup_game_suggestions' => ['meetup_slot', [2]],
    ];

    foreach ($valid as $table => [$column, $values]) {
        $keys = $this->keys[$table];

        foreach ($values as $value) {
            DB::table($table)->where($keys)->update([$column => $value]);
            $this->assertDatabaseHas($table, array_replace($keys, [$column => $value]));
        }
    }
});
