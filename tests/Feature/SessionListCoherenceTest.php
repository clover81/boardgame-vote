<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Support\FriendInvitations;
use App\Support\MeetupJourney;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Coherencia de las listas de sesiones: mismo orden en Inicio, Sesiones y
 * las invitaciones del amigo (día, hora y, sin hora, al final), la hora
 * llega a las tarjetas y las sesiones secundarias de Inicio dicen cuántos
 * han votado en cada partida.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->today = now('Europe/Madrid')->startOfDay();
    $this->meetup = fn (string $name, int $days, ?string $time, string $status = 'open', array $extra = []) => Meetup::create([
        'created_by' => $this->owner->id,
        'name' => $name,
        'starts_on' => $this->today->copy()->addDays($days)->toDateString(),
        'first_game_time' => $time,
        'status' => $status,
        ...$extra,
    ]);
});

test('el mismo día, las sesiones van por hora y las que no tienen hora al final', function () {
    $ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $friend = User::factory()->create();
    $friend->forceFill(['profile_player_id' => $ana->id])->save();

    // Creadas en desorden: el id no decide si hay hora.
    $evening = ($this->meetup)('Tarde', 3, '19:30');
    $noTime = ($this->meetup)('Sin hora', 3, null);
    $morning = ($this->meetup)('Mañana', 3, '10:00');
    $earlier = ($this->meetup)('Antes', 2, '22:00');
    foreach ([$evening, $noTime, $morning, $earlier] as $meetup) {
        $meetup->invitations()->create(['player_id' => $ana->id, 'display_name' => 'Ana']);
    }

    // Inicio: la próxima y las siguientes, en orden.
    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('nextMeetup.name', 'Antes')
            ->where('upcomingMeetups.0.name', 'Mañana')
            ->where('upcomingMeetups.0.first_game_time', fn ($time) => str_starts_with((string) $time, '10:00'))
            ->where('upcomingMeetups.1.name', 'Tarde')
            ->where('upcomingMeetups.2.name', 'Sin hora'));

    // Sesiones (de la más reciente a la más antigua: el mismo día, la más tarde primero).
    $this->actingAs($this->owner)->get(route('meetups.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetups.0.name', 'Tarde')
            ->where('meetups.1.name', 'Mañana')
            ->where('meetups.2.name', 'Sin hora')
            ->where('meetups.3.name', 'Antes')
            ->where('meetups.0.first_game_time', fn ($time) => str_starts_with((string) $time, '19:30')));

    // Invitaciones del amigo, con su hora.
    $cards = FriendInvitations::forUser($friend->fresh());
    expect(array_column($cards, 'name'))->toBe(['Antes', 'Mañana', 'Tarde', 'Sin hora'])
        ->and(substr((string) $cards[1]['first_game_time'], 0, 5))->toBe('10:00')
        ->and($cards[3]['first_game_time'])->toBeNull();
});

test('las sesiones secundarias de Inicio muestran los votos de cada partida', function () {
    ($this->meetup)('La próxima', 1, '17:00');
    $second = ($this->meetup)('Con votación', 5, '17:00', extra: ['has_second_game' => true, 'second_game_time' => '19:30']);
    $players = collect(['Ana', 'Bea', 'Carlos'])->map(fn ($name) => Player::create([
        'created_by' => $this->owner->id, 'name' => $name, 'is_active' => true,
    ]));
    foreach ($players as $player) {
        $second->invitations()->create(['player_id' => $player->id, 'display_name' => $player->name, 'first_game' => 'yes', 'second_game' => 'yes', 'responded_at' => now()]);
    }

    $poll = Poll::create([
        'created_by' => $this->owner->id,
        'name' => 'Con votación · Primera partida',
        'token' => Str::upper(Str::random(10)),
        'status' => 'open',
        'single_choice' => true,
        'ranking_slots' => 1,
        'meetup_id' => $second->id,
        'meetup_slot' => 1,
    ]);
    $game = Game::create(['name' => 'Azul', 'min_players' => 1, 'max_players' => 6, 'game_mode' => 'competitive', 'is_active' => true]);
    $candidate = $poll->candidates()->create(['game_id' => $game->id]);
    foreach ($players as $i => $player) {
        $participant = $poll->participants()->create(['player_id' => $player->id, 'display_name' => $player->name]);
        if ($i === 0) {
            $participant->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $candidate->id, 'position' => 1]);
        }
    }

    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('upcomingMeetups.0.name', 'Con votación')
            ->where('upcomingMeetups.0.has_second_game', true)
            ->where('upcomingMeetups.0.phase_label', 'Votación abierta')
            ->where('upcomingMeetups.0.vote_progress', [['slot' => 1, 'voted' => 1, 'total' => 3]]));
});

test('el progreso que se muestra sigue la fase real de la sesión', function () {
    $players = collect(['Ana', 'Bea'])->map(fn ($name) => Player::create([
        'created_by' => $this->owner->id, 'name' => $name, 'is_active' => true,
    ]));
    $game = Game::create(['name' => 'Azul', 'min_players' => 1, 'max_players' => 6, 'game_mode' => 'competitive', 'is_active' => true]);
    $other = Game::create(['name' => 'Catan', 'min_players' => 1, 'max_players' => 6, 'game_mode' => 'competitive', 'is_active' => true]);

    $make = function (string $name, int $days, string $status) use ($players) {
        $meetup = ($this->meetup)($name, $days, '17:00', $status);
        foreach ($players as $player) {
            $meetup->invitations()->create(['player_id' => $player->id, 'display_name' => $player->name, 'first_game' => 'yes', 'responded_at' => now()]);
        }

        return $meetup;
    };
    $poll = function (Meetup $meetup, string $status, array $picks, int $slot = 1) use ($players, $game, $other) {
        $poll = Poll::create([
            'created_by' => $this->owner->id, 'name' => $meetup->name.($slot === 1 ? ' · Primera partida' : ' · Segunda partida'),
            'token' => Str::upper(Str::random(10)), 'status' => $status,
            'single_choice' => true, 'ranking_slots' => 1,
            'meetup_id' => $meetup->id, 'meetup_slot' => $slot,
        ]);
        $candidates = [$poll->candidates()->create(['game_id' => $game->id]), $poll->candidates()->create(['game_id' => $other->id])];
        foreach ($players as $i => $player) {
            $participant = $poll->participants()->create(['player_id' => $player->id, 'display_name' => $player->name]);
            $participant->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $candidates[$picks[$i]]->id, 'position' => 1]);
        }

        return $poll;
    };

    $make('Confirmando', 1, 'open');
    $poll($make('Votando', 2, 'closed'), 'open', [0, 0]);
    $poll($make('Elegido', 3, 'closed'), 'closed', [0, 0]);
    $poll($make('Empate', 4, 'closed'), 'closed', [0, 1]);
    $played = $poll($make('Jugada', 5, 'closed'), 'closed', [0, 0]);
    Play::create(['created_by' => $this->owner->id, 'game_id' => $game->id, 'poll_id' => $played->id, 'played_at' => now()]);
    $make('Borrador', 6, 'draft');

    // Pasada, con la primera partida jugada sin registrar y la segunda aún
    // en votación: ni en Inicio ni en Sesiones hay progreso que seguir.
    $past = $make('Pasada', -1, 'closed');
    $past->forceFill(['has_second_game' => true])->save();
    $poll($past, 'closed', [0, 0]);
    $poll($past, 'open', [0, 1], 2);

    $phases = fn (array $meetups) => collect($meetups)->pluck('progress_phase', 'name')->all();

    $expected = [
        'Confirmando' => 'attendance',
        'Votando' => 'voting',
        'Elegido' => null,
        'Empate' => null,
        'Jugada' => null,
        'Borrador' => null,
    ];

    // La pasada con partida pendiente va delante en Inicio.
    $dashboard = $this->actingAs($this->owner)->get(route('dashboard'));
    expect([
        $dashboard->inertiaProps('nextMeetup.name') => $dashboard->inertiaProps('nextMeetup.progress_phase'),
        ...$phases($dashboard->inertiaProps('upcomingMeetups')),
    ])->toBe(['Pasada' => null, ...array_slice($expected, 0, 3, true)]);

    // Sesiones las lista de la más lejana a la más cercana.
    $index = $this->actingAs($this->owner)->get(route('meetups.index'));
    expect($phases($index->inertiaProps('meetups')))
        ->toBe([...array_reverse($expected, true), 'Pasada' => null]);

    // La segunda partida de la pasada sigue en votación: aun así, sin progreso.
    expect(MeetupJourney::forOrganizer($past->fresh())->progressPhase())->toBeNull();
});
