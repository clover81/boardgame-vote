<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Poll;
use App\Models\User;
use App\Support\MeetupJourney;
use App\Support\MeetupPlayTally;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

// Sesiones completadas: todos los turnos previstos con su partida. El
// listado lo dice también en las antiguas, con las partidas registradas
// de verdad, y la ficha cambia «Siguiente paso» por el resumen.

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->game = Game::create(['name' => 'Azul', 'min_players' => 1, 'max_players' => 4, 'game_mode' => 'competitive', 'is_active' => true]);
});

function completedMeetup(User $owner, int $daysAgo, array $attributes = []): Meetup
{
    return Meetup::create([
        'created_by' => $owner->id,
        'name' => 'Sesión hace '.$daysAgo.' días',
        'starts_on' => now('Europe/Madrid')->subDays($daysAgo)->toDateString(),
        'status' => 'closed',
        ...$attributes,
    ]);
}

function completedPoll(Meetup $meetup, int $slot, string $status = 'closed', array $attributes = []): Poll
{
    return Poll::create([
        'created_by' => $meetup->created_by,
        'name' => $meetup->name.' · Juego '.$slot,
        'token' => Str::upper(Str::random(10)),
        'status' => $status,
        'single_choice' => true,
        'ranking_slots' => 1,
        'meetup_id' => $meetup->id,
        'meetup_slot' => $slot,
        ...$attributes,
    ]);
}

function completedPlay(Meetup $meetup, Game $game, ?Poll $poll = null): Play
{
    return Play::create([
        'created_by' => $meetup->created_by,
        'game_id' => $game->id,
        'played_at' => $meetup->starts_on,
        'poll_id' => $poll?->id,
        'meetup_id' => $poll === null ? $meetup->id : null,
    ]);
}

/** Cada caso: una sesión y lo que debe decir de ella el listado. */
function completedScenarios(User $owner, Game $game): array
{
    // Dos partidas previstas y registradas, hace dos meses.
    $both = completedMeetup($owner, 60, ['has_second_game' => true]);
    completedPlay($both, $game, completedPoll($both, 1));
    completedPlay($both, $game, completedPoll($both, 2));

    // Solo la primera de dos, hace dos meses: pasada, no completada.
    $half = completedMeetup($owner, 61, ['has_second_game' => true]);
    completedPlay($half, $game, completedPoll($half, 1));
    completedPoll($half, 2);

    // La segunda nunca llegó a votarse.
    $noSecondPoll = completedMeetup($owner, 62, ['has_second_game' => true]);
    completedPlay($noSecondPoll, $game, completedPoll($noSecondPoll, 1));

    // Desempate: la partida se registró desde la votación de desempate.
    $tied = completedMeetup($owner, 63);
    $original = completedPoll($tied, 1);
    $round = Poll::create([
        'created_by' => $owner->id, 'name' => 'Desempate', 'token' => Str::upper(Str::random(10)),
        'status' => 'closed', 'single_choice' => true, 'ranking_slots' => 1,
        'tie_break_for_poll_id' => $original->id,
    ]);
    completedPlay($tied, $game, $round);

    // Desempate aún abierto: el turno no está resuelto.
    $roundOpen = completedMeetup($owner, 64);
    $openOriginal = completedPoll($roundOpen, 1);
    Poll::create([
        'created_by' => $owner->id, 'name' => 'Desempate', 'token' => Str::upper(Str::random(10)),
        'status' => 'open', 'single_choice' => true, 'ranking_slots' => 1,
        'tie_break_for_poll_id' => $openOriginal->id,
    ]);

    // Sin votación, con más partidas de las previstas.
    $skipped = completedMeetup($owner, 90, ['skip_voting' => true]);
    foreach (range(1, 3) as $ignored) {
        completedPlay($skipped, $game);
    }

    // Sin votación y sin partidas.
    $skippedEmpty = completedMeetup($owner, 91, ['skip_voting' => true]);

    // Cancelada: nunca completada, aunque tuviera una votación jugada.
    $cancelled = completedMeetup($owner, 92, ['status' => 'cancelled']);
    completedPlay($cancelled, $game, completedPoll($cancelled, 1));

    // Abierta (nunca se cerró) pero con su partida: completada igual.
    $stillOpen = completedMeetup($owner, 93, ['status' => 'open']);
    completedPlay($stillOpen, $game, completedPoll($stillOpen, 1));

    return [
        'dos de dos' => [$both, true, 2],
        'una de dos' => [$half, false, 1],
        'segunda sin votación' => [$noSecondPoll, false, 1],
        'desempate jugado' => [$tied, true, 1],
        'desempate abierto' => [$roundOpen, false, 0],
        'sin votación, tres partidas' => [$skipped, true, 3],
        'sin votación, sin partidas' => [$skippedEmpty, false, 0],
        'cancelada' => [$cancelled, false, 0],
        'abierta con su partida' => [$stillOpen, true, 1],
    ];
}

test('the list tells completed meetups apart, also old ones, with their real plays', function () {
    $scenarios = completedScenarios($this->owner, $this->game);

    $page = $this->actingAs($this->owner)->get('/meetups')->assertOk();
    $rows = collect($page->viewData('page')['props']['meetups'])->keyBy('id');

    foreach ($scenarios as $name => [$meetup, $completed, $played]) {
        $row = $rows[$meetup->id];
        expect([$row['completed'], $row['played_count']])->toBe([$completed, $played], $name)
            ->and($row['phase_label'])->toBe($completed ? 'Completada' : null, $name);
    }
});

test('the batch tally agrees with the meetup journey', function () {
    $scenarios = completedScenarios($this->owner, $this->game);
    $tally = MeetupPlayTally::forMeetups(Meetup::query()->where('created_by', $this->owner->id)->get());

    foreach ($scenarios as $name => [$meetup]) {
        $journey = MeetupJourney::forOrganizer($meetup->fresh());
        $expectedPlayed = $meetup->status === 'cancelled' ? 0 : $journey->playedCount();

        expect($tally[$meetup->id])->toBe(['played' => $expectedPlayed, 'completed' => $journey->completed()], $name);
    }
});

test('a recent meetup still says a play is missing, and completed once registered', function () {
    $meetup = completedMeetup($this->owner, 2, ['has_second_game' => true]);
    $first = completedPoll($meetup, 1);
    $second = completedPoll($meetup, 2);
    completedPlay($meetup, $this->game, $first);

    $this->actingAs($this->owner)->get('/meetups')->assertInertia(fn (Assert $page) => $page
        ->where('meetups.0.phase_label', 'Falta registrar partida')
        ->where('meetups.0.completed', false)
        ->where('meetups.0.played_count', 1));

    completedPlay($meetup, $this->game, $second);

    $this->actingAs($this->owner)->get('/meetups')->assertInertia(fn (Assert $page) => $page
        ->where('meetups.0.phase_label', 'Completada')
        ->where('meetups.0.completed', true)
        ->where('meetups.0.played_count', 2));
});

test('the meetup page header and summary say it is completed', function () {
    $meetup = completedMeetup($this->owner, 2, ['has_second_game' => true]);
    completedPlay($meetup, $this->game, completedPoll($meetup, 1));
    completedPlay($meetup, $this->game, completedPoll($meetup, 2));

    $this->actingAs($this->owner)->get("/meetups/{$meetup->id}")->assertInertia(fn (Assert $page) => $page
        ->where('journey.phase_label', 'Completada')
        ->where('journey.completed', true)
        ->where('journey.played_count', 2));
});

test('the list needs the same queries with many old meetups as with a few', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->get('/meetups')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $add = function (int $from, int $to) {
        foreach (range($from, $to) as $daysAgo) {
            $meetup = completedMeetup($this->owner, 30 + $daysAgo, ['has_second_game' => true]);
            completedPlay($meetup, $this->game, completedPoll($meetup, 1));
            completedPlay($meetup, $this->game, completedPoll($meetup, 2));
        }
    };

    $add(1, 2);
    $few = $count();
    $add(3, 12);

    expect($count())->toBe($few);
});
