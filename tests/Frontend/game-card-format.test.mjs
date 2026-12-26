import assert from 'node:assert/strict';
import test from 'node:test';
import {
    formatComplexity,
    formatComplexityPrecise,
    formatPlayDate,
} from '../../resources/js/lib/game-card-format.ts';

await test('mismos textos que el formateo anterior de cada ficha', () => {
    assert.equal(
        formatPlayDate('2026-03-07'),
        new Date('2026-03-07T12:00:00').toLocaleDateString('es-ES', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        }),
    );
    assert.equal(formatPlayDate(null), 'Nunca');
    for (const value of [2.456, '3.8', 1]) {
        assert.equal(
            formatComplexity(value),
            Number(value).toLocaleString('es-ES', {
                minimumFractionDigits: 1,
                maximumFractionDigits: 1,
            }),
        );
    }
    assert.equal(formatComplexityPrecise('2.5'), '2,50');
});
