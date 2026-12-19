import test from 'node:test';
import assert from 'node:assert/strict';
import {
    createWishlistStore,
    parseLocalWishlist,
    serializeLocalWishlist,
    WISHLIST_DEVICE_NOTICE_KEY,
    WISHLIST_LOCAL_LIMIT,
    WISHLIST_POSTPONED_KEY,
    WISHLIST_STORAGE_KEY,
    WishlistRequestError,
} from '../../resources/js/lib/game-wishlist.ts';

const memoryStorage = (initial = {}) => {
    const data = new Map(Object.entries(initial));
    return {
        data,
        getItem: (key) => (data.has(key) ? data.get(key) : null),
        setItem: (key, value) => data.set(key, String(value)),
        removeItem: (key) => data.delete(key),
    };
};

const deferred = () => {
    let resolve;
    let reject;
    const promise = new Promise((ok, fail) => {
        resolve = ok;
        reject = fail;
    });
    return { promise, resolve, reject };
};

// Transporte controlado: cada petición queda en espera hasta resolverla.
const fakeTransport = () => {
    const calls = [];
    return {
        calls,
        send(url, method) {
            const step = deferred();
            calls.push({ url, method, ...step });
            return step.promise;
        },
        importIds: async () => ({ imported: [], rejected: [] }),
    };
};

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));
const azul = { id: 1, name: 'Azul' };
const cascadia = { id: 2, name: 'Cascadia' };
const server = (ids = []) => ({ url: '/catalog/x/me-apetece', ids });
const local = { url: '/catalog/x/me-apetece', ids: null };

await test('la lista local tolera datos dañados, duplicados y otras versiones', () => {
    assert.deepEqual(parseLocalWishlist(null), []);
    assert.deepEqual(parseLocalWishlist('{no es json'), []);
    assert.deepEqual(parseLocalWishlist('{"v":2,"items":[{"id":1}]}'), []);
    assert.deepEqual(parseLocalWishlist('[1,2,3]'), []);
    assert.deepEqual(
        parseLocalWishlist(
            JSON.stringify({
                v: 1,
                items: [
                    { id: 3, name: 'Azul', savedAt: 10 },
                    { id: 3, name: 'Duplicado' },
                    { id: -1 },
                    { id: 1.5 },
                    { id: '4' },
                    null,
                    { id: 5, name: 7, token: 'secreto' },
                ],
            }),
        ),
        [
            { id: 3, name: 'Azul', savedAt: 10 },
            { id: 5, name: '', savedAt: 0 },
        ],
    );

    const many = Array.from({ length: WISHLIST_LOCAL_LIMIT + 5 }, (_, i) => ({
        id: i + 1,
        name: `Juego ${i}`,
        savedAt: i,
    }));
    const kept = parseLocalWishlist(serializeLocalWishlist(many));
    assert.equal(kept.length, WISHLIST_LOCAL_LIMIT);
    assert.equal(kept.at(-1).id, WISHLIST_LOCAL_LIMIT + 5);
});

await test('sin sesión guarda en el dispositivo solo el id y el nombre, sin peticiones', () => {
    const storage = memoryStorage();
    const transport = fakeTransport();
    const store = createWishlistStore({
        storage: () => storage,
        transport,
        now: () => 42,
    });
    store.activate(local, null);
    store.loadLocal();

    assert.equal(store.setSaved(azul, true), true, 'primer aviso');
    assert.equal(store.setSaved(cascadia, true), false, 'aviso solo una vez');
    assert.equal(store.isSaved(1), true);
    assert.equal(transport.calls.length, 0);
    assert.equal(storage.getItem(WISHLIST_DEVICE_NOTICE_KEY), '1');
    assert.deepEqual(JSON.parse(storage.getItem(WISHLIST_STORAGE_KEY)), {
        v: 1,
        items: [
            { id: 1, name: 'Azul', savedAt: 42 },
            { id: 2, name: 'Cascadia', savedAt: 42 },
        ],
    });

    // Recargar la página: la lista sigue ahí.
    const reloaded = createWishlistStore({ storage: () => storage, transport });
    reloaded.activate(local, null);
    reloaded.loadLocal();
    assert.equal(reloaded.isSaved(2), true);

    store.setSaved(azul, false);
    assert.equal(store.isSaved(1), false);
    assert.equal(
        JSON.parse(storage.getItem(WISHLIST_STORAGE_KEY)).items.length,
        1,
    );
});

await test('sin almacenamiento la lista sigue en memoria y se avisa', () => {
    const broken = {
        getItem() {
            throw new Error('denied');
        },
        setItem() {
            throw new Error('denied');
        },
    };
    const store = createWishlistStore({
        storage: () => broken,
        transport: fakeTransport(),
    });
    store.activate(local, null);
    store.loadLocal();
    store.setSaved(azul, true);

    assert.equal(store.isSaved(1), true);
    assert.equal(store.state.storageAvailable, false);
});

await test('los cambios de otra pestaña se aplican', () => {
    const storage = memoryStorage();
    const store = createWishlistStore({
        storage: () => storage,
        transport: fakeTransport(),
    });
    store.activate(local, null);
    store.loadLocal();

    const value = serializeLocalWishlist([
        { id: 9, name: 'Otra pestaña', savedAt: 1 },
    ]);
    store.syncFromStorage(WISHLIST_STORAGE_KEY, value);
    assert.equal(store.isSaved(9), true);
    store.syncFromStorage(WISHLIST_STORAGE_KEY, 'basura');
    assert.equal(store.isSaved(9), false);
});

await test('con sesión es optimista y las pulsaciones rápidas acaban en el último estado', async () => {
    const transport = fakeTransport();
    const store = createWishlistStore({
        storage: () => memoryStorage(),
        transport,
    });
    store.activate(server([]), 7);

    store.toggle(azul);
    assert.equal(store.isSaved(1), true, 'cambia al instante');
    assert.equal(store.isPending(1), true);
    store.toggle(azul);
    store.toggle(azul);
    assert.equal(transport.calls.length, 1, 'una petición cada vez');

    transport.calls[0].resolve();
    await flush();
    // Tres pulsaciones: guardado. La primera ya lo guardó, no hay más envíos.
    assert.equal(transport.calls.length, 1);
    assert.equal(store.isSaved(1), true);
    assert.equal(store.isPending(1), false);

    store.toggle(azul);
    store.toggle(azul);
    store.toggle(azul);
    transport.calls[1].resolve();
    await flush();
    assert.deepEqual(
        transport.calls.map((call) => `${call.method} ${call.url}`),
        ['PUT /catalog/x/me-apetece/1', 'DELETE /catalog/x/me-apetece/1'],
    );
    assert.equal(store.isSaved(1), false);
});

await test('si falla, se deshace el cambio y se avisa', async () => {
    const transport = fakeTransport();
    const failures = [];
    const store = createWishlistStore({
        storage: () => memoryStorage(),
        transport,
        events: {
            failed: (game, saved, status) =>
                failures.push([game.name, saved, status]),
        },
    });
    store.activate(server([2]), 7);

    store.setSaved(cascadia, false);
    assert.equal(store.isSaved(2), false);
    transport.calls[0].reject(new WishlistRequestError(500));
    await flush();

    assert.equal(store.isSaved(2), true);
    assert.deepEqual(failures, [['Cascadia', false, 500]]);
});

await test('las páginas recuperadas del historial no deshacen cambios ya hechos', async () => {
    const transport = fakeTransport();
    const store = createWishlistStore({
        storage: () => memoryStorage(),
        transport,
    });
    store.activate(server([]), 7);
    store.setSaved(azul, true);
    transport.calls[0].resolve();
    await flush();

    // La ficha guardó el juego; el catálogo vuelve con datos antiguos.
    store.activate(server([]), 7);
    assert.equal(store.isSaved(1), true);
});

await test('al cambiar de cuenta o cerrar sesión no queda nada de la cuenta anterior', () => {
    const storage = memoryStorage();
    const store = createWishlistStore({
        storage: () => storage,
        transport: fakeTransport(),
    });
    store.activate(server([1, 2]), 7);
    store.setSaved(azul, false);

    store.activate(local, null);
    store.loadLocal();
    assert.equal(store.isSaved(2), false);
    assert.equal(store.isSaved(1), false);
    assert.equal(storage.getItem(WISHLIST_STORAGE_KEY), null);

    store.activate(server([2]), 8);
    assert.equal(store.isSaved(1), false);
    assert.equal(store.isSaved(2), true);
});

await test('la lista del dispositivo solo pasa a la cuenta al pedirlo, y solo lo aceptado', async () => {
    const storage = memoryStorage({
        [WISHLIST_STORAGE_KEY]: serializeLocalWishlist([
            { id: 1, name: 'Azul', savedAt: 1 },
            { id: 2, name: 'Cascadia', savedAt: 1 },
            { id: 3, name: 'De otro catálogo', savedAt: 1 },
        ]),
    });
    let sent = null;
    const transport = {
        ...fakeTransport(),
        importIds: async (url, ids) => {
            sent = { url, ids };
            return { imported: [1], rejected: [2] };
        },
    };
    const store = createWishlistStore({ storage: () => storage, transport });
    store.activate(server([]), 7);
    store.loadLocal();

    // Con sesión, la lista local no se mezcla sola.
    assert.equal(store.isSaved(1), false);
    assert.equal(store.shouldOfferImport([1, 2]), true);
    assert.deepEqual(store.importCandidates([1, 2]), [1, 2]);

    const result = await store.importLocal([1, 2]);
    assert.deepEqual(sent, { url: '/catalog/x/me-apetece', ids: [1, 2] });
    assert.deepEqual(result, { imported: [1], rejected: [2] });
    assert.equal(store.isSaved(1), true);
    assert.deepEqual(
        parseLocalWishlist(storage.getItem(WISHLIST_STORAGE_KEY)).map(
            (item) => item.id,
        ),
        [2, 3],
    );
    // El rechazado no vuelve a ofrecerse aquí.
    assert.equal(store.shouldOfferImport([1, 2]), false);
});

await test('si la importación falla no se pierde nada', async () => {
    const raw = serializeLocalWishlist([{ id: 1, name: 'Azul', savedAt: 1 }]);
    const storage = memoryStorage({ [WISHLIST_STORAGE_KEY]: raw });
    const store = createWishlistStore({
        storage: () => storage,
        transport: {
            ...fakeTransport(),
            importIds: async () => {
                throw new WishlistRequestError(500);
            },
        },
    });
    store.activate(server([]), 7);
    store.loadLocal();

    await assert.rejects(store.importLocal([1]));
    assert.equal(storage.getItem(WISHLIST_STORAGE_KEY), raw);
    assert.equal(store.shouldOfferImport([1]), true);
});

await test('«Ahora no» no vuelve a preguntar hasta que haya juegos nuevos', () => {
    const storage = memoryStorage({
        [WISHLIST_STORAGE_KEY]: serializeLocalWishlist([
            { id: 1, name: 'Azul', savedAt: 1 },
        ]),
    });
    const store = createWishlistStore({
        storage: () => storage,
        transport: fakeTransport(),
    });
    store.activate(server([]), 7);
    store.loadLocal();

    store.postponeImport([1, 2]);
    assert.equal(store.shouldOfferImport([1, 2]), false);
    assert.deepEqual(JSON.parse(storage.getItem(WISHLIST_POSTPONED_KEY)), [1]);

    // Un juego nuevo guardado en el dispositivo (p. ej. en otra pestaña sin sesión).
    store.syncFromStorage(
        WISHLIST_STORAGE_KEY,
        serializeLocalWishlist([
            { id: 1, name: 'Azul', savedAt: 1 },
            { id: 2, name: 'Cascadia', savedAt: 2 },
        ]),
    );
    assert.equal(store.shouldOfferImport([1, 2]), true);
});
