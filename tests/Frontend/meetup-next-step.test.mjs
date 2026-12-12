import test from 'node:test';
import assert from 'node:assert/strict';
import { meetupNextStep } from '../../resources/js/lib/meetup-next-step.ts';

const meetup = {
    id: 7,
    status: 'open',
    has_second_game: true,
    skip_voting: false,
    can_edit: true,
};
const journey = {
    slot: 1,
    steps: [
        { key: 'attendance', status: 'done' },
        { key: 'voting', status: 'current' },
        { key: 'result', status: 'locked' },
        { key: 'play', status: 'locked' },
    ],
};
const poll = (id, slot, status = 'open') => ({
    id,
    status,
    meetup_slot: slot,
    has_registered_play: false,
});

void test('Con las dos votaciones abiertas, un botón para cada juego en orden', () => {
    const step = meetupNextStep(
        meetup,
        [poll(12, 2), poll(11, 1)],
        journey,
        'dashboard',
    );

    assert.match(step.text, /juego 1 y del juego 2/);
    assert.deepEqual(step.links, [
        { label: 'Votación juego 1', href: '/polls/11?back=%2Fdashboard' },
        { label: 'Votación juego 2', href: '/polls/12?back=%2Fdashboard' },
    ]);
});

void test('Con una sola votación abierta se mantiene un único botón', () => {
    const step = meetupNextStep(
        meetup,
        [poll(11, 1), poll(12, 2, 'draft')],
        journey,
    );

    assert.equal(step.links, undefined);
    assert.equal(step.href, '/polls/11?from=meetup');
});
