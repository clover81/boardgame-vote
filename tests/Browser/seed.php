<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use App\Services\PlayerAccountLinkService;
use App\Support\MeetupPersonalLink;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')
    || DB::connection()->getDriverName() !== 'sqlite'
    || DB::connection()->getDatabaseName() !== getenv('DB_DATABASE')
    || basename(DB::connection()->getDatabaseName()) !== 'browser.sqlite'
    || filesize(DB::connection()->getDatabaseName()) !== 0) {
    throw new RuntimeException('Se requiere una base SQLite temporal vacía.');
}

if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}

$owner = User::factory()->create([
    'email' => 'clover@example.test',
    'password' => Hash::make(getenv('BROWSER_PASSWORD')),
]);

$collection = GameCollection::create([
    'created_by' => $owner->id,
    'name' => 'Colección de prueba',
    'is_default' => true,
]);
$collection->forceFill(['is_public' => true])->save();

$players = [];
foreach (['Ana', 'Bea'] as $name) {
    $players[$name] = Player::create(['created_by' => $owner->id, 'name' => $name, 'is_active' => true]);
}

// Portadas servidas por la propia app (las externas están bloqueadas en las
// pruebas). Dixit es la tercera tarjeta del catálogo: su portada es diferida.
// El cuarto juego permite votar con tres preferencias.
foreach (['Azul', 'Cascadia', 'Dixit', 'Zendo'] as $name) {
    $game = Game::create([
        'name' => $name,
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
        'image_url' => getenv('APP_URL').'/apple-touch-icon.png',
        'is_active' => true,
    ]);
    $collection->games()->attach($game);
}

// Índice externo: estas fichas no forman parte de ninguna colección.
foreach ([900001 => 'BGG Óptimo', 900002 => 'BGG Recomendado'] as $id => $name) {
    DB::table('bgg_discovery_games')->insert([
        'bgg_id' => $id,
        'name' => $name,
        'rank' => $id - 900000,
        'rating' => 7.5,
        'min_players' => 4,
        'max_players' => 8,
        'max_playtime' => 60,
        'complexity' => 2.5,
        'details_at' => now(),
        'thumbnail_url' => getenv('APP_URL').'/apple-touch-icon.png',
    ]);
    DB::table('bgg_discovery_votes')->insert([
        'bgg_id' => $id,
        'players' => 7,
        'best_votes' => $id === 900001 ? 60 : 20,
        'recommended_votes' => $id === 900001 ? 20 : 60,
        'not_recommended_votes' => 10,
    ]);
}

// Sesión abierta a la que responden los invitados desde su enlace personal.
$meetup = Meetup::create([
    'created_by' => $owner->id,
    'name' => 'Sesión del viernes',
    'starts_on' => now('Europe/Madrid')->addDays(5)->toDateString(),
    'first_game_time' => '18:00',
    'has_dinner' => true,
    'dinner_time' => '21:00',
    'status' => 'open',
    'notify_by_email' => false,
]);
$links = [];
foreach ($players as $name => $player) {
    $invitation = $meetup->invitations()->create(['player_id' => $player->id, 'display_name' => $name]);
    $links[$name] = parse_url(MeetupPersonalLink::url($meetup, $invitation), PHP_URL_PATH);
}

// Catálogo compartido y una cuenta vinculada con invitación.
$wishlistPlayer = Player::create([
    'created_by' => $owner->id,
    'name' => 'Amigo del catálogo',
    'is_active' => true,
]);
User::factory()->create([
    'email' => 'favoritos@example.test',
    'password' => Hash::make(getenv('BROWSER_PASSWORD')),
    'profile_player_id' => $wishlistPlayer->id,
]);

$meetup->invitations()->create([
    'player_id' => $wishlistPlayer->id,
    'display_name' => $wishlistPlayer->name,
]);

// Borrador con una cuenta ya vinculada: permite revisar las filas de
// asistencia antes de abrir confirmaciones, sin acciones de invitación.
$draftMeetup = Meetup::create([
    'created_by' => $owner->id,
    'name' => 'Borrador de interfaz',
    'starts_on' => now('Europe/Madrid')->addDays(10)->toDateString(),
    'first_game_time' => '18:00',
    'status' => 'draft',
    'notify_by_email' => false,
]);
$draftMeetup->invitations()->create([
    'player_id' => $wishlistPlayer->id,
    'display_name' => $wishlistPlayer->name,
]);

// Sesión con una votación en borrador: desde Votaciones se abre la sesión
// y «Volver» debe regresar a la lista con sus filtros.
$navigationMeetup = Meetup::create([
    'created_by' => $owner->id,
    'name' => 'Sesión de navegación',
    'starts_on' => now('Europe/Madrid')->addDays(40)->toDateString(),
    'first_game_time' => '17:00',
    'status' => 'draft',
    'notify_by_email' => false,
]);
$navigationMeetup->invitations()->create([
    'player_id' => $players['Bea']->id,
    'display_name' => 'Bea',
]);
$navigationMeetup->polls()->create([
    'created_by' => $owner->id,
    'name' => 'Sesión de navegación · Primera partida',
    'token' => 'NAVEGACION1',
    'status' => 'draft',
    'meetup_slot' => 1,
]);

// Una cuenta con verificación en dos pasos.
$owner->forceFill(['catalog_share_token' => 'catalogo-de-prueba'])->save();
$twoFactorSecret = 'JBSWY3DPEHPK3PXP';
User::factory()->create([
    'email' => 'dos-pasos@example.test',
    'password' => Hash::make(getenv('BROWSER_PASSWORD')),
])->forceFill([
    'two_factor_secret' => encrypt($twoFactorSecret),
    'two_factor_recovery_codes' => encrypt(json_encode(['codigo-de-recuperacion'])),
    'two_factor_confirmed_at' => now(),
])->save();

// Invitación independiente para probar la tarjeta de registro sin crear cuentas.
$registrationPlayer = Player::create([
    'created_by' => $owner->id,
    'name' => 'Invitada de prueba',
    'is_active' => true,
]);
$registrationToken = app(PlayerAccountLinkService::class)->invite(
    $owner,
    $registrationPlayer,
    'registro@example.test',
    true,
);

file_put_contents(getenv('BROWSER_SEED'), json_encode([
    'meetup' => $meetup->id,
    'draftMeetup' => $draftMeetup->id,
    'navigationMeetup' => $navigationMeetup->id,
    'game' => Game::query()->where('name', 'Azul')->value('id'),
    'player' => $players['Ana']->id,
    'collection' => $collection->id,
    'catalog' => 'catalogo-de-prueba',
    'guestLinks' => $links,
    'twoFactorSecret' => $twoFactorSecret,
    'registrationLink' => route('players.account.join', $registrationToken, false),
], JSON_PRETTY_PRINT));
