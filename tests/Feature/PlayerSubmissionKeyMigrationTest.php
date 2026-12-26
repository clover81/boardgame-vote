<?php

use App\Models\Player;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// El esquema se cambia dentro de la prueba: en MySQL cada ALTER confirma la
// transacción de la prueba. Allí lo comprueba tests/Scripts/
// players-submission-key-migration.sh sobre una base aparte.
test('la clave de envío se añade y se quita sin tocar los jugadores existentes', function () {
    $migration = require database_path('migrations/2026_12_28_100000_add_submission_key_to_players_table.php');
    $migration->down();
    expect(Schema::hasColumn('players', 'submission_key'))->toBeFalse();

    // Jugadores de antes, con nombres repetidos en el mismo organizador.
    $ana = User::factory()->create();
    $bea = User::factory()->create();
    foreach ([$ana, $ana, $bea] as $owner) {
        DB::table('players')->insert(['created_by' => $owner->id, 'name' => 'Miki', 'created_at' => now(), 'updated_at' => now()]);
    }
    $before = DB::table('players')->orderBy('id')->get()->toJson();

    $migration->up();

    expect(DB::table('players')->orderBy('id')->get()->map(fn ($row) => collect((array) $row)->except('submission_key'))->toJson())
        ->toBe($before)
        ->and(Player::query()->whereNull('submission_key')->count())->toBe(3);

    // Sin clave se pueden seguir creando jugadores con el mismo nombre; con
    // clave, solo uno por organizador.
    $key = (string) Str::uuid();
    $insert = fn (User $owner, ?string $key) => DB::table('players')->insert([
        'created_by' => $owner->id, 'name' => 'Miki', 'submission_key' => $key, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $insert($ana, null);
    $insert($ana, $key);
    $insert($bea, $key);
    expect(fn () => $insert($ana, $key))->toThrow(UniqueConstraintViolationException::class);

    DB::table('players')->where('id', '>', 3)->delete();
    $migration->down();
    expect(Schema::hasColumn('players', 'submission_key'))->toBeFalse()
        ->and(DB::table('players')->orderBy('id')->get()->toJson())->toBe($before);

    $migration->up();
})->skip(fn () => DB::connection()->getDriverName() !== 'sqlite', 'En MySQL, con tests/Scripts/players-submission-key-migration.sh');
