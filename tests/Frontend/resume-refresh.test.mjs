import assert from 'node:assert/strict';
import test from 'node:test';
import {
    RESUME_REFRESH_AFTER_MS,
    shouldRefreshOnResume,
} from '../../resources/js/lib/resume-refresh.ts';

await test('se refresca al volver solo si estuvo fuera el tiempo suficiente', () => {
    assert.equal(shouldRefreshOnResume(null, 100_000), false);
    assert.equal(
        shouldRefreshOnResume(100_000, 100_000 + RESUME_REFRESH_AFTER_MS - 1),
        false,
    );
    assert.equal(
        shouldRefreshOnResume(100_000, 100_000 + RESUME_REFRESH_AFTER_MS),
        true,
    );
    assert.equal(shouldRefreshOnResume(0, 10 * 60_000), true);
});
