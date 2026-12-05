import test from 'node:test';
import assert from 'node:assert/strict';
import { getPollReturnUrl } from '../../resources/js/lib/poll-return.ts';

const gameUrl = (returnUrl) =>
    `/games/10?poll_return=${encodeURIComponent(returnUrl)}`;

void test('La ficha conserva el origen de la sesión al volver a la votación', () => {
    assert.equal(
        getPollReturnUrl(gameUrl('/polls/42?from=meetup')),
        '/polls/42?from=meetup',
    );
});

void test('La ficha conserva los filtros permitidos y descarta rutas externas', () => {
    assert.equal(
        getPollReturnUrl(gameUrl('/polls/42?from=history&back=%2Fstatistics')),
        '/polls/42?from=history&back=%2Fstatistics',
    );
    assert.equal(
        getPollReturnUrl(
            gameUrl('/polls/42?from=meetup&back=https%3A%2F%2Fexample.com'),
        ),
        '/polls/42?from=meetup',
    );
    assert.equal(
        getPollReturnUrl(gameUrl('https://example.com/polls/42?from=meetup')),
        null,
    );
});
