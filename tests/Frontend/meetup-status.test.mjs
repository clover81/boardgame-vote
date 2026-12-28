import assert from 'node:assert/strict';
import test from 'node:test';
import {
    meetupPlaysLabel,
    meetupStatusStyle,
} from '../../resources/js/lib/meetup-status.ts';

const upcoming = { past: false, cancelled: false };
const past = { past: true, cancelled: false };

await test('antes de jugar se ven las partidas previstas', () => {
    assert.equal(meetupPlaysLabel(2, 0, 0, upcoming), '2 partidas');
    assert.equal(meetupPlaysLabel(1, 0, 0, upcoming), '1 partida');
});

await test('una partida por turno: basta con las registradas', () => {
    assert.equal(meetupPlaysLabel(2, 2, 2, past), '2 partidas registradas');
    assert.equal(meetupPlaysLabel(1, 1, 1, past), '1 partida registrada');
});

await test('dos partidas del mismo turno no son dos de dos', () => {
    assert.equal(
        meetupPlaysLabel(2, 2, 1, past),
        '2 partidas registradas · 1 de 2 turnos',
    );
});

await test('con turnos a medias, se dicen aparte', () => {
    assert.equal(
        meetupPlaysLabel(2, 1, 1, past),
        '1 partida registrada · 1 de 2 turnos',
    );
    assert.equal(meetupPlaysLabel(2, 0, 0, past), 'Sin partidas registradas');
});

await test('una partida registrada antes de la fecha ya cuenta', () => {
    assert.equal(
        meetupPlaysLabel(2, 1, 1, upcoming),
        '1 partida registrada · 1 de 2 turnos',
    );
});

await test('más partidas que turnos, con todos resueltos', () => {
    assert.equal(
        meetupPlaysLabel(1, 3, 1, past),
        '3 partidas registradas en 1 turno',
    );
    assert.equal(
        meetupPlaysLabel(2, 3, 2, past),
        '3 partidas registradas en 2 turnos',
    );
});

await test('sin votación las partidas no se reparten en turnos', () => {
    assert.equal(meetupPlaysLabel(2, 1, null, past), '1 partida registrada');
    assert.equal(meetupPlaysLabel(1, 3, null, past), '3 partidas registradas');
    assert.equal(
        meetupPlaysLabel(2, 0, null, past),
        'Sin partidas registradas',
    );
});

await test('una cancelada solo muestra las previstas', () => {
    assert.equal(
        meetupPlaysLabel(2, 0, 0, { past: true, cancelled: true }),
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
    // Registro incompleto, discreto: nunca el verde de «en marcha».
    assert.equal(
        meetupStatusStyle('Registro incompleto', false, 'open'),
        'closed',
    );
    assert.equal(meetupStatusStyle(null, false, 'draft'), 'draft');
    assert.equal(meetupStatusStyle('Pasada', false, 'open'), 'closed');
});
