import assert from 'node:assert/strict';
import test from 'node:test';
import {
    PAGE_UNREACHABLE,
    SAVE_UNCONFIRMED,
    SERVER_UNREACHABLE,
    createVisitLog,
    networkErrorMessage,
} from '../../resources/js/lib/network-error.ts';

await test('un envío sin conexión no afirma que no se haya guardado', () => {
    for (const method of ['post', 'put', 'patch', 'delete']) {
        assert.equal(networkErrorMessage({ method }), SAVE_UNCONFIRMED);
    }
    assert.match(SAVE_UNCONFIRMED, /No hemos podido confirmar el guardado/);
    assert.doesNotMatch(SAVE_UNCONFIRMED, /No se ha guardado/);
});

await test('una navegación avisa de que no se ha podido abrir la página', () => {
    assert.equal(networkErrorMessage({ method: 'get' }), PAGE_UNREACHABLE);
});

await test('iniciar o cerrar sesión no habla de guardar', () => {
    for (const url of [
        '/login',
        '/logout',
        '/two-factor-challenge',
        'http://localhost/register',
    ]) {
        assert.equal(
            networkErrorMessage({ method: 'post', url }),
            SERVER_UNREACHABLE,
        );
    }
    assert.equal(
        networkErrorMessage({ method: 'post', url: '/login-history' }),
        SAVE_UNCONFIRMED,
    );
});

await test('lo que va en segundo plano no avisa', () => {
    assert.equal(networkErrorMessage({ method: 'get', prefetch: true }), null);
    assert.equal(networkErrorMessage({ method: 'get', async: true }), null);
    assert.equal(networkErrorMessage(undefined), null);
    // Un envío en segundo plano sí: puede haberse guardado o no.
    assert.equal(
        networkErrorMessage({ method: 'post', async: true }),
        SAVE_UNCONFIRMED,
    );
});

await test('reconoce la visita que falla por su dirección, sin #', () => {
    const log = createVisitLog(2);
    const save = {
        url: new URL('http://localhost/plays#arriba'),
        method: 'post',
    };
    log.note(save);

    assert.equal(log.take('http://localhost/plays'), save);
    assert.equal(log.take('http://localhost/plays'), undefined);
});

await test('olvida las visitas terminadas y no crece sin límite', () => {
    const log = createVisitLog(2);
    const a = { url: 'http://localhost/a' };
    const b = { url: 'http://localhost/b' };
    const c = { url: 'http://localhost/c' };
    log.note(a);
    log.note(b);
    log.forget(b);
    assert.equal(log.take('http://localhost/b'), undefined);

    log.note(b);
    log.note(c);
    assert.equal(log.take('http://localhost/a'), undefined);
    assert.equal(log.take('http://localhost/c'), c);
});
