<?php

require __DIR__.'/lib.php';

use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use App\Services\PlayerAccountLinkService;
use App\Support\MeetupPersonalLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

$seed = seedData();
$owner = $seed['owners'][0];
$inertia = inertiaHeaders();
$no500 = fn ($r) => ! str_contains(statuses($r), '"500"');
$org = Client::login($owner['email']);
$only = $argv[1] ?? null;
$want = fn (string $n) => $only === null || in_array($n, explode(',', $only), true);

$player = $owner['players'][25];
$emails = ['nueva1@concurrency.test', 'nueva2@concurrency.test'];
$invite = function (string $email) use ($player): string {
    $token = bin2hex(random_bytes(32));
    DB::table('player_account_invitations')->where('player_id', $player)->delete();
    DB::table('player_account_invitations')->insert(['player_id' => $player, 'email' => $email, 'token_hash' => hash('sha256', $token),
        'share_statistics' => true, 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);

    return $token;
};
$version = fn (?string $token) => PlayerAccountLinkService::panelVersion(Player::find($player), User::where('profile_player_id', $player)->get(),
    DB::table('player_account_invitations')->where('player_id', $player)->whereNull('consumed_at')->value('token_hash'));
foreach ($emails as $e) {
    DB::table('users')->updateOrInsert(['email' => $e], ['name' => $e, 'password' => Hash::make('password'), 'email_verified_at' => now(), 'profile_player_id' => null]);
}
DB::table('players')->where('id', $player)->update(['is_active' => true]);

if ($want('1')) {
    // 1. Dos cuentas aceptan a la vez la misma invitación.
    DB::table('users')->where('profile_player_id', $player)->update(['profile_player_id' => null, 'group_statistics_player_id' => null]);
    $token = $invite($emails[0]);
    $a = Client::login($emails[0]);
    $b = Client::login($emails[1]);
    $handles = [];
    foreach (range(1, 3) as $i) {
        $handles[] = $a->copy()->handle('POST', '/join/'.$token.'/accept', [], $inertia);
        $handles[] = $b->copy()->handle('POST', '/join/'.$token.'/accept', [], $inertia);
    }
    $r = run($handles);
    $linked = DB::table('users')->where('profile_player_id', $player)->pluck('email')->all();
    report('Dos cuentas aceptan la misma invitación (6 peticiones)', count($linked) <= 1 && $no500($r) && ! in_array($emails[1], $linked, true),
        'respuestas '.statuses($r).', vinculadas '.json_encode($linked));
}

if ($want('2')) {
    // 2a. Aceptar mientras el organizador revoca la invitación.
    DB::table('users')->where('profile_player_id', $player)->update(['profile_player_id' => null, 'group_statistics_player_id' => null]);
    $token = $invite($emails[0]);
    $a = Client::login($emails[0]);
    $r = run([$a->copy()->handle('POST', '/join/'.$token.'/accept', [], $inertia),
        $org->copy()->handle('DELETE', '/players/'.$player.'/account/invitation', ['account_version' => $version($token)], $inertia)]);
    $linked = (int) DB::table('users')->where('email', $emails[0])->value('profile_player_id') === $player;
    $pending = DB::table('player_account_invitations')->where('player_id', $player)->whereNull('consumed_at')->count();
    // Gana una de las dos: o queda vinculada (invitación consumida) o se
    // revoca; nunca queda una invitación pendiente.
    report('Aceptar a la vez que se revoca', $no500($r) && $pending === 0,
        'respuestas '.statuses($r).', vinculada '.json_encode($linked).', invitaciones pendientes '.$pending);

    // 2b. Desvincular mientras se acepta una invitación nueva.
    $token = $invite($emails[0]);
    $v = $version($token);
    $r = run([$org->copy()->handle('DELETE', '/players/'.$player.'/account', ['account_version' => $v], $inertia),
        $a->copy()->handle('POST', '/join/'.$token.'/accept', [], $inertia)]);
    $user = DB::table('users')->where('email', $emails[0])->first();
    $pending = DB::table('player_account_invitations')->where('player_id', $player)->count();
    report('Desvincular a la vez que se acepta', $no500($r) && ! ($user->profile_player_id === null && $user->group_statistics_player_id !== null),
        'respuestas '.statuses($r).', vinculada '.json_encode($user->profile_player_id === $player).', estadísticas '.json_encode($user->group_statistics_player_id === $player).', invitaciones '.$pending);
}

if ($want('3')) {
    // 3. «Me apetece jugar» marcado y desmarcado a la vez.
    $friend = DB::table('users')->where('id', $seed['friends'][0])->first();
    $fc = Client::login($friend->email);
    $catalog = DB::table('users')->where('id', $owner['user'])->value('catalog_share_token');
    $game = $owner['games'][3];
    DB::table('game_wishlist_items')->where('user_id', $friend->id)->where('game_id', $game)->delete();
    $handles = [];
    foreach (range(1, 10) as $i) {
        $handles[] = $fc->copy()->handle('PUT', '/catalog/'.$catalog.'/me-apetece/'.$game, [], ['Accept: application/json', 'X-Clover-Account: '.$friend->id]);
    }
    $r = run($handles);
    $n = DB::table('game_wishlist_items')->where('user_id', $friend->id)->where('game_id', $game)->count();
    report('Me apetece: 10 altas simultáneas', $n === 1 && $no500($r), 'filas '.$n.', respuestas '.statuses($r));
    $handles = [];
    foreach (range(1, 10) as $i) {
        $handles[] = $fc->copy()->handle($i % 2 ? 'PUT' : 'DELETE', '/catalog/'.$catalog.'/me-apetece/'.$game, [], ['Accept: application/json', 'X-Clover-Account: '.$friend->id]);
    }
    $r = run($handles);
    $n = DB::table('game_wishlist_items')->where('user_id', $friend->id)->where('game_id', $game)->count();
    report('Me apetece: altas y bajas mezcladas', $n <= 1 && $no500($r), 'filas '.$n.', respuestas '.statuses($r));
    // Con la cabecera de otra cuenta (otra pestaña con otra sesión).
    $r = $fc->send('PUT', '/catalog/'.$catalog.'/me-apetece/'.$game, [], ['Accept: application/json', 'X-Clover-Account: '.$owner['user']]);
    report('Me apetece con la cuenta cambiada en otra pestaña', $r['status'] === 409, 'HTTP '.$r['status']);
}

DB::table('meetups')->where('created_by', $owner['user'])->where('status', 'open')->update(['starts_on' => now()->addDays(7)->toDateString(), 'response_deadline_at' => null]);

if ($want('4')) {
    // 4. Respuestas de asistencia simultáneas del mismo invitado.
    $meetup = Meetup::query()->where('created_by', $owner['user'])->where('status', 'open')->orderByDesc('id')->firstOrFail();
    $guest = $meetup->invitations()->firstOrFail();
    $url = '/invitation/'.$meetup->public_token.'/guest/'.$guest->id.'/'.MeetupPersonalLink::credential($meetup, $guest);
    $gc = new Client('guest');
    $gc->send('GET', $url);
    $handles = [];
    foreach (range(1, 10) as $i) {
        $handles[] = $gc->copy()->handle('POST', $url.'/respond', ['first_game' => $i % 2 ? 'yes' : 'no', 'second_game' => $meetup->has_second_game ? 'yes' : null, 'dinner' => $meetup->has_dinner ? 'no' : null, 'comment' => 'r'.$i]);
    }
    $r = run($handles);
    $guest->refresh();
    $first = outcome($gc, $r[0], $inertia);
    report('10 respuestas simultáneas del mismo invitado', $no500($r) && preg_match('/^r(\d+)$/', (string) $guest->comment, $m) === 1
        && $guest->first_game === ((int) $m[1] % 2 ? 'yes' : 'no'),
        'respuestas '.statuses($r).', guardado first_game='.$guest->first_game.' comment='.$guest->comment.', primera '.$first);
}

if ($want('5')) {
    // 5. Treinta candidatos añadidos a la vez a una votación sin votos.
    $pollId = DB::table('polls')->insertGetId(['created_by' => $owner['user'], 'name' => 'Carrera candidatos '.Str::random(4), 'token' => Str::random(32), 'status' => 'open',
        'single_choice' => false, 'ranking_slots' => 3, 'scoring_version' => 2, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('poll_game_collection')->insert(['poll_id' => $pollId, 'game_collection_id' => $owner['collections'][0], 'created_at' => now(), 'updated_at' => now()]);
    $handles = [];
    $games = array_slice($owner['games'], 100, 30);
    foreach ($games as $k => $g) {
        $handles[] = $org->copy()->handle('POST', '/polls/'.$pollId.'/candidates', ['game_id' => $games[$k % 15]], $inertia);
    }
    $r = run($handles);
    $n = DB::table('poll_candidates')->where('poll_id', $pollId)->count();
    $dupes = DB::table('poll_candidates')->where('poll_id', $pollId)->select('game_id')->groupBy('game_id')->havingRaw('count(*) > 1')->get()->count();
    report('30 altas de candidatos (15 juegos, cada uno dos veces)', $no500($r) && $dupes === 0, 'candidatos '.$n.', repetidos '.$dupes.', respuestas '.statuses($r).', una '.outcome($org, $r[29], $inertia));
}

if ($want('6')) {
    // 6. Borrar una sesión mientras se registra la partida de su votación.
    $meetup = Meetup::query()->where('created_by', $owner['user'])->where('status', 'open')->whereHas('polls', fn ($q) => $q->whereDoesntHave('plays'))->orderBy('id')->firstOrFail();
    $meetup->polls()->update(['status' => 'closed']);
    $poll = $meetup->polls()->whereDoesntHave('plays')->orderBy('meetup_slot')->firstOrFail();
    $pollGame = $poll->candidates()->value('game_id');
    $handles = [];
    foreach (range(1, 8) as $i) {
        $handles[] = $i % 2
            ? $org->copy()->handle('DELETE', '/meetups/'.$meetup->id, [], $inertia)
            : $org->copy()->handle('POST', '/plays', ['poll_id' => $poll->id, 'game_ids' => [$pollGame], 'player_ids' => array_slice($owner['players'], 0, 3), 'played_at' => '2026-12-23'], $inertia);
    }
    $r = run($handles);
    $plays = DB::table('plays')->where('game_id', $pollGame)->where('played_at', '2026-12-23')->get();
    $meetupExists = DB::table('meetups')->where('id', $meetup->id)->exists();
    $pollExists = DB::table('polls')->where('id', $poll->id)->exists();
    report('Borrar sesión y registrar su partida a la vez', $no500($r) && $plays->count() <= 1 && ($plays->isEmpty() || $pollExists),
        'respuestas '.statuses($r).', sesión existe '.json_encode($meetupExists).', votación existe '.json_encode($pollExists).', partidas '.$plays->count());
}

if ($want('7')) {
    // 7. La misma suscripción de avisos registrada 8 veces.
    // Dirección con el formato de FCM: el aviso de bienvenida queda en la
    // cola, que aquí no se procesa, así que nunca se contacta.
    $endpoint = 'https://fcm.googleapis.com/fcm/send/concurrency-'.Str::random(20);
    $handles = [];
    foreach (range(1, 8) as $i) {
        $handles[] = $org->copy()->handle('POST', '/settings/push', ['endpoint' => $endpoint, 'keys' => ['p256dh' => str_repeat('A', 87), 'auth' => str_repeat('B', 22)], 'public_key' => str_repeat('A', 87), 'auth_token' => str_repeat('B', 22)], ['Accept: application/json']);
    }
    $r = run($handles);
    $n = DB::table('push_subscriptions')->where('endpoint_hash', hash('sha256', $endpoint))->count();
    report('Suscripción de avisos registrada 8 veces', $n === 1 && $no500($r), 'filas '.$n.', respuestas '.statuses($r));
}

if ($want('8')) {
    // 8. Sincronización BGG pedida 8 veces a la vez.
    $col = $owner['collections'][1];
    DB::table('game_collections')->where('id', $col)->update(['bgg_username' => 'concurrencia', 'bgg_sync_status' => 'idle']);
    DB::table('jobs')->delete();
    $handles = [];
    foreach (range(1, 8) as $i) {
        $handles[] = $org->copy()->handle('POST', '/collections/'.$col.'/bgg/sync', [], $inertia);
    }
    $r = run($handles);
    $jobs = DB::table('jobs')->where('payload', 'like', '%SyncBggCollection%')->count();
    report('Sincronización BGG pedida 8 veces', $no500($r) && $jobs <= 1, 'respuestas '.statuses($r).', estado '.DB::table('game_collections')->where('id', $col)->value('bgg_sync_status').', trabajos encolados '.$jobs);
}

if ($want('9')) {
    // 9. Desactivar un jugador mientras se registra una partida con él.
    $p = $owner['players'][20];
    DB::table('players')->where('id', $p)->update(['is_active' => true]);
    $handles = [];
    foreach (range(1, 6) as $i) {
        $handles[] = $i % 2
            ? $org->copy()->handle('PATCH', '/players/'.$p.'/toggle', [], $inertia)
            : $org->copy()->handle('POST', '/plays', ['submission_key' => (string) Str::uuid(), 'game_ids' => [$owner['games'][5]], 'player_ids' => [$p, $owner['players'][0]], 'played_at' => '2026-12-24'], $inertia);
    }
    $r = run($handles);
    report('Desactivar jugador y registrar partida con él', $no500($r), 'respuestas '.statuses($r).', partidas con él ese día '
        .DB::table('play_player')->join('plays', 'plays.id', '=', 'play_id')->where('player_id', $p)->where('played_at', '2026-12-24')->count()
        .', activo '.json_encode((bool) DB::table('players')->where('id', $p)->value('is_active')));
}
