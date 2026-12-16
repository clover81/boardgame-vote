<?php

use App\Http\Controllers\GameCollectionController;
use App\Models\GameCollection;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

test('cambiar la predeterminada admite una marca historica distinta de uno', function () {
    DB::table('game_collections')->where('id', $this->first->id)->update(['is_default' => 2]);

    $this->controller->makeDefault($this->collectionRequest, $this->second);

    $this->assertDatabaseHas('game_collections', ['id' => $this->first->id, 'is_default' => 0]);
    $this->assertDatabaseHas('game_collections', ['id' => $this->second->id, 'is_default' => 1]);
    expect($this->foreign->fresh()->is_default)->toBeTrue();
});

test('seleccionar la predeterminada normaliza su marca historica', function () {
    DB::table('game_collections')->where('id', $this->first->id)->update(['is_default' => 2]);

    $this->controller->makeDefault($this->collectionRequest, $this->first);

    $this->assertDatabaseHas('game_collections', ['id' => $this->first->id, 'is_default' => 1]);
    expect($this->second->fresh()->is_default)->toBeFalse();
});

test('compartir dos colecciones con un propietario desactualizado conserva el primer token', function () {
    $this->owner->forceFill(['catalog_share_token' => null])->save();

    $this->collectionRequest->merge(['is_public' => true]);
    $this->controller->togglePublic($this->collectionRequest, $this->first);
    $token = $this->owner->fresh()->catalog_share_token;

    expect($token)->not->toBeNull();

    // Simular una segunda solicitud que cargo el usuario antes de la primera.
    $this->owner->catalog_share_token = null;
    $this->controller->togglePublic($this->collectionRequest, $this->second);

    expect($this->owner->fresh()->catalog_share_token)->toBe($token)
        ->and((bool) $this->first->fresh()->is_public)->toBeTrue()
        ->and((bool) $this->second->fresh()->is_public)->toBeTrue();
});

test('hacer privada una colección con un modelo desactualizado respeta la decisión explícita', function () {
    $stale = $this->first->fresh();

    $this->collectionRequest->merge(['is_public' => true]);
    $this->controller->togglePublic($this->collectionRequest, $this->first);
    $token = $this->owner->fresh()->catalog_share_token;

    expect($token)->not->toBeNull();
    expect((bool) $this->first->fresh()->is_public)->toBeTrue();

    $this->collectionRequest->merge(['is_public' => false]);
    $this->controller->togglePublic($this->collectionRequest, $stale);

    expect((bool) $this->first->fresh()->is_public)->toBeFalse()
        ->and($this->owner->fresh()->catalog_share_token)->toBe($token);
});

test('no se puede alternar la privacidad de una coleccion ajena', function () {
    $this->collectionRequest->merge(['is_public' => true]);
    expect(fn () => $this->controller->togglePublic(
        $this->collectionRequest,
        $this->foreign
    ))->toThrow(HttpException::class);

    expect((bool) $this->foreign->fresh()->is_public)->toBeFalse();
});
