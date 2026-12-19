import test from 'node:test';
import assert from 'node:assert/strict';
import { bggRange } from '../../resources/js/lib/bgg-ranges.ts';

await test('Conserva los rangos válidos de BGG', () => {
    assert.deepEqual(bggRange(2, 4, 255), { min: 2, max: 4 });
    assert.deepEqual(bggRange(30, 30), { min: 30, max: 30 });
});

await test('Descarta valores que no son enteros positivos o superan el máximo', () => {
    assert.deepEqual(bggRange(0, 4, 255), { min: null, max: 4 });
    assert.deepEqual(bggRange(2, 256, 255), { min: 2, max: null });
    assert.deepEqual(bggRange(1.5, null), { min: null, max: null });
    assert.deepEqual(bggRange('2', 4), { min: null, max: 4 });
});

await test('Descarta entero un rango invertido', () => {
    assert.deepEqual(bggRange(5, 2, 255), { min: null, max: null });
    assert.deepEqual(bggRange(90, 60), { min: null, max: null });
});
