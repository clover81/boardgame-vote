<?php

// Datos sintéticos para las pruebas de concurrencia (los de la auditoría,
// con menos historial). Solo contra la base aislada que prepara run.sh.
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require __DIR__.'/bootstrap.php';

// Semanas de historial y partidas manuales por organizador.
$weeks = 20;
$manualPlays = 60;
mt_srand(42);
$now = now();
$ts = ['created_at' => $now, 'updated_at' => $now];
$chunk = function (string $table, array $rows) {
    foreach (array_chunk($rows, 1000) as $part) {
        DB::table($table)->insert($part);
    }
};
$pick = fn (array $list, int $n) => array_map(fn ($k) => $list[$k], (array) array_rand($list, min($n, count($list))));

DB::statement('SET FOREIGN_KEY_CHECKS=1');
$password = Hash::make('password');

// Catálogo global.
$games = [];
for ($i = 1; $i <= 1000; $i++) {
    $coop = $i % 9 === 0;
    $games[] = [
        'bgg_id' => 100000 + $i,
        'name' => 'Juego '.str_pad((string) $i, 5, '0', STR_PAD_LEFT).' '.Str::random(6),
        'min_players' => 1 + $i % 3, 'max_players' => 4 + $i % 5,
        'min_playtime' => 30, 'max_playtime' => 90 + $i % 60,
        'complexity' => round(1 + ($i % 40) / 10, 2),
        'game_mode' => $coop ? 'cooperative' : 'competitive',
        'game_modes' => json_encode($coop ? ['cooperative'] : ['competitive']),
        'short_description' => 'Descripción breve '.$i,
        'full_description' => str_repeat('Texto de la descripción completa. ', 40),
        'image_url' => 'https://example.test/img/'.$i.'.jpg',
        'is_active' => true, ...$ts,
    ];
}
$chunk('games', $games);
$gameIds = DB::table('games')->pluck('id')->all();

$expansions = [];
foreach (array_slice($gameIds, 0, 400) as $n => $gid) {
    foreach (range(1, 1 + $n % 3) as $k) {
        $expansions[] = ['game_id' => $gid, 'name' => "Expansión $k de $gid", 'is_active' => true, 'is_informational' => false, ...$ts];
    }
}
$chunk('expansions', $expansions);
$expansionsByGame = DB::table('expansions')->get(['id', 'game_id'])->groupBy('game_id');

// Cuentas: un organizador principal y amigos.
$makeUser = fn (string $name, string $email) => DB::table('users')->insertGetId([
    'name' => $name, 'email' => $email, 'email_verified_at' => $now, 'password' => $password,
    'catalog_share_token' => (string) Str::uuid(), 'share_wishlist' => false, ...$ts,
]);
$owners = [];
foreach (range(1, 3) as $o) {
    $owners[] = $makeUser("Organizador $o", "org$o@concurrency.test");
}
$friends = [];
foreach (range(1, 20) as $f) {
    $friends[] = $makeUser("Amigo $f", "amigo$f@concurrency.test");
}

$out = ['owners' => [], 'friends' => $friends];
foreach ($owners as $oi => $owner) {
    // Colecciones.
    $collections = [];
    foreach (['Principal', 'Casa de campo', 'Prestados'] as $c => $name) {
        $collections[] = DB::table('game_collections')->insertGetId([
            'created_by' => $owner, 'name' => $name, 'is_default' => $c === 0, 'is_public' => $c === 0,
            'bgg_sync_status' => 'idle', ...$ts,
        ]);
    }
    $ownGames = $pick($gameIds, 900);
    $rows = [];
    foreach ($ownGames as $n => $gid) {
        $rows[] = ['game_collection_id' => $collections[$n < 600 ? 0 : ($n < 800 ? 1 : 2)], 'game_id' => $gid, ...$ts];
    }
    $chunk('game_collection_game', $rows);
    $rows = [];
    foreach (array_slice($ownGames, 0, 600) as $gid) {
        foreach ($expansionsByGame[$gid] ?? [] as $e) {
            $rows[] = ['game_collection_id' => $collections[0], 'expansion_id' => $e->id];
        }
    }
    $chunk('game_collection_expansion', $rows);

    // Jugadores.
    $players = [];
    foreach (range(1, 30) as $p) {
        $players[] = DB::table('players')->insertGetId([
            'created_by' => $owner, 'name' => "Jugador $p-$oi", 'color' => '#7c3aed',
            'contact_email' => "j$p-$oi@concurrency.test", 'is_active' => $p <= 26, ...$ts,
        ]);
    }
    DB::table('users')->where('id', $owner)->update(['self_player_id' => $players[0]]);
    // Amigos vinculados a jugadores de este organizador (solo del primero).
    if ($oi === 0) {
        foreach ($friends as $k => $friend) {
            DB::table('users')->where('id', $friend)->update([
                'profile_player_id' => $players[$k + 1],
                'group_statistics_player_id' => $k % 2 === 0 ? $players[$k + 1] : null,
                'share_wishlist' => $k % 3 === 0,
            ]);
        }
    }

    // Sesiones semanales durante 5 años, con votaciones y partidas.
    $start = now()->subWeeks($weeks);
    $playRows = 0;
    foreach (range(0, $weeks - 1) as $w) {
        $day = $start->copy()->addWeeks($w);
        $upcoming = $w >= $weeks - 3;
        $second = $w % 2 === 0;
        $meetupId = DB::table('meetups')->insertGetId([
            'created_by' => $owner, 'name' => 'Sesión '.$day->toDateString(), 'starts_on' => $day->toDateString(),
            'timezone' => 'Europe/Madrid', 'first_game_time' => '17:00', 'has_second_game' => $second,
            'second_game_time' => $second ? '20:00' : null, 'has_dinner' => $w % 3 === 0, 'dinner_time' => $w % 3 === 0 ? '21:30' : null,
            'skip_voting' => false, 'status' => $upcoming ? 'open' : 'closed', 'public_token' => bin2hex(random_bytes(32)),
            'notify_by_email' => true, 'opened_at' => $day->copy()->subDays(5), ...$ts,
        ]);
        $guests = $pick($players, 6 + $w % 5);
        $invitationIds = [];
        foreach ($guests as $g) {
            $invitationIds[$g] = DB::table('meetup_invitations')->insertGetId([
                'meetup_id' => $meetupId, 'player_id' => $g, 'display_name' => 'Invitado '.$g,
                'first_game' => 'yes', 'second_game' => $second ? 'yes' : null, 'dinner' => 'no',
                'responded_at' => $day->copy()->subDays(2), 'response_token_hash' => hash('sha256', Str::random(40)), ...$ts,
            ]);
        }
        foreach ($second ? [1, 2] : [1] as $slot) {
            $pollId = DB::table('polls')->insertGetId([
                'created_by' => $owner, 'name' => 'Votación '.$day->toDateString().' '.$slot, 'token' => Str::random(32),
                'status' => $upcoming ? 'open' : 'closed', 'single_choice' => false, 'ranking_slots' => 3, 'scoring_version' => 2,
                'meetup_id' => $meetupId, 'meetup_slot' => $slot, 'opened_at' => $day->copy()->subDays(3), ...$ts,
            ]);
            $candidateGames = $pick(array_slice($ownGames, 0, 600), 5);
            $candidates = [];
            foreach ($candidateGames as $cg) {
                $candidates[] = DB::table('poll_candidates')->insertGetId(['poll_id' => $pollId, 'game_id' => $cg, ...$ts]);
            }
            $votes = [];
            foreach ($guests as $g) {
                $participant = DB::table('poll_participants')->insertGetId([
                    'poll_id' => $pollId, 'player_id' => $g, 'display_name' => 'Invitado '.$g, 'vote_token' => Str::random(40), ...$ts,
                ]);
                if ($upcoming && $g % 2) {
                    continue;
                }
                foreach ($pick($candidates, 3) as $pos => $cand) {
                    $votes[] = ['poll_id' => $pollId, 'poll_participant_id' => $participant, 'poll_candidate_id' => $cand, 'position' => $pos + 1, ...$ts];
                }
            }
            $chunk('votes', $votes);
            if (! $upcoming) {
                $playId = DB::table('plays')->insertGetId([
                    'created_by' => $owner, 'poll_id' => $pollId, 'game_id' => $candidateGames[0],
                    'played_at' => $day->toDateString(), ...$ts,
                ]);
                $pp = [];
                foreach ($guests as $k => $g) {
                    $pp[] = ['play_id' => $playId, 'player_id' => $g, 'is_winner' => $k === 0, 'score' => $w % 3 ? mt_rand(-5, 120) : null, ...$ts];
                }
                $chunk('play_player', $pp);
                $playRows++;
            }
        }
    }
    // Partidas manuales.
    foreach (range(1, $manualPlays) as $m) {
        $gid = $ownGames[mt_rand(0, 599)];
        $exp = ($expansionsByGame[$gid] ?? collect())->first();
        $coop = DB::table('games')->where('id', $gid)->value('game_mode') === 'cooperative';
        $playId = DB::table('plays')->insertGetId([
            'created_by' => $owner, 'game_id' => $gid, 'expansion_id' => $m % 4 === 0 ? $exp?->id : null,
            'played_at' => now()->subDays(mt_rand(1, 1800))->toDateString(), 'submission_key' => (string) Str::uuid(),
            'team_result' => $coop ? ($m % 2 ? 'won' : 'lost') : null, 'team_score' => $coop && $m % 3 ? mt_rand(0, 60) : null, ...$ts,
        ]);
        $pp = [];
        foreach ($pick($players, 2 + $m % 5) as $k => $g) {
            $pp[] = ['play_id' => $playId, 'player_id' => $g, 'is_winner' => ! $coop && $k === 0, 'score' => ! $coop && $m % 2 ? mt_rand(0, 200) / 2 : null, ...$ts];
        }
        $chunk('play_player', $pp);
    }
    $out['owners'][] = ['user' => $owner, 'email' => 'org'.($oi + 1).'@concurrency.test', 'players' => $players, 'collections' => $collections, 'games' => array_slice($ownGames, 0, 600)];
}

// Amigos: colecciones propias, partidas y listas «Me apetece jugar».
foreach ($friends as $k => $friend) {
    $col = DB::table('game_collections')->insertGetId(['created_by' => $friend, 'name' => 'Mía', 'is_default' => true, 'is_public' => false, 'bgg_sync_status' => 'idle', ...$ts]);
    $mine = $pick($gameIds, 150);
    $chunk('game_collection_game', array_map(fn ($g) => ['game_collection_id' => $col, 'game_id' => $g, ...$ts], $mine));
    $chunk('game_wishlist_items', array_map(fn ($g) => ['user_id' => $friend, 'game_id' => $g, ...$ts], $pick($gameIds, 30)));
    $fp = DB::table('players')->insertGetId(['created_by' => $friend, 'name' => "Yo $k", 'is_active' => true, ...$ts]);
    foreach (range(1, 60) as $m) {
        $playId = DB::table('plays')->insertGetId(['created_by' => $friend, 'game_id' => $mine[$m % 150], 'played_at' => now()->subDays($m * 7)->toDateString(), ...$ts]);
        DB::table('play_player')->insert(['play_id' => $playId, 'player_id' => $fp, ...$ts]);
    }
}
$chunk('game_wishlist_items', array_map(fn ($g) => ['user_id' => $owners[0], 'game_id' => $g, ...$ts], $pick($out['owners'][0]['games'], 60)));

file_put_contents(concurrencyTmp().'/seed.json', json_encode($out));
foreach (['games', 'expansions', 'users', 'players', 'meetups', 'meetup_invitations', 'polls', 'poll_candidates', 'poll_participants', 'votes', 'plays', 'play_player', 'game_collection_game', 'game_wishlist_items'] as $t) {
    echo $t, '=', DB::table($t)->count(), ' ';
}
echo PHP_EOL;
