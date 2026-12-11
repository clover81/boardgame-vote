import test from 'node:test';
import assert from 'node:assert/strict';
import {
    dragPose,
    entrancePose,
    isResting,
    MAX_ANGLE,
    restingState,
    springStep,
} from '../../resources/js/lib/swing-card.ts';

void test('Al tirar a la derecha la tarjeta gira desde la ranura hacia ese lado', () => {
    const pose = dragPose(60, 0, 300);

    assert.ok(pose.angle < 0);
    assert.ok(pose.x > 0);
});

void test('El giro y el desplazamiento tienen tope', () => {
    const pose = dragPose(5000, 5000, 10);

    assert.equal(pose.angle, -MAX_ANGLE);
    assert.ok(pose.x <= 28);
    assert.ok(pose.y <= 36);
});

void test('Al soltarla se balancea y vuelve al reposo', () => {
    let state = { ...restingState(), ...dragPose(120, 40, 200) };
    let crossedZero = false;
    let steps = 0;

    while (!isResting(state) && steps < 2000) {
        const next = springStep(state, 1 / 120);
        crossedZero ||=
            Math.sign(next.angle) !== Math.sign(state.angle) &&
            next.angle !== 0;
        state = next;
        steps++;
    }

    assert.ok(isResting(state), 'la tarjeta debe quedarse quieta');
    assert.ok(crossedZero, 'debe pasar al otro lado al menos una vez');
    assert.ok(steps < 600, 'debe asentarse en menos de cinco segundos');
});

void test('Al aparecer llega inclinada y se queda quieta en menos de dos segundos', () => {
    let state = entrancePose();
    let steps = 0;

    assert.ok(state.angle > 0);

    while (!isResting(state) && steps < 2000) {
        state = springStep(state, 1 / 120);
        steps++;
    }

    assert.ok(isResting(state));
    assert.ok(steps < 240);
});
