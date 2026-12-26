<?php

// Arranque común: la aplicación contra la base MySQL aislada de estas
// pruebas, nunca contra otra (run.sh la crea y la vacía en cada ejecución).
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (
    getenv('CONCURRENCY_TESTS') !== '1'
    || DB::connection()->getDriverName() !== 'mysql'
    || ! str_ends_with((string) DB::connection()->getDatabaseName(), '_concurrency')
    || ! DB::connection()->getSchemaBuilder()->hasTable('concurrency_test_marker')
) {
    throw new RuntimeException('Solo con run.sh, contra una base MySQL *_concurrency.');
}

/** Carpeta temporal de la ejecución: cookies y datos sembrados. */
function concurrencyTmp(): string
{
    return (string) getenv('CONCURRENCY_TMP');
}
