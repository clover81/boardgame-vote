import test from 'node:test';
import assert from 'node:assert/strict';
import {
    fitsPlayerCount,
    proposalLabel,
    wishlistToPropose,
} from '../../resources/js/lib/meetup-proposals.ts';

await test('el número de propuestas sigue al borrador sin contar dos veces a quien mira', () => {
    const label = (total, savedByMe, selectedByMe) =>
        proposalLabel({ total, savedByMe, selectedByMe });

    assert.equal(label(0, false, false), null);
    assert.equal(label(1, false, false), '1 lo propone');
    assert.equal(label(3, false, false), '3 lo proponen');
    // Marcado sin guardar.
    assert.equal(label(0, false, true), 'Lo propones tú');
    assert.equal(label(2, false, true), 'Tú y 2 más');
    // Guardado: el servidor ya lo cuenta.
    assert.equal(label(1, true, true), 'Lo propones tú');
    assert.equal(label(3, true, true), 'Tú y 2 más');
    // Guardado pero desmarcado en el borrador.
    assert.equal(label(1, true, false), null);
    assert.equal(label(3, true, false), '2 lo proponen');
    // Datos desfasados nunca dan negativos.
    assert.equal(label(0, true, false), null);
});

await test('«Proponer mis Me apetece» añade solo los guardados que faltan', () => {
    const saved = new Set([1, 2, 4]);
    assert.deepEqual(
        wishlistToPropose([1, 2, 3, 4, 2], (id) => saved.has(id), [2]),
        [1, 4],
    );
    assert.deepEqual(
        wishlistToPropose([1, 2], (id) => saved.has(id), [1, 2]),
        [],
    );
});

await test('el filtro de jugadores de las propuestas respeta mínimo, máximo e ideales', () => {
    const game = { min_players: 2, max_players: 5, ideal_player_counts: [4] };

    // Sin número (0), cualquier juego vale; también los que no lo indican.
    assert.equal(fitsPlayerCount(game, 0, true), true);
    assert.equal(
        fitsPlayerCount(
            { min_players: null, max_players: null, ideal_player_counts: [] },
            0,
            false,
        ),
        true,
    );
    assert.equal(
        fitsPlayerCount(
            { min_players: null, max_players: 4, ideal_player_counts: [] },
            3,
            false,
        ),
        false,
    );
    assert.equal(fitsPlayerCount(game, 1, false), false);
    assert.equal(fitsPlayerCount(game, 2, false), true);
    assert.equal(fitsPlayerCount(game, 5, false), true);
    assert.equal(fitsPlayerCount(game, 6, false), false);
    assert.equal(fitsPlayerCount(game, 3, true), false);
    assert.equal(fitsPlayerCount(game, 4, true), true);
});
