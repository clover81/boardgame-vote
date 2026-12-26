import assert from 'node:assert/strict';
import test from 'node:test';
import { ACCOUNT_HEADER } from '../../resources/js/lib/account-guard.ts';
import {
    PushRequestError,
    pushRequestHeaders,
} from '../../resources/js/lib/push-subscription.ts';

await test('los avisos de la cuenta llevan la cuenta de la página', () => {
    const headers = pushRequestHeaders('xsrf', 7);

    assert.equal(headers[ACCOUNT_HEADER], '7');
    assert.equal(headers.Accept, 'application/json');
    assert.equal(headers['X-XSRF-TOKEN'], 'xsrf');
});

await test('los avisos de invitado no llevan cuenta: dependen del enlace', () => {
    for (const account of [undefined, null]) {
        assert.equal(
            ACCOUNT_HEADER in pushRequestHeaders('xsrf', account),
            false,
        );
    }
});

await test('distingue el cambio de cuenta de otros errores', () => {
    assert.equal(
        new PushRequestError(409, 'account_changed').accountChanged,
        true,
    );
    assert.equal(new PushRequestError(409).accountChanged, false);
    assert.equal(
        new PushRequestError(422, 'account_changed').accountChanged,
        false,
    );
    assert.equal(new PushRequestError(0).accountChanged, false);
});
