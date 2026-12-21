import assert from 'node:assert/strict';
import test from 'node:test';
import { checkWithTimeout } from '../../resources/js/lib/app-start.ts';

await test('devuelve el resultado si la comprobación responde a tiempo', async () => {
    const result = await checkWithTimeout(async () => ({ url: '/m/1' }), 50);
    assert.deepEqual(result, { status: 'done', value: { url: '/m/1' } });
});

await test('una red que no termina se corta y permite reintentar', async () => {
    let aborted = false;
    const result = await checkWithTimeout(
        (signal) =>
            new Promise(() => {
                signal.addEventListener('abort', () => {
                    aborted = true;
                });
            }),
        20,
    );
    assert.deepEqual(result, { status: 'unreachable' });
    assert.equal(aborted, true);
});

await test('un fallo de red también ofrece reintentar', async () => {
    const result = await checkWithTimeout(async () => {
        throw new TypeError('Failed to fetch');
    }, 50);
    assert.deepEqual(result, { status: 'unreachable' });
});

await test('sin avisos activos el resultado vacío no es un fallo', async () => {
    const result = await checkWithTimeout(async () => null, 50);
    assert.deepEqual(result, { status: 'done', value: null });
});
