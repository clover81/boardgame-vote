import assert from 'node:assert/strict';
import test from 'node:test';

import { wantsViewTransition } from '../../resources/js/lib/view-transition.ts';

await test('cambiar de pantalla usa el fundido', () => {
    assert.equal(wantsViewTransition({ method: 'get' }, false), true);
    assert.equal(wantsViewTransition({}, false), true);
});

await test('guardar, recargar en parte o quedarse en la página no lo usa', () => {
    assert.equal(wantsViewTransition({ method: 'post' }, false), false);
    assert.equal(wantsViewTransition({ method: 'patch' }, false), false);
    assert.equal(wantsViewTransition({ only: ['meetup'] }, false), false);
    assert.equal(wantsViewTransition({ except: ['games'] }, false), false);
    assert.equal(wantsViewTransition({ preserveState: true }, false), false);
    assert.equal(wantsViewTransition({ preserveScroll: true }, false), false);
    assert.equal(wantsViewTransition({ prefetch: true }, false), false);
});

await test('con «reducir movimiento» nunca hay fundido', () => {
    assert.equal(wantsViewTransition({ method: 'get' }, true), false);
});
