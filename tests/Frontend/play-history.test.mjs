import test from 'node:test';
import assert from 'node:assert/strict';
import { playHistoryPage } from '../../resources/js/lib/play-history.ts';

const plays = Array.from({ length: 41 }, (_, index) => ({ id: index + 1 }));

void test('cada partida aparece una sola vez en el orden elegido', () => {
    const reversed = [...plays].reverse();
    const pages = [1, 2, 3].map((page) => playHistoryPage(reversed, page));
    assert.deepEqual(
        pages.map(({ first, last }) => [first, last]),
        [
            [1, 20],
            [21, 40],
            [41, 41],
        ],
    );
    assert.deepEqual(
        pages.flatMap((page) => page.items),
        reversed,
    );
});

void test('una edición puede mover la partida a otra página', () => {
    assert.equal(playHistoryPage(plays, 1, 41).page, 3);
    assert.equal(playHistoryPage([...plays].reverse(), 3, 41).page, 1);
});

void test('borrar la última partida ajusta la página', () => {
    const result = playHistoryPage(plays.slice(0, 40), 3, 41);
    assert.equal(result.page, 2);
    assert.equal(result.items.at(-1).id, 40);
});

void test('la página se calcula sobre los resultados filtrados', () => {
    const filtered = plays.filter(({ id }) => id % 2 === 1);
    assert.equal(playHistoryPage(filtered, 3, 41).page, 2);
    assert.equal(playHistoryPage(filtered, 2, 4).page, 2);
    assert.deepEqual(playHistoryPage(filtered, 2).items, [{ id: 41 }]);
});

void test('un historial vacío o una página inválida no dejan huecos', () => {
    assert.deepEqual(playHistoryPage([], 9), {
        page: 1,
        pages: 1,
        first: 0,
        last: 0,
        items: [],
    });
    for (const value of [-1, 0, '2', null, 2.5, Infinity]) {
        assert.equal(playHistoryPage(plays, value).page, 1);
    }
});
