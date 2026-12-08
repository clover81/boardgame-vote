<?php

use App\Jobs\SyncBggCollection;
use App\Models\GameCollection;
use App\Models\User;
use App\Services\BggCollectionService;
use App\Services\BggRetryCooldown;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['queue.default' => 'database']);
    Queue::fake();
    $this->freezeSecond();
    $this->user = User::factory()->create();
    $this->collection = GameCollection::forceCreate([
        'created_by' => $this->user->id,
        'name' => 'Colección BGG',
        'bgg_username' => 'clover81',
        'bgg_sync_status' => 'completed',
        'bgg_last_synced_at' => now()->subSeconds(10),
    ]);
    $this->url = route('collections.bgg.sync', $this->collection);
});

test('una sincronización reciente no se puede repetir mediante una petición directa', function () {
    $this->actingAs($this->user)
        ->from(route('collections.index'))
        ->post($this->url)
        ->assertRedirect(route('collections.index'))
        ->assertSessionHasErrors(['bgg' => app(BggRetryCooldown::class)->syncMessage(290)]);

    Queue::assertNothingPushed();
    expect($this->collection->fresh()->bgg_sync_status)->toBe('completed');
});

test('permite sincronizar exactamente al terminar la espera preventiva', function () {
    $this->travel(290)->seconds();

    $this->actingAs($this->user)
        ->from(route('collections.index'))
        ->post($this->url)
        ->assertRedirect(route('collections.index'))
        ->assertSessionHasNoErrors();

    Queue::assertPushed(SyncBggCollection::class, 1);
    expect($this->collection->fresh()->bgg_sync_status)->toBe('pending');
});

test('permite la primera sincronización de una colección', function () {
    $this->collection->forceFill([
        'bgg_last_synced_at' => null,
        'bgg_sync_status' => 'idle',
    ])->save();

    $this->actingAs($this->user)
        ->post($this->url)
        ->assertSessionHasNoErrors();

    Queue::assertPushed(SyncBggCollection::class, 1);
});

test('el bloqueo por HTTP 429 conserva prioridad sobre la espera preventiva', function () {
    $cooldown = app(BggRetryCooldown::class);
    $cooldown->register($this->collection);

    $this->actingAs($this->user)
        ->post($this->url)
        ->assertSessionHasErrors(['bgg' => $cooldown->message(900)]);

    Queue::assertNothingPushed();
});

test('la espera preventiva no bloquea la consulta del catálogo BGG', function () {
    $preview = [
        'summary' => [
            'games' => 0, 'games_existing' => 0, 'games_new' => 0,
            'expansions' => 0, 'expansions_existing' => 0, 'expansions_new' => 0,
        ],
        'games' => [],
        'expansions' => [],
    ];
    $bgg = $this->mock(BggCollectionService::class);
    $bgg->shouldReceive('preview')->once()->with('clover81')->andReturn($preview);
    $bgg->shouldNotReceive('removalCandidates');
    $bgg->shouldNotReceive('expansionRemovalCandidates');

    $this->actingAs($this->user)
        ->getJson(route('collections.bgg.preview', $this->collection))
        ->assertOk();

    Queue::assertNothingPushed();
});
