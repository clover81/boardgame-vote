import assert from 'node:assert/strict';
import test from 'node:test';
import { finishCloverLaunch } from '../../resources/js/lib/clover-launch.ts';

function simulate(t, options = {}) {
    const attributes = new Set();
    const timers = [];
    const orbit = {
        animationName: 'clover-signature-orbit',
        currentTime: options.elapsed ?? 0,
    };
    const launch = {
        setAttribute: (name) => attributes.add(name),
        querySelector: () => ({
            getAnimations: () => (options.noOrbit ? [] : [orbit]),
        }),
    };
    globalThis.document = {
        getElementById: () => launch,
        documentElement: {
            hasAttribute: () => !options.web,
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
    return { attributes, timers };
}

await test('la carga rápida deja girar el anillo durante un mínimo de 650 ms', (t) => {
    const { attributes, timers } = simulate(t, { elapsed: 40 });
    assert.equal(attributes.has('data-ready'), false);
    assert.equal(attributes.has('data-finishing'), true);
    assert.equal(timers.length, 1);
    assert.equal(timers[0].delay, 610);
    timers[0].callback();
    assert.equal(attributes.has('data-ready'), true);
});

await test('la carga lenta no añade ninguna espera artificial', (t) => {
    const { attributes, timers } = simulate(t, { elapsed: 900 });
    assert.equal(attributes.has('data-ready'), true);
    assert.equal(timers.length, 0);
});

for (const options of [
    { web: true },
    { reduced: true },
    { hidden: true },
    { timedOut: true },
    { noOrbit: true },
]) {
    await test(`retirada inmediata: ${Object.keys(options)[0]}`, (t) => {
        const { attributes, timers } = simulate(t, options);
        assert.equal(attributes.has('data-ready'), true);
        assert.equal(timers.length, 0);
    });
}
