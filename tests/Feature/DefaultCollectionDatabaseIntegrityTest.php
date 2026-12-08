<?php

use App\Models\GameCollection;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Índice funcional específico de MySQL.');
    }

    $this->owner = User::factory()->create();

    $this->first = GameCollection::create([
        'created_by' => $this->owner->id,
        'name' => 'Principal',
        'is_default' => true,
    ]);

    $this->second = GameCollection::create([
        'created_by' => $this->owner->id,
        'name' => 'Secundaria',
        'is_default' => false,
    ]);
});

test('MySQL impide insertar una segunda coleccion predeterminada', function () {
    try {
        DB::table('game_collections')->insert([
            'created_by' => $this->owner->id,
            'name' => 'Otra principal',
            'is_default' => true,
        ]);

        $this->fail('MySQL ha permitido dos colecciones predeterminadas.');
    } catch (QueryException $e) {
        expect((int) ($e->errorInfo[1] ?? 0))->toBe(1062)
            ->and($e->getMessage())
            ->toContain('game_collections_one_default_per_owner');
    }

    $this->assertDatabaseMissing('game_collections', [
        'created_by' => $this->owner->id,
        'name' => 'Otra principal',
    ]);
});

test('MySQL impide marcar otra coleccion sin desmarcar la anterior', function () {
    try {
        DB::table('game_collections')
            ->where('id', $this->second->id)
            ->update(['is_default' => true]);

        $this->fail('MySQL ha permitido dos colecciones predeterminadas.');
    } catch (QueryException $e) {
        expect((int) ($e->errorInfo[1] ?? 0))->toBe(1062)
            ->and($e->getMessage())
            ->toContain('game_collections_one_default_per_owner');
    }

    expect($this->first->fresh()->is_default)->toBeTrue()
        ->and($this->second->fresh()->is_default)->toBeFalse();
});

test('MySQL permite varias colecciones no predeterminadas', function () {
    foreach (['Tercera', 'Cuarta', 'Quinta'] as $name) {
        GameCollection::create([
            'created_by' => $this->owner->id,
            'name' => $name,
            'is_default' => false,
        ]);
    }

    expect(GameCollection::query()
        ->where('created_by', $this->owner->id)
        ->where('is_default', false)
        ->count())->toBe(4);

    expect($this->first->fresh()->is_default)->toBeTrue();
});

test('cada usuario puede tener su propia coleccion predeterminada', function () {
    $other = User::factory()->create();

    $collection = GameCollection::create([
        'created_by' => $other->id,
        'name' => 'Principal',
        'is_default' => true,
    ]);

    expect($collection->fresh()->is_default)->toBeTrue()
        ->and($this->first->fresh()->is_default)->toBeTrue();
});

test('MySQL permite cambiar la predeterminada y permite no tener ninguna', function () {
    DB::transaction(function () {
        $this->first->update(['is_default' => false]);
        $this->second->update(['is_default' => true]);
    });

    expect($this->first->fresh()->is_default)->toBeFalse()
        ->and($this->second->fresh()->is_default)->toBeTrue();

    $this->second->update(['is_default' => false]);

    expect(GameCollection::query()
        ->where('created_by', $this->owner->id)
        ->where('is_default', true)
        ->count())->toBe(0);
});
