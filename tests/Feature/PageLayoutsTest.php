<?php

use App\Support\PageLayouts;

// Carpeta pública propia: sin compilación de Vite salvo que la prueba la cree.
beforeEach(function () {
    $this->publicPath = sys_get_temp_dir().'/page-layouts-'.uniqid();
    mkdir($this->publicPath.'/build', recursive: true);
    app()->usePublicPath($this->publicPath);
});

afterEach(function () {
    @unlink($this->publicPath.'/build/manifest.json');
    @rmdir($this->publicPath.'/build');
    @rmdir($this->publicPath);
});

test('las páginas de invitado no precargan el diseño de la aplicación', function (string $component) {
    expect(PageLayouts::viteEntries($component))->toBe([]);
})->with(['vote/show', 'meetups/public', 'join/show', 'catalog/index', 'catalog/show', 'auth/Login', 'Welcome']);

test('el resto de páginas precarga su diseño, de fuera hacia dentro', function () {
    expect(PageLayouts::viteEntries('Dashboard'))->toBe(['resources/js/layouts/AppLayout.vue'])
        ->and(PageLayouts::viteEntries('auth/ForgotPassword'))->toBe(['resources/js/layouts/AuthLayout.vue'])
        ->and(PageLayouts::viteEntries('settings/Profile'))->toBe([
            'resources/js/layouts/AppLayout.vue',
            'resources/js/layouts/settings/Layout.vue',
        ]);
});

test('un diseño que no está en el manifiesto de Vite se omite en vez de romper la página', function () {
    file_put_contents($this->publicPath.'/build/manifest.json', json_encode([
        'resources/js/layouts/settings/Layout.vue' => ['file' => 'assets/Layout.js'],
    ]));

    expect(PageLayouts::viteEntries('settings/Profile'))->toBe(['resources/js/layouts/settings/Layout.vue']);
});
