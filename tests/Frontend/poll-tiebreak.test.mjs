import test from 'node:test';
import assert from 'node:assert/strict';
import { getSecondPreferenceTieBreak } from '../../resources/js/lib/poll-tiebreak.ts';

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
