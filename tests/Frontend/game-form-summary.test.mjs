import test from 'node:test';
import assert from 'node:assert/strict';
import { gameDetailsSummary } from '../../resources/js/lib/game-form-summary.ts';

const empty = {
    min_players: null,
    max_players: null,
    min_playtime: null,
    max_playtime: null,
    complexity: null,
    game_modes: [],
    image_url: '',
};

void test('sin datos, el resumen dice qué hay dentro', () => {
    assert.equal(
        gameDetailsSummary(empty),
        'Jugadores, duración, dificultad, portada y enlaces',
    );
});

void test('el resumen junta lo rellenado', () => {
    assert.equal(
        gameDetailsSummary({
            min_players: 2,
            max_players: 4,
            min_playtime: 45,
            max_playtime: 45,
            complexity: 2.82,
            game_modes: ['competitive'],
            image_url: 'https://example.test/a.jpg',
        }),
        '2–4 jugadores · 45 min · Dificultad 2,82 · Competitivo · Con portada',
    );
});

void test('un solo jugador va en singular y un rango parcial se muestra', () => {
    assert.equal(
        gameDetailsSummary({
            ...empty,
            min_players: 1,
            max_players: 1,
            max_playtime: 30,
        }),
        '1 jugador · 30 min',
    );
});
