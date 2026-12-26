import test from 'node:test';
import assert from 'node:assert/strict';
import { effectScope, nextTick, ref } from 'vue';
import { usePollWishlistMatches } from '../../resources/js/composables/usePollWishlistMatches.ts';

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

// Servidor simulado: responde según los jugadores pedidos.
const requests = [];
let respond = () => ({ shared_lists: 0, matches: [] });
let failing = false;
// Con «deferred», cada petición espera a que la prueba la resuelva.
let deferred = null;
globalThis.fetch = async (url, init = {}) => {
    const params = new URL(url, 'https://clover.test').searchParams;
    const request = {
        players: params.getAll('player_ids[]').map(Number),
        collections: params.getAll('collection_ids[]').map(Number),
    };
    requests.push(request);

    if (deferred) {
        return new Promise((resolve) => {
            const pending = {
                request,
                aborted: false,
                // La respuesta llega aunque se haya cancelado, como cuando
                // ya estaba en camino.
                resolve: (data) =>
                    resolve({ ok: true, json: async () => data }),
            };
            init.signal?.addEventListener('abort', () => {
                pending.aborted = true;
            });
            deferred.push(pending);
        });
    }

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

    assert.deepEqual(matches.wishlistFor(10), {
        interested: 1,
        shared: 1,
        own: false,
    });
    assert.equal(matches.wishlistFor(11), null);
    assert.equal(matches.available.value, true);

    playerIds.value = [1, 2, 3];
    await nextTick();
    await wait(300);
    assert.deepEqual(matches.wishlistFor(10), {
        interested: 2,
        shared: 2,
        own: false,
    });

    collectionIds.value = [5, 6];
    await nextTick();
    await wait(300);
    assert.deepEqual(matches.wishlistFor(11), {
        interested: 1,
        shared: 2,
        own: false,
    });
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

await test('Una respuesta antigua no se muestra al cambiar los participantes durante la pausa', async () => {
    deferred = [];
    requests.length = 0;
    const { playerIds, matches, scope } = setup([1, 2], [5]);
    await wait(300);
    assert.equal(deferred.length, 1);
    const old = deferred[0];
    assert.deepEqual(old.request.players, [1, 2]);

    // Se cambia la selección a A y C: la consulta de A y B se cancela ya.
    playerIds.value = [1, 3];
    await nextTick();
    assert.equal(old.aborted, true);
    assert.equal(matches.settled.value, false);

    // La respuesta de A y B llega durante la pausa: se ignora.
    old.resolve({ shared_lists: 2, matches: [{ game_id: 10, interested: 2 }] });
    await wait(20);
    assert.equal(matches.wishlistFor(10), null);
    assert.equal(matches.settled.value, false);

    // Llega la consulta de A y C y solo entonces queda resuelto.
    await wait(300);
    assert.equal(deferred.length, 2);
    assert.deepEqual(deferred[1].request.players, [1, 3]);
    assert.equal(matches.settled.value, false);
    deferred[1].resolve({
        shared_lists: 1,
        matches: [{ game_id: 11, interested: 1 }],
    });
    await wait(20);
    assert.equal(matches.wishlistFor(10), null);
    assert.deepEqual(matches.wishlistFor(11), {
        interested: 1,
        shared: 1,
        own: false,
    });
    assert.equal(matches.settled.value, true);

    scope.stop();
    deferred = null;
});

await test('Una respuesta antigua tampoco se aplica si llega con la nueva ya pedida', async () => {
    deferred = [];
    const { playerIds, matches, scope } = setup([1, 2], [5]);
    await wait(300);
    playerIds.value = [1, 3];
    await nextTick();
    await wait(300);
    assert.equal(deferred.length, 2);

    deferred[1].resolve({
        shared_lists: 1,
        matches: [{ game_id: 11, interested: 1 }],
    });
    await wait(20);
    deferred[0].resolve({
        shared_lists: 2,
        matches: [{ game_id: 10, interested: 2 }],
    });
    await wait(20);
    assert.equal(matches.wishlistFor(10), null);
    assert.deepEqual(matches.wishlistFor(11), {
        interested: 1,
        shared: 1,
        own: false,
    });
    assert.equal(matches.settled.value, true);

    scope.stop();
    deferred = null;
});

await test('Al cambiar participantes tras una consulta completa, las cifras anteriores no se muestran mientras llega la nueva', async () => {
    deferred = [];
    const { playerIds, matches, scope } = setup([1, 2, 3], [5]);
    await wait(300);
    deferred[0].resolve({
        shared_lists: 3,
        own_list: true,
        matches: [{ game_id: 10, interested: 3 }],
    });
    await wait(20);
    assert.equal(matches.settled.value, true);
    assert.deepEqual(matches.wishlistFor(10), {
        interested: 3,
        shared: 3,
        own: true,
    });

    // Pasa de tres jugadores a dos: «3 de 3 listas» deja de mostrarse ya,
    // durante la pausa y mientras la respuesta se retrasa.
    playerIds.value = [1, 2];
    await nextTick();
    assert.equal(matches.settled.value, false);
    assert.equal(matches.wishlistFor(10), null);
    await wait(300);
    assert.equal(deferred.length, 2);
    assert.equal(matches.wishlistFor(10), null);
    // El orden elegido puede seguir apoyándose en las cifras anteriores.
    assert.equal(matches.interestByGame.value.get(10), 3);

    deferred[1].resolve({
        shared_lists: 2,
        own_list: false,
        matches: [{ game_id: 10, interested: 2 }],
    });
    await wait(20);
    assert.equal(matches.settled.value, true);
    assert.deepEqual(matches.wishlistFor(10), {
        interested: 2,
        shared: 2,
        own: false,
    });

    scope.stop();
    deferred = null;
});
