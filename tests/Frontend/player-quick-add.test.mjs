import assert from 'node:assert/strict';
import test from 'node:test';
import {
    ACCOUNT_HEADER,
    notePageAccount,
} from '../../resources/js/lib/account-guard.ts';
import {
    quickAddPlayer,
    RETRY_MESSAGE,
} from '../../resources/js/lib/player-quick-add.ts';

const reply = (status, body) => async (url, init) => {
    reply.last = { url, init };

    return new Response(JSON.stringify(body), { status });
};

const data = { name: 'Ana', submission_key: 'clave-1' };

await test('envía la cuenta de la página y la clave del envío', async () => {
    notePageAccount({ props: { auth: { user: { id: 7 } } } });
    await quickAddPlayer(data, reply(200, { player: { id: 3 } }));

    assert.equal(reply.last.url, '/players');
    assert.equal(reply.last.init.method, 'POST');
    assert.equal(reply.last.init.headers[ACCOUNT_HEADER], '7');
    assert.equal(reply.last.init.headers.Accept, 'application/json');
    assert.deepEqual(JSON.parse(reply.last.init.body), data);
});

await test('devuelve el jugador de su propia respuesta', async () => {
    assert.deepEqual(
        await quickAddPlayer(data, reply(200, { player: { id: 42 } })),
        { kind: 'created', playerId: 42 },
    );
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
