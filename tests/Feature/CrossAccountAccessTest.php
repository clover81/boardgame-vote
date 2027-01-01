<?php

use App\Models\AvailabilityPoll;
use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\ProblemReport;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| Aislamiento entre cuentas
|--------------------------------------------------------------------------
| Recorre todas las rutas con sesión que reciben un recurso de otra cuenta
| y comprueba que un intruso no puede verlo ni modificarlo. Si se añade una
| ruta con un parámetro nuevo, este test falla hasta que se mapee aquí.
*/

// Parámetros que no identifican un recurso de otra cuenta. «credential» es
// la credencial del enlace personal de invitado: como «token», da acceso por
// sí misma y GameWishlistTest cubre sus rutas.
const CROSS_ACCOUNT_IGNORED_PARAMETERS = ['id', 'hash', 'token', 'credential', 'bggId'];

// Tablas que cambian solas en cada petición y no reflejan datos del usuario.
const CROSS_ACCOUNT_VOLATILE_TABLES = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations'];

function crossAccountSnapshot(int $intruderId): array
{
    $snapshot = [];

    // Solo las tablas de la base de las pruebas: en MySQL, sin indicarla,
    // salen también las de otras bases del mismo servidor.
    foreach (Schema::getTableListing(Schema::getCurrentSchemaListing()) as $table) {
        $table = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;

        if (in_array($table, CROSS_ACCOUNT_VOLATILE_TABLES, true)) {
            continue;
        }

        $query = DB::table($table);

        if ($table === 'users') {
            $query->where('id', '!=', $intruderId);
        }

        $snapshot[$table] = md5(json_encode($query->get()->map(fn ($row) => (array) $row)->sortBy(fn ($row) => json_encode($row))->values()));
    }

    return $snapshot;
}

function crossAccountRequiresAuth(RoutingRoute $route): bool
{
    foreach ($route->gatherMiddleware() as $middleware) {
        if ($middleware === 'auth' || str_starts_with((string) $middleware, 'auth:') || str_contains((string) $middleware, 'Authenticate')) {
            return true;
        }
    }

    return false;
}

test('another account cannot read or change any resource it does not own', function () {
    $this->withoutVite();
    $this->withoutMiddleware([ThrottleRequests::class, ValidateCsrfToken::class]);

    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    // La colección es privada: ni siquiera la vista de amigos debe abrirla.
    $collection = GameCollection::create(['created_by' => $owner->id, 'name' => 'Privada']);
    $game = Game::create(['name' => 'Juego manual', 'min_players' => 1, 'max_players' => 4]);
    $collection->games()->attach($game->id);
    $expansion = Expansion::create(['game_id' => $game->id, 'name' => 'Expansión manual']);

    $player = Player::create(['created_by' => $owner->id, 'name' => 'Ana', 'is_active' => true]);

    $meetup = Meetup::create(['created_by' => $owner->id, 'name' => 'Sesión', 'starts_on' => now('Europe/Madrid')->addWeek()->toDateString()]);
    $invitation = $meetup->invitations()->create(['display_name' => 'Ana', 'player_id' => $player->id]);

    $poll = Poll::create(['created_by' => $owner->id, 'name' => 'Votación', 'token' => 'XACC01', 'status' => 'open']);
    $candidate = $poll->candidates()->create(['game_id' => $game->id]);
    $participant = $poll->participants()->create(['display_name' => 'Ana']);

    $play = Play::create(['created_by' => $owner->id, 'game_id' => $game->id, 'played_at' => '2026-11-29']);
    $play->players()->attach($player->id);

    // Una consulta de fecha con un invitado ya respondido.
    $availability = AvailabilityPoll::create(['created_by' => $owner->id, 'name' => 'Buscar fecha', 'submission_key' => (string) Str::uuid()]);
    $window = $availability->windows()->create(['local_date' => now('Europe/Madrid')->addWeek()->toDateString(), 'start_time' => '18:00', 'end_time' => '22:00', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4)]);
    $respondent = $availability->participants()->create(['player_id' => $player->id, 'display_name' => 'Ana', 'response_token_hash' => hash('sha256', 'x'), 'responded_at' => now()]);
    $respondent->ranges()->create(['availability_window_id' => $window->id, 'starts_at' => $window->starts_at, 'ends_at' => $window->ends_at, 'state' => 'yes']);

    // Un aviso de problema: solo el administrador de la app lo gestiona.
    $report = ProblemReport::create(['user_id' => $owner->id, 'message' => 'Algo falla']);

    $passkeyId = DB::table('passkeys')->insertGetId([
        'user_id' => $owner->id,
        'name' => 'Móvil',
        'credential_id' => 'cross-account-credential',
        'credential' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $ids = [
        'passkey' => $passkeyId,
        'collection' => $collection->id,
        'game' => $game->id,
        'expansion' => $expansion->id,
        'player' => $player->id,
        'meetup' => $meetup->id,
        'invitation' => $invitation->id,
        'poll' => $poll->id,
        'candidate' => $candidate->id,
        'participant' => $participant->id,
        'play' => $play->id,
        'report' => $report->id,
        'availability' => $availability->id,
        'respondent' => $respondent->id,
    ];

    $this->actingAs($intruder);

    $probed = 0;
    $unmapped = [];
    $leaks = [];

    foreach (Route::getRoutes() as $route) {
        if (! crossAccountRequiresAuth($route)) {
            continue;
        }

        $parameters = $route->parameterNames();
        $owned = array_values(array_intersect($parameters, array_keys($ids)));

        foreach (array_diff($parameters, array_keys($ids), CROSS_ACCOUNT_IGNORED_PARAMETERS) as $name) {
            $unmapped[] = $route->uri().' {'.$name.'}';
        }

        // Rutas sin recursos ajenos (/dashboard, /settings…) no aplican aquí.
        if ($owned === [] || array_intersect($parameters, CROSS_ACCOUNT_IGNORED_PARAMETERS) !== []) {
            continue;
        }

        $uri = '/'.ltrim(preg_replace_callback(
            '/\{(\w+)\??\}/',
            fn (array $match) => (string) $ids[$match[1]],
            $route->uri(),
        ), '/');

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            // El intruso ya confirmó su contraseña: así se llega a la comprobación de propiedad.
            $this->session(['auth.password_confirmed_at' => time()]);
            $before = crossAccountSnapshot($intruder->id);
            $response = $this->call($method, $uri, [], [], [], ['HTTP_ACCEPT' => 'text/html']);
            $after = crossAccountSnapshot($intruder->id);
            $probed++;

            $status = $response->getStatusCode();

            if (! in_array($status, [403, 404, 405], true)) {
                $leaks[] = "{$method} {$uri} → {$status}";
            }

            foreach (array_keys(array_diff_assoc($after, $before)) as $table) {
                $leaks[] = "{$method} {$uri} modificó {$table}";
            }

            $this->flushSession();
        }
    }

    // Control: el propietario sí abre sus páginas, así que los IDs del recorrido son reales.
    $this->actingAs($owner);

    foreach ([
        route('games.show', $game),
        route('games.edit', $game),
        route('meetups.show', $meetup),
        route('meetups.edit', $meetup),
        route('players.show', $player),
        route('players.edit', $player),
        route('plays.edit', $play),
        route('polls.show', $poll),
    ] as $url) {
        $this->get($url)->assertOk();
    }

    expect($unmapped)->toBe([], 'Rutas con parámetros sin mapear en el test de aislamiento')
        ->and($leaks)->toBe([], 'Accesos permitidos a recursos de otra cuenta')
        ->and($probed)->toBeGreaterThan(40);
});
