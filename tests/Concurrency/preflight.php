<?php

// Comprobación antes de vaciar la base (run.sh): con la configuración que
// Laravel usa de verdad, no con la que se cree pasar. La conexión efectiva
// debe ser MySQL en este equipo (o en el contenedor de pruebas indicado),
// con la base indicada, y esa base debe estar vacía o llevar la marca de
// una ejecución anterior. Una base con tablas y sin marca no se toca.
//
// También la usa tests/Scripts/players-submission-key-migration.sh, con
// PREFLIGHT_SUFFIX=_migcheck y PREFLIGHT_MARKER=migcheck_test_marker.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

define('MARKER', getenv('PREFLIGHT_MARKER') ?: 'concurrency_test_marker');
define('SUFFIX', getenv('PREFLIGHT_SUFFIX') ?: '_concurrency');

function refuse(string $why): never
{
    fwrite(STDERR, "No se vacía la base: $why\n");
    exit(1);
}

$name = config('database.default');
$config = config("database.connections.$name");
$expected = (string) getenv('DB_DATABASE');
$allowed = array_filter(['127.0.0.1', 'localhost', '::1', (string) getenv('CONCURRENCY_DB_CONTAINER')]);

if (app()->environment('production') || config('app.env') !== 'testing') {
    refuse('el entorno efectivo es «'.config('app.env').'», no «testing».');
}
if (! is_array($config) || ($config['driver'] ?? null) !== 'mysql') {
    refuse('la conexión efectiva no es MySQL.');
}
if (($config['url'] ?? '') !== '' && ($config['url'] ?? null) !== null) {
    refuse('la conexión efectiva usa una URL (DB_URL), que puede apuntar a otro servidor.');
}
if (! in_array($config['host'] ?? null, $allowed, true)) {
    refuse('el servidor efectivo «'.($config['host'] ?? '').'» no es local ni el contenedor de pruebas.');
}
if (($config['database'] ?? null) !== $expected || ! str_ends_with($expected, SUFFIX)) {
    refuse('la base efectiva «'.($config['database'] ?? '').'» no es la indicada o no acaba en '.SUFFIX.'.');
}

try {
    $live = DB::connection($name)->selectOne('select database() as db');
} catch (Throwable $e) {
    refuse('no se puede conectar: '.$e->getMessage());
}
if (($live->db ?? null) !== $expected) {
    refuse('el servidor dice estar en la base «'.($live->db ?? '').'».');
}

$tables = array_map(fn ($row) => (string) array_values((array) $row)[0], DB::connection($name)->select(
    'select table_name from information_schema.tables where table_schema = ?',
    [$expected],
));
if ($tables !== [] && ! in_array(MARKER, $tables, true)) {
    refuse('la base tiene '.count($tables).' tablas y no lleva la marca de estas pruebas. Si es de verdad una base de pruebas, vacíala a mano.');
}

echo "Base comprobada: {$expected} en {$config['host']}:{$config['port']}\n";
