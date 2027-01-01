<?php

use App\Models\AvailabilityPoll;
use App\Models\Player;
use App\Models\User;
use App\Support\Availability\AvailabilityPersonalLink;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// «Buscar fecha entre todos»: una cuenta nueva con tres amigos. Con
// «links <id>» devuelve los enlaces personales de esa consulta.
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')
    || DB::connection()->getDriverName() !== 'sqlite'
    || DB::connection()->getDatabaseName() !== getenv('DB_DATABASE')
    || basename(DB::connection()->getDatabaseName()) !== 'browser.sqlite') {
    throw new RuntimeException('Se requiere la base SQLite temporal de las pruebas.');
}

if (($argv[1] ?? null) === 'links') {
    $poll = AvailabilityPoll::query()->findOrFail((int) $argv[2]);
    echo json_encode($poll->participants()->get()
        ->mapWithKeys(fn ($p) => [$p->display_name => parse_url(AvailabilityPersonalLink::url($poll, $p), PHP_URL_PATH)]));

    return;
}

$owner = User::factory()->create([
    'name' => 'Olga Organiza',
    'email' => Str::lower(Str::random(10)).'@example.test',
    'password' => Hash::make(getenv('BROWSER_PASSWORD')),
]);
foreach (['Ana', 'Bea', 'Carlos'] as $name) {
    Player::create(['created_by' => $owner->id, 'name' => $name, 'is_active' => true]);
}

echo json_encode(['email' => $owner->email]);
