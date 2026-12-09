<?php

use Illuminate\Support\Facades\Route;

test('web responses carry the security headers', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups')
        ->assertHeaderMissing('Strict-Transport-Security');
});

test('production responses ask browsers to stay on https', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get(route('login'))
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

test('a stricter referrer policy set by a route is kept', function () {
    Route::middleware('web')->get('/_test/no-referrer', fn () => response('ok')->header('Referrer-Policy', 'no-referrer'));

    $this->get('/_test/no-referrer')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
});
