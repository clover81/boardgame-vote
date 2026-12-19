import assert from 'node:assert/strict';
import test from 'node:test';

import {
    meetupAnswerChoices,
    meetupAnswerClass,
    meetupAnswerLabel,
    meetupDateLabel,
    meetupTimeLabel,
    meetupTurnRange,
} from '../../resources/js/lib/meetup-public.ts';

await test('respuestas con su texto y su color', () => {
    assert.deepEqual(
        meetupAnswerChoices.map((choice) => choice.label),
        ['Sí', 'No', 'Quizás'],
    );
    assert.equal(meetupAnswerLabel(null), 'Pendiente');
    assert.equal(meetupAnswerLabel('maybe'), 'Quizás');
    assert.match(meetupAnswerClass('no'), /red/);
    assert.match(meetupAnswerClass(null), /zinc/);
});

await test('fecha completa con mayúscula y sin depender de la zona', () => {
    assert.equal(
        meetupDateLabel('2026-12-21'),
        'Lunes, 21 de diciembre de 2026',
    );
});

await test('hora sin segundos o por concretar', () => {
    assert.equal(meetupTimeLabel('17:30:00'), '17:30 h');
    assert.equal(meetupTimeLabel(null), 'Hora por concretar');
});

await test('jugadores posibles de un turno', () => {
    assert.equal(meetupTurnRange(3, 2), '3–5');
    assert.equal(meetupTurnRange(0, 2), 'Hasta 2');
});
