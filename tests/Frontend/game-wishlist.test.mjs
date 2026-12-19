import test from 'node:test';
import assert from 'node:assert/strict';
import {
    createWishlistStore,
    parseLocalWishlist,
    serializeLocalWishlist,
    WISHLIST_DEVICE_NOTICE_KEY,
    WISHLIST_IMPORT_BATCH,
    WISHLIST_LOCAL_LIMIT,
    WISHLIST_POSTPONED_KEY,
    WISHLIST_STORAGE_KEY,
    WishlistImportCancelledError,
    WishlistImportError,
    wishlistImportOutcome,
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
    const imports = [];
    return {
        calls,
        imports,
        send(url, method, options) {
            const step = deferred();
            calls.push({ url, method, ...options, ...step });
            return step.promise;
        },
        importIds(url, ids, options) {
            const step = deferred();
            imports.push({ url, ids, ...options, ...step });
            return step.promise;
        },
    };
};

const flush = async () => {
    for (let i = 0; i < 5; i++)
        await new Promise((resolve) => setTimeout(resolve, 0));
};
const azul = { id: 1, name: 'Azul' };
const cascadia = { id: 2, name: 'Cascadia' };
const url = '/catalog/x/me-apetece';
const server = (ids = [], at = 1) => ({ url, ids, at });
const local = { url, ids: null };
const localList = (count, from = 1) =>
    serializeLocalWishlist(
        Array.from({ length: count }, (_, i) => ({
            id: from + i,
            name: `Juego ${from + i}`,
            savedAt: i,
        })),
    );

const accountStore = (transport, storage = memoryStorage()) =>
    createWishlistStore({ storage: () => storage, transport });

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
});

await test('el límite local avisa y nunca descarta juegos ya guardados', () => {
    // Una lista que ya supera el límite (p. ej. de otra versión) se conserva entera.
    const over = WISHLIST_LOCAL_LIMIT + 5;
    assert.equal(parseLocalWishlist(localList(over)).length, over);

    const storage = memoryStorage({
        [WISHLIST_STORAGE_KEY]: localList(WISHLIST_LOCAL_LIMIT),
        [WISHLIST_DEVICE_NOTICE_KEY]: '1',
    });
    const store = createWishlistStore({
        storage: () => storage,
        transport: fakeTransport(),
    });
    store.activate(local, null);
    store.loadLocal();

    const extra = { id: 9999, name: 'Uno más' };
    assert.equal(store.setSaved(extra, true), 'device-full');
    assert.equal(store.isSaved(9999), false);
    assert.equal(store.localCount(), WISHLIST_LOCAL_LIMIT);
    assert.equal(
        parseLocalWishlist(storage.getItem(WISHLIST_STORAGE_KEY)).length,
        WISHLIST_LOCAL_LIMIT,
    );

    // Al quitar uno vuelve a caber.
    assert.equal(store.setSaved({ id: 1, name: 'Juego 1' }, false), 'saved');
    assert.equal(store.setSaved(extra, true), 'saved');
    assert.equal(store.isSaved(9999), true);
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

    assert.equal(store.setSaved(azul, true), 'first-on-device');
    assert.equal(store.setSaved(cascadia, true), 'saved');
    assert.equal(store.setSaved(cascadia, true), 'unchanged');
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
    const reloaded = accountStore(transport, storage);
    reloaded.activate(local, null);
    reloaded.loadLocal();
    assert.equal(reloaded.isSaved(2), true);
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
    const store = accountStore(fakeTransport());
    store.activate(local, null);
    store.loadLocal();

    store.syncFromStorage(WISHLIST_STORAGE_KEY, localList(1, 9));
    assert.equal(store.isSaved(9), true);
    store.syncFromStorage(WISHLIST_STORAGE_KEY, 'basura');
    assert.equal(store.isSaved(9), false);
});

await test('con sesión es optimista y las pulsaciones rápidas acaban en el último estado', async () => {
    const transport = fakeTransport();
    const store = accountStore(transport);
    store.activate(server([]), 7, [1]);

    store.toggle(azul);
    assert.equal(store.isSaved(1), true, 'cambia al instante');
    assert.equal(store.isPending(1), true);
    store.toggle(azul);
    store.toggle(azul);
    assert.equal(transport.calls.length, 1, 'una petición cada vez');
    assert.equal(transport.calls[0].account, 7, 'con la cuenta esperada');

    transport.calls[0].resolve({ at: 5 });
    await flush();
    assert.equal(transport.calls.length, 1);
    assert.equal(store.isSaved(1), true);
    assert.equal(store.isPending(1), false);

    store.toggle(azul);
    store.toggle(azul);
    store.toggle(azul);
    transport.calls[1].resolve({ at: 6 });
    await flush();
    assert.deepEqual(
        transport.calls.map((call) => `${call.method} ${call.url}`),
        [`PUT ${url}/1`, `DELETE ${url}/1`],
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
    store.activate(server([2]), 7, [2]);

    store.setSaved(cascadia, false);
    assert.equal(store.isSaved(2), false);
    transport.calls[0].reject(new WishlistRequestError(409));
    await flush();

    assert.equal(store.isSaved(2), true);
    assert.equal(store.isPending(2), false);
    assert.deepEqual(failures, [['Cascadia', false, 409]]);
});

await test('datos nuevos del servidor sustituyen a lo conocido; los del historial no', async () => {
    const transport = fakeTransport();
    const store = accountStore(transport);
    store.activate(server([], 10), 7, [1, 2]);

    store.setSaved(azul, true);
    transport.calls[0].resolve({ at: 20 });
    await flush();

    // La ficha guardó el juego; el catálogo vuelve del historial con datos antiguos.
    store.activate(server([], 10), 7, [1, 2]);
    assert.equal(store.isSaved(1), true);

    // Una página pedida después (p. ej. tras cambiarlo en otra pestaña) manda.
    store.activate(server([2], 30), 7, [1, 2]);
    assert.equal(store.isSaved(1), false);
    assert.equal(store.isSaved(2), true);

    // Volver otra vez a la página antigua no deshace lo nuevo.
    store.activate(server([1], 10), 7, [1, 2]);
    assert.equal(store.isSaved(1), false);
    assert.equal(store.isSaved(2), true);
});

await test('una página leída antes de guardar no pisa un cambio en curso', async () => {
    const transport = fakeTransport();
    const store = accountStore(transport);
    store.activate(server([], 10), 7, [1]);
    store.setSaved(azul, true);

    // La página se leyó (at=11) antes de que el servidor guardara (at=12).
    store.activate(server([], 11), 7, [1]);
    assert.equal(store.isSaved(1), true, 'se mantiene la intención');

    transport.calls[0].resolve({ at: 12 });
    await flush();
    assert.equal(store.isSaved(1), true, 'la respuesta es más reciente');
    assert.equal(transport.calls.length, 1);
});

await test('una lectura posterior del servidor prevalece sobre una respuesta de escritura antigua', async () => {
    const transport = fakeTransport();
    const store = accountStore(transport);
    store.activate(server([], 10), 7, [1, 2]);
    store.setSaved(azul, true);

    // El servidor guardó en at=20, pero una página leída en at=30 (p. ej.
    // tras quitarlo en otra pestaña) dice que ya no está.
    store.activate(server([], 30), 7, [1, 2]);
    transport.calls[0].resolve({ at: 20 });
    await flush();
    assert.equal(store.isSaved(1), false, 'manda el dato de at=30');
    assert.equal(store.isPending(1), false);
    assert.equal(transport.calls.length, 1, 'no se reenvía nada');

    // Con una intención posterior a esa lectura, gana la persona.
    store.setSaved(cascadia, true);
    store.activate(server([], 50), 7, [1, 2]);
    store.setSaved(cascadia, false);
    store.setSaved(cascadia, true);
    transport.calls[1].resolve({ at: 40 });
    await flush();
    assert.equal(store.isSaved(2), true, 'el último clic sigue mostrándose');
    assert.equal(transport.calls.length, 3, 'y se vuelve a enviar');
    assert.equal(transport.calls[2].method, 'PUT');
    transport.calls[2].resolve({ at: 60 });
    await flush();
    assert.equal(store.isSaved(2), true);
    assert.equal(store.isPending(2), false);
});

await test('marcar un juego ya guardado no deja la cola atascada', async () => {
    const transport = fakeTransport();
    const store = accountStore(transport);
    store.activate(server([1], 1), 7, [1]);

    store.setSaved(azul, true);
    await flush();
    assert.equal(transport.calls.length, 0, 'no hay nada que enviar');
    assert.equal(store.isPending(1), false);

    store.toggle(azul);
    await flush();
    assert.deepEqual(
        transport.calls.map((call) => call.method),
        ['DELETE'],
        'el siguiente cambio sí se envía',
    );
    transport.calls[0].resolve({ at: 2 });
    await flush();
    assert.equal(store.isSaved(1), false);
});

await test('«Deshacer» después de volver a guardar a mano sigue funcionando', async () => {
    const transport = fakeTransport();
    const store = accountStore(transport);
    store.activate(server([1], 1), 7, [1]);

    // Quitar (aparece «Deshacer»).
    store.setSaved(azul, false);
    transport.calls[0].resolve({ at: 2 });
    await flush();
    // Se vuelve a guardar desde el corazón.
    store.setSaved(azul, true);
    transport.calls[1].resolve({ at: 3 });
    await flush();
    // Y después se pulsa «Deshacer» del aviso antiguo: ya está guardado.
    store.setSaved(azul, true);
    await flush();
    assert.equal(transport.calls.length, 2);
    assert.equal(store.isSaved(1), true);
    assert.equal(store.isPending(1), false);

    // Quitar otra vez sí envía el DELETE.
    store.toggle(azul);
    await flush();
    assert.deepEqual(
        transport.calls.map((call) => call.method),
        ['DELETE', 'PUT', 'DELETE'],
    );
});

await test('una página sin contexto de la misma cuenta no cancela los cambios', async () => {
    const transport = fakeTransport();
    const store = accountStore(transport);
    store.activate(server([], 1), 7, [1]);
    store.setSaved(azul, true);

    // Quedada cuyo catálogo aún no se ha cargado.
    store.activate(null, 7);
    assert.equal(transport.calls[0].signal.aborted, false);
    transport.calls[0].resolve({ at: 2 });
    await flush();

    store.activate(server([], 1), 7, [1]);
    assert.equal(store.isSaved(1), true, 'el cambio sigue en pie');
    assert.equal(store.isPending(1), false);

    // Cerrar sesión de verdad sí lo reinicia todo.
    store.setSaved(azul, false);
    store.activate(null, null);
    assert.equal(transport.calls[1].signal.aborted, true);
});

await test('cada envío usa el contexto de la última intención', async () => {
    const transport = fakeTransport();
    const store = accountStore(transport);
    const meetup = '/invitation/t/guest/1/c/me-apetece';
    store.activate(server([], 1), 7, [1]);
    store.setSaved(azul, true);

    // Se cambia de página con el PUT aún en camino y se quita desde la quedada.
    store.activate({ url: meetup, ids: [], at: 2 }, 7, [1]);
    store.setSaved(azul, false);
    transport.calls[0].resolve({ at: 3 });
    await flush();

    assert.deepEqual(
        transport.calls.map((call) => `${call.method} ${call.url}`),
        [`PUT ${url}/1`, `DELETE ${meetup}/1`],
    );
});

await test('las respuestas de otra cuenta o sesión anterior no cambian nada', async () => {
    const transport = fakeTransport();
    const failures = [];
    const store = createWishlistStore({
        storage: () => memoryStorage(),
        transport,
        events: { failed: () => failures.push('fallo') },
    });
    store.activate(server([], 1), 7, [1, 2]);
    store.setSaved(azul, true);
    const first = transport.calls[0];

    // Cierra sesión y vuelve a entrar con la misma cuenta: otra generación.
    store.activate(local, null);
    assert.equal(first.signal.aborted, true, 'se cancela la petición');
    store.activate(server([], 2), 7, [1, 2]);
    assert.equal(store.isSaved(1), false);

    first.resolve({ at: 99 });
    await flush();
    assert.equal(store.isSaved(1), false, 'la respuesta antigua se descarta');
    assert.equal(store.isPending(1), false);

    // Otra cuenta: tampoco hereda nada, ni errores tardíos.
    store.setSaved(cascadia, true);
    const second = transport.calls[1];
    store.activate(server([], 3), 8, [1, 2]);
    second.reject(new WishlistRequestError(500));
    await flush();
    assert.equal(store.isSaved(2), false);
    assert.deepEqual(failures, []);
    assert.equal(transport.calls.length, 2);
});

await test('al cambiar de cuenta o cerrar sesión no queda nada de la cuenta anterior', () => {
    const storage = memoryStorage();
    const store = accountStore(fakeTransport(), storage);
    store.activate(server([1, 2]), 7, [1, 2]);
    store.setSaved(azul, false);

    store.activate(local, null);
    store.loadLocal();
    assert.equal(store.isSaved(2), false);
    assert.equal(store.isSaved(1), false);
    assert.equal(storage.getItem(WISHLIST_STORAGE_KEY), null);

    store.activate(server([2]), 8, [1, 2]);
    assert.equal(store.isSaved(1), false);
    assert.equal(store.isSaved(2), true);
});

await test('la lista del dispositivo solo pasa a la cuenta al pedirlo, y solo lo aceptado', async () => {
    const storage = memoryStorage({ [WISHLIST_STORAGE_KEY]: localList(3) });
    const transport = fakeTransport();
    const store = accountStore(transport, storage);
    store.activate(server([], 1), 7, [1, 2]);
    store.loadLocal();

    // Con sesión, la lista local no se mezcla sola.
    assert.equal(store.isSaved(1), false);
    assert.equal(store.shouldOfferImport([1, 2]), true);
    assert.deepEqual(store.importCandidates([1, 2]), [1, 2]);

    const importing = store.importLocal([1, 2]);
    await flush();
    assert.deepEqual(transport.imports[0].ids, [1, 2]);
    assert.equal(transport.imports[0].account, 7);
    transport.imports[0].resolve({ imported: [1], rejected: [2], at: 5 });
    const result = await importing;

    assert.deepEqual(result, { imported: [1], rejected: [2], remaining: [] });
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

await test('las listas de más de 200 se importan por lotes y un fallo no da nada por terminado', async () => {
    const total = WISHLIST_IMPORT_BATCH * 2 + 50;
    const storage = memoryStorage({ [WISHLIST_STORAGE_KEY]: localList(total) });
    const transport = fakeTransport();
    const store = accountStore(transport, storage);
    const visible = Array.from({ length: total }, (_, i) => i + 1);
    store.activate(server([], 1), 7, visible);
    store.loadLocal();

    const progress = [];
    const importing = store.importLocal(visible, (done, all) =>
        progress.push(`${done}/${all}`),
    );
    await flush();
    assert.equal(transport.imports[0].ids.length, WISHLIST_IMPORT_BATCH);
    transport.imports[0].resolve({
        imported: transport.imports[0].ids,
        rejected: [],
        at: 5,
    });
    await flush();
    assert.equal(transport.imports.length, 2);
    transport.imports[1].reject(new WishlistRequestError(500));

    await assert.rejects(importing, (error) => {
        assert.ok(error instanceof WishlistImportError);
        assert.equal(error.result.imported.length, WISHLIST_IMPORT_BATCH);
        assert.equal(
            error.result.remaining.length,
            total - WISHLIST_IMPORT_BATCH,
        );
        return true;
    });
    assert.deepEqual(progress, [`${WISHLIST_IMPORT_BATCH}/${total}`]);
    // Lo pendiente sigue en el dispositivo y se sigue ofreciendo.
    assert.equal(store.localCount(), total - WISHLIST_IMPORT_BATCH);
    assert.equal(store.shouldOfferImport(visible), true);
    assert.equal(store.state.importing, false);

    // Reintento: los lotes restantes.
    const retry = store.importLocal(visible);
    await flush();
    assert.deepEqual(
        transport.imports.slice(2).map((call) => call.ids.length),
        [WISHLIST_IMPORT_BATCH],
    );
    transport.imports[2].resolve({
        imported: transport.imports[2].ids,
        rejected: [],
        at: 6,
    });
    await flush();
    transport.imports[3].resolve({
        imported: transport.imports[3].ids,
        rejected: [],
        at: 7,
    });
    const done = await retry;
    assert.equal(done.remaining.length, 0);
    assert.equal(store.localCount(), 0);
    assert.equal(store.shouldOfferImport(visible), false);
});

await test('importar espera a los cambios en curso y luego gana la última intención', async () => {
    const storage = memoryStorage({ [WISHLIST_STORAGE_KEY]: localList(2) });
    const transport = fakeTransport();
    const store = accountStore(transport, storage);
    store.activate(server([], 1), 7, [1, 2, 3]);
    store.loadLocal();

    // Un PUT de otro juego está en camino al pulsar «Añadir a mi cuenta».
    store.setSaved({ id: 3, name: 'Otro' }, true);
    const importing = store.importLocal([1, 2, 3]);
    await flush();
    assert.equal(transport.imports.length, 0, 'espera al PUT en curso');
    transport.calls[0].resolve({ at: 2 });
    await flush();
    assert.equal(transport.imports.length, 1);

    // Mientras se importa, la persona quita uno de los que se importan.
    store.setSaved(azul, false);
    assert.equal(store.isSaved(1), false);
    await flush();
    assert.equal(
        transport.calls.length,
        1,
        'el cambio espera a la importación',
    );

    transport.imports[0].resolve({ imported: [1, 2], rejected: [], at: 3 });
    await importing;
    await flush();

    // Tras importarlo, se envía el DELETE pedido entretanto.
    assert.deepEqual(
        transport.calls.map((call) => `${call.method} ${call.url}`),
        [`PUT ${url}/3`, `DELETE ${url}/1`],
    );
    transport.calls[1].resolve({ at: 4 });
    await flush();
    assert.equal(store.isSaved(1), false);
    assert.equal(store.isSaved(2), true);
    assert.equal(store.isSaved(3), true);
});

await test('un DELETE pedido antes de importar no se repite tras la importación', async () => {
    const storage = memoryStorage({ [WISHLIST_STORAGE_KEY]: localList(2) });
    const transport = fakeTransport();
    const store = accountStore(transport, storage);
    store.activate(server([1], 1), 7, [1, 2]);
    store.loadLocal();

    // Se quita Azul y, con el DELETE en camino, se importa la lista del
    // dispositivo (que también lo tiene): la importación es la última acción.
    store.setSaved(azul, false);
    const importing = store.importLocal([1, 2]);
    await flush();
    assert.equal(transport.imports.length, 0, 'espera al DELETE');
    transport.calls[0].resolve({ at: 2 });
    await flush();
    transport.imports[0].resolve({ imported: [1, 2], rejected: [], at: 5 });
    await importing;
    await flush();

    assert.equal(transport.calls.length, 1, 'no se repite el DELETE');
    assert.equal(store.isSaved(1), true);
    assert.equal(store.isSaved(2), true);
    assert.equal(store.isPending(1), false);
});

await test('importar con el almacenamiento roto conserva la lista en memoria', async () => {
    const broken = {
        getItem() {
            throw new Error('denied');
        },
        setItem() {
            throw new Error('denied');
        },
    };
    const transport = fakeTransport();
    const store = createWishlistStore({ storage: () => broken, transport });
    store.activate(local, null);
    store.loadLocal();
    store.setSaved(azul, true);
    store.setSaved(cascadia, true);

    store.activate(server([], 1), 7, [1]);
    const importing = store.importLocal([1]);
    await flush();
    assert.deepEqual(transport.imports[0].ids, [1]);
    transport.imports[0].resolve({ imported: [1], rejected: [], at: 2 });
    await importing;

    assert.equal(store.localCount(), 1, 'Cascadia sigue en memoria');
    assert.deepEqual(store.importCandidates([2]), [2]);
});

await test('si la importación falla no se pierde nada', async () => {
    const raw = localList(1);
    const storage = memoryStorage({ [WISHLIST_STORAGE_KEY]: raw });
    const transport = fakeTransport();
    const store = accountStore(transport, storage);
    store.activate(server([], 1), 7, [1]);
    store.loadLocal();

    const importing = store.importLocal([1]);
    await flush();
    transport.imports[0].reject(new WishlistRequestError(500));
    await assert.rejects(importing, WishlistImportError);
    assert.equal(storage.getItem(WISHLIST_STORAGE_KEY), raw);
    assert.equal(store.shouldOfferImport([1]), true);
});

await test('una importación de una sesión anterior no toca la nueva', async () => {
    const storage = memoryStorage({ [WISHLIST_STORAGE_KEY]: localList(1) });
    const transport = fakeTransport();
    const store = accountStore(transport, storage);
    store.activate(server([], 1), 7, [1]);
    store.loadLocal();

    const importing = store.importLocal([1]);
    await flush();
    store.activate(server([], 2), 8, [1]);
    assert.equal(transport.imports[0].signal.aborted, true);
    transport.imports[0].resolve({ imported: [1], rejected: [], at: 3 });
    await assert.rejects(importing, WishlistImportCancelledError);

    assert.equal(store.isSaved(1), false);
    assert.equal(store.localCount(), 1, 'sigue en el dispositivo');
});

await test('la oferta de importar solo se da por terminada si se ha enviado todo', () => {
    const done = { imported: [1, 2], rejected: [], remaining: [] };
    assert.deepEqual(wishlistImportOutcome({ result: done }, true), {
        kind: 'done',
        imported: 2,
    });

    // Cancelada por cambio de sesión: nada que anunciar.
    assert.deepEqual(
        wishlistImportOutcome(
            { error: new WishlistImportCancelledError() },
            true,
        ),
        { kind: 'ignored' },
    );
    // Resultado de otra sesión, aunque haya ido bien.
    assert.deepEqual(wishlistImportOutcome({ result: done }, false), {
        kind: 'ignored',
    });

    // Con juegos sin enviar nunca es un éxito.
    const partial = { imported: [1], rejected: [], remaining: [2, 3] };
    const left = wishlistImportOutcome({ result: partial }, true);
    assert.equal(left.kind, 'message');
    assert.match(left.text, /Faltan 2 juegos/);
    const failed = wishlistImportOutcome(
        { error: new WishlistImportError(partial, 500) },
        true,
    );
    assert.equal(failed.kind, 'message');
    assert.match(failed.text, /Faltan 2 juegos/);
    assert.equal(
        wishlistImportOutcome({ error: new Error('red') }, true).kind,
        'message',
    );

    const rejected = wishlistImportOutcome(
        { result: { imported: [1], rejected: [2], remaining: [] } },
        true,
    );
    assert.equal(rejected.kind, 'message');
    assert.match(rejected.text, /ya no está disponible/);
});

await test('«Ahora no» no vuelve a preguntar hasta que haya juegos nuevos', () => {
    const storage = memoryStorage({ [WISHLIST_STORAGE_KEY]: localList(1) });
    const store = accountStore(fakeTransport(), storage);
    store.activate(server([]), 7, [1, 2]);
    store.loadLocal();

    store.postponeImport([1, 2]);
    assert.equal(store.shouldOfferImport([1, 2]), false);
    assert.deepEqual(JSON.parse(storage.getItem(WISHLIST_POSTPONED_KEY)), [1]);

    store.syncFromStorage(WISHLIST_STORAGE_KEY, localList(2));
    assert.equal(store.shouldOfferImport([1, 2]), true);
});
