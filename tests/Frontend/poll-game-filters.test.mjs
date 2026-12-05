import test from 'node:test';
import assert from 'node:assert/strict';
import {
    gameSearchTerms,
    matchesGameName,
} from '../../resources/js/lib/search-text.ts';

await test('La búsqueda de juegos admite tildes, apóstrofos y signos opcionales', () => {
    assert.equal(
        matchesGameName(
            'Tzolk’in: El calendario maya',
            gameSearchTerms('tzolkin'),
        ),
        true,
    );
    assert.equal(
        matchesGameName("Aeon's End", gameSearchTerms('Aeon’s')),
        true,
    );
    assert.equal(
        matchesGameName(
            'Clank!: Catacombs',
            gameSearchTerms('clank catacombs'),
        ),
        true,
    );
    assert.equal(
        matchesGameName('Alta tensión', gameSearchTerms('alta tension')),
        true,
    );
    assert.deepEqual(gameSearchTerms('!?'), []);
});

await test('La búsqueda de juegos admite números y exige todos los términos', () => {
    assert.equal(
        matchesGameName('7 Wonders Duel', gameSearchTerms('7 duel')),
        true,
    );
    assert.equal(
        matchesGameName('7 Wonders Duel', gameSearchTerms('7 architects')),
        false,
    );
});

await test('La búsqueda separa las cifras pegadas a letras', () => {
    assert.equal(
        matchesGameName('7 Wonders Duel', gameSearchTerms('7wonders')),
        true,
    );
    assert.equal(
        matchesGameName('Project 0', gameSearchTerms('project0')),
        true,
    );
    assert.equal(
        matchesGameName('Project0', gameSearchTerms('project 0')),
        true,
    );
});
