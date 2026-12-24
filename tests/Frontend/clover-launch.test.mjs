import assert from 'node:assert/strict';
import test from 'node:test';
import { finishCloverLaunch } from '../../resources/js/lib/clover-launch.ts';

function simulate(t, options = {}) {
    const attributes = new Set();
    const timers = [];
    const themeAttributes = new Map([['media', 'all']]);
    const rootAttributes = new Set(['data-clover-launching']);
    const orbit = {
        animationName: 'clover-launch-orbit',
        currentTime: options.elapsed ?? 0,
    };
    const launch = {
        setAttribute: (name) => attributes.add(name),
        querySelector: () => ({
            getAnimations: () => (options.noOrbit ? [] : [orbit]),
        }),
    };
    globalThis.document = {
        getElementById: (id) =>
            id === 'clover-launch'
                ? launch
                : {
                      setAttribute: (name, value) =>
                          themeAttributes.set(name, value),
                  },
        documentElement: {
            hasAttribute: () => !options.web,
            removeAttribute: (name) => rootAttributes.delete(name),
        },
        visibilityState: options.hidden ? 'hidden' : 'visible',
    };
    globalThis.window = {
        matchMedia: () => ({ matches: !!options.reduced }),
        setTimeout: (callback, delay) => timers.push({ callback, delay }),
    };
    globalThis.getComputedStyle = () => ({
        visibility: options.timedOut ? 'hidden' : 'visible',
    });
    t.after(() => {
        delete globalThis.document;
        delete globalThis.window;
        delete globalThis.getComputedStyle;
    });
    finishCloverLaunch();
    return { attributes, timers, rootAttributes, themeAttributes };
}

await test('la carga rápida conserva el arranque durante un mínimo total de 470 ms', (t) => {
    const { attributes, timers, rootAttributes, themeAttributes } = simulate(
        t,
        {
            elapsed: 40,
        },
    );
    assert.equal(attributes.has('data-ready'), false);
    assert.equal(attributes.has('data-finishing'), true);
    assert.equal(timers.length, 1);
    assert.equal(timers[0].delay, 430);
    assert.equal(rootAttributes.has('data-clover-launching'), true);
    assert.equal(themeAttributes.get('media'), 'all');
    timers[0].callback();
    assert.equal(attributes.has('data-ready'), true);
    // El fundido no bloquea la app; el color de las barras se restaura al final.
    assert.equal(rootAttributes.has('data-clover-launching'), true);
    assert.equal(themeAttributes.get('media'), 'all');
    assert.equal(timers[1].delay, 160);
    timers[1].callback();
    assert.equal(rootAttributes.has('data-clover-launching'), false);
    assert.equal(themeAttributes.get('media'), 'not all');
});

await test('la carga lenta no añade ninguna espera artificial', (t) => {
    const { attributes, timers, rootAttributes, themeAttributes } = simulate(
        t,
        {
            elapsed: 900,
        },
    );
    assert.equal(attributes.has('data-ready'), true);
    assert.equal(timers.length, 1);
    assert.equal(timers[0].delay, 160);
    timers[0].callback();
    assert.equal(rootAttributes.has('data-clover-launching'), false);
    assert.equal(themeAttributes.get('media'), 'not all');
});

for (const options of [
    { web: true },
    { reduced: true },
    { hidden: true },
    { timedOut: true },
    { noOrbit: true },
]) {
    await test(`retirada inmediata: ${Object.keys(options)[0]}`, (t) => {
        const { attributes, timers, themeAttributes } = simulate(t, options);
        assert.equal(attributes.has('data-ready'), true);
        assert.equal(timers.length, 0);
        assert.equal(themeAttributes.get('media'), 'not all');
    });
}
