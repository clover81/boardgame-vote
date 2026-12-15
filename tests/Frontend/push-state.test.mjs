import test from 'node:test';
import assert from 'node:assert/strict';
import { pushStateFromServer } from '../../resources/js/lib/push-subscription.ts';

void test('solo se da por activado si el servidor lo confirma', () => {
    assert.equal(pushStateFromServer(true), 'on');
    assert.equal(pushStateFromServer(false), 'off');
    // Respuesta vacía o sin el dato: no se sabe, nunca «activado».
    assert.equal(pushStateFromServer(null), 'unknown');
});
