import assert from 'node:assert/strict';
import test from 'node:test';

import {
    currentJourneyPhase,
    dashboardDayTile,
    daysUntil,
    longDashboardDate,
    meetupProgressRows,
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

await test('progreso: votos por juego o respuestas', () => {
    assert.deepEqual(
        meetupProgressRows({
            invitations_count: 4,
            responded_count: 3,
            vote_progress: [
                { slot: 1, voted: 2, total: 3 },
                { slot: 2, voted: 0, total: 0 },
            ],
        }).map((row) => [row.label, row.rate, row.aria]),
        [
            [
                'Primera partida: 2/3 han votado',
                67,
                'Votos recibidos de la primera partida',
            ],
            [
                'Segunda partida: 0/0 han votado',
                0,
                'Votos recibidos de la segunda partida',
            ],
        ],
    );
    assert.deepEqual(
        meetupProgressRows({ invitations_count: 4, responded_count: 1 }),
        [
            {
                key: 'attendance',
                voting: false,
                label: '1/4 han respondido',
                rate: 25,
                aria: 'Respuestas recibidas',
            },
        ],
    );
    assert.deepEqual(
        meetupProgressRows({ invitations_count: 0, responded_count: 0 }),
        [],
    );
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
