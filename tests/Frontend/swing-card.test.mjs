import test from 'node:test';
import assert from 'node:assert/strict';
import {
    entrancePose,
    isResting,
    restingState,
    springStep,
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

void test('Pasa un poco al otro lado y se queda quieta enseguida', () => {
    let state = entrancePose();
    let overshoot = 0;
    let stillAt = null;
    let steps = 0;

    while (!isResting(state) && steps < 2000) {
        state = springStep(state, 1 / 120);
        steps++;
        overshoot = Math.max(overshoot, state.angle);

        if (Math.abs(state.angle) >= 0.2) {
            stillAt = null;
        } else if (stillAt === null) {
            stillAt = steps / 120;
        }
    }

    assert.ok(isResting(state));
    assert.ok(overshoot > 0.5, 'debe balancearse al otro lado');
    assert.ok(overshoot < 2, 'el rebote debe ser corto');
    assert.ok(
        stillAt < 0.6,
        'a la vista debe quedarse quieta en medio segundo',
    );
    assert.ok(
        steps < 180,
        'debe pararse del todo en menos de un segundo y medio',
    );
});

void test('En reposo no se mueve', () => {
    assert.deepEqual(run(restingState(), 1), restingState());
});
