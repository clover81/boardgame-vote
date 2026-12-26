import test from 'node:test';
import assert from 'node:assert/strict';
import { effectScope, nextTick, ref } from 'vue';
import { usePollWishlistMatches } from '../../resources/js/composables/usePollWishlistMatches.ts';

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

// Servidor simulado: responde según los jugadores pedidos.
const requests = [];
let respond = () => ({ shared_lists: 0, matches: [] });
let failing = false;
globalThis.fetch = async (url) => {
    const params = new URL(url, 'https://clover.test').searchParams;
    const request = {
        players: params.getAll('player_ids[]').map(Number),
        collections: params.getAll('collection_ids[]').map(Number),
    };
    requests.push(request);

    return {
        ok: !failing,
        json: async () => respond(request),
    };
};

const setup = (players, collections) => {
    const playerIds = ref(players);
    const collectionIds = ref(collections);
    const scope = effectScope();
    const matches = scope.run(() =>
        usePollWishlistMatches({
            playerIds: () => playerIds.value,
            collectionIds: () => collectionIds.value,
        }),
    );

    return { playerIds, collectionIds, matches, scope };
};

await test('Cuenta los interesados de cada juego y se actualiza con los participantes y colecciones', async () => {
    requests.length = 0;
    respond = ({ players, collections }) => ({
        shared_lists: players.includes(3) ? 2 : 1,
        matches: [
            { game_id: 10, interested: players.includes(3) ? 2 : 1 },
            ...(collections.includes(6)
                ? [{ game_id: 11, interested: 1 }]
                : []),
        ],
    });
    const { playerIds, collectionIds, matches, scope } = setup([1, 2], [5]);
    await wait(300);

    assert.deepEqual(matches.wishlistFor(10), { interested: 1, shared: 1 });
    assert.equal(matches.wishlistFor(11), null);
    assert.equal(matches.available.value, true);

    playerIds.value = [1, 2, 3];
    await nextTick();
    await wait(300);
    assert.deepEqual(matches.wishlistFor(10), { interested: 2, shared: 2 });

    collectionIds.value = [5, 6];
    await nextTick();
    await wait(300);
    assert.deepEqual(matches.wishlistFor(11), { interested: 1, shared: 2 });
    assert.deepEqual(requests.at(-1), {
        players: [1, 2, 3],
        collections: [5, 6],
    });
    scope.stop();
});

await test('Sin dos jugadores o sin colección no pregunta y no muestra nada', async () => {
    requests.length = 0;
    const { matches, scope } = setup([1], [5]);
    await wait(300);

    assert.equal(requests.length, 0);
    assert.equal(matches.available.value, false);
    assert.equal(matches.settled.value, true);
    scope.stop();
});

await test('Si el servidor falla o no hay listas compartidas, todo sigue como antes', async () => {
    respond = () => ({ shared_lists: 0, matches: [] });
    const empty = setup([1, 2], [5]);
    await wait(300);
    assert.equal(empty.matches.available.value, false);
    empty.scope.stop();

    failing = true;
    const failed = setup([1, 2], [5]);
    await wait(300);
    assert.equal(failed.matches.available.value, false);
    assert.equal(failed.matches.wishlistFor(10), null);
    failed.scope.stop();
    failing = false;
});
