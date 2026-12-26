import assert from 'node:assert/strict';
import test from 'node:test';
import { holdBottomNav } from '../../resources/js/lib/bottom-nav-presence.ts';

const root = () => {
    const classes = new Set();
    return {
        classes,
        classList: {
            add: (name) => classes.add(name),
            remove: (name) => classes.delete(name),
        },
    };
};

await test('marca la página mientras haya alguna barra montada', () => {
    const html = root();
    const first = holdBottomNav(html);
    const second = holdBottomNav(html);
    assert.equal(html.classes.has('has-app-bottom-nav'), true);

    // Al cambiar de pantalla se monta la nueva antes de quitar la anterior.
    first();
    assert.equal(html.classes.has('has-app-bottom-nav'), true);
    first();
    assert.equal(html.classes.has('has-app-bottom-nav'), true);

    second();
    assert.equal(html.classes.has('has-app-bottom-nav'), false);
});
