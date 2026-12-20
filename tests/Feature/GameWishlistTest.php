<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Player;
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

    // La página envía la cuenta que cree tener; el servidor la compara con la sesión.
    $this->signIn = fn (User $user) => $this->actingAs($user)
        ->withHeader(GameWishlist::ACCOUNT_HEADER, (string) $user->id);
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
    ($this->signIn)($this->friend);

    $this->putJson(($this->catalogUrl)($this->azul->id))->assertOk()->assertJsonPath('saved', true);
    $this->putJson(($this->catalogUrl)($this->azul->id))->assertOk()->assertJsonPath('saved', true);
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

    $this->deleteJson(($this->catalogUrl)($this->azul->id))->assertOk()->assertJsonPath('saved', false);
    $this->deleteJson(($this->catalogUrl)($this->azul->id))->assertOk()->assertJsonPath('saved', false);
    expect(($this->savedIds)($this->friend))->toBe([$this->azulCopy->id]);
});

test('el catálogo no permite guardar juegos privados, archivados ni de otro catálogo', function () {
    ($this->signIn)($this->friend);

    foreach ([$this->archived, $this->hidden, $this->foreignGame] as $game) {
        $this->putJson(($this->catalogUrl)($game->id))->assertNotFound();
    }
    $this->putJson('/catalog/no-existe/me-apetece/'.$this->azul->id)->assertNotFound();
    $this->putJson(($this->catalogUrl)(999999))->assertNotFound();
    expect(($this->savedIds)($this->friend))->toBe([]);
});

test('un juego archivado después de guardarlo deja de mostrarse sin borrarse', function () {
    ($this->signIn)($this->friend)->putJson(($this->catalogUrl)($this->cascadia->id))->assertOk();
    $this->cascadia->update(['is_active' => false]);

    $this->get('/catalog/'.$this->token)
        ->assertInertia(fn (Assert $page) => $page->where('wishlist.ids', []));
    expect(($this->savedIds)($this->friend))->toBe([$this->cascadia->id]);
});

test('cada cuenta ve solo su lista y nunca se acepta otra cuenta desde el cliente', function () {
    ($this->signIn)($this->friend)->putJson(($this->catalogUrl)($this->azul->id), ['user_id' => $this->stranger->id])->assertOk();
    ($this->signIn)($this->stranger)->putJson(($this->catalogUrl)($this->cascadia->id))->assertOk();

    expect(($this->savedIds)($this->friend))->toBe([$this->azul->id])
        ->and(($this->savedIds)($this->stranger))->toBe([$this->cascadia->id]);

    ($this->signIn)($this->stranger)->get('/catalog/'.$this->token)
        ->assertInertia(fn (Assert $page) => $page->where('wishlist.ids', [$this->cascadia->id]));
    // Quitar un juego ajeno a tu lista no toca la de otra cuenta.
    ($this->signIn)($this->stranger)->deleteJson(($this->catalogUrl)($this->azul->id))->assertOk();
    expect(($this->savedIds)($this->friend))->toBe([$this->azul->id]);
});

test('importar la lista del dispositivo conserva la cuenta, evita duplicados y rechaza lo inaccesible', function () {
    ($this->signIn)($this->friend)->putJson(($this->catalogUrl)($this->azul->id))->assertOk();

    $this->postJson(($this->catalogUrl)(), ['game_ids' => [
        $this->cascadia->id, $this->azul->id, $this->cascadia->id, $this->hidden->id, $this->archived->id, 999999,
    ]])->assertOk()->assertJsonPath('imported', [$this->azul->id, $this->cascadia->id])->assertJsonPath('rejected', [$this->hidden->id, $this->archived->id, 999999]);

    expect(($this->savedIds)($this->friend))->toBe([$this->azul->id, $this->cascadia->id]);

    $this->postJson(($this->catalogUrl)(), ['game_ids' => []])->assertUnprocessable();
    $this->postJson(($this->catalogUrl)(), ['game_ids' => ['x']])->assertUnprocessable();
    $this->postJson(($this->catalogUrl)(), ['game_ids' => range(1, GameWishlist::IMPORT_LIMIT + 1)])->assertUnprocessable();
});

test('las colecciones de amigos solo admiten sus juegos activos y nunca las propias', function () {
    $base = '/friends/collections/'.$this->collection->id.'/me-apetece';
    ($this->signIn)($this->friend);

    $this->putJson($base.'/'.$this->cascadia->id)->assertOk();
    $this->putJson($base.'/'.$this->azulCopy->id)->assertNotFound();
    $this->putJson($base.'/'.$this->archived->id)->assertNotFound();
    $this->postJson($base, ['game_ids' => [$this->azul->id, $this->hidden->id]])
        ->assertJsonPath('imported', [$this->azul->id])->assertJsonPath('rejected', [$this->hidden->id]);

    $this->get('/friends/collections/'.$this->collection->id)
        ->assertInertia(fn (Assert $page) => $page
            ->where('wishlist.url', $base)
            ->where('wishlist.ids', [$this->azul->id, $this->cascadia->id]));

    // El propietario usa sus rutas privadas, no las de amigos.
    ($this->signIn)($this->owner)->putJson($base.'/'.$this->azul->id)->assertNotFound();

    ($this->signIn)($this->friend);
    $this->collection->forceFill(['is_public' => false])->save();
    $this->putJson($base.'/'.$this->azul->id)->assertNotFound();
    $this->deleteJson($base.'/'.$this->azul->id)->assertNotFound();
});

test('la sesión de juegos usa la cuenta con la que se ha entrado, no el enlace, y solo los juegos que se pueden proponer', function () {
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
        ->where('suggestionWishlist.url', $base)
        ->where('suggestionWishlist.ids', null)
        ->whereType('suggestionWishlist.at', 'integer'));

    // Hasta responder no hay catálogo para proponer.
    ($this->signIn)($this->friend)->putJson($base.'/'.$this->azul->id)->assertNotFound();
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
    ($this->signIn)($this->friend)->putJson(($this->catalogUrl)($this->azul->id))->assertOk();
    ($this->signIn)($this->stranger)->putJson(($this->catalogUrl)($this->cascadia->id))->assertOk();

    $this->friend->delete();
    $this->cascadia->delete();

    expect(DB::table(GameWishlist::TABLE)->count())->toBe(0);
});

test('una pestaña con otra cuenta o sin la cabecera no cambia la lista de la sesión', function () {
    ($this->signIn)($this->friend);

    // La página se abrió con la cuenta de otra persona (o antes de cambiar de sesión).
    $this->withHeader(GameWishlist::ACCOUNT_HEADER, (string) $this->stranger->id);
    $this->putJson(($this->catalogUrl)($this->azul->id))->assertStatus(409);
    $this->deleteJson(($this->catalogUrl)($this->azul->id))->assertStatus(409);
    $this->postJson(($this->catalogUrl)(), ['game_ids' => [$this->azul->id]])->assertStatus(409);

    $this->withHeader(GameWishlist::ACCOUNT_HEADER, '');
    $this->putJson(($this->catalogUrl)($this->azul->id))->assertStatus(409);
    $this->withHeader(GameWishlist::ACCOUNT_HEADER, ' '.$this->friend->id);
    $this->putJson(($this->catalogUrl)($this->azul->id))->assertStatus(409);

    expect(DB::table(GameWishlist::TABLE)->count())->toBe(0);
});

test('las respuestas y páginas llevan el momento del servidor, que avanza con cada cambio', function () {
    ($this->signIn)($this->friend);

    $page = $this->get('/catalog/'.$this->token)->viewData('page')['props']['wishlist']['at'];
    $saved = $this->putJson(($this->catalogUrl)($this->azul->id))->assertOk()->json('at');
    $removed = $this->deleteJson(($this->catalogUrl)($this->azul->id))->assertOk()->json('at');
    $imported = $this->postJson(($this->catalogUrl)(), ['game_ids' => [$this->azul->id]])->assertOk()->json('at');
    $later = $this->get('/catalog/'.$this->token.'/games/'.$this->azul->id)->viewData('page')['props']['wishlist']['at'];

    expect($page)->toBeInt()
        ->and($saved)->toBeGreaterThan($page)
        ->and($removed)->toBeGreaterThan($saved)
        ->and($imported)->toBeGreaterThan($removed)
        ->and($later)->toBeGreaterThan($imported);
});

test('las páginas con la lista de la cuenta no se guardan en ninguna caché', function () {
    $friendUrl = '/friends/collections/'.$this->collection->id;
    $catalog = ['/catalog/'.$this->token, '/catalog/'.$this->token.'/games/'.$this->azul->id];

    // Sin sesión no hay datos personales: no se cambia la política de caché.
    foreach ($catalog as $url) {
        expect($this->get($url)->assertOk()->headers->get('Cache-Control'))->not->toContain('no-store');
    }

    ($this->signIn)($this->friend);
    foreach ([...$catalog, $friendUrl, $friendUrl.'/games/'.$this->azul->id] as $url) {
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }
    $this->putJson(($this->catalogUrl)($this->azul->id))->assertHeader('Cache-Control', 'no-store, private');
    $this->postJson(($this->catalogUrl)(), ['game_ids' => [$this->azul->id]])
        ->assertHeader('Cache-Control', 'no-store, private');
});

test('inicio del organizador ofrece su catálogo compartido y su propia lista sin vincular un jugador', function () {
    $browse = '/catalog/'.$this->token;
    $wishlist = $browse.'?view=filtered&lista=me-apetece&panel=closed';

    ($this->signIn)($this->friend)->putJson(($this->catalogUrl)($this->cascadia->id))->assertOk();
    ($this->signIn)($this->owner)->putJson(($this->catalogUrl)($this->azul->id))->assertOk();

    $this->get(route('dashboard'))->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page
            ->where('friend', null)
            ->where('ownCatalog.browse_url', $browse)
            ->where('ownCatalog.wishlist_url', $wishlist));

    foreach ([$browse, $wishlist] as $url) {
        $this->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('games', 3)
                ->where('wishlist.ids', [$this->azul->id]));
    }

    $this->actingAs($this->stranger)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('friend', null)
            ->where('ownCatalog', null));
});

test('inicio del organizador no crea un enlace público ni ofrece un catálogo sin juegos visibles', function () {
    $this->actingAs($this->owner);

    $this->owner->forceFill(['catalog_share_token' => null])->save();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('ownCatalog', null));
    expect($this->owner->fresh()->catalog_share_token)->toBeNull();

    $this->owner->forceFill(['catalog_share_token' => $this->token])->save();
    GameCollection::query()->where('created_by', $this->owner->id)->update(['is_public' => false]);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('ownCatalog', null));
});

test('inicio del amigo enlaza el catálogo público y su lista personal sin compartir estadísticas ni tener sesiones', function () {
    $player = Player::create([
        'created_by' => $this->owner->id, 'name' => 'Amigo', 'is_active' => true,
    ]);
    $this->friend->forceFill(['profile_player_id' => $player->id])->save();
    $this->stranger->forceFill(['catalog_share_token' => 'otro-catalogo'])->save();

    $browse = '/catalog/'.$this->token;
    $wishlist = $browse.'?view=filtered&lista=me-apetece&panel=closed';

    ($this->signIn)($this->owner)->putJson(($this->catalogUrl)($this->azul->id))->assertOk();
    ($this->signIn)($this->friend)->putJson(($this->catalogUrl)($this->cascadia->id))->assertOk();

    $this->get(route('dashboard'))->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page
            ->has('friend.meetups', 0)
            ->where('friend.group_access', false)
            ->where('friend.catalog.browse_url', $browse)
            ->where('friend.catalog.wishlist_url', $wishlist));

    foreach ([$browse, $wishlist] as $url) {
        $this->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('games', 3)
                ->where('wishlist.ids', [$this->cascadia->id]));
    }

    $this->owner->forceFill(['catalog_share_token' => 'catalogo-renovado'])->save();
    $this->get($browse)->assertNotFound();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('friend.catalog.browse_url', '/catalog/catalogo-renovado')
        ->where('friend.catalog.wishlist_url', '/catalog/catalogo-renovado?view=filtered&lista=me-apetece&panel=closed'));
});

test('inicio no ofrece el catálogo si está desactivado o solo hay juegos privados o archivados', function () {
    $player = Player::create([
        'created_by' => $this->owner->id, 'name' => 'Amigo', 'is_active' => true,
    ]);
    $this->friend->forceFill(['profile_player_id' => $player->id])->save();
    $this->actingAs($this->friend);

    $this->owner->forceFill(['catalog_share_token' => null])->save();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('friend.catalog', null));

    $this->owner->forceFill(['catalog_share_token' => $this->token])->save();
    foreach ([$this->azul, $this->azulCopy, $this->cascadia] as $game) {
        $game->update(['is_active' => false]);
    }
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('friend.catalog', null));

    $this->azul->update(['is_active' => true]);
    GameCollection::query()->where('created_by', $this->owner->id)->update(['is_public' => false]);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('friend.catalog', null));
});

test('inicio no revela el enlace del organizador a cuentas ajenas o sin vinculación válida', function () {
    $player = Player::create([
        'created_by' => $this->owner->id, 'name' => 'Amigo', 'is_active' => true,
    ]);
    $this->friend->forceFill(['profile_player_id' => $player->id])->save();

    foreach ([$this->owner, $this->stranger] as $user) {
        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('friend', null));
    }

    $this->friend->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->friend)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('friend', null));

    $this->friend->forceFill(['email_verified_at' => now()])->save();
    $player->update(['is_active' => false]);
    $this->actingAs($this->friend)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('friend', null));

    $player->update(['is_active' => true]);
    $this->friend->forceFill(['profile_player_id' => null])->save();
    $this->actingAs($this->friend)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('friend', null));
});
