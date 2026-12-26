import assert from 'node:assert/strict';
import test from 'node:test';
import { nextTick } from 'vue';

// Navegador mínimo: almacenamiento, temporizadores y fichas con su caja.
const storage = new Map();
const boxes = new Map();
globalThis.window = globalThis;
globalThis.innerWidth = 360;
globalThis.innerHeight = 800;
globalThis.sessionStorage = {
    getItem: (key) => storage.get(key) ?? null,
    setItem: (key, value) => storage.set(key, String(value)),
};
globalThis.document = { visibilityState: 'hidden' };
globalThis.getComputedStyle = () => ({
    borderTopWidth: '1px',
    borderBottomWidth: '1px',
    paddingTop: '0px',
    paddingBottom: '0px',
});
const card = (id) =>
    boxes.has(id) ? { getBoundingClientRect: () => boxes.get(id) } : null;

const { createProgressiveList } =
    await import('../../resources/js/lib/progressive-list.ts');

const ids = (count) => Array.from({ length: count }, (_, index) => index + 1);
const settle = () => new Promise((resolve) => setTimeout(resolve, 30));
const until = async (condition) => {
    for (let i = 0; i < 200 && !condition(); i++) await settle();
};

const list = (count, key = 'vista') =>
    createProgressiveList({
        ids: () => ids(count),
        storageKey: () => key,
        cardElement: card,
        initial: 3,
    });

await test('pinta las primeras al momento y el resto por tramos, hasta el final', async () => {
    storage.clear();
    const items = list(40);
    items.sync();

    assert.deepEqual(
        ids(40).filter((id) => items.ready(id)),
        [1, 2, 3],
    );

    await until(() => items.complete.value);
    assert.equal(
        ids(40).every((id) => items.ready(id)),
        true,
    );
    items.stop();
});

await test('las primeras se pintan enteras hasta medirlas; después, las demás reservan esa altura', async () => {
    storage.clear();
    boxes.clear();
    // Bajo la cabecera: fuera de la pantalla, pero ya maquetadas.
    for (const id of [1, 2, 3])
        boxes.set(id, { top: 900, bottom: 1100, height: 200 });
    const items = list(10);
    items.sync();

    assert.deepEqual(items.itemStyle(1), {});
    await until(() => items.complete.value);
    assert.deepEqual(items.itemStyle(5), {
        contentVisibility: 'auto',
        // 200 de alto menos 2 de bordes: contain-intrinsic-size no los cuenta.
        containIntrinsicSize: 'auto 198px',
    });
    // El mismo objeto: uno nuevo repintaría todas las fichas.
    assert.equal(items.itemStyle(5), items.itemStyle(5));
    assert.equal(items.placeholderHeight(9), '200px');
    items.stop();
});

await test('al volver, las alturas exactas y las fichas que se veían salen primero', async () => {
    storage.clear();
    boxes.clear();
    for (const id of ids(30)) {
        const height = 180.578125 + (id % 3);
        const top = (id - 20) * 190;
        boxes.set(id, { top, bottom: top + height, height });
    }
    const first = list(30);
    first.sync();
    await until(() => first.complete.value);
    first.save();
    first.stop();

    const again = list(30);
    again.sync();
    // Las que estaban a la vista (20–24) se pintan de golpe con las primeras.
    assert.deepEqual(
        ids(30).filter((id) => again.ready(id)),
        [1, 2, 3, 20, 21, 22, 23, 24],
    );
    // Sin redondear: cientos de fracciones sumadas moverían la posición.
    assert.equal(again.placeholderHeight(25), `${180.578125 + 1}px`);
    assert.deepEqual(again.itemStyle(26), {
        contentVisibility: 'auto',
        containIntrinsicSize: `auto ${180.578125 + 2 - 2}px`,
    });
    again.stop();
});

await test('lo guardado solo vale para la misma vista y el mismo ancho', async () => {
    storage.clear();
    boxes.clear();
    for (const id of ids(5))
        boxes.set(id, { top: 0, bottom: 300, height: 300 });
    const first = list(5, 'con-filtros');
    first.sync();
    await until(() => first.complete.value);
    first.save();
    first.stop();

    const other = list(5, 'sin-filtros');
    other.sync();
    assert.equal(other.placeholderHeight(4), '');
    other.stop();

    globalThis.innerWidth = 412;
    const rotated = list(5, 'con-filtros');
    rotated.sync();
    assert.equal(rotated.placeholderHeight(4), '');
    rotated.stop();
    globalThis.innerWidth = 360;
});

await test('al cambiar la lista (filtros), las nuevas primeras se pintan ya', async () => {
    storage.clear();
    let current = ids(50);
    const items = createProgressiveList({
        ids: () => current,
        storageKey: () => current.length,
        cardElement: card,
        initial: 3,
    });
    items.sync();
    items.stop();
    current = [48, 49, 50, 7];
    items.sync();
    await nextTick();
    assert.deepEqual(
        current.filter((id) => items.ready(id)),
        [48, 49, 50],
    );
});

await test('las fichas que salen al filtrar vuelven por tramos al quitar el filtro', async () => {
    storage.clear();
    let current = ids(60);
    const items = createProgressiveList({
        ids: () => current,
        storageKey: () => 'filtros',
        cardElement: card,
        initial: 3,
    });
    items.sync();
    await until(() => items.complete.value);

    // Buscar deja 4; las demás se desmontan.
    current = [10, 20, 30, 40];
    items.sync();
    await until(() => items.complete.value);

    // Limpiar la búsqueda: siguen las 4 que estaban y las 3 primeras; el
    // resto espera su tramo en vez de montarse todas a la vez.
    current = ids(60);
    items.sync();
    assert.deepEqual(
        current.filter((id) => items.ready(id)),
        [1, 2, 3, 10, 20, 30, 40],
    );
    await until(() => items.complete.value);
    assert.equal(
        current.every((id) => items.ready(id)),
        true,
    );
    items.stop();
});

await test('con otro ancho (al girar el móvil) se descartan las alturas, no las fichas a la vista', async () => {
    storage.clear();
    boxes.clear();
    for (const id of ids(30)) {
        const top = (id - 20) * 190;
        boxes.set(id, { top, bottom: top + 180, height: 180 });
    }
    const first = list(30, 'giro');
    first.sync();
    await until(() => first.complete.value);
    first.save();
    first.stop();

    globalThis.innerWidth = 780;
    boxes.clear();
    const rotated = list(30, 'giro');
    rotated.sync();
    assert.deepEqual(
        ids(30).filter((id) => rotated.ready(id)),
        [1, 2, 3, 20, 21, 22, 23, 24],
    );
    assert.equal(rotated.placeholderHeight(25), '');
    rotated.stop();
    globalThis.innerWidth = 360;
});

await test('reveal pinta ya la ficha que se recupera al volver', async () => {
    storage.clear();
    const items = list(500, 'recuperar');
    items.sync();
    items.stop();
    assert.equal(items.ready(400), false);
    await items.reveal(400);
    assert.equal(items.ready(400), true);
    // Una ficha que ya no está en la lista no se pinta.
    await items.reveal(9999);
    assert.equal(items.ready(9999), false);
});

await test('los huecos que entran en la pantalla se pintan antes que los anteriores', async () => {
    storage.clear();
    let notify = null;
    globalThis.IntersectionObserver = class {
        constructor(callback) {
            notify = callback;
        }
        observe() {}
        unobserve() {}
        disconnect() {}
    };
    const items = list(200, 'salto');
    items.sync();
    const placeholder = (id) => ({ id });
    const elements = new Map(ids(200).map((id) => [id, placeholder(id)]));
    for (const [id, element] of elements) items.observe(element, id);

    // Salto a mitad de la lista: se ven los huecos 150 y 151; el 190 asomó
    // y ya pasó de largo.
    notify(
        [150, 151, 190].map((id) => ({
            target: elements.get(id),
            isIntersecting: true,
        })),
    );
    notify([{ target: elements.get(190), isIntersecting: false }]);

    // El primer tramo es el de lo que se ve; los de antes esperan.
    await new Promise((resolve) => setTimeout(resolve, 0));
    assert.equal(items.ready(150), true);
    assert.equal(items.ready(151), true);
    assert.equal(items.ready(13), false, 'los de antes esperan su tramo');
    assert.equal(items.ready(190), false, 'el que pasó de largo, también');

    await until(() => items.complete.value);
    items.stop();
    delete globalThis.IntersectionObserver;
});
