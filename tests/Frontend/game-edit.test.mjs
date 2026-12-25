import assert from 'node:assert/strict';
import test from 'node:test';

import {
    gameEditNavigation,
    gameExpansionNotice,
    gameIdealPlayerNumbers,
    invalidIdealPlayerCounts,
} from '../../resources/js/lib/game-edit.ts';

await test('botones de jugadores ideales', () => {
    assert.equal(gameIdealPlayerNumbers(4, []).length, 8);
    assert.equal(gameIdealPlayerNumbers('12', [3]).length, 12);
    assert.equal(gameIdealPlayerNumbers(4, [10]).length, 10);
    assert.equal(gameIdealPlayerNumbers(99, []).length, 20);
    assert.equal(gameIdealPlayerNumbers('', []).length, 8);
});

await test('jugadores ideales fuera de rango', () => {
    assert.deepEqual(invalidIdealPlayerCounts(2, 4, [1, 2, 4, 5]), [1, 5]);
    // Sin un rango válido solo cuentan los límites de 1 a 20.
    assert.deepEqual(invalidIdealPlayerCounts(5, 2, [1, 21, 3]), [21]);
    assert.deepEqual(invalidIdealPlayerCounts('', '', [0, 2.5, 3]), [0, 2.5]);
});

await test('aviso de expansiones', () => {
    assert.equal(
        gameExpansionNotice(1),
        'Se conservará 1 expansión sin el juego base.',
    );
    assert.equal(
        gameExpansionNotice(3),
        'Se conservarán 3 expansiones sin el juego base.',
    );
});

await test('vuelta a la lista de juegos con sus filtros', () => {
    const nav = gameEditNavigation(
        '/games/7/edit?back=%2Fgames%3Fsearch%3Da',
        7,
        null,
        null,
    );

    assert.equal(nav.backHref, '/games?search=a');
    assert.equal(nav.listReturnQuery, '?back=%2Fgames%3Fsearch%3Da');
    assert.equal(nav.updateUrl, '/games/7?back=%2Fgames%3Fsearch%3Da');
});

await test('una vuelta ajena a la lista se ignora', () => {
    const nav = gameEditNavigation(
        '/games/7/edit?back=https%3A%2F%2Fevil.test',
        7,
        null,
        null,
    );

    assert.equal(nav.backHref, '/games');
});

await test('otros orígenes', () => {
    assert.deepEqual(gameEditNavigation('/games/7/edit', 7, '/polls/3', null), {
        backHref: '/polls/3',
        updateUrl: '/games/7?poll_return=%2Fpolls%2F3',
        listReturnQuery: '?back=%2Fgames',
    });
    assert.equal(
        gameEditNavigation('/games/7/edit', 7, null, 4).updateUrl,
        '/games/7?player_return=4',
    );
    assert.equal(
        gameEditNavigation('/games/7/edit', 7, null, 4).backHref,
        '/players/4',
    );
    assert.equal(
        gameEditNavigation('/games/7/edit?from=history', 7, null, null)
            .backHref,
        '/plays',
    );
    assert.equal(
        gameEditNavigation(
            '/games/7/edit?from=statistics&desde=ficha',
            7,
            null,
            null,
        ).backHref,
        '/games/7?from=statistics',
    );
});

await test('desde la ficha, cancelar y guardar vuelven a ella con su origen', () => {
    // Inicio → Últimas partidas → juego → Editar.
    assert.deepEqual(
        gameEditNavigation(
            '/games/7/edit?from=dashboard&desde=ficha',
            7,
            null,
            null,
        ),
        {
            backHref: '/games/7?from=dashboard',
            updateUrl: '/games/7?from=dashboard&desde=ficha',
            listReturnQuery: '?back=%2Fgames',
        },
    );
    // Desde la ficha abierta en un listado filtrado.
    const fromList = gameEditNavigation(
        '/games/7/edit?back=%2Fgames%3Fq%3Daz&desde=ficha',
        7,
        null,
        null,
    );
    assert.equal(fromList.backHref, '/games/7?back=%2Fgames%3Fq%3Daz');
    assert.equal(
        fromList.updateUrl,
        '/games/7?back=%2Fgames%3Fq%3Daz&desde=ficha',
    );
    // Desde la ficha abierta en un jugador.
    assert.equal(
        gameEditNavigation(
            '/games/7/edit?player_return=4&desde=ficha',
            7,
            null,
            4,
        ).updateUrl,
        '/games/7?player_return=4&desde=ficha',
    );
    // Editar directamente desde un listado: sin cambios.
    assert.deepEqual(
        gameEditNavigation('/games/7/edit?back=%2Fgames', 7, null, null),
        {
            backHref: '/games',
            updateUrl: '/games/7?back=%2Fgames',
            listReturnQuery: '?back=%2Fgames',
        },
    );
    // Un origen de Inicio sin venir de la ficha no se inventa.
    assert.equal(
        gameEditNavigation('/games/7/edit?from=dashboard', 7, null, null)
            .backHref,
        '/games',
    );
});
