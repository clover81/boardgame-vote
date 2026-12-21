import assert from 'node:assert/strict';
import test from 'node:test';
import { formatAppVersion } from '../../resources/js/lib/app-version.ts';

await test('la versión es la fecha de compilación en hora de Madrid', () => {
    assert.equal(
        formatAppVersion('2026-12-21T10:30:00Z'),
        'Versión del 21 dic 2026, 11:30',
    );
    // Verano: UTC+2, y el cambio de día cuenta.
    assert.equal(
        formatAppVersion('2026-07-03T22:05:00Z'),
        'Versión del 4 jul 2026, 00:05',
    );
    assert.equal(formatAppVersion('no-es-fecha'), null);
});
