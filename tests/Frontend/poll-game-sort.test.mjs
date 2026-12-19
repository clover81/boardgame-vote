import test from 'node:test';
import assert from 'node:assert/strict';
import {
    pollGroupRecommendationText,
    sortPollCreateGames,
} from '../../resources/js/lib/poll-game-sort.ts';

const games = [
    { id: 1, name: 'Root', total_plays: 3, last_played_at: '2026-10-01' },
    { id: 2, name: 'Azul', total_plays: 0, last_played_at: null },
    { id: 3, name: 'Ébano', total_plays: 5, last_played_at: '2026-06-01' },
    { id: 4, name: 'Cascadia', total_plays: 0, last_played_at: null },
];
const names = (list) => list.map((game) => game.name);
const none = new Map();

await test('Ordena por nombre con las reglas del español', () => {
    assert.deepEqual(names(sortPollCreateGames(games, 'name', none)), [
        'Azul',
        'Cascadia',
        'Ébano',
        'Root',
    ]);
});

await test('Nunca jugados primero y, dentro de cada grupo, por nombre', () => {
    assert.deepEqual(names(sortPollCreateGames(games, 'never_first', none)), [
        'Azul',
        'Cascadia',
        'Ébano',
        'Root',
    ]);
});

await test('Los que hace más tiempo que no salen van primero', () => {
    assert.deepEqual(
        names(sortPollCreateGames(games, 'longest_unplayed', none)),
        ['Azul', 'Cascadia', 'Ébano', 'Root'],
    );
});

await test('Más y menos jugados', () => {
    assert.deepEqual(names(sortPollCreateGames(games, 'most_played', none)), [
        'Ébano',
        'Root',
        'Azul',
        'Cascadia',
    ]);
    assert.deepEqual(names(sortPollCreateGames(games, 'least_played', none)), [
        'Azul',
        'Cascadia',
        'Root',
        'Ébano',
    ]);
});

await test('La sugerencia del grupo deja al final los juegos sin puesto', () => {
    const ranks = new Map([
        [1, { rank: 2 }],
        [3, { rank: 1 }],
    ]);

    assert.deepEqual(
        names(sortPollCreateGames(games, 'group_history', ranks)),
        ['Ébano', 'Root', 'Azul', 'Cascadia'],
    );
});

await test('No cambia la lista original', () => {
    const copy = [...games];
    sortPollCreateGames(games, 'name', none);
    assert.deepEqual(games, copy);
});

await test('Explica cuánto ha jugado el grupo cada juego', () => {
    const base = {
        game_id: 1,
        rank: 1,
        selected_players: 4,
        total_plays: 0,
        last_group_played_at: null,
        last_selected_played_at: null,
    };

    assert.equal(pollGroupRecommendationText(undefined), '');
    assert.equal(
        pollGroupRecommendationText({
            ...base,
            familiar_players: 0,
            group_plays: 0,
        }),
        'Sin partidas registradas con estos jugadores.',
    );
    assert.equal(
        pollGroupRecommendationText({
            ...base,
            familiar_players: 1,
            group_plays: 0,
        }),
        'Lo ha jugado 1 de 4. El grupo aún no lo ha jugado junto.',
    );
    assert.equal(
        pollGroupRecommendationText({
            ...base,
            familiar_players: 3,
            group_plays: 0,
        }),
        'Lo han jugado 3 de 4. El grupo aún no lo ha jugado junto.',
    );
    assert.equal(
        pollGroupRecommendationText({
            ...base,
            familiar_players: 4,
            group_plays: 1,
        }),
        'Este grupo lo ha jugado 1 vez.',
    );
    assert.equal(
        pollGroupRecommendationText({
            ...base,
            familiar_players: 4,
            group_plays: 5,
        }),
        'Este grupo lo ha jugado 5 veces.',
    );
});
