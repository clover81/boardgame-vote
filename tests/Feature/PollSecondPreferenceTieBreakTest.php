<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Poll;
use App\Models\User;
use App\Support\PollDecision;
use Illuminate\Support\Str;

test('desempata a puntos según la regla de cada votación en resultados publicos privados y registro', function (
    int $version,
    array $first,
    array $second,
    string $winner,
    int $winnerIndex,
) {
    $this->withoutVite();

    $owner = User::factory()->create();

    $collection = GameCollection::create([
        'created_by' => $owner->id,
        'name' => 'Colección de prueba',
        'is_default' => true,
    ]);

    $poll = Poll::create([
        'created_by' => $owner->id,
        'name' => 'Desempate real',
        'token' => 'SECONDCHOICETIE',
        'status' => 'closed',
        'ranking_slots' => 3,
        'single_choice' => false,
        'scoring_version' => $version,
    ]);

    $names = [
        'Coloma',
        'Rococo: Deluxe Edition',
        'Power Grid',
        'Watson & Holmes',
        'Extra A',
        'Extra B',
    ];

    $games = collect($names)->map(fn ($name) => Game::create([
        'name' => $name,
        'min_players' => 1,
        'max_players' => 6,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]));

    $collection->games()->attach($games->pluck('id')->all());

    $candidates = $games->map(
        fn ($game) => $poll->candidates()->create([
            'game_id' => $game->id,
        ])
    );

    // Primera, segunda y tercera opción de cinco votantes.
    $ballots = [
        [0, 2, 1],
        [0, 2, 1],
        [1, 2, 3],
        [1, 2, 4],
        [3, 0, 5],
    ];

    foreach ($ballots as $index => $choices) {
        $participant = $poll->participants()->create([
            'display_name' => 'Votante '.($index + 1),
        ]);

        foreach ($choices as $position => $gameIndex) {
            $participant->votes()->create([
                'poll_id' => $poll->id,
                'poll_candidate_id' => $candidates[$gameIndex]->id,
                'position' => $position + 1,
            ]);
        }
    }

    $participant = $poll->participants()->firstOrFail();

    $public = $this->get(route('vote.participant.show', [
        'token' => $poll->token,
        'voteToken' => $participant->vote_token,
    ]))->assertOk();

    $results = $public->inertiaProps('results');

    expect(array_column($results, 'points'))
        ->toBe([8, 8, 8, 4, 1, 1])
        ->and(array_column($results, 'first_votes'))
        ->toBe($first)
        ->and(array_column($results, 'second_votes'))
        ->toBe($second)
        ->and(array_column($results, 'rank'))
        ->toBe([1, 2, 3, 4, 5, 5])
        ->and(array_column($results, 'is_winner'))
        ->toBe([true, false, false, false, false, false]);

    expect($results[0]['game']['name'])->toBe($winner);
    $this->get(route('vote.participant.show', ['token' => $poll->token, 'voteToken' => $participant->vote_token]))
        ->assertInertia(fn ($page) => $page->where('poll.scoring_version', $version));

    $this->actingAs($owner)
        ->get(route('polls.show', $poll))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('poll.has_clear_winner', true)
            ->where('poll.scoring_version', $version)
            ->where('results', $results)
        );

    $this->get(route('plays.create-from-poll', $poll))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('poll.has_clear_winner', true)
            ->where('defaults.game_ids', [$games[$winnerIndex]->id])
        );
})->with([
    // Regla actual: empate a 8 puntos, gana el de más 2.ª opciones aunque
    // nadie lo pusiera primero; después, Coloma (1) antes que Rococo (0).
    'regla 2: más segundas' => [2, [0, 2, 2, 1, 0, 0], [4, 1, 0, 0, 0, 0], 'Power Grid', 2],
    // Votaciones cerradas antes del cambio: conservan el ganador anunciado.
    'regla 1: más primeras' => [1, [2, 2, 0, 1, 0, 0], [1, 0, 4, 0, 0, 0], 'Coloma', 0],
]);

test('las votaciones cerradas antes del cambio conservan la regla con la que se anunciaron', function () {
    $owner = User::factory()->create();
    $make = fn (string $status) => Poll::create([
        'created_by' => $owner->id,
        'name' => $status,
        'token' => Str::upper(Str::random(12)),
        'status' => $status,
    ]);
    $polls = collect(['closed', 'open', 'draft'])->mapWithKeys(fn ($status) => [$status => $make($status)]);

    $migration = require database_path('migrations/2026_12_14_180000_add_scoring_version_to_polls_table.php');
    // Solo la parte de datos: cambiar el esquema dentro de la prueba
    // rompería su transacción en MySQL.
    $migration->keepAnnouncedResults();

    expect($polls->map(fn (Poll $poll) => $poll->fresh()->scoring_version)->all())
        ->toBe(['closed' => 1, 'open' => 2, 'draft' => 2])
        ->and($make('draft')->scoring_version)->toBe(Poll::SCORING_VERSION);
});

test('sin la regla cargada no se calcula el ganador a ciegas', function () {
    $poll = Poll::create([
        'created_by' => User::factory()->create()->id,
        'name' => 'Parcial',
        'token' => 'PARTIALRULE',
        'status' => 'closed',
    ]);

    expect(fn () => PollDecision::outcome(Poll::query()->select(['id', 'status', 'tie_break_for_poll_id'])->findOrFail($poll->id)))
        ->toThrow(LogicException::class, 'Falta scoring_version');
});
