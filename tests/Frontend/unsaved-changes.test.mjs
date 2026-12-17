import assert from 'node:assert/strict';
import test from 'node:test';
import { effectScope, nextTick, ref } from 'vue';
import { useUnsavedChanges } from '../../resources/js/composables/useUnsavedChanges.ts';

void test('el aviso de recarga solo se mantiene mientras hay cambios pendientes', async () => {
    const scope = effectScope();
    const dirty = ref(false);
    const target = new EventTarget();
    const canLeave = () =>
        target.dispatchEvent(new Event('beforeunload', { cancelable: true }));

    globalThis.window = target;
    try {
        scope.run(() => useUnsavedChanges(() => dirty.value));
        assert.equal(canLeave(), true);

        dirty.value = true;
        await nextTick();
        assert.equal(canLeave(), false);

        dirty.value = false;
        await nextTick();
        assert.equal(canLeave(), true);

        dirty.value = true;
        await nextTick();
        assert.equal(canLeave(), false);
    } finally {
        scope.stop();
        delete globalThis.window;
    }
    assert.equal(canLeave(), true);
});
