import assert from 'node:assert/strict';
import test from 'node:test';

import {
    currentJourneyPhase,
    dashboardDayTile,
    daysUntil,
    longDashboardDate,
    meetupProgressRows,
    meetupTime,
    otherYear,
    playerInitials,
    whenLabel,
} from '../../resources/js/lib/dashboard.ts';

await test('cuándo es la sesión', () => {
    const today = '2026-12-19';

    assert.equal(daysUntil('2026-12-22', today), 3);
    assert.equal(whenLabel('2026-12-18', today), 'Ayer');
    assert.equal(whenLabel('2026-12-15', today), 'Hace 4 días');
    assert.equal(whenLabel('2026-12-19', today), 'Hoy');
    assert.equal(whenLabel('2026-12-20', today), 'Mañana');
    assert.equal(whenLabel('2026-12-25', today), 'En 6 días');
    assert.equal(whenLabel('2026-12-26', today), 'El 26 dic');
    // El cambio de hora no descuadra los días.
    assert.equal(daysUntil('2027-04-01', '2027-03-20'), 12);
});

await test('fechas largas y casilla del día', () => {
    assert.equal(longDashboardDate('2026-12-22'), 'martes, 22 de diciembre');
    assert.deepEqual(dashboardDayTile('2026-09-05'), { day: 5, month: 'sept' });
});

await test('fase actual y la siguiente sin contar las saltadas', () => {
    const journey = {
        steps: [
            { key: 'a', label: 'Asistencia', status: 'done' },
            { key: 'v', label: 'Votación', status: 'current' },
            { key: 'r', label: 'Resultado', status: 'skipped' },
            { key: 'p', label: 'Partida', status: 'locked' },
        ],
    };

    assert.deepEqual(currentJourneyPhase(journey), {
        index: 2,
        total: 4,
        label: 'Votación',
        next: 'partida',
    });
    assert.equal(currentJourneyPhase(null), null);
});

await test('progreso: votos por juego o respuestas, según la fase', () => {
    assert.deepEqual(
        meetupProgressRows({
            progress_phase: 'voting',
            invitations_count: 4,
            responded_count: 3,
            vote_progress: [
                { slot: 1, voted: 2, total: 3 },
                { slot: 2, voted: 0, total: 0 },
            ],
        }).map((row) => [row.label, row.rate, row.aria]),
        [
            [
                'Primera partida: 2 de 3 han votado',
                67,
                'Votos recibidos de la primera partida',
            ],
            [
                'Segunda partida: 0 de 0 han votado',
                0,
                'Votos recibidos de la segunda partida',
            ],
        ],
    );
    assert.deepEqual(
        meetupProgressRows({
            progress_phase: 'attendance',
            invitations_count: 4,
            responded_count: 1,
        }),
        [
            {
                key: 'attendance',
                voting: false,
                label: '1 de 4 han respondido',
                rate: 25,
                aria: 'Respuestas recibidas',
            },
        ],
    );
    assert.deepEqual(
        meetupProgressRows({
            progress_phase: 'attendance',
            invitations_count: 0,
            responded_count: 0,
        }),
        [],
    );
    // Con dos partidas y solo una votándose, se dice cuál.
    assert.deepEqual(
        meetupProgressRows({
            progress_phase: 'voting',
            invitations_count: 3,
            responded_count: 3,
            has_second_game: true,
            vote_progress: [{ slot: 2, voted: 0, total: 3 }],
        }).map((row) => [row.label, row.aria]),
        [
            [
                'Segunda partida: 0 de 3 han votado',
                'Votos recibidos de la segunda partida',
            ],
        ],
    );
    // En las listas, la etiqueta accesible nombra la sesión.
    const voting = {
        progress_phase: 'voting',
        invitations_count: 4,
        responded_count: 4,
        vote_progress: [{ slot: 1, voted: 5, total: 4 }],
    };
    assert.equal(
        meetupProgressRows(voting, 'Sesión de Reyes')[0].aria,
        'Votos recibidos de Sesión de Reyes',
    );
    assert.equal(meetupProgressRows(voting, 'Sesión de Reyes')[0].rate, 100);
});

await test('sin progreso en borradores ni con el juego elegido, empate o partida', () => {
    // El servidor da la fase: borrador, juego elegido, empate, partida
    // registrada o sesión pasada no tienen progreso que mostrar, aunque
    // haya respuestas o votos guardados.
    for (const progress_phase of [null, undefined]) {
        assert.deepEqual(
            meetupProgressRows({
                progress_phase,
                invitations_count: 5,
                responded_count: 2,
                vote_progress: [],
            }),
            [],
        );
    }
    // Con la votación cerrada ya no se muestran respuestas.
    assert.deepEqual(
        meetupProgressRows({
            progress_phase: null,
            invitations_count: 5,
            responded_count: 5,
            has_second_game: true,
        }),
        [],
    );
});

await test('hora de la sesión y año solo si no es el actual', () => {
    assert.equal(meetupTime('17:00:00'), '17:00');
    assert.equal(meetupTime('09:30'), '09:30');
    assert.equal(meetupTime(null), null);
    assert.equal(otherYear('2026-01-04', '2026-12-25'), null);
    assert.equal(otherYear('2025-12-28', '2026-01-02'), '2025');
    assert.equal(otherYear('2027-01-04', '2026-12-25'), '2027');
});

await test('iniciales de los jugadores', () => {
    const players = [
        { name: 'María Fernández' },
        { name: 'Marcos' },
        { name: 'Ana' },
    ];

    assert.equal(playerInitials(players, 'Ana'), 'A');
    assert.equal(playerInitials(players, 'María Fernández'), 'MF');
    assert.equal(playerInitials(players, 'Marcos'), 'Ma');
});
