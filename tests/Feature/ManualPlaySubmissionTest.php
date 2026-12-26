<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->user = User::factory()->create();

    $this->collection = GameCollection::create([
        'created_by' => $this->user->id,
        'name' => 'Mi colección',
        'is_default' => true,
    ]);

    $this->game = Game::create([
        'name' => 'The White Castle',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]);

    $this->collection->games()->attach($this->game->id);

    $this->player = Player::create([
        'created_by' => $this->user->id,
        'name' => 'Jugador',
        'is_active' => true,
    ]);

    $this->payload = [
        'game_ids' => [$this->game->id],
        'player_ids' => [$this->player->id],
        'played_at' => '2026-12-01',
        'submission_key' => (string) Str::uuid(),
    ];

    $this->actingAs($this->user);
});

test('manual registration provides a valid submission key', function () {
    $this->get(route('plays.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('plays/create-manual')
            ->where('submissionKey', fn ($key) => is_string($key) && Str::isUuid($key))
        );
});

test('repeating the same manual submission does not duplicate a play', function () {
    $this->post(route('plays.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $this->post(route('plays.store'), $this->payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('plays.index'));

    expect(Play::count())->toBe(1);

    $play = Play::firstOrFail();

    expect($play->submission_key)
        ->toBe($this->payload['submission_key']);

    expect($play->players()->count())->toBe(1);
});

test('saving a manual play returns where its back link points, also when retried', function (?string $back, string $destination) {
    $url = route('plays.store', $back === null ? [] : ['back' => $back]);

    // El primer envío y su reintento (doble toque, conexión caída) vuelven
    // al mismo sitio: Inicio, Grupo, Partidas o, sin origen, Partidas.
    $this->post($url, $this->payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect($destination)
        ->assertSessionHas('success', 'Partida registrada correctamente.');
    $this->post($url, $this->payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect($destination)
        ->assertSessionHas('success', 'Esta partida ya estaba registrada. No se ha duplicado.');

    expect(Play::count())->toBe(1);
})->with([
    'Inicio' => ['/dashboard', '/dashboard'],
    'Grupo' => ['/group', '/group'],
    'Partidas' => ['/plays', '/plays'],
    'sin origen' => [null, '/plays'],
    'origen externo' => ['https://example.test', '/plays'],
]);

test('a manual play of a session returns to it, also when retried', function () {
    $meetup = Meetup::create([
        'created_by' => $this->user->id,
        'name' => 'Sesión sin votación',
        'starts_on' => '2026-12-01',
        'status' => 'closed',
        'skip_voting' => true,
        'notify_by_email' => false,
    ]);
    $payload = [...$this->payload, 'meetup_id' => $meetup->id];

    $this->post(route('plays.store'), $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('meetups.show', $meetup))
        ->assertSessionHas('success', 'Partida registrada en la sesión.');
    $this->post(route('plays.store'), $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('meetups.show', $meetup))
        ->assertSessionHas('success', 'Esta partida ya estaba registrada. No se ha duplicado.');

    // Con un origen explícito (registrada desde Inicio) manda el origen,
    // igual que el botón «Volver» del formulario.
    $this->post(route('plays.store', ['back' => '/dashboard']), [
        ...$payload,
        'submission_key' => (string) Str::uuid(),
    ])->assertRedirect('/dashboard');
});

test('different submission keys allow identical legitimate plays', function () {
    $this->post(route('plays.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $this->post(route('plays.store'), [
        ...$this->payload,
        'submission_key' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();

    expect(Play::count())->toBe(2);
});

test('manual submissions without a key remain compatible', function () {
    $payload = $this->payload;

    unset($payload['submission_key']);

    $this->post(route('plays.store'), $payload)
        ->assertSessionHasNoErrors();

    expect(Play::count())->toBe(1);
    expect(Play::firstOrFail()->submission_key)->toBeNull();
});

test('an invalid submission key is rejected', function () {
    $this->post(route('plays.store'), [
        ...$this->payload,
        'submission_key' => 'invalid-key',
    ])->assertSessionHasErrors('submission_key');

    expect(Play::count())->toBe(0);
});

test('a failed validation does not consume the submission key', function () {
    $this->post(route('plays.store'), [
        ...$this->payload,
        'player_ids' => [],
    ])->assertSessionHasErrors('player_ids');

    expect(Play::count())->toBe(0);

    $this->post(route('plays.store'), $this->payload)
        ->assertSessionHasNoErrors();

    expect(Play::count())->toBe(1);
});

test('submission keys are independent between users', function () {
    $this->post(route('plays.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $other = User::factory()->create();

    $collection = GameCollection::create([
        'created_by' => $other->id,
        'name' => 'Otra colección',
        'is_default' => true,
    ]);

    $collection->games()->attach($this->game->id);

    $player = Player::create([
        'created_by' => $other->id,
        'name' => 'Otro jugador',
        'is_active' => true,
    ]);

    $this->actingAs($other)
        ->post(route('plays.store'), [
            ...$this->payload,
            'player_ids' => [$player->id],
        ])->assertSessionHasNoErrors();

    expect(Play::count())->toBe(2);
});

test('the database rejects duplicate submission keys for the same owner', function () {
    $this->post(route('plays.store'), $this->payload)
        ->assertSessionHasNoErrors();

    $play = Play::firstOrFail();

    expect(fn () => DB::transaction(
        fn () => $play->replicate()->save()
    ))->toThrow(
        UniqueConstraintViolationException::class
    );

    expect(Play::count())->toBe(1);
});

test('retrying a submission with modified data preserves the original play', function () {
    $this->post(route('plays.store'), [
        ...$this->payload,
        'notes' => 'Partida original',
    ])->assertSessionHasNoErrors();

    $this->post(route('plays.store'), [
        ...$this->payload,
        'notes' => 'Notas modificadas',
        'played_at' => '2026-11-30',
    ])->assertSessionHasNoErrors()
        ->assertRedirect(route('plays.index'));

    expect(Play::count())->toBe(1);

    $play = Play::firstOrFail();

    expect($play->notes)->toBe('Partida original');
    expect($play->played_at->format('Y-m-d'))->toBe('2026-12-01');
});

test('independent manual registration forms receive different keys', function () {
    $firstKey = null;

    $this->get(route('plays.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('submissionKey', function ($key) use (&$firstKey) {
                $firstKey = $key;

                return is_string($key) && Str::isUuid($key);
            })
        );

    $this->get(route('plays.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('submissionKey', fn ($key) => is_string($key)
                && Str::isUuid($key)
                && $key !== $firstKey)
        );
});

test('a manual submission key cannot register multiple games', function () {
    $secondGame = Game::create([
        'name' => 'Maracaibo',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]);

    $this->collection->games()->attach($secondGame->id);

    $this->post(route('plays.store'), [
        ...$this->payload,
        'game_ids' => [$this->game->id, $secondGame->id],
    ])->assertSessionHasErrors('game_ids');

    expect(Play::count())->toBe(0);
});

test('a retry with changed data returns to the destinations of the saved play', function () {
    $otherGame = Game::create([
        'name' => 'Cascadia',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
        'is_active' => true,
    ]);
    $this->collection->games()->attach($otherGame->id);
    $otherPlayer = Player::create(['created_by' => $this->user->id, 'name' => 'Otra', 'is_active' => true]);
    $meetup = Meetup::create([
        'created_by' => $this->user->id,
        'name' => 'Sesión sin votación',
        'starts_on' => now('Europe/Madrid')->subDays(2)->toDateString(),
        'status' => 'closed',
        'skip_voting' => true,
        'notify_by_email' => false,
    ]);
    $foreignMeetup = Meetup::create([
        'created_by' => User::factory()->create()->id,
        'name' => 'Ajena',
        'starts_on' => now('Europe/Madrid')->toDateString(),
        'status' => 'closed',
        'skip_voting' => true,
        'notify_by_email' => false,
    ]);

    $this->post(route('plays.store'), [...$this->payload, 'meetup_id' => $meetup->id])
        ->assertRedirect(route('meetups.show', $meetup));

    // El reintento cambia juego, jugadores y sesión (incluso por una que no
    // está disponible): manda la partida guardada.
    $retry = fn (?string $back, array $changes = []) => $this->post(
        route('plays.store', $back === null ? [] : ['back' => $back]),
        [
            ...$this->payload,
            'game_ids' => [$otherGame->id],
            'player_ids' => [$otherPlayer->id],
            'meetup_id' => null,
            ...$changes,
        ],
    )->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Esta partida ya estaba registrada. No se ha duplicado.');

    $retry(null)->assertRedirect(route('meetups.show', $meetup));
    $retry(null, ['meetup_id' => $foreignMeetup->id])->assertRedirect(route('meetups.show', $meetup));
    // La ficha del juego del reintento no es la de la partida guardada.
    $retry("/games/{$otherGame->id}")->assertRedirect(route('meetups.show', $meetup));
    $retry("/games/{$this->game->id}")->assertRedirect("/games/{$this->game->id}");
    // Igual con los jugadores.
    $retry("/players/{$otherPlayer->id}")->assertRedirect(route('meetups.show', $meetup));
    $retry("/players/{$this->player->id}")->assertRedirect("/players/{$this->player->id}");

    expect(Play::count())->toBe(1);
    expect(Play::sole()->game_id)->toBe($this->game->id);
});

test('a retry of a play without session returns to Partidas when its game page no longer applies', function () {
    $this->post(route('plays.store', ['back' => "/games/{$this->game->id}"]), $this->payload)
        ->assertRedirect("/games/{$this->game->id}");

    $this->post(route('plays.store', ['back' => '/games/999999']), [
        ...$this->payload,
        'game_ids' => [$this->game->id],
    ])->assertRedirect(route('plays.index'));
});

test('a retry returns to the session or Partidas when its game page is no longer accessible', function () {
    $meetup = Meetup::create([
        'created_by' => $this->user->id,
        'name' => 'Sesión sin votación',
        'starts_on' => now('Europe/Madrid')->subDays(2)->toDateString(),
        'status' => 'closed',
        'skip_voting' => true,
        'notify_by_email' => false,
    ]);
    $gamePage = "/games/{$this->game->id}";

    // Sin sesión: tras quitar el juego de las colecciones, a Partidas.
    $this->post(route('plays.store', ['back' => $gamePage]), $this->payload)
        ->assertRedirect($gamePage);
    // Con sesión, desde la ficha del juego.
    $withMeetup = [...$this->payload, 'submission_key' => (string) Str::uuid(), 'meetup_id' => $meetup->id];
    $this->post(route('plays.store', ['back' => $gamePage]), $withMeetup)
        ->assertRedirect($gamePage);

    $this->collection->games()->detach($this->game->id);
    $this->get($gamePage)->assertForbidden();

    $this->post(route('plays.store', ['back' => $gamePage]), $this->payload)
        ->assertSessionHas('success', 'Esta partida ya estaba registrada. No se ha duplicado.')
        ->assertRedirect(route('plays.index'));
    $this->post(route('plays.store', ['back' => $gamePage]), $withMeetup)
        ->assertRedirect(route('meetups.show', $meetup));

    expect(Play::count())->toBe(2);
});
