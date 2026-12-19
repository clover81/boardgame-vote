import test from 'node:test';
import assert from 'node:assert/strict';
import {
    pollOtherGames,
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
