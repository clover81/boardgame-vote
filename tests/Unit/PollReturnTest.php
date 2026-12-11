<?php

use App\Support\PollReturn;

it('allows returning to the known pages', function (string $back) {
    expect(PollReturn::query($back))->toBe(['back' => $back]);
})->with(['/dashboard', '/statistics', '/games', '/games?collection_id=1', '/games/3', '/polls?status=closed']);

it('refuses unknown or external destinations', function (mixed $back) {
    expect(PollReturn::query($back))->toBe([]);
})->with(['https://example.com', '//example.com', '/dashboard/otra', '/players/3', null]);
