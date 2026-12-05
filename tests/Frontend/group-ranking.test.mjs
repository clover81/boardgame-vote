import test from 'node:test';
import assert from 'node:assert/strict';
import { rankGroupItems } from '../../resources/js/lib/group-ranking.ts';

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
