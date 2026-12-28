<?php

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

echo json_encode([
    'email' => User::factory()->create([
        'name' => 'Olga Organiza',
        'email' => Str::lower(Str::random(10)).'@example.test',
        'password' => Hash::make(getenv('BROWSER_PASSWORD')),
    ])->email,
]);
