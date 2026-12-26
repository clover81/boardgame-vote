import assert from 'node:assert/strict';
import test from 'node:test';
import {
    PAGE_UNREACHABLE,
    SAVE_UNCONFIRMED,
    SERVER_UNREACHABLE,
    guardNetworkError,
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

const fail = (visit) => visit.onNetworkError(new Error('Network error'));

await test('un guardado y una recarga a la misma dirección se avisan cada uno', () => {
    const shown = [];
    const show = (message) => shown.push(message);
    const url = new URL('http://localhost/meetups/7');
    const save = { url, method: 'put', onNetworkError: () => {} };
    const refresh = {
        url,
        method: 'get',
        async: true,
        onNetworkError: () => {},
    };
    guardNetworkError(save, show);
    guardNetworkError(refresh, show);

    // Falla primero el guardado, con la recarga ya en marcha.
    assert.equal(fail(save), false);
    assert.deepEqual(shown, [SAVE_UNCONFIRMED]);

    // La recarga en segundo plano no avisa y sigue su curso normal.
    assert.equal(fail(refresh), undefined);
    assert.deepEqual(shown, [SAVE_UNCONFIRMED]);
});

await test('y en el orden contrario, igual', () => {
    const shown = [];
    const url = 'http://localhost/meetups/7';
    const refresh = { url, method: 'get', async: true };
    const save = { url, method: 'put' };
    guardNetworkError(refresh, (m) => shown.push(m));
    guardNetworkError(save, (m) => shown.push(m));

    fail(refresh);
    fail(save);
    assert.deepEqual(shown, [SAVE_UNCONFIRMED]);
});

await test('un formulario con su propio aviso no recibe otro', () => {
    const shown = [];
    let own = 0;
    const save = {
        url: '/plays',
        method: 'post',
        onNetworkError: () => {
            own++;
            return false;
        },
    };
    guardNetworkError(save, (m) => shown.push(m));

    assert.equal(fail(save), false);
    assert.equal(own, 1);
    assert.deepEqual(shown, []);
});

await test('un enlace normal (onNetworkError vacío) sí recibe el aviso', () => {
    const shown = [];
    const link = {
        url: '/plays',
        method: 'get',
        onNetworkError: () => undefined,
    };
    guardNetworkError(link, (m) => shown.push(m));

    assert.equal(fail(link), false);
    assert.deepEqual(shown, [PAGE_UNREACHABLE]);
});
