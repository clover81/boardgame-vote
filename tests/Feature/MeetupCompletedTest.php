<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Support\MeetupJourney;
use App\Support\MeetupPersonalLink;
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

    // Dos partidas, las dos desde la primera votación: un turno sin jugar.
    $sameSlot = completedMeetup($owner, 94, ['has_second_game' => true]);
    $firstOnly = completedPoll($sameSlot, 1);
    completedPlay($sameSlot, $game, $firstOnly);
    completedPlay($sameSlot, $game, $firstOnly);

    // Sin votación, dos previstas y una registrada: lo previsto es orientativo.
    $skippedHalf = completedMeetup($owner, 95, ['skip_voting' => true, 'has_second_game' => true]);
    completedPlay($skippedHalf, $game);

    // Sin votación, dos previstas y dos registradas.
    $skippedBoth = completedMeetup($owner, 96, ['skip_voting' => true, 'has_second_game' => true]);
    completedPlay($skippedBoth, $game);
    completedPlay($skippedBoth, $game);

    // [sesión, completada, partidas, turnos resueltos, etiqueta del listado]
    return [
        'dos de dos' => [$both, true, 2, 2, 'Completada'],
        'una de dos' => [$half, false, 1, 1, 'Registro incompleto'],
        'segunda sin votación' => [$noSecondPoll, false, 1, 1, 'Registro incompleto'],
        'desempate jugado' => [$tied, true, 1, 1, 'Completada'],
        'desempate abierto' => [$roundOpen, false, 0, 0, null],
        'sin votación, tres partidas' => [$skipped, true, 3, null, 'Completada'],
        'sin votación, sin partidas' => [$skippedEmpty, false, 0, null, null],
        'cancelada' => [$cancelled, false, 0, 0, null],
        'abierta con su partida' => [$stillOpen, true, 1, 1, 'Completada'],
        'dos partidas del primer turno' => [$sameSlot, false, 2, 1, 'Registro incompleto'],
        'sin votación, una de dos' => [$skippedHalf, true, 1, null, 'Completada'],
        'sin votación, dos de dos' => [$skippedBoth, true, 2, null, 'Completada'],
    ];
}

test('the list tells completed meetups apart, also old ones, with their real plays', function () {
    $scenarios = completedScenarios($this->owner, $this->game);

    $page = $this->actingAs($this->owner)->get('/meetups')->assertOk();
    $rows = collect($page->viewData('page')['props']['meetups'])->keyBy('id');

    foreach ($scenarios as $name => [$meetup, $completed, $played, $resolved, $label]) {
        $row = $rows[$meetup->id];
        expect([$row['completed'], $row['played_count'], $row['resolved_slots']])->toBe([$completed, $played, $resolved], $name)
            ->and($row['phase_label'])->toBe($label, $name);
    }
});

test('the batch tally agrees with the meetup journey', function () {
    $scenarios = completedScenarios($this->owner, $this->game);
    $tally = MeetupPlayTally::forMeetups(Meetup::query()->where('created_by', $this->owner->id)->get());

    foreach ($scenarios as $name => [$meetup]) {
        $journey = MeetupJourney::forOrganizer($meetup->fresh());
        $expectedPlayed = $meetup->status === 'cancelled' ? 0 : $journey->playedCount();

        expect($tally[$meetup->id])->toBe([
            'played' => $expectedPlayed,
            'resolved' => $journey->resolvedSlots(),
            'completed' => $journey->completed(),
        ], $name);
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

test('an old meetup with only part registered says so, also in its page, without asking for reminders', function () {
    // La segunda votación nunca llegó a crearse.
    $meetup = completedMeetup($this->owner, 40, ['has_second_game' => true]);
    completedPlay($meetup, $this->game, completedPoll($meetup, 1));

    $journey = MeetupJourney::forOrganizer($meetup);
    expect($journey->completed())->toBeFalse()
        ->and($journey->recordIncomplete())->toBeTrue()
        ->and($journey->phaseLabel())->toBe('Registro incompleto')
        ->and($journey->playPending())->toBeFalse();

    $this->actingAs($this->owner)->get("/meetups/{$meetup->id}")->assertInertia(fn (Assert $page) => $page
        ->where('journey.phase_label', 'Registro incompleto')
        ->where('journey.completed', false)
        ->where('journey.played_count', 1)
        ->where('journey.resolved_slots', 1));

    // Inicio no la vuelve a pedir como partida pendiente.
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('pendingPlays', []));
});

test('two plays from the first poll do not complete a two-slot meetup', function () {
    $meetup = completedMeetup($this->owner, 2, ['has_second_game' => true]);
    $first = completedPoll($meetup, 1);
    completedPlay($meetup, $this->game, $first);
    completedPlay($meetup, $this->game, $first);

    $journey = MeetupJourney::forOrganizer($meetup);
    expect([$journey->playedCount(), $journey->resolvedSlots(), $journey->completed()])->toBe([2, 1, false])
        ->and($journey->phaseLabel())->not->toBe('Completada');
});

test('a meetup without voting is completed with one play, even with two planned', function () {
    $meetup = completedMeetup($this->owner, 2, ['skip_voting' => true, 'has_second_game' => true]);
    completedPlay($meetup, $this->game);

    $journey = MeetupJourney::forOrganizer($meetup);
    expect([$journey->playedCount(), $journey->resolvedSlots(), $journey->completed(), $journey->phaseLabel()])
        ->toBe([1, null, true, 'Completada']);
});

test('the list and the meetup page say the same about every past meetup', function () {
    $scenarios = completedScenarios($this->owner, $this->game);

    $page = $this->actingAs($this->owner)->get('/meetups')->assertOk();
    $rows = collect($page->viewData('page')['props']['meetups'])->keyBy('id');

    foreach ($scenarios as $name => [$meetup]) {
        $journey = MeetupJourney::forOrganizer($meetup->fresh());
        $listed = $rows[$meetup->id]['phase_label'];

        expect($journey->phaseLabel())->toBe($meetup->status === 'cancelled' ? null : ($listed ?? 'Pasada'), $name);
    }
});

/** Primera partida registrada; la segunda votación, cerrada y sin partida. */
function halfRegisteredMeetup(User $owner, Game $game, int $daysAgo): Meetup
{
    $meetup = completedMeetup($owner, $daysAgo, ['has_second_game' => true]);
    completedPlay($meetup, $game, completedPoll($meetup, 1));
    completedPoll($meetup, 2);

    return $meetup;
}

test('an old meetup with a closed second poll without play reads the same in the list and its page', function () {
    $meetup = halfRegisteredMeetup($this->owner, $this->game, 40);

    $this->actingAs($this->owner)->get('/meetups')->assertInertia(fn (Assert $page) => $page
        ->where('meetups.0.phase_label', 'Registro incompleto'));
    $this->actingAs($this->owner)->get("/meetups/{$meetup->id}")->assertInertia(fn (Assert $page) => $page
        ->where('journey.phase_label', 'Registro incompleto')
        ->where('journey.completed', false));

    // Las acciones vigentes no cambian: el turno sigue pendiente de registrar.
    expect(MeetupJourney::forOrganizer($meetup)->playPending())->toBeTrue();
});

test('a recent meetup with a closed second poll without play asks to register it in both places', function () {
    $meetup = halfRegisteredMeetup($this->owner, $this->game, 2);

    $this->actingAs($this->owner)->get('/meetups')->assertInertia(fn (Assert $page) => $page
        ->where('meetups.0.phase_label', 'Falta registrar partida'));
    $this->actingAs($this->owner)->get("/meetups/{$meetup->id}")->assertInertia(fn (Assert $page) => $page
        ->where('journey.phase_label', 'Falta registrar partida'));
});

test('the guest page also knows a partly registered meetup is not completed', function () {
    $meetup = halfRegisteredMeetup($this->owner, $this->game, 40);
    $player = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $guest = $meetup->invitations()->create(['player_id' => $player->id, 'display_name' => 'Ana', 'first_game' => 'yes', 'responded_at' => now()]);

    $journey = MeetupJourney::forGuest($meetup, $guest)->toArray();
    expect($journey['completed'])->toBeFalse()
        ->and(collect($journey['steps'])->firstWhere('key', 'play')['status'])->toBe('done');

    $this->get(MeetupPersonalLink::url($meetup, $guest))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('journey.completed', false));
});
