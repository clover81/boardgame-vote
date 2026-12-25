<?php

use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Str;

test('las votaciones antiguas «· Juego 1/2» pasan a «· Primera/Segunda partida» y se pueden revertir', function () {
    $owner = User::factory()->create();
    $poll = fn (string $name) => Poll::create([
        'created_by' => $owner->id,
        'name' => $name,
        'token' => Str::upper(Str::random(10)),
        'status' => 'draft',
    ]);
    $first = $poll('Sábado · Juego 1');
    $second = $poll('Sábado · Juego 2');
    $other = $poll('Juego 1 de la liga');
    $long = $poll(str_repeat('a', 240).' · Juego 2');

    $migration = require database_path('migrations/2026_12_25_100000_rename_poll_session_suffixes.php');
    $migration->up();

    expect($first->fresh()->name)->toBe('Sábado · Primera partida')
        ->and($second->fresh()->name)->toBe('Sábado · Segunda partida')
        ->and($other->fresh()->name)->toBe('Juego 1 de la liga')
        ->and($long->fresh()->name)->toBe(str_repeat('a', 230).' · Segunda partida');

    $migration->down();

    expect($first->fresh()->name)->toBe('Sábado · Juego 1')
        ->and($second->fresh()->name)->toBe('Sábado · Juego 2');
});
