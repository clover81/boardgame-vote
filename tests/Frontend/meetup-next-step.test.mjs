import test from 'node:test';
import assert from 'node:assert/strict';
import { meetupNextStep } from '../../resources/js/lib/meetup-next-step.ts';

const meetup = {
    id: 7,
    status: 'open',
    has_second_game: true,
    skip_voting: false,
    can_edit: true,
    can_change_voting_mode: true,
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
// Lo que envía el servidor con todos los turnos resueltos.
const playedSteps = journey.steps.map((step) => ({ ...step, status: 'done' }));
const doneJourney = { ...journey, steps: playedSteps, completed: true };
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

    assert.match(step.text, /de las dos partidas/);
    assert.deepEqual(step.links, [
        {
            label: 'Votación primera partida',
            href: '/polls/11?back=%2Fdashboard',
        },
        {
            label: 'Votación segunda partida',
            href: '/polls/12?back=%2Fdashboard',
        },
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

const resultJourney = {
    ...journey,
    steps: journey.steps.map((step) => ({
        ...step,
        status:
            step.key === 'result'
                ? 'current'
                : step.key === 'play'
                  ? 'locked'
                  : 'done',
    })),
};
const closed = (id, slot, extra) => ({
    ...poll(id, slot, 'closed'),
    ...extra,
});

void test('Un empate en el juego 2 va antes que registrar la partida de la primera partida', () => {
    const step = meetupNextStep(
        meetup,
        [
            closed(11, 1, { winner: 'Azul' }),
            closed(12, 2, {
                is_tied: true,
                tied_games: ['Azul', 'Cascadia', 'Catan'],
            }),
        ],
        resultJourney,
    );

    assert.equal(step.label, 'Resolver empate');
    assert.equal(step.href, '/polls/12?from=meetup');
    assert.match(step.text, /^Primera partida: Azul\. /);
    assert.match(step.text, /empate entre Azul, Cascadia y Catan/);
});

void test('Con los dos juegos elegidos, el siguiente paso dice cuáles son', () => {
    const step = meetupNextStep(
        meetup,
        [closed(11, 1, { winner: 'Azul' }), closed(12, 2, { winner: 'Catan' })],
        resultJourney,
    );

    assert.equal(step.label, 'Registrar partida');
    assert.match(
        step.text,
        /^Primera partida: Azul\. Segunda partida: Catan\. /,
    );
});

void test('Con un solo juego, se nombra el elegido', () => {
    const step = meetupNextStep(
        { ...meetup, has_second_game: false },
        [closed(11, 1, { winner: 'Azul' })],
        resultJourney,
    );

    assert.match(step.text, /^Juego elegido: Azul\. Después de jugar/);
});

void test('Con un juego jugado y otro pendiente, se dice quién ganó y qué falta', () => {
    const step = meetupNextStep(
        meetup,
        [
            closed(11, 1, {
                winner: 'Azul',
                has_registered_play: true,
                plays: [{ game: 'Azul', winners: ['Miki'] }],
            }),
            closed(12, 2, { winner: 'Cascadia' }),
        ],
        resultJourney,
    );

    assert.equal(
        step.text,
        'Primera partida: Azul, ganó Miki. Segunda partida: Cascadia. Después de jugar, registra la segunda partida para cerrar el recorrido.',
    );
});

void test('Sesión completada: los ganadores de cada juego', () => {
    const step = meetupNextStep(
        meetup,
        [
            closed(11, 1, {
                has_registered_play: true,
                plays: [{ game: 'Azul', winners: ['Miki'] }],
            }),
            closed(12, 2, {
                has_registered_play: true,
                plays: [{ game: 'Cascadia', winners: ['Ana', 'Dani'] }],
            }),
        ],
        doneJourney,
    );

    assert.equal(
        step.text,
        '¡Sesión completada! Primera partida: Azul, ganó Miki. Segunda partida: Cascadia, ganaron Ana y Dani. Los invitados ya ven cómo fue.',
    );
});

void test('Antes de la sesión, abrir el borrador de la segunda partida va antes que registrar el juego 1', () => {
    const step = meetupNextStep(
        meetup,
        [closed(11, 1, { winner: 'Azul' }), poll(12, 2, 'draft')],
        resultJourney,
    );

    assert.equal(step.label, 'Revisar y abrir votación');
    assert.equal(step.href, '/polls/12?from=meetup&propuestas=1#candidatos');
    assert.match(
        step.text,
        /^Primera partida: Azul\. La votación de la segunda partida está en borrador/,
    );
});

void test('Antes de la sesión, preparar la votación de la segunda partida va antes que registrar el juego 1', () => {
    const step = meetupNextStep(
        meetup,
        [closed(11, 1, { winner: 'Azul' })],
        resultJourney,
    );

    assert.equal(step.label, 'Preparar votación');
    assert.match(step.text, /de la segunda partida/);
    assert.equal(
        step.href,
        '/polls/create?meetup_id=7&meetup_slot=2&propuestas=1#poll-candidates',
    );
    assert.match(
        step.text,
        /^Primera partida: Azul\. Siguiente paso: preparar la votación de la segunda partida\./,
    );
});

void test('Pasado el día, el borrador que quedó sin abrir no bloquea registrar la partida', () => {
    const step = meetupNextStep(
        { ...meetup, has_passed: true },
        [closed(11, 1, { winner: 'Azul' }), poll(12, 2, 'draft')],
        resultJourney,
    );

    assert.equal(step.label, 'Registrar partida');
    assert.equal(step.href, '/polls/11/register-play?from=meetup');
});

void test('Una partida cooperativa se resume con el resultado del equipo', () => {
    const step = meetupNextStep(
        { ...meetup, has_second_game: false },
        [
            closed(11, 1, {
                winner: 'Pandemic',
                has_registered_play: true,
                plays: [
                    { game: 'Pandemic', winners: [], team_result: 'won' },
                    { game: 'Spirit Island', winners: [], team_result: 'lost' },
                ],
            }),
        ],
        doneJourney,
    );

    assert.equal(
        step.text,
        '¡Sesión completada! Se jugó Pandemic, ganasteis todos; Spirit Island, ganó el juego. Los invitados ya ven cómo fue.',
    );
});

void test('Con varios juegos registrados desde la misma votación, salen todos', () => {
    const step = meetupNextStep(
        { ...meetup, has_second_game: false },
        [
            closed(11, 1, {
                winner: 'Azul',
                has_registered_play: true,
                plays: [
                    { game: 'Azul', winners: ['Miki'] },
                    { game: 'Catan', winners: ['Ana', 'Dani'] },
                ],
            }),
        ],
        doneJourney,
    );

    assert.equal(
        step.text,
        '¡Sesión completada! Se jugó Azul, ganó Miki; Catan, ganaron Ana y Dani. Los invitados ya ven cómo fue.',
    );
});

for (const { scenario, polls } of [
    { scenario: 'sin votación creada', polls: [] },
    { scenario: 'con la votación en borrador', polls: [poll(11, 1, 'draft')] },
]) {
    void test(`Pasado el día ${scenario}: se ofrece registrar sin votación, no "completada"`, () => {
        // Así llega desde la ficha de la sesión: ya no se edita, pero sí
        // se puede cambiar la modalidad.
        const step = meetupNextStep(
            {
                ...meetup,
                has_second_game: false,
                has_passed: true,
                can_edit: false,
            },
            polls,
            journey,
        );

        assert.doesNotMatch(step.text, /completada/);
        assert.equal(step.label, 'Registrar sin votación');
        assert.equal(step.href, '/meetups/7/voting');
        assert.equal(step.method, 'patch');
        assert.deepEqual(step.data, { skip_voting: true });
    });
}

void test('Sesión sin votación: registrar desde Inicio vuelve a Inicio', () => {
    const skip = { ...meetup, skip_voting: true, has_second_game: false };
    const open = {
        ...journey,
        steps: journey.steps.map((step) => ({ ...step, status: 'current' })),
    };

    assert.equal(
        meetupNextStep(skip, [], open, 'dashboard').href,
        '/plays/create?meetup=7&back=%2Fdashboard',
    );
    assert.equal(
        meetupNextStep(skip, [], open, 'meetup').href,
        '/plays/create?meetup=7',
    );
});

void test('Pasado el día, con la primera registrada y la segunda sin votación, no se anuncia el final', () => {
    const step = meetupNextStep(
        { ...meetup, has_passed: true },
        [
            closed(11, 1, {
                has_registered_play: true,
                plays: [{ game: 'Azul', winners: ['Miki'] }],
            }),
        ],
        { ...journey, steps: playedSteps, completed: false },
    );

    assert.doesNotMatch(step.text, /completada/);
    assert.equal(
        step.text,
        'Registro incompleto. Primera partida: Azul, ganó Miki. La segunda partida no llegó a votarse, así que no tiene partida registrada.',
    );
    assert.equal(step.href, undefined);
});

void test('Pasado el día, con la segunda votación en borrador, tampoco', () => {
    const step = meetupNextStep(
        { ...meetup, has_passed: true },
        [
            closed(11, 1, {
                has_registered_play: true,
                plays: [{ game: 'Azul', winners: ['Miki'] }],
            }),
            poll(12, 2, 'draft'),
        ],
        { ...journey, steps: playedSteps, completed: false },
    );

    assert.match(step.text, /^Registro incompleto\./);
    assert.match(step.text, /La segunda partida no llegó a votarse/);
});

void test('Dos partidas desde la primera votación no completan la sesión de dos turnos', () => {
    const step = meetupNextStep(
        { ...meetup, has_passed: true },
        [
            closed(11, 1, {
                has_registered_play: true,
                plays: [
                    { game: 'Azul', winners: ['Miki'] },
                    { game: 'Catan', winners: ['Ana'] },
                ],
            }),
        ],
        { ...journey, steps: playedSteps, completed: false },
    );

    assert.doesNotMatch(step.text, /completada/);
    assert.match(
        step.text,
        /Primera partida: Azul, ganó Miki; Catan, ganó Ana\./,
    );
});

void test('Sin votación, dos previstas y una registrada: se ofrece registrar la otra', () => {
    const skip = { ...meetup, skip_voting: true, has_passed: true };
    const step = meetupNextStep(skip, [], {
        ...journey,
        steps: playedSteps,
        completed: false,
    });

    assert.doesNotMatch(step.text, /completada/);
    assert.equal(step.label, 'Registrar otra partida');
    assert.equal(step.href, '/plays/create?meetup=7');
});

void test('Sin votación y con todas las previstas registradas, completada', () => {
    const skip = { ...meetup, skip_voting: true, has_passed: true };

    assert.equal(
        meetupNextStep(skip, [], doneJourney).text,
        '¡Sesión completada! Los invitados ya ven la partida.',
    );
});
