import assert from 'node:assert/strict';
import test from 'node:test';

import {
    catalogGameModeIcons,
    catalogGameModeText,
    catalogReturnUrl,
    expansionCountLabel,
    formatCatalogComplexity,
    formatCatalogPlayers,
} from '../../resources/js/lib/catalog-game.ts';
import {
    externalUrl,
    tutorialUrl,
} from '../../resources/js/lib/external-links.ts';

void test('la modalidad usa la lista nueva, la antigua o el número de jugadores', () => {
    assert.equal(
        catalogGameModeText({
            game_modes: ['competitive', 'solo'],
            game_mode: null,
            max_players: 4,
        }),
        'Competitivo · Solitario',
    );
    assert.equal(
        catalogGameModeText({
            game_modes: [],
            game_mode: 'cooperative',
            max_players: 4,
        }),
        'Cooperativo',
    );
    assert.equal(
        catalogGameModeText({
            game_modes: [],
            game_mode: null,
            max_players: 1,
        }),
        'Solitario',
    );
    assert.equal(
        catalogGameModeText({
            game_modes: [],
            game_mode: null,
            max_players: 4,
        }),
        'Sin clasificar',
    );
    assert.equal(
        catalogGameModeText({
            game_modes: ['raro'],
            game_mode: null,
            max_players: 4,
        }),
        'raro',
    );
    assert.deepEqual(
        catalogGameModeIcons({ game_modes: [], game_mode: 'solo' }),
        ['solo'],
    );
});

void test('jugadores y dificultad muestran «Sin datos» si faltan', () => {
    assert.equal(
        formatCatalogPlayers({ min_players: null, max_players: 4 }),
        'Sin datos',
    );
    assert.equal(formatCatalogPlayers({ min_players: 2, max_players: 2 }), '2');
    assert.equal(
        formatCatalogPlayers({ min_players: 1, max_players: 4 }),
        '1–4',
    );
    assert.equal(formatCatalogComplexity(null), 'Sin datos');
    assert.equal(formatCatalogComplexity('2.5'), '2,50 / 5');
    assert.equal(expansionCountLabel(1), '1 expansión');
    assert.equal(expansionCountLabel(3), '3 expansiones');
});

void test('volver al catálogo conserva solo la vista filtrada', () => {
    assert.equal(
        catalogReturnUrl(undefined, 'tok', '/catalog/tok/games/1'),
        '/catalog/tok',
    );
    assert.equal(
        catalogReturnUrl(
            undefined,
            'tok',
            '/catalog/tok/games/1?view=filtered&q=azul',
        ),
        '/catalog/tok?view=filtered&q=azul',
    );
    assert.equal(
        catalogReturnUrl('/friends/collections/3', 'tok', '/x?q=a'),
        '/friends/collections/3',
    );
});

void test('solo se admiten enlaces web y el tutorial cae en una búsqueda', () => {
    assert.equal(externalUrl('javascript:alert(1)'), undefined);
    assert.equal(externalUrl('https://example.com/a'), 'https://example.com/a');
    assert.equal(
        tutorialUrl({ name: 'Azul', youtube_url: 'https://youtu.be/x' }),
        'https://youtu.be/x',
    );
    assert.match(
        tutorialUrl({ name: 'Azul', youtube_url: null }),
        /search_query=tutorial/,
    );
});
