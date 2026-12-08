<?php

use App\Http\Controllers\GameCollectionController;
use App\Models\GameCollection;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->otherOwner = User::factory()->create();

    $this->actingAs($this->owner);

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

    $this->foreign = GameCollection::create([
        'created_by' => $this->otherOwner->id,
        'name' => 'Colección ajena',
        'is_default' => true,
    ]);

    $this->collectionRequest = Request::create('/collections');
    $this->collectionRequest->setUserResolver(fn () => $this->owner);

    $this->controller = app(GameCollectionController::class);
});

test('seleccionar nuevamente la predeterminada conserva su estado', function () {
    $this->controller->makeDefault(
        $this->collectionRequest,
        $this->first
    );

    $this->controller->makeDefault(
        $this->collectionRequest,
        $this->first
    );

    expect($this->first->fresh()->is_default)->toBeTrue()
        ->and($this->second->fresh()->is_default)->toBeFalse()
        ->and($this->foreign->fresh()->is_default)->toBeTrue();
});

test('cambiar la predeterminada no afecta a otros propietarios', function () {
    $this->controller->makeDefault(
        $this->collectionRequest,
        $this->second
    );

    expect($this->first->fresh()->is_default)->toBeFalse()
        ->and($this->second->fresh()->is_default)->toBeTrue()
        ->and($this->foreign->fresh()->is_default)->toBeTrue();

    expect(GameCollection::query()
        ->where('created_by', $this->owner->id)
        ->where('is_default', true)
        ->count())->toBe(1);
});

test('seleccionar una coleccion con un modelo desactualizado conserva una predeterminada', function () {
    $stale = $this->first->fresh();

    $this->controller->makeDefault(
        $this->collectionRequest,
        $this->second
    );

    $this->controller->makeDefault(
        $this->collectionRequest,
        $stale
    );

    expect($this->first->fresh()->is_default)->toBeTrue()
        ->and($this->second->fresh()->is_default)->toBeFalse();
});

test('no se puede eliminar una coleccion que acaba de convertirse en predeterminada', function () {
    $stale = $this->second->fresh();

    expect($stale->is_default)->toBeFalse();

    $this->controller->makeDefault(
        $this->collectionRequest,
        $this->second
    );

    $this->controller->destroy(
        $this->collectionRequest,
        $stale
    );

    $this->assertDatabaseHas('game_collections', [
        'id' => $this->second->id,
        'is_default' => true,
    ]);
});

test('una coleccion que ha dejado de ser predeterminada se puede eliminar', function () {
    $stale = $this->first->fresh();

    $this->controller->makeDefault(
        $this->collectionRequest,
        $this->second
    );

    $this->controller->destroy(
        $this->collectionRequest,
        $stale
    );

    $this->assertDatabaseMissing('game_collections', [
        'id' => $this->first->id,
    ]);

    expect($this->second->fresh()->is_default)->toBeTrue();
});

test('no se puede seleccionar una coleccion de otro propietario', function () {
    expect(fn () => $this->controller->makeDefault(
        $this->collectionRequest,
        $this->foreign
    ))->toThrow(HttpException::class);

    expect($this->first->fresh()->is_default)->toBeTrue()
        ->and($this->foreign->fresh()->is_default)->toBeTrue();
});

test('no se puede eliminar una coleccion de otro propietario', function () {
    expect(fn () => $this->controller->destroy(
        $this->collectionRequest,
        $this->foreign
    ))->toThrow(HttpException::class);

    $this->assertDatabaseHas('game_collections', [
        'id' => $this->foreign->id,
    ]);
});

test('se mantiene la proteccion de colecciones sincronizando con BGG', function (string $status) {
    $this->second->forceFill([
        'bgg_username' => 'usuario-bgg',
        'bgg_sync_status' => $status,
    ])->save();

    $this->controller->destroy(
        $this->collectionRequest,
        $this->second
    );

    $this->assertDatabaseHas('game_collections', [
        'id' => $this->second->id,
        'bgg_sync_status' => $status,
    ]);
})->with(['pending', 'running']);
