import assert from 'node:assert/strict';
import test from 'node:test';
import {
    ACCOUNT_HEADER,
    notePageAccount,
} from '../../resources/js/lib/account-guard.ts';
import {
    quickAddPlayer,
    RETRY_MESSAGE,
    withPlayer,
} from '../../resources/js/lib/player-quick-add.ts';

const reply = (status, body) => async (url, init) => {
    reply.last = { url, init };

    return new Response(JSON.stringify(body), { status });
};

const data = { name: 'Ana', submission_key: 'clave-1' };

await test('envía la cuenta de la página y la clave del envío', async () => {
    notePageAccount({ props: { auth: { user: { id: 7 } } } });
    await quickAddPlayer(
        data,
        reply(200, { player: { id: 3, name: 'Ana', color: 'violet' } }),
    );

    assert.equal(reply.last.url, '/players');
    assert.equal(reply.last.init.method, 'POST');
    assert.equal(reply.last.init.headers[ACCOUNT_HEADER], '7');
    assert.equal(reply.last.init.headers.Accept, 'application/json');
    assert.deepEqual(JSON.parse(reply.last.init.body), data);
});

await test('devuelve el jugador guardado de su propia respuesta', async () => {
    const player = { id: 42, name: 'Ana María', color: null };

    assert.deepEqual(await quickAddPlayer(data, reply(200, { player })), {
        kind: 'created',
        player,
    });
});

await test('un jugador incompleto en la respuesta no se añade', async () => {
    for (const player of [{ id: 42 }, { id: 42, name: 7, color: null }]) {
        assert.equal(
            (await quickAddPlayer(data, reply(200, { player }))).kind,
            'failed',
        );
    }
});

await test('una respuesta sin jugador no marca a nadie', async () => {
    assert.deepEqual(await quickAddPlayer(data, reply(200, {})), {
        kind: 'failed',
        message: RETRY_MESSAGE,
    });
});

await test('el error de validación va al campo', async () => {
    assert.deepEqual(
        await quickAddPlayer(
            data,
            reply(422, { errors: { name: ['El nombre es obligatorio.'] } }),
        ),
        { kind: 'invalid', message: 'El nombre es obligatorio.' },
    );
});

await test('el cambio de cuenta en otra pestaña se explica', async () => {
    const outcome = await quickAddPlayer(
        data,
        reply(409, { message: 'Has cambiado de cuenta.', reason: 'x' }),
    );

    assert.deepEqual(outcome, {
        kind: 'failed',
        message: 'Has cambiado de cuenta.',
    });
});

await test('sin conexión se puede reintentar sin duplicar', async () => {
    const outcome = await quickAddPlayer(data, async () => {
        throw new TypeError('Failed to fetch');
    });

    assert.deepEqual(outcome, { kind: 'failed', message: RETRY_MESSAGE });
});

await test('la sesión caducada pide recargar', async () => {
    const outcome = await quickAddPlayer(data, reply(419, {}));

    assert.match(outcome.message, /caducado/);
});

await test('el jugador nuevo entra en la lista por orden de nombre', () => {
    const list = [
        { id: 1, name: 'Ana', color: 'violet' },
        { id: 2, name: 'Carlos', color: 'teal' },
    ];

    assert.deepEqual(
        withPlayer(list, { id: 9, name: 'bea', color: 'pink' }).map(
            (player) => player.id,
        ),
        [1, 9, 2],
    );
    // La lista original no cambia.
    assert.equal(list.length, 2);
});

await test('un reintento no repite al jugador en la lista', () => {
    const list = [{ id: 9, name: 'Bea', color: 'pink' }];

    assert.deepEqual(withPlayer(list, { id: 9, name: 'Bea', color: 'pink' }), [
        { id: 9, name: 'Bea', color: 'pink' },
    ]);
});

await test('dos jugadores con el mismo nombre siguen el orden de alta', () => {
    const list = [{ id: 5, name: 'Ana', color: 'violet' }];

    assert.deepEqual(
        withPlayer(list, { id: 3, name: 'Ana', color: 'pink' }).map(
            (player) => player.id,
        ),
        [3, 5],
    );
});
