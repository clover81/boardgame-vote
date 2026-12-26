import test from 'node:test';
import assert from 'node:assert/strict';
import { effectScope, nextTick, ref } from 'vue';
import { usePlayResultCarry } from '../../resources/js/composables/usePlayResultCarry.ts';

const names = { 1: 'Azul', 2: 'Cascadia', 3: 'Pandemic' };

const setup = ({ original, cooperative = [] } = {}) => {
    const gameId = ref(original?.gameId ?? null);
    const winners = ref(original ? [...original.result.winners] : []);
    const teamResult = ref(original?.result.teamResult ?? null);
    const scope = effectScope();
    const carry = scope.run(() =>
        usePlayResultCarry({
            gameId: () => gameId.value,
            gameName: (id) => names[id] ?? null,
            usesTeamResult: () => cooperative.includes(gameId.value),
            participantIds: () => [10, 11],
            read: () => ({
                winners: winners.value,
                teamResult: teamResult.value,
            }),
            write: (result) => {
                winners.value = result.winners;
                teamResult.value = result.teamResult;
            },
            original,
        }),
    );

    return { gameId, winners, teamResult, carry, scope };
};

await test('Cambiar de juego quita el ganador y lo ofrece para conservarlo', async () => {
    const { gameId, winners, carry } = setup();
    gameId.value = 1;
    await nextTick();
    winners.value = [10];
    gameId.value = 2;
    await nextTick();

    assert.deepEqual(winners.value, []);
    assert.equal(carry.offer.value.gameName, 'Azul');
    carry.keep();
    assert.deepEqual(winners.value, [10]);
});

await test('Sin juego elegido no se ofrece ni se conserva, y no se arrastra al elegir otro', async () => {
    const { gameId, winners, carry } = setup();
    gameId.value = 1;
    await nextTick();
    winners.value = [10];
    gameId.value = null;
    await nextTick();

    assert.deepEqual(winners.value, []);
    assert.equal(carry.offer.value, null);
    carry.keep();
    assert.deepEqual(winners.value, []);

    gameId.value = 2;
    await nextTick();
    assert.deepEqual(winners.value, []);
    assert.equal(carry.offer.value.gameName, 'Azul');
});

await test('Un resultado nuevo hace caducar la oferta, aunque luego se borre', async () => {
    const { gameId, winners, carry } = setup();
    gameId.value = 1;
    await nextTick();
    winners.value = [10];
    gameId.value = 2;
    await nextTick();
    assert.ok(carry.offer.value);

    winners.value = [11];
    await nextTick();
    winners.value = [];
    await nextTick();
    assert.equal(carry.offer.value, null);
});

await test('Un ganador marcado antes de elegir el primer juego se mantiene', async () => {
    const { gameId, winners, carry } = setup();
    winners.value = [10];
    gameId.value = 1;
    await nextTick();

    assert.deepEqual(winners.value, [10]);
    assert.equal(carry.offer.value, null);
});

await test('Al editar, volver al juego original recupera su resultado, también tras quitarlo', async () => {
    const { gameId, winners, carry } = setup({
        original: { gameId: 1, result: { winners: [11], teamResult: null } },
    });
    gameId.value = null;
    await nextTick();
    assert.deepEqual(winners.value, []);

    gameId.value = 1;
    await nextTick();
    assert.deepEqual(winners.value, [11]);
    assert.equal(carry.offer.value, null);
});

await test('El ganador de un juego competitivo no se ofrece en uno cooperativo', async () => {
    const { gameId, winners, carry } = setup({ cooperative: [3] });
    gameId.value = 1;
    await nextTick();
    winners.value = [10];
    gameId.value = 3;
    await nextTick();

    assert.equal(carry.offer.value, null);
});
