import assert from 'node:assert/strict';
import test from 'node:test';
import {
    carriedPlayResult,
    hasPlayResult,
} from '../../resources/js/lib/play-results.ts';

void test('Un resultado vacío no se ofrece al cambiar de juego', () => {
    assert.equal(hasPlayResult({ winners: [], teamResult: null }), false);
    assert.equal(hasPlayResult({ winners: [3], teamResult: null }), true);
    assert.equal(hasPlayResult({ winners: [], teamResult: 'lost' }), true);
});

void test('Se conservan los ganadores que siguen jugando', () => {
    assert.deepEqual(
        carriedPlayResult({ winners: [1, 2], teamResult: null }, false, [2, 3]),
        { winners: [2], teamResult: null },
    );
    // Ningún ganador sigue en la partida: nada que conservar.
    assert.equal(
        carriedPlayResult({ winners: [1], teamResult: null }, false, [2, 3]),
        null,
    );
});

void test('Ganadores y equipo no se mezclan entre juegos de distinto tipo', () => {
    // De competitivo a cooperativo: los ganadores no sirven.
    assert.equal(
        carriedPlayResult({ winners: [1], teamResult: null }, true, [1]),
        null,
    );
    // De cooperativo a competitivo: el resultado del equipo tampoco.
    assert.equal(
        carriedPlayResult({ winners: [], teamResult: 'won' }, false, [1]),
        null,
    );
    // Entre cooperativos sí.
    assert.deepEqual(
        carriedPlayResult({ winners: [], teamResult: 'won' }, true, [1]),
        { winners: [], teamResult: 'won' },
    );
});
