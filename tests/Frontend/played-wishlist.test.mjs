import test from 'node:test';
import assert from 'node:assert/strict';
import {
    parseKeptIds,
    PLAYED_KEPT_LIMIT,
    playedGamesToOffer,
    rememberKept,
} from '../../resources/js/lib/played-wishlist.ts';

const game = (id, name) => ({ game: { id, name, image_url: null } });

await test('solo ofrece juegos jugados, guardados y no mantenidos, sin repetir', () => {
    const plays = [
        game(1, 'Azul'),
        game(2, 'Cascadia'),
        game(1, 'Azul'),
        game(3, 'Root'),
    ];
    const saved = new Set([1, 2, 3]);
    const names = (offer) => offer.map((g) => g.name);

    // Root se jugó, pero no por quien mira: no está en playedIds.
    assert.deepEqual(
        names(playedGamesToOffer(plays, [1, 2], (id) => saved.has(id), [])),
        ['Azul', 'Cascadia'],
    );
    // Si ya no está en la lista, no se pregunta.
    saved.delete(2);
    assert.deepEqual(
        names(playedGamesToOffer(plays, [1, 2], (id) => saved.has(id), [])),
        ['Azul'],
    );
    // «Mantener» no vuelve a preguntar por ese juego.
    assert.deepEqual(
        playedGamesToOffer(plays, [1, 2], (id) => saved.has(id), [1]),
        [],
    );
});

await test('lo mantenido se lee con tolerancia y se limita', () => {
    assert.deepEqual(parseKeptIds(null), []);
    assert.deepEqual(parseKeptIds('no es json'), []);
    assert.deepEqual(parseKeptIds('{"a":1}'), []);
    assert.deepEqual(parseKeptIds('[3, "4", -1, 2.5, 7]'), [3, 7]);

    assert.deepEqual(rememberKept([1, 2], 1), [2, 1]);
    const full = Array.from({ length: PLAYED_KEPT_LIMIT }, (_, i) => i + 1);
    const next = rememberKept(full, 999);
    assert.equal(next.length, PLAYED_KEPT_LIMIT);
    assert.equal(next[0], 2);
    assert.equal(next.at(-1), 999);
});
