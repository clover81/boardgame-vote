import test from 'node:test';
import assert from 'node:assert/strict';
import {
    pollOtherGames,
    playMeetupDate,
    preventSearchSubmit,
} from '../../resources/js/lib/play-form.ts';

void test('los juegos fuera de la votación excluyen a los candidatos', () => {
    const games = [{ id: 1 }, { id: 2 }, { id: 3 }];
    const candidates = [{ game: { id: 2 } }];

    assert.deepEqual(pollOtherGames(games, candidates), [{ id: 1 }, { id: 3 }]);
    assert.deepEqual(pollOtherGames(games, []), games);
    assert.deepEqual(
        pollOtherGames(
            games,
            games.map((game) => ({ game })),
        ),
        [],
    );
});

void test('Intro en el buscador no envía el formulario salvo al componer', () => {
    const keyEvent = (isComposing) => {
        const event = { isComposing, prevented: false };
        event.preventDefault = () => {
            event.prevented = true;
        };
        return event;
    };

    const enter = keyEvent(false);
    preventSearchSubmit(enter);
    assert.equal(enter.prevented, true);

    const composing = keyEvent(true);
    preventSearchSubmit(composing);
    assert.equal(composing.prevented, false);
});

await test('registrar partida muestra primero los últimos juegos jugados', async () => {
    const { recentFirst } = await import('../../resources/js/lib/play-form.ts');
    const games = [
        { id: 1, name: 'Azul', last_played_on: '2026-11-02' },
        { id: 2, name: 'Cascadia', last_played_on: null },
        { id: 3, name: 'Dixit', last_played_on: '2026-12-20' },
        { id: 4, name: 'Heat' },
    ];
    const { recent, rest } = recentFirst(games);
    assert.deepEqual(
        recent.map((game) => game.id),
        [3, 1],
    );
    assert.deepEqual(
        rest.map((game) => game.id),
        [2, 4],
    );
    assert.deepEqual(
        recentFirst(games, 1).recent.map((game) => game.id),
        [3],
    );
    assert.deepEqual(
        recentFirst(games, 1).rest.map((game) => game.id),
        [1, 2, 4],
    );
});

await test('cada juego dice cuándo se jugó por última vez', async () => {
    const { lastPlayedLabel } =
        await import('../../resources/js/lib/play-form.ts');
    assert.equal(
        lastPlayedLabel({ last_played_on: '2026-12-20', plays_count: 2 }),
        'Última: 20 dic · 2 partidas',
    );
    assert.equal(
        lastPlayedLabel({ last_played_on: '2026-05-03', plays_count: 1 }),
        'Última: 3 may · 1 partida',
    );
    assert.equal(
        lastPlayedLabel({ last_played_on: null, plays_count: 0 }),
        'Sin partidas',
    );
    assert.equal(lastPlayedLabel({}), null);
});

void test('la fecha de una sesión lleva el año solo si no es el actual', () => {
    assert.equal(playMeetupDate('2026-12-20', '2026-12-25'), '20 dic');
    assert.equal(playMeetupDate('2025-12-20', '2026-01-02'), '20 dic 2025');
    assert.equal(playMeetupDate('2027-01-04', '2026-12-25'), '4 ene 2027');
});
