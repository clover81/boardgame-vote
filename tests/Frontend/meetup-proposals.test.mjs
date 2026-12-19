import test from 'node:test';
import assert from 'node:assert/strict';
import {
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
