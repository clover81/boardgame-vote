import assert from 'node:assert/strict';
import test from 'node:test';
import { createAccountPushCheck } from '../../resources/js/lib/account-push-device.ts';

const page = (id, key = 'clave') => ({
    props: {
        auth: { user: id === null ? null : { id } },
        push_public_key: key,
    },
});

await test('pregunta una vez por cuenta, en cualquier pantalla', async () => {
    const calls = [];
    const note = createAccountPushCheck(async (account) => calls.push(account));

    note(page(1));
    note(page(1));
    note(page(null));
    note(page(1));
    assert.deepEqual(calls, [1]);

    // Otra cuenta en el mismo navegador (sesión anterior caducada).
    note(page(2));
    assert.deepEqual(calls, [1, 2]);
});

await test('sin cuenta o sin avisos configurados no pregunta', () => {
    const calls = [];
    const note = createAccountPushCheck(async (account) => calls.push(account));

    note(page(null));
    note(page(3, null));
    note(undefined);
    assert.deepEqual(calls, []);
});

await test('si falla la conexión, vuelve a intentarlo en la siguiente pantalla', async () => {
    let fail = true;
    const calls = [];
    const note = createAccountPushCheck(async (account) => {
        calls.push(account);
        if (fail) throw new Error('offline');
    });

    note(page(4));
    await new Promise((resolve) => setTimeout(resolve));
    fail = false;
    note(page(4));
    note(page(4));
    assert.deepEqual(calls, [4, 4]);
});
