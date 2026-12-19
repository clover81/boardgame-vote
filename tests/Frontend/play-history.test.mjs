import test from 'node:test';
import assert from 'node:assert/strict';
import {
    filterPlayHistory,
    formatPlayDate,
    playHistoryGames,
    playHistoryPage,
    playHistoryPlayers,
    playSearchText,
} from '../../resources/js/lib/play-history.ts';
import { gameSearchTerms } from '../../resources/js/lib/search-text.ts';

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

const ana = { id: 1, name: 'Ana', is_winner: true };
const bea = { id: 2, name: 'Bea', is_winner: false };
const history = [
    {
        id: 3,
        played_at: '2026-03-01',
        team_result: null,
        notes: 'Revancha pendiente',
        poll: null,
        game: { id: 20, name: 'Wingspan', image_url: null },
        expansion: { id: 5, name: 'Wingspan: European Expansion' },
        players: [bea],
    },
    {
        id: 2,
        played_at: '2026-02-01',
        team_result: null,
        notes: null,
        poll: { id: 9, name: 'Quedada de febrero' },
        game: { id: 10, name: 'Azul', image_url: null },
        expansion: null,
        players: [ana, bea],
    },
    {
        id: 1,
        played_at: '2026-01-01',
        team_result: null,
        notes: null,
        poll: null,
        game: { id: 10, name: 'Azul', image_url: null },
        expansion: null,
        players: [ana],
    },
];
const searchText = new Map(
    history.map((play) => [play.id, playSearchText(play)]),
);
const filter = (options) =>
    filterPlayHistory(history, {
        terms: [],
        gameId: null,
        playerId: null,
        searchText,
        ...options,
    }).map((play) => play.id);

void test('los filtros salen sin repetir y ordenados por nombre', () => {
    assert.deepEqual(
        playHistoryGames(history).map((game) => game.name),
        ['Azul', 'Wingspan'],
    );
    assert.deepEqual(
        playHistoryPlayers(history).map((player) => player.name),
        ['Ana', 'Bea'],
    );
});

void test('el buscador mira juego, expansión, notas, votación y jugadores', () => {
    assert.deepEqual(filter({ terms: gameSearchTerms('european') }), [3]);
    assert.deepEqual(filter({ terms: gameSearchTerms('revancha') }), [3]);
    assert.deepEqual(filter({ terms: gameSearchTerms('febrero') }), [2]);
    assert.deepEqual(filter({ terms: gameSearchTerms('azul ana') }), [2, 1]);
});

void test('juego y jugador se combinan con la búsqueda', () => {
    assert.deepEqual(filter({ gameId: 10 }), [2, 1]);
    assert.deepEqual(filter({ gameId: 10, playerId: 2 }), [2]);
    assert.equal(
        filterPlayHistory(history, {
            terms: [],
            gameId: null,
            playerId: null,
            searchText,
        }),
        history,
    );
});

void test('la fecha de la partida no cambia de día por la zona horaria', () => {
    assert.equal(formatPlayDate('2026-01-01'), '1 de enero de 2026');
});
