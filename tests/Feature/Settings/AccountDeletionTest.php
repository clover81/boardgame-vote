<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
 * Mientras no haya política de eliminación, una cuenta con historial o con
 * datos que no se pueden recuperar no se borra: se explica por qué y la
 * sesión sigue abierta.
 */

function deleteAccount(User $user): TestResponse
{
    return test()->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), ['password' => 'password']);
}

test('una cuenta con jugadores no se elimina, se explica y la sesión sigue abierta', function () {
    $user = User::factory()->create();
    Player::create(['created_by' => $user->id, 'name' => 'Yo']);

    deleteAccount($user)
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors(['account' => 'Por ahora no se puede eliminar una cuenta con historial, porque se perdería para siempre: 1 jugador. Tu cuenta sigue intacta y con la sesión abierta.']);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh())->not->toBeNull()
        ->and(Player::where('created_by', $user->id)->count())->toBe(1);
});

test('cada tipo de dato irreversible bloquea por sí solo la eliminación', function (Closure $make, string $expected) {
    $user = User::factory()->create();
    $make($user);

    deleteAccount($user)->assertSessionHasErrors('account');

    expect(session('errors')->first('account'))->toContain($expected);
    $this->assertAuthenticatedAs($user);
    expect($user->fresh())->not->toBeNull();
})->with([
    'partidas sin jugadores propios' => [function (User $user) {
        // Partidas que quedarían sin dueño (plays.created_by pasa a NULL).
        $other = User::factory()->create();
        $player = Player::create(['created_by' => $other->id, 'name' => 'Ajeno']);
        $game = Game::create(['name' => 'Azul', 'min_players' => 1, 'max_players' => 4]);
        $play = Play::create(['created_by' => $user->id, 'game_id' => $game->id, 'played_at' => '2026-12-01']);
        $play->players()->attach($player->id);
    }, '1 partida'],
    'sesiones' => [fn (User $user) => Meetup::create(['created_by' => $user->id, 'name' => 'Sábado', 'starts_on' => '2026-12-30', 'status' => 'draft']), '1 sesión'],
    'votaciones' => [fn (User $user) => Poll::create(['created_by' => $user->id, 'name' => 'Qué jugamos', 'token' => 'DELETE-POLL', 'status' => 'draft', 'ranking_slots' => 3]), '1 votación'],
    'juegos en colecciones' => [function (User $user) {
        $collection = GameCollection::create(['created_by' => $user->id, 'name' => 'Casa']);
        $collection->games()->attach([
            Game::create(['name' => 'Azul', 'min_players' => 1, 'max_players' => 4])->id,
            Game::create(['name' => 'Catan', 'min_players' => 3, 'max_players' => 4])->id,
        ]);
    }, '2 juegos en tus colecciones'],
    'Me apetece jugar' => [function (User $user) {
        $game = Game::create(['name' => 'Azul', 'min_players' => 1, 'max_players' => 4]);
        DB::table('game_wishlist_items')->insert(['user_id' => $user->id, 'game_id' => $game->id, 'created_at' => now(), 'updated_at' => now()]);
    }, '1 juego en «Me apetece jugar»'],
    'Futuras compras' => [function (User $user) {
        DB::table('bgg_discovery_games')->insert(['bgg_id' => 42, 'name' => 'Brass', 'min_players' => 2, 'max_players' => 4]);
        DB::table('bgg_purchase_candidates')->insert(['user_id' => $user->id, 'bgg_id' => 42, 'created_at' => now(), 'updated_at' => now()]);
    }, '1 juego en «Futuras compras»'],
]);

test('el mensaje enumera todo lo que se perdería', function () {
    $user = User::factory()->create();
    Player::create(['created_by' => $user->id, 'name' => 'Yo']);
    Player::create(['created_by' => $user->id, 'name' => 'Ana']);
    Meetup::create(['created_by' => $user->id, 'name' => 'Sábado', 'starts_on' => '2026-12-30', 'status' => 'draft']);

    deleteAccount($user)->assertSessionHasErrors(['account' => 'Por ahora no se puede eliminar una cuenta con historial, porque se perdería para siempre: 2 jugadores y 1 sesión. Tu cuenta sigue intacta y con la sesión abierta.']);
});

test('una cuenta sin datos se elimina aunque tenga una colección vacía o esté vinculada a un jugador ajeno', function () {
    $organizer = User::factory()->create();
    $friendPlayer = Player::create(['created_by' => $organizer->id, 'name' => 'Ana']);
    $user = User::factory()->create(['profile_player_id' => $friendPlayer->id, 'remember_token' => 'recordarme']);
    GameCollection::create(['created_by' => $user->id, 'name' => 'Mi colección', 'is_default' => true]);

    deleteAccount($user)->assertSessionHasNoErrors()->assertRedirect('/');

    $this->assertGuest();
    // Cerrar la sesión después de borrar no vuelve a crear la fila.
    expect(User::find($user->id))->toBeNull()
        ->and(GameCollection::where('created_by', $user->id)->exists())->toBeFalse()
        ->and($friendPlayer->fresh())->not->toBeNull();
});

test('con la contraseña equivocada no se comprueba ni se borra nada', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->from(route('profile.edit'))
        ->delete(route('profile.destroy'), ['password' => 'mal'])
        ->assertSessionHasErrors('password')
        ->assertSessionDoesntHaveErrors('account');

    $this->assertAuthenticatedAs($user);
});
