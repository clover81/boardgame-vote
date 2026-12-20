import test from 'node:test';
import assert from 'node:assert/strict';
import {
    entrancePose,
    isResting,
    restingState,
    springStep,
    vSwingCard,
} from '../../resources/js/lib/swing-card.ts';

const run = (state, seconds) => {
    let current = state;

    for (let i = 0; i < seconds * 120; i++) {
        current = springStep(current, 1 / 120);
    }

    return current;
};

void test('Llega inclinada hacia la izquierda desde la ranura', () => {
    assert.ok(entrancePose().angle < 0);
    assert.ok(!isResting(entrancePose()));
});

void test('Rebota dos veces de forma amortiguada y se estabiliza', () => {
    let state = entrancePose();
    let overshoot = 0;
    let secondSwing = 0;
    let stillAt = null;
    let steps = 0;

    while (!isResting(state) && steps < 2000) {
        state = springStep(state, 1 / 120);
        steps++;
        overshoot = Math.max(overshoot, state.angle);
        if (overshoot > 0) {
            secondSwing = Math.min(secondSwing, state.angle);
        }

        if (Math.abs(state.angle) >= 0.2) {
            stillAt = null;
        } else if (stillAt === null) {
            stillAt = steps / 120;
        }
    }

    assert.ok(isResting(state));
    assert.ok(overshoot > 1.7 && overshoot < 2.3, 'primer rebote visible');
    assert.ok(secondSwing < -0.3 && secondSwing > -0.7, 'segundo rebote suave');
    assert.ok(stillAt >= 0.6 && stillAt < 0.8, 'reposo visual en 600–800 ms');
    assert.ok(
        steps < 180,
        'debe pararse del todo en menos de un segundo y medio',
    );
});

void test('En reposo no se mueve', () => {
    assert.deepEqual(run(restingState(), 1), restingState());
});

// Se simula únicamente el reloj y el elemento. La directiva es la misma que
// se monta en Vue, incluido el pivote, el ciclo de vida y el movimiento reducido.
function harness(t, reduced = false) {
    const media = { matches: reduced };
    const frames = new Map();
    const classes = new Set();
    let next = 0;
    const globals = {
        window: { matchMedia: () => media },
        requestAnimationFrame: (callback) => {
            frames.set(++next, callback);
            return next;
        },
        cancelAnimationFrame: (id) => frames.delete(id),
    };

    for (const [name, value] of Object.entries(globals)) {
        const original = Object.getOwnPropertyDescriptor(globalThis, name);
        Object.defineProperty(globalThis, name, {
            configurable: true,
            value,
        });
        t.after(() => {
            if (original) {
                Object.defineProperty(globalThis, name, original);
            } else {
                delete globalThis[name];
            }
        });
    }

    const element = {
        style: {},
        classList: {
            add: (name) => classes.add(name),
            remove: (name) => classes.delete(name),
        },
        querySelector: () => ({ offsetTop: 16, offsetHeight: 10 }),
    };
    const frame = (now) => {
        // Los callbacks inscritos mientras se ejecuta este fotograma quedan
        // para el siguiente, igual que requestAnimationFrame en el navegador.
        const pending = Array.from(frames.values());
        frames.clear();
        for (const callback of pending) {
            callback(now);
        }
    };

    return { element, frame, media, frames, classes };
}

void test('La entrada es opcional y respeta el movimiento reducido', (t) => {
    const h = harness(t);
    vSwingCard.mounted(h.element, { value: false });
    assert.equal(h.frames.size, 0);
    h.media.matches = true;
    vSwingCard.mounted(h.element, { value: true });
    assert.equal(h.frames.size, 0);
    assert.deepEqual(h.element.style, {});
});

void test('El pivote está en la ranura y no se repite al actualizar', (t) => {
    const h = harness(t);
    vSwingCard.mounted(h.element, { value: true });
    assert.equal(h.element.style.transformOrigin, '50% 21px');
    assert.match(h.element.style.transform, /rotate\(-8deg\)/);
    assert.ok(h.classes.has('is-swinging'));
    const transform = h.element.style.transform;

    vSwingCard.updated(h.element, { value: true });
    assert.equal(h.frames.size, 1);
    assert.equal(h.element.style.transform, transform);

    // Si hay un fotograma muy lento, no reanuda el balanceo a cámara lenta.
    h.frame(performance.now() + 1500);
    assert.equal(h.frames.size, 0);
    assert.equal(h.element.style.transform, '');
    assert.equal(h.element.style.transformOrigin, '');
    assert.equal(h.classes.size, 0);
});

void test('Desactivar la tarjeta, desmontarla o reducir movimiento limpia el muelle', (t) => {
    const h = harness(t);

    vSwingCard.mounted(h.element, { value: true });
    vSwingCard.updated(h.element, { value: false });
    assert.equal(h.frames.size, 0);
    assert.equal(h.element.style.transform, '');

    vSwingCard.mounted(h.element, { value: true });
    vSwingCard.unmounted(h.element);
    assert.equal(h.frames.size, 0);
    assert.equal(h.classes.size, 0);

    vSwingCard.mounted(h.element, { value: true });
    h.media.matches = true;
    h.frame(performance.now());
    assert.equal(h.frames.size, 0);
    assert.equal(h.element.style.transformOrigin, '');
    assert.equal(h.classes.size, 0);
});
