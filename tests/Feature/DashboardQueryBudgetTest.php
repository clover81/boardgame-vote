<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Un panel con todo a la vez: la quedada de mañana con sus dos votaciones
 * cerradas (una con ganador y otra empatada), la de ayer con la partida
 * pendiente, otras próximas y varias partidas pendientes.
 */
beforeEach(function () {
    $this->withoutVite();
    // Todas las votaciones comparten segundo de creación.
    $this->freezeTime();
    $this->owner = User::factory()->create();
    $today = now('Europe/Madrid')->startOfDay();

    $players = collect(['Ana', 'Miki', 'Leo'])->map(fn ($name) => Player::create([
        'created_by' => $this->owner->id, 'name' => $name, 'is_active' => true,
    ]));
    $games = collect(['Azul', 'Cascadia', 'Wingspan'])->map(fn ($name) => Game::create([
        'name' => $name, 'min_players' => 1, 'max_players' => 5, 'game_mode' => 'competitive', 'is_active' => true,
    ]));

    $meetup = function (string $name, int $days, string $status, bool $second = false) use ($today, $players) {
        $meetup = Meetup::create([
            'created_by' => $this->owner->id,
            'name' => $name,
            'starts_on' => $today->copy()->addDays($days)->toDateString(),
            'status' => $status,
            'has_second_game' => $second,
        ]);
        foreach ($players as $player) {
            $meetup->invitations()->create([
                'player_id' => $player->id, 'display_name' => $player->name,
                'responded_at' => now(), 'first_game' => 'yes', 'second_game' => 'yes',
            ]);
        }

        return $meetup;
    };

    // Cada jugador vota a un juego: [0, 0, 1] da ganador y [0, 1, 2], empate.
    $poll = function (?Meetup $meetup, int $slot, array $picks) use ($players, $games) {
        $poll = Poll::create([
            'created_by' => $this->owner->id,
            'name' => 'Votación '.Str::random(4),
            'token' => Str::upper(Str::random(10)),
            'status' => 'closed',
            'single_choice' => true,
            'ranking_slots' => 1,
            'meetup_id' => $meetup?->id,
            'meetup_slot' => $meetup ? $slot : null,
        ]);
        $candidates = $games->map(fn ($game) => $poll->candidates()->create(['game_id' => $game->id]));
        foreach ($players as $i => $player) {
            $participant = $poll->participants()->create(['player_id' => $player->id, 'display_name' => $player->name]);
            $participant->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $candidates[$picks[$i]]->id, 'position' => 1]);
        }

        return $poll;
    };

    $next = $meetup('Mañana', 1, 'closed', second: true);
    $poll($next, 1, [0, 0, 1]);
    $poll($next, 2, [0, 1, 2]);

    $yesterday = $meetup('Ayer', -1, 'closed');
    $poll($yesterday, 1, [1, 1, 0]);

    $meetup('Dentro de una semana', 7, 'open');
    $meetup('Borrador', 14, 'draft');

    $this->pendingIds = collect(range(1, 5))
        ->map(fn ($i) => $poll(null, 1, $i % 2 ? [0, 0, 1] : [0, 1, 2])->id)
        ->reverse()->values()->all();

    $played = Play::create(['created_by' => $this->owner->id, 'game_id' => $games[0]->id, 'played_at' => $today->copy()->subDays(10)]);
    $played->players()->attach($players->pluck('id')->mapWithKeys(fn ($id) => [$id => ['is_winner' => $id === $players[0]->id]])->all());
});

test('el panel se resuelve con un número acotado de consultas y los mismos datos', function () {
    DB::enableQueryLog();
    $response = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk();

    // Medido: 57 consultas antes de reutilizar cálculos, 37 después.
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(40);

    expect(array_column($response->inertiaProps('pendingPlays'), 'id'))->toBe($this->pendingIds);

    $response->assertInertia(fn (Assert $page) => $page
        // La de ayer, con la partida pendiente, va delante.
        ->where('nextMeetup.name', 'Ayer')
        ->where('nextMeetup.polls.0.winner', 'Cascadia')
        ->where('nextMeetup.polls.0.is_tied', false)
        ->where('upcomingMeetups.0.name', 'Mañana')
        ->where('upcomingMeetups.0.phase_label', fn ($label) => is_string($label))
        ->has('pendingPlays', 5)
        ->where('pendingPlays', fn ($plays) => collect($plays)->where('is_tied', true)->count() === 2
            && collect($plays)->where('is_tied', false)->count() === 3));
});

test('Inicio muestra las cinco votaciones abiertas más recientes aunque coincida la hora', function () {
    $ids = collect(range(1, 6))->map(fn ($i) => Poll::create([
        'created_by' => $this->owner->id,
        'name' => 'Abierta '.$i,
        'token' => Str::upper(Str::random(10)),
        'status' => 'open',
    ])->id);

    $response = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk();

    expect(array_column($response->inertiaProps('openPolls'), 'id'))
        ->toBe($ids->reverse()->take(5)->values()->all());
});
