<?php

// Ver players-submission-key-migration.sh.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$db = DB::connection()->getDatabaseName();
if (! str_contains($db, 'migcheck')) {
    throw new RuntimeException("Base no permitida: $db");
}
$step = $argv[1];
$snapshot = fn () => DB::table('players')->orderBy('id')->get()->map(fn ($r) => collect((array) $r)->except('submission_key')->all())->toJson();
if ($step === 'seed') {
    $now = now();
    $users = [];
    foreach (range(1, 3) as $i) {
        $users[] = DB::table('users')->insertGetId(['name' => "Org $i", 'email' => "org$i@migcheck.test", 'password' => 'x', 'created_at' => $now, 'updated_at' => $now]);
    }
    $rows = [];
    foreach (range(1, 20000) as $i) {
        // Nombres repetidos dentro del mismo organizador y entre organizadores.
        $rows[] = ['created_by' => $users[$i % 3], 'name' => 'Jugador '.($i % 50), 'created_at' => $now, 'updated_at' => $now];
    }
    foreach (array_chunk($rows, 1000) as $chunk) {
        DB::table('players')->insert($chunk);
    }
    file_put_contents(getenv('SNAP'), $snapshot());
    echo 'jugadores: '.DB::table('players')->count().', columna antes: '.(Schema::hasColumn('players', 'submission_key') ? 'sí' : 'no')."\n";
}
if ($step === 'check') {
    $same = file_get_contents(getenv('SNAP')) === $snapshot();
    $nulls = DB::table('players')->whereNull('submission_key')->count();
    echo 'datos intactos: '.($same ? 'sí' : 'NO').", claves nulas: $nulls de ".DB::table('players')->count()."\n";
    if (! $same || $nulls !== DB::table('players')->count()) {
        exit(1);
    }
    $org = DB::table('users')->value('id');
    $other = DB::table('users')->orderByDesc('id')->value('id');
    $now = now();
    DB::table('players')->insert(['created_by' => $org, 'name' => 'Jugador 1', 'created_at' => $now, 'updated_at' => $now]);
    echo "otro jugador con el mismo nombre y sin clave: sí\n";
    $key = (string) Str::uuid();
    DB::table('players')->insert(['created_by' => $org, 'name' => 'Nuevo', 'submission_key' => $key, 'created_at' => $now, 'updated_at' => $now]);
    try {
        DB::table('players')->insert(['created_by' => $org, 'name' => 'Nuevo', 'submission_key' => $key, 'created_at' => $now, 'updated_at' => $now]);
        echo "MISMA CLAVE ADMITIDA\n";
        exit(1);
    } catch (UniqueConstraintViolationException) {
        echo "misma clave, mismo organizador: rechazada\n";
    }
    if (DB::table('players')->where('submission_key', $key)->count() !== 1) {
        exit(1);
    }
    DB::table('players')->insert(['created_by' => $other, 'name' => 'Nuevo', 'submission_key' => $key, 'created_at' => $now, 'updated_at' => $now]);
    echo "misma clave, otro organizador: admitida\n";
    DB::table('players')->where('id', '>', 20000)->delete();
}
if ($step === 'down') {
    $same = file_get_contents(getenv('SNAP')) === $snapshot();
    echo 'tras deshacer: columna '.(Schema::hasColumn('players', 'submission_key') ? 'SIGUE' : 'quitada').', datos intactos: '.($same ? 'sí' : 'NO')."\n";
    if (! $same || Schema::hasColumn('players', 'submission_key')) {
        exit(1);
    }
}
