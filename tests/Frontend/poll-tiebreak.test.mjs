import test from 'node:test';
import assert from 'node:assert/strict';
import {
    drawFinalists,
    getSecondPreferenceTieBreak,
    pollScoringExplanation,
} from '../../resources/js/lib/poll-tiebreak.ts';

const result = (points, first_votes, second_votes, is_winner = false) => ({
    points,
    first_votes,
    second_votes,
    is_winner,
});

void test('Regla 2: las 2.ª opciones deciden cualquier empate a puntos', () => {
    const results = [result(8, 0, 4, true), result(8, 2, 1)];

    assert.deepEqual(getSecondPreferenceTieBreak(results, 2), {
        winnerSecondVotes: 4,
        nextBestSecondVotes: 1,
    });
});

void test('Regla 1: con más 1.ª opciones no se atribuye a las 2.ª', () => {
    const results = [result(8, 2, 1, true), result(8, 0, 4)];

    assert.equal(getSecondPreferenceTieBreak(results, 1), null);
});

void test('Regla 1: con empate también en 1.ª opciones deciden las 2.ª', () => {
    const results = [result(5, 2, 1, true), result(5, 2, 0)];

    assert.deepEqual(getSecondPreferenceTieBreak(results, 1), {
        winnerSecondVotes: 1,
        nextBestSecondVotes: 0,
    });
});

const scoringPoll = (overrides = {}) => ({
    required_vote_count: 3,
    single_choice: false,
    ranking_slots: 3,
    scoring_version: 2,
    ...overrides,
});

void test('la explicación del desempate sigue la regla de la votación', () => {
    assert.equal(
        pollScoringExplanation(scoringPoll()),
        'Primera opción: 3 puntos. Segunda: 2. Tercera: 1. En caso de empate, se priorizan las segundas opciones y después las primeras.',
    );
    assert.equal(
        pollScoringExplanation(scoringPoll({ scoring_version: 1 })),
        'Primera opción: 3 puntos. Segunda: 2. Tercera: 1. En caso de empate, se priorizan las primeras opciones y después las segundas.',
    );
    assert.equal(
        pollScoringExplanation(
            scoringPoll({ required_vote_count: 2, ranking_slots: 2 }),
        ),
        'Primera opción: 2 puntos. Segunda opción: 1 punto. En caso de empate, se priorizan las segundas opciones y después las primeras.',
    );
    assert.equal(
        pollScoringExplanation(
            scoringPoll({ required_vote_count: 1, ranking_slots: 1 }),
        ),
        'Un voto por persona.',
    );
});

void test('el sorteo solo anuncia los finalistas del segundo empate', () => {
    const rows = [
        { game: { id: 1, name: 'Azul' }, is_top_tie: true },
        { game: { id: 2, name: 'Heat' }, is_top_tie: true },
        { game: { id: 3, name: 'Dune' }, is_top_tie: true },
        { game: { id: 4, name: 'Otro' }, is_top_tie: false },
    ];

    assert.equal(drawFinalists(rows, [3, 1, 4]), 'Azul · Dune');
    assert.equal(drawFinalists(rows), '');
});
