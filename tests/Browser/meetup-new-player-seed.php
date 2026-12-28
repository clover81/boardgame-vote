<?php

use App\Models\Player;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// Cuenta recién creada, sin jugadores. Cada ejecución crea la suya, así la
// prueba pasa sola o dentro de la batería.
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')
    || DB::connection()->getDriverName() !== 'sqlite'
    || DB::connection()->getDatabaseName() !== getenv('DB_DATABASE')
    || basename(DB::connection()->getDatabaseName()) !== 'browser.sqlite') {
    throw new RuntimeException('Se requiere la base SQLite temporal de las pruebas.');
}

// «check»: qué jugadores con ese nombre tiene la cuenta, del primero al
// último, y a cuáles invita la sesión.
if (($argv[1] ?? null) === 'check') {
    $user = User::query()->where('email', $argv[2])->firstOrFail();
    echo json_encode([
        'players' => Player::query()->where('created_by', $user->id)->where('name', $argv[4] ?? 'Ana')->orderBy('id')->pluck('id'),
        'invited' => DB::table('meetup_invitations')->where('meetup_id', (int) $argv[3])->whereNotNull('player_id')->pluck('player_id'),
    ]);

    return;
}

echo json_encode([
    'email' => User::factory()->create([
        'name' => 'Olga Organiza',
        'email' => Str::lower(Str::random(10)).'@example.test',
        'password' => Hash::make(getenv('BROWSER_PASSWORD')),
    ])->email,
]);
