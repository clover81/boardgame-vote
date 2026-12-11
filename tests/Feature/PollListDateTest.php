<?php

use App\Models\Meetup;
use App\Models\Poll;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('la lista de votaciones muestra la fecha de la quedada y no la de creación', function () {
    $this->withoutVite();
    $owner = User::factory()->create();

    $meetup = Meetup::create([
        'created_by' => $owner->id,
        'name' => 'Domingo tranquilo',
        'starts_on' => '2026-12-20',
        'status' => 'open',
    ]);
    Poll::create([
        'created_by' => $owner->id,
        'name' => 'Domingo tranquilo · Juego 1',
        'token' => 'LISTDATE1',
        'status' => 'open',
        'meetup_id' => $meetup->id,
        'meetup_slot' => 1,
    ]);
    Poll::create([
        'created_by' => $owner->id,
        'name' => 'Votación suelta',
        'token' => 'LISTDATE2',
        'status' => 'draft',
    ]);

    $this->actingAs($owner)
        ->get(route('polls.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('polls', fn ($polls) => collect($polls)->pluck('meetup_date', 'name')->sortKeys()->all() === [
                'Domingo tranquilo · Juego 1' => '2026-12-20',
                'Votación suelta' => null,
            ]));
});
