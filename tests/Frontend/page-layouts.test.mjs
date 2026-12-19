import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import test from 'node:test';

import { pageLayoutKeys } from '../../resources/js/lib/page-layouts.ts';

const rules = JSON.parse(
    readFileSync(
        new URL('../../resources/js/page-layouts.json', import.meta.url),
        'utf8',
    ),
);

void test('las páginas de invitado y públicas no cargan el diseño de la aplicación', () => {
    for (const page of [
        'vote/show',
        'meetups/public',
        'meetups/access',
        'join/show',
        'catalog/index',
        'catalog/show',
        'alerts/show',
        'auth/Login',
        'Welcome',
    ]) {
        assert.deepEqual(pageLayoutKeys(page, rules), [], page);
    }
});

void test('el resto de páginas usa su diseño, de fuera hacia dentro', () => {
    assert.deepEqual(pageLayoutKeys('Dashboard', rules), ['app']);
    assert.deepEqual(pageLayoutKeys('meetups/show', rules), ['app']);
    assert.deepEqual(pageLayoutKeys('auth/ForgotPassword', rules), ['auth']);
    assert.deepEqual(pageLayoutKeys('settings/Profile', rules), [
        'app',
        'settings',
    ]);
});

void test('ninguna página importa un diseño: los pone app.ts y así se pueden precargar', () => {
    const pagesDir = new URL('../../resources/js/', import.meta.url);
    const offenders = readdirSync(new URL('pages/', pagesDir), {
        recursive: true,
    })
        .filter((file) => String(file).endsWith('.vue'))
        .filter((file) =>
            /from '@\/layouts\/(AppLayout|AuthLayout|settings\/Layout)\.vue'/.test(
                readFileSync(
                    new URL(`pages/${String(file)}`, pagesDir),
                    'utf8',
                ),
            ),
        );

    assert.deepEqual(offenders, []);
});
