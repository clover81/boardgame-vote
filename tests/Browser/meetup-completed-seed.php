<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Support\MeetupPersonalLink;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// Cuenta nueva con sesiones pasadas: una completada, otra antigua con solo
// la primera partida registrada y otra sin votación con una de dos.
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')
    || DB::connection()->getDriverName() !== 'sqlite'
    || DB::connection()->getDatabaseName() !== getenv('DB_DATABASE')
    || basename(DB::connection()->getDatabaseName()) !== 'browser.sqlite') {
    throw new RuntimeException('Se requiere la base SQLite temporal de las pruebas.');
}

$owner = User::factory()->create([
    'name' => 'Olga Organiza',
    'email' => Str::lower(Str::random(10)).'@example.test',
    'password' => Hash::make(getenv('BROWSER_PASSWORD')),
]);
$ana = Player::create(['created_by' => $owner->id, 'name' => 'Ana', 'is_active' => true]);
$game = Game::create(['name' => 'Azul '.Str::random(4), 'min_players' => 1, 'max_players' => 4, 'game_mode' => 'competitive', 'is_active' => true]);

$session = function (string $name, int $daysAgo, array $attributes = []) use ($owner, $ana) {
    $meetup = Meetup::create([
        'created_by' => $owner->id,
        'name' => $name,
        'starts_on' => now('Europe/Madrid')->subDays($daysAgo)->toDateString(),
        'status' => 'closed',
        'has_second_game' => true,
        ...$attributes,
    ]);
    $guest = $meetup->invitations()->create(['player_id' => $ana->id, 'display_name' => 'Ana', 'first_game' => 'yes', 'second_game' => 'yes', 'responded_at' => now()]);

    return [$meetup, $guest];
};
$poll = fn (Meetup $meetup, int $slot) => Poll::create([
    'created_by' => $owner->id, 'name' => $meetup->name.' · Juego '.$slot, 'token' => Str::upper(Str::random(10)),
    'status' => 'closed', 'single_choice' => true, 'ranking_slots' => 1, 'meetup_id' => $meetup->id, 'meetup_slot' => $slot,
]);
$play = fn (Meetup $meetup, ?Poll $poll) => Play::create([
    'created_by' => $owner->id, 'game_id' => $game->id, 'played_at' => $meetup->starts_on,
    'poll_id' => $poll?->id, 'meetup_id' => $poll ? null : $meetup->id,
]);

[$done, $doneGuest] = $session('Sesión completada', 30);
$play($done, $poll($done, 1));
$play($done, $poll($done, 2));

[$half, $halfGuest] = $session('Sesión a medias', 40);
$play($half, $poll($half, 1));

[$free] = $session('Sesión sin votación', 50, ['skip_voting' => true]);
$play($free, null);

$path = fn (Meetup $meetup, $guest) => parse_url(MeetupPersonalLink::url($meetup, $guest), PHP_URL_PATH);

echo json_encode([
    'email' => $owner->email,
    'done' => $done->id,
    'half' => $half->id,
    'free' => $free->id,
    'doneGuest' => $path($done, $doneGuest),
    'halfGuest' => $path($half, $halfGuest),
]);
