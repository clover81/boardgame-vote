import test from 'node:test';
import assert from 'node:assert/strict';
import {
    formatWinRate,
    rankGroupItems,
    rankSortedItems,
    winRatio,
} from '../../resources/js/lib/group-ranking.ts';

const item = (id, name, value) => ({ id, name, value });
const rank = (items) => rankGroupItems(items, (entry) => entry.value);

void test('Los empates comparten puesto y dejan el salto correspondiente', () => {
    const items = [
        item(1, 'Miki', 5),
        item(2, 'Alejandro', 5),
        item(3, 'Alejo', 4),
    ];
    const ranked = rank(items);
    assert.deepEqual(
        ranked.map((x) => x.name),
        ['Alejandro', 'Miki', 'Alejo'],
    );
    assert.deepEqual(
        ranked.map((x) => x.position),
        [1, 1, 3],
    );
    assert.equal(items[0].name, 'Miki');
});

void test('Todos los juegos con una partida comparten la primera posición', () => {
    assert.deepEqual(
        rank([
            item(1, 'Coloma', 1),
            item(2, 'Eternal Decks', 1),
            item(3, 'Kitchen Rush', 1),
        ]).map((x) => x.position),
        [1, 1, 1],
    );
});

void test('Un porcentaje desconocido no equivale a cero ni recibe posición', () => {
    const ranked = rank([
        item(1, 'Sin datos', null),
        item(2, 'Cero', 0),
        item(3, 'Cien', 100),
        item(4, 'Otra sin datos', null),
    ]);
    assert.deepEqual(
        ranked.map((x) => x.value),
        [100, 0, null, null],
    );
    assert.deepEqual(
        ranked.map((x) => x.position),
        [1, 2, null, null],
    );
});

void test('Lista vacía y jugadores sin resultados', () => {
    assert.deepEqual(rank([]), []);
    assert.equal(rank([item(1, 'Miki', null)])[0].position, null);
});

void test('el % de victorias ordena con el valor exacto, no con el redondeado', () => {
    const players = [
        { id: 1, name: 'Ana', wins: 2, known_results: 3 },
        { id: 2, name: 'José', wins: 33, known_results: 49 },
        { id: 3, name: 'Miki', wins: 4, known_results: 6 },
    ];

    const ranked = rankGroupItems(players, winRatio);

    assert.deepEqual(
        ranked.map((player) => [player.name, player.position]),
        [
            ['José', 1],
            // 2 de 3 y 4 de 6 sí empatan de verdad.
            ['Ana', 2],
            ['Miki', 2],
        ],
    );
    assert.equal(formatWinRate(players[0]), '66,7');
    assert.equal(formatWinRate(players[1]), '67,3');
    assert.equal(formatWinRate({ wins: 1, known_results: 2 }), '50');
    assert.equal(formatWinRate({ wins: 0, known_results: 0 }), null);
});

void test('el orden por fecha conserva los empates', () => {
    const games = [
        item(9, 'Zombicide', 5),
        item(3, 'Azul', 5),
        item(2, 'Heat avanzado', 2),
    ];
    const ranked = rankSortedItems(games, (game) => game.value);
    assert.deepEqual(
        ranked.map((game) => [game.name, game.position]),
        [
            ['Zombicide', 1],
            ['Azul', 1],
            ['Heat avanzado', 3],
        ],
    );
});

void test('201 victorias en 400 partidas redondean al 50,3 %', () => {
    assert.equal(formatWinRate({ wins: 201, known_results: 400 }), '50,3');
});
