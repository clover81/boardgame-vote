import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const asset = (path) =>
    readFileSync(new URL(`../../public${path}`, import.meta.url));

const manifest = JSON.parse(asset('/site.webmanifest').toString('utf8'));

const assertPng = (path, size) => {
    const png = asset(path);
    assert.equal(png.subarray(0, 8).toString('hex'), '89504e470d0a1a0a');
    assert.equal(png.readUInt32BE(16), size);
    assert.equal(png.readUInt32BE(20), size);
};

await test('Clover conserva su identidad al cambiar el icono', () => {
    assert.equal(manifest.id, '/dashboard');
    assert.equal(manifest.start_url, '/app');
    assert.equal(manifest.scope, '/');
    assert.equal(manifest.background_color, '#100c17');
    assert.equal(manifest.theme_color, '#100c17');
    assert.deepEqual(manifest.icons, [
        {
            src: '/icons/signature-192.png',
            sizes: '192x192',
            type: 'image/png',
            purpose: 'any',
        },
        {
            src: '/icons/signature-512.png',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'any',
        },
        {
            src: '/icons/signature-maskable-512.png',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'maskable',
        },
    ]);
    for (const shortcut of manifest.shortcuts) {
        assert.equal(shortcut.icons[0].src, manifest.icons[0].src);
    }
});

await test('los iconos PNG tienen las dimensiones declaradas', () => {
    for (const icon of manifest.icons) {
        assertPng(icon.src, Number(icon.sizes.split('x')[0]));
    }
    assertPng('/icons/signature-180.png', 180);
});
