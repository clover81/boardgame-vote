import test from 'node:test';
import assert from 'node:assert/strict';
import { pollResultShareText } from '../../resources/js/lib/poll-result-share.ts';

const poll = (overrides = {}) => ({
    name: 'Viernes · Juego 2',
    session_position: 2,
    single_choice: false,
    ranking_slots: 3,
    scoring_version: 2,
    tie_break_outcome: null,
    candidates: [
        { id: 1, game: { id: 10 }, expansion: { id: 5, name: 'Mar' } },
        { id: 2, game: { id: 20 }, expansion: null },
        { id: 3, game: { id: 30 }, expansion: null },
    ],
    ...overrides,
});

const result = (candidate, name, points, rank, extra = {}) => ({
    candidate_id: candidate,
    game: { id: candidate * 10, name, image_url: null },
    first_votes: 0,
    second_votes: 0,
    third_votes: 0,
    points,
    rank,
    is_winner: false,
    is_top_tie: false,
    ...extra,
});

await test('Ganador con expansión, resto de juegos y enlace', () => {
    const text = pollResultShareText(
        poll(),
        [
            result(1, 'Catan', 7, 1, { is_winner: true }),
            result(2, 'Azul', 1, 2),
            result(3, 'Brass', 0, 3),
        ],
        'https://example.test/r',
    );

    assert.equal(
        text,
        [
            '🎲 *Viernes*',
            'Segunda partida',
            '',
            '🏆 *Catan + Mar* · 7\u00A0puntos',
            '2.º\u00A0·\u00A01\u00A0punto — Azul',
            '',
            '🎬 Resultados y tutoriales en este enlace:',
            'https://example.test/r',
            '¡Échales un vistazo antes de la partida!',
        ].join('\n'),
    );
});

await test('Empate con desempate en marcha, contado en votos', () => {
    const text = pollResultShareText(
        poll({
            name: 'Partida',
            session_position: null,
            ranking_slots: 1,
            tie_break_outcome: {
                poll_id: 9,
                status: 'open',
                has_counted_votes: false,
                draw_game_ids: [],
                winner: null,
            },
        }),
        [
            result(2, 'Azul', 2, 1, { is_top_tie: true }),
            result(3, 'Brass', 2, 1, { is_top_tie: true }),
        ],
        null,
    );

    assert.equal(
        text,
        [
            '🎲 *Partida*',
            '',
            '🤝 *Empate con 2\u00A0votos:* Azul y Brass',
            'Hay una votación de desempate en marcha.',
        ].join('\n'),
    );
});

await test('Sin votos', () => {
    assert.equal(
        pollResultShareText(poll(), [result(2, 'Azul', 0, 1)], null),
        'La votación terminó sin votos.',
    );
});
