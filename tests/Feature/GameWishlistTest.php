<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\User;
use App\Support\GameWishlist;
use App\Support\MeetupPersonalLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->owner->forceFill(['catalog_share_token' => (string) Str::uuid()])->save();
    $this->token = $this->owner->catalog_share_token;
    $this->friend = User::factory()->create();
    $this->stranger = User::factory()->create();

    $public = GameCollection::forceCreate(['created_by' => $this->owner->id, 'name' => 'Pública', 'is_public' => true]);
    $second = GameCollection::forceCreate(['created_by' => $this->owner->id, 'name' => 'Otra pública', 'is_public' => true]);
    $private = GameCollection::forceCreate(['created_by' => $this->owner->id, 'name' => 'Privada', 'is_public' => false]);
    $foreign = GameCollection::forceCreate(['created_by' => $this->stranger->id, 'name' => 'Ajena', 'is_public' => true]);
    $this->collection = $public;

    $make = fn (string $name, bool $active = true) => Game::create([
        'name' => $name, 'min_players' => 1, 'max_players' => 4, 'is_active' => $active,
    ]);
    $this->azul = $make('Azul');
    $this->cascadia = $make('Cascadia');
    // Mismo nombre que otro juego: nunca se deduplica por nombre.
    $this->azulCopy = $make('Azul');
    $this->archived = $make('Archivado', active: false);
    $this->hidden = $make('Privado');
    $this->foreignGame = $make('Ajeno');

    // Azul está en dos colecciones públicas: una sola entrada en la lista.
    $public->games()->attach([$this->azul->id, $this->cascadia->id, $this->archived->id]);
    $second->games()->attach([$this->azul->id, $this->azulCopy->id]);
    $private->games()->attach($this->hidden);
    $foreign->games()->attach($this->foreignGame);

    $this->catalogUrl = fn (?int $game = null) => '/catalog/'.$this->token.'/me-apetece'.($game ? "/{$game}" : '');
    $this->savedIds = fn (User $user) => DB::table(GameWishlist::TABLE)->where('user_id', $user->id)
        ->orderBy('game_id')->pluck('game_id')->map(fn ($id) => (int) $id)->all();
});

test('sin sesión no se puede guardar y el catálogo deja la lista en el dispositivo', function () {
    $this->putJson(($this->catalogUrl)($this->azul->id))->assertUnauthorized();
    $this->deleteJson(($this->catalogUrl)($this->azul->id))->assertUnauthorized();
    $this->postJson(($this->catalogUrl)(), ['game_ids' => [$this->azul->id]])->assertUnauthorized();
    expect(DB::table(GameWishlist::TABLE)->count())->toBe(0);

    $this->get('/catalog/'.$this->token)->assertInertia(fn (Assert $page) => $page
        ->where('wishlist.url', ($this->catalogUrl)())
        ->where('wishlist.ids', null));
});

test('añadir y quitar son idempotentes y persisten', function () {
    $this->actingAs($this->friend);

    $this->putJson(($this->catalogUrl)($this->azul->id))->assertOk()->assertExactJson(['saved' => true]);
    $this->putJson(($this->catalogUrl)($this->azul->id))->assertOk()->assertExactJson(['saved' => true]);
    $this->putJson(($this->catalogUrl)($this->azulCopy->id))->assertOk();
    expect(($this->savedIds)($this->friend))->toBe([$this->azul->id, $this->azulCopy->id]);

    $this->get('/catalog/'.$this->token)
        ->assertHeader('Cache-Control')
        ->assertInertia(fn (Assert $page) => $page
            ->where('wishlist.ids', [$this->azul->id, $this->azulCopy->id]));
    $this->get('/catalog/'.$this->token.'/games/'.$this->azul->id)
        ->assertInertia(fn (Assert $page) => $page->where('wishlist.ids', [$this->azul->id]));
    $this->get('/catalog/'.$this->token.'/games/'.$this->cascadia->id)
        ->assertInertia(fn (Assert $page) => $page->where('wishlist.ids', []));

    $this->deleteJson(($this->catalogUrl)($this->azul->id))->assertOk()->assertExactJson(['saved' => false]);
    $this->deleteJson(($this->catalogUrl)($this->azul->id))->assertOk()->assertExactJson(['saved' => false]);
    expect(($this->savedIds)($this->friend))->toBe([$this->azulCopy->id]);
});

test('el catálogo no permite guardar juegos privados, archivados ni de otro catálogo', function () {
    $this->actingAs($this->friend);

    foreach ([$this->archived, $this->hidden, $this->foreignGame] as $game) {
        $this->putJson(($this->catalogUrl)($game->id))->assertNotFound();
    }
    $this->putJson('/catalog/no-existe/me-apetece/'.$this->azul->id)->assertNotFound();
    $this->putJson(($this->catalogUrl)(999999))->assertNotFound();
    expect(($this->savedIds)($this->friend))->toBe([]);
});

test('un juego archivado después de guardarlo deja de mostrarse sin borrarse', function () {
    $this->actingAs($this->friend)->putJson(($this->catalogUrl)($this->cascadia->id))->assertOk();
    $this->cascadia->update(['is_active' => false]);

    $this->get('/catalog/'.$this->token)
        ->assertInertia(fn (Assert $page) => $page->where('wishlist.ids', []));
    expect(($this->savedIds)($this->friend))->toBe([$this->cascadia->id]);
});

test('cada cuenta ve solo su lista y nunca se acepta otra cuenta desde el cliente', function () {
    $this->actingAs($this->friend)->putJson(($this->catalogUrl)($this->azul->id), ['user_id' => $this->stranger->id])->assertOk();
    $this->actingAs($this->stranger)->putJson(($this->catalogUrl)($this->cascadia->id))->assertOk();

    expect(($this->savedIds)($this->friend))->toBe([$this->azul->id])
        ->and(($this->savedIds)($this->stranger))->toBe([$this->cascadia->id]);

    $this->actingAs($this->stranger)->get('/catalog/'.$this->token)
        ->assertInertia(fn (Assert $page) => $page->where('wishlist.ids', [$this->cascadia->id]));
    // Quitar un juego ajeno a tu lista no toca la de otra cuenta.
    $this->actingAs($this->stranger)->deleteJson(($this->catalogUrl)($this->azul->id))->assertOk();
    expect(($this->savedIds)($this->friend))->toBe([$this->azul->id]);
});

test('importar la lista del dispositivo conserva la cuenta, evita duplicados y rechaza lo inaccesible', function () {
    $this->actingAs($this->friend)->putJson(($this->catalogUrl)($this->azul->id))->assertOk();

    $this->postJson(($this->catalogUrl)(), ['game_ids' => [
        $this->cascadia->id, $this->azul->id, $this->cascadia->id, $this->hidden->id, $this->archived->id, 999999,
    ]])->assertOk()->assertExactJson([
        'imported' => [$this->azul->id, $this->cascadia->id],
        'rejected' => [$this->hidden->id, $this->archived->id, 999999],
    ]);

    expect(($this->savedIds)($this->friend))->toBe([$this->azul->id, $this->cascadia->id]);

    $this->postJson(($this->catalogUrl)(), ['game_ids' => []])->assertUnprocessable();
    $this->postJson(($this->catalogUrl)(), ['game_ids' => ['x']])->assertUnprocessable();
    $this->postJson(($this->catalogUrl)(), ['game_ids' => range(1, GameWishlist::IMPORT_LIMIT + 1)])->assertUnprocessable();
});

test('las colecciones de amigos solo admiten sus juegos activos y nunca las propias', function () {
    $base = '/friends/collections/'.$this->collection->id.'/me-apetece';
    $this->actingAs($this->friend);

    $this->putJson($base.'/'.$this->cascadia->id)->assertOk();
    $this->putJson($base.'/'.$this->azulCopy->id)->assertNotFound();
    $this->putJson($base.'/'.$this->archived->id)->assertNotFound();
    $this->postJson($base, ['game_ids' => [$this->azul->id, $this->hidden->id]])
        ->assertExactJson(['imported' => [$this->azul->id], 'rejected' => [$this->hidden->id]]);

    $this->get('/friends/collections/'.$this->collection->id)
        ->assertInertia(fn (Assert $page) => $page
            ->where('wishlist.url', $base)
            ->where('wishlist.ids', [$this->azul->id, $this->cascadia->id]));

    // El propietario usa sus rutas privadas, no las de amigos.
    $this->actingAs($this->owner)->putJson($base.'/'.$this->azul->id)->assertNotFound();

    $this->actingAs($this->friend);
    $this->collection->forceFill(['is_public' => false])->save();
    $this->putJson($base.'/'.$this->azul->id)->assertNotFound();
    $this->deleteJson($base.'/'.$this->azul->id)->assertNotFound();
});

test('la quedada usa la cuenta de la sesión, no el enlace, y solo los juegos que se pueden proponer', function () {
    $meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Noche de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(2)->toDateString(),
        'status' => 'open',
    ]);
    $guest = $meetup->invitations()->create(['display_name' => 'Ana']);
    $guestUrl = MeetupPersonalLink::url($meetup, $guest);
    $base = parse_url($guestUrl, PHP_URL_PATH).'/me-apetece';
    $partial = ['X-Inertia-Partial-Component' => 'meetups/public', 'X-Inertia-Partial-Data' => 'suggestionWishlist'];

    // El enlace de invitado no es una sesión.
    $this->putJson($base.'/'.$this->azul->id)->assertUnauthorized();
    $this->get($guestUrl)->assertInertia(fn (Assert $page) => $page->missing('suggestionWishlist'));
    $this->get($guestUrl, $partial)->assertInertia(fn (Assert $page) => $page
        ->where('suggestionWishlist', ['url' => $base, 'ids' => null]));

    // Hasta responder no hay catálogo para proponer.
    $this->actingAs($this->friend)->putJson($base.'/'.$this->azul->id)->assertNotFound();
    $guest->forceFill(['first_game' => 'yes', 'responded_at' => now()])->save();

    $this->putJson($base.'/'.$this->azul->id)->assertOk();
    $this->putJson($base.'/'.$this->hidden->id)->assertNotFound();
    $this->putJson($base.'/'.$this->foreignGame->id)->assertNotFound();
    $this->putJson(($this->catalogUrl)($this->cascadia->id))->assertOk();

    $this->get($guestUrl, $partial)
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page
            ->where('suggestionWishlist.ids', [$this->azul->id, $this->cascadia->id]));

    // Guardar no propone nada.
    expect($guest->suggestedGames()->count())->toBe(0);

    $wrong = preg_replace('#/[a-f0-9]{64}/me-apetece#', '/'.str_repeat('a', 64).'/me-apetece', $base);
    $this->putJson($wrong.'/'.$this->cascadia->id)->assertNotFound();
});

test('borrar la cuenta o el juego borra sus entradas', function () {
    $this->actingAs($this->friend)->putJson(($this->catalogUrl)($this->azul->id))->assertOk();
    $this->actingAs($this->stranger)->putJson(($this->catalogUrl)($this->cascadia->id))->assertOk();

    $this->friend->delete();
    $this->cascadia->delete();

    expect(DB::table(GameWishlist::TABLE)->count())->toBe(0);
});
