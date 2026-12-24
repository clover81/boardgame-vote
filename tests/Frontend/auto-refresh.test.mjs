import assert from 'node:assert/strict';
import test from 'node:test';

import {
    AUTO_REFRESH_INTERVAL_MS,
    autoRefreshDue,
    updatedAgoLabel,
} from '../../resources/js/lib/auto-refresh.ts';

await test('se actualiza cuando han pasado los segundos indicados', () => {
    assert.equal(autoRefreshDue(0, AUTO_REFRESH_INTERVAL_MS - 1), false);
    assert.equal(autoRefreshDue(0, AUTO_REFRESH_INTERVAL_MS), true);
    assert.equal(autoRefreshDue(0, 14_999, 15_000), false);
    assert.equal(autoRefreshDue(0, 15_000, 15_000), true);
});

await test('dice hace cuánto se actualizó, sin segundos que cambien sin parar', () => {
    assert.equal(updatedAgoLabel(0, 59_999), 'Actualizado ahora');
    assert.equal(updatedAgoLabel(0, 60_000), 'Actualizado hace 1 min');
    assert.equal(updatedAgoLabel(0, 59 * 60_000), 'Actualizado hace 59 min');
    assert.equal(updatedAgoLabel(0, 2 * 3_600_000), 'Actualizado hace 2 h');
    // Un reloj que va hacia atrás no da tiempos negativos.
    assert.equal(updatedAgoLabel(10_000, 0), 'Actualizado ahora');
});
