import assert from 'node:assert/strict';
import test from 'node:test';

import {
    canRegisterPollPlay,
    formatPollDate,
    groupPollList,
    pollGameLabel,
    pollPrimaryActionLabel,
    pollRegisterIsSecondary,
    pollSecondaryActionCount,
    splitGroupByStatus,
    pollStatusLabel,
} from '../../resources/js/lib/poll-list.ts';

const poll = (id, extra = {}) => ({
    id,
    name: `Votación ${id}`,
    token: `T${id}`,
    status: 'draft',
    session_position: null,
    can_prepare_second_game: false,
    prepare_second_meetup_game_url: null,
    linked_poll_id: null,
    linked_poll_status: null,
    tie_break_for_poll_id: null,
    participants_count: 3,
    candidates_count: 2,
    has_registered_play: false,
    votes_count: 0,
    delete_block_reason: null,
    created_at: '2026-11-01T10:00:00Z',
    meetup_date: null,
    meetup: null,
    ...extra,
});

await test('agrupa por sesión y ordena juego 1, desempate y juego 2', () => {
    const meetup = { id: 7, name: 'Sesión' };
    const groups = groupPollList([
        poll(3, { meetup, session_position: 2, meetup_date: '2026-12-01' }),
        poll(4, { tie_break_for_poll_id: 1 }),
        poll(1, { meetup, session_position: 1 }),
        poll(9),
    ]);

    assert.equal(groups.length, 2);
    assert.equal(groups[0].kind, 'meetup');
    assert.equal(groups[0].title, 'Sesión');
    assert.equal(groups[0].date, '2026-12-01T12:00:00');
    assert.deepEqual(
        groups[0].polls.map((item) => item.id),
        [1, 4, 3],
    );
    assert.equal(groups[1].kind, 'single');
});

await test('une las sesiones de dos juegos y toma el nombre del primero', () => {
    const groups = groupPollList([
        poll(2, {
            name: 'Tarde · Juego 2',
            session_position: 2,
            linked_poll_id: 1,
        }),
        poll(1, {
            name: 'Tarde · Juego 1',
            session_position: 1,
            linked_poll_id: 2,
        }),
    ]);

    assert.equal(groups.length, 1);
    assert.equal(groups[0].key, 'session-1');
    assert.equal(groups[0].title, 'Tarde');
    assert.deepEqual(
        groups[0].polls.map((item) => item.id),
        [1, 2],
    );
});

await test('un desempate de una votación suelta va en su propia tarjeta', () => {
    const groups = groupPollList([
        poll(1),
        poll(2, { tie_break_for_poll_id: 1 }),
    ]);

    assert.deepEqual(
        groups.map((group) => group.key),
        ['poll-1', 'poll-2'],
    );
});

await test('etiquetas de juego, estado y acción', () => {
    const group = { polls: [poll(1, { session_position: 2 })] };

    assert.equal(
        pollGameLabel(poll(5, { tie_break_for_poll_id: 1 }), group),
        'Desempate de la segunda partida',
    );
    assert.equal(
        pollGameLabel(poll(5, { tie_break_for_poll_id: 8 }), group),
        'Desempate',
    );
    assert.equal(
        pollGameLabel(poll(5, { session_position: 1 }), group),
        'Primera partida',
    );
    assert.equal(pollGameLabel(poll(5), group), 'Votación');
    assert.equal(pollStatusLabel('open'), 'Abierta');
    assert.equal(
        pollPrimaryActionLabel({ status: 'closed' }),
        'Ver resultados',
    );
    assert.equal(pollPrimaryActionLabel({ status: 'draft' }), 'Ver votación');
});

await test('acciones secundarias y registro de partida', () => {
    const closed = poll(1, { status: 'closed' });

    assert.equal(canRegisterPollPlay(closed), true);
    assert.equal(
        canRegisterPollPlay({ ...closed, has_registered_play: true }),
        false,
    );
    assert.equal(
        canRegisterPollPlay({ ...closed, tie_break_for_poll_id: 4 }),
        false,
    );
    assert.equal(pollSecondaryActionCount(closed), 1);
    assert.equal(
        pollSecondaryActionCount(
            poll(2, { can_prepare_second_game: true, linked_poll_id: 3 }),
        ),
        2,
    );
});

await test('con empate, lo primero es resolverlo; registrar queda en segundo plano', () => {
    const tied = poll(1, { status: 'closed', is_tied: true });

    assert.equal(pollPrimaryActionLabel(tied), 'Resolver empate');
    assert.equal(pollRegisterIsSecondary(tied), true);
    // Se puede seguir registrando lo que de verdad se jugó.
    assert.equal(canRegisterPollPlay(tied), true);

    // Con la partida ya registrada, el empate se decidió al jugar.
    assert.equal(
        pollPrimaryActionLabel({ ...tied, has_registered_play: true }),
        'Ver resultados',
    );

    const decided = poll(2, { status: 'closed', is_tied: false });
    assert.equal(pollPrimaryActionLabel(decided), 'Ver resultados');
    assert.equal(pollRegisterIsSecondary(decided), false);
    assert.equal(
        pollPrimaryActionLabel(poll(3, { status: 'open', is_tied: true })),
        'Gestionar votos',
    );
});

await test('filtro de estado en una sesión con votaciones abierta y cerrada', () => {
    const polls = [
        poll(1, { status: 'closed', session_position: 1 }),
        poll(2, { status: 'open', session_position: 2 }),
    ];

    assert.deepEqual(splitGroupByStatus(polls, 'all'), {
        shown: polls,
        others: [],
    });
    assert.deepEqual(splitGroupByStatus(polls, 'open'), {
        shown: [polls[1]],
        others: [polls[0]],
    });
    assert.deepEqual(splitGroupByStatus(polls, 'closed'), {
        shown: [polls[0]],
        others: [polls[1]],
    });
});

await test('fecha de la tarjeta', () => {
    assert.equal(formatPollDate(null), 'Sin fecha');
    assert.equal(formatPollDate('2026-12-01T12:00:00'), '1 dic 2026');
});
