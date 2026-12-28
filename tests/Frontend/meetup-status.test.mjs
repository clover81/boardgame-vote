import assert from 'node:assert/strict';
import test from 'node:test';
import {
    meetupPlaysLabel,
    meetupStatusStyle,
} from '../../resources/js/lib/meetup-status.ts';

const upcoming = { past: false, cancelled: false };
const past = { past: true, cancelled: false };

await test('antes de jugar se ven las partidas previstas', () => {
    assert.equal(meetupPlaysLabel(2, 0, upcoming), '2 partidas');
    assert.equal(meetupPlaysLabel(1, 0, upcoming), '1 partida');
});

await test('después, las registradas frente a las previstas', () => {
    assert.equal(meetupPlaysLabel(2, 2, past), '2 de 2 partidas registradas');
    assert.equal(meetupPlaysLabel(2, 1, past), '1 de 2 partidas registradas');
    assert.equal(meetupPlaysLabel(2, 0, past), '0 de 2 partidas registradas');
    assert.equal(meetupPlaysLabel(1, 1, past), '1 de 1 partida registrada');
});

await test('una partida registrada antes de la fecha ya cuenta', () => {
    assert.equal(
        meetupPlaysLabel(2, 1, upcoming),
        '1 de 2 partidas registradas',
    );
});

await test('sin votación se pueden registrar más de las previstas', () => {
    assert.equal(
        meetupPlaysLabel(1, 3, past),
        '3 partidas registradas (1 prevista)',
    );
    assert.equal(
        meetupPlaysLabel(2, 3, past),
        '3 partidas registradas (2 previstas)',
    );
});

await test('una cancelada solo muestra las previstas', () => {
    assert.equal(
        meetupPlaysLabel(2, 0, { past: true, cancelled: true }),
        '2 partidas',
    );
});

await test('cada estado conserva su estilo', () => {
    assert.equal(meetupStatusStyle('Completada', true, 'open'), 'completed');
    assert.equal(meetupStatusStyle('Completada', true, 'closed'), 'completed');
    assert.equal(
        meetupStatusStyle('Falta registrar partida', false, 'closed'),
        'open',
    );
    assert.equal(meetupStatusStyle('Votación abierta', false, 'open'), 'open');
    assert.equal(meetupStatusStyle(null, false, 'cancelled'), 'cancelled');
    assert.equal(meetupStatusStyle(null, false, 'draft'), 'draft');
});
