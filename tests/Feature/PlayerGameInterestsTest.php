<?php

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\User;
use App\Support\GameWishlist;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();
    $this->other = User::factory()->create();
    $this->ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $this->friend = User::factory()->create(['name' => 'Ana']);
    $this->friend->forceFill(['profile_player_id' => $this->ana->id])->save();

    $make = fn (string $name) => Game::create(['name' => $name, 'min_players' => 1, 'max_players' => 4]);
    $this->azul = $make('Azul');
    $this->cascadia = $make('Cascadia');
    $this->foreign = $make('Ajeno');
    $collection = GameCollection::forceCreate(['created_by' => $this->owner->id, 'name' => 'Casa', 'is_public' => false]);
    $collection->games()->attach([$this->azul->id, $this->cascadia->id]);

    $this->propose = function (User $organizer, string $day, array $games, ?Player $player = null) {
        $meetup = Meetup::create(['created_by' => $organizer->id, 'name' => 'Sesión '.$day, 'starts_on' => $day]);
        $invitation = $meetup->invitations()->create(['display_name' => 'Ana', 'player_id' => ($player ?? $this->ana)->id]);
        foreach ($games as $slot => $game) {
            DB::table('meetup_game_suggestions')->insert([
                'meetup_invitation_id' => $invitation->id, 'game_id' => $game->id, 'meetup_slot' => 1,
            ]);
        }
    };
});

test('la ficha muestra lo que ha propuesto en las sesiones del organizador', function () {
    ($this->propose)($this->owner, '2026-11-01', [$this->azul]);
    ($this->propose)($this->owner, '2026-12-01', [$this->azul]);
    ($this->propose)($this->owner, '2026-12-10', [$this->cascadia]);
    // Sesiones de otro organizador no cuentan.
    ($this->propose)($this->other, '2026-12-15', [$this->foreign]);

    $this->actingAs($this->owner)->get("/players/{$this->ana->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('players/show')
            ->has('interests.proposals', 2)
            ->where('interests.proposals.0.id', $this->azul->id)
            ->where('interests.proposals.0.times', 2)
            ->where('interests.proposals.0.last_on', '2026-12-01')
            ->where('interests.proposals.0.can_view', true)
            ->where('interests.proposals.1.id', $this->cascadia->id)
            ->where('interests.proposals.1.times', 1));
});

test('la lista solo se ve si el amigo la comparte', function () {
    DB::table(GameWishlist::TABLE)->insert([
        ['user_id' => $this->friend->id, 'game_id' => $this->azul->id, 'created_at' => now()->subDay(), 'updated_at' => now()],
        ['user_id' => $this->friend->id, 'game_id' => $this->foreign->id, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->actingAs($this->owner)->get("/players/{$this->ana->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('interests.wishlist', ['shared' => false, 'total' => 0, 'games' => []]));

    $this->actingAs($this->friend)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('friend.wishlist_sharing.shared', false)
            ->where('friend.wishlist_sharing.organizer', $this->owner->name));

    $this->actingAs($this->friend)->from('/dashboard')
        ->put('/me-apetece/compartir', ['shared' => true])
        ->assertRedirect('/dashboard');
    expect($this->friend->fresh()->share_wishlist)->toBeTrue();

    $this->actingAs($this->owner)->get("/players/{$this->ana->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('interests.wishlist.shared', true)
            ->where('interests.wishlist.total', 2)
            ->where('interests.wishlist.games.0.id', $this->foreign->id)
            ->where('interests.wishlist.games.0.can_view', false)
            ->where('interests.wishlist.games.1.id', $this->azul->id)
            ->where('interests.wishlist.games.1.can_view', true));

    $this->actingAs($this->friend)->put('/me-apetece/compartir', ['shared' => false]);
    $this->actingAs($this->owner)->get("/players/{$this->ana->id}")
        ->assertInertia(fn (Assert $page) => $page->where('interests.wishlist.shared', false));
});

test('sin cuenta vinculada no hay lista', function () {
    $this->friend->forceFill(['profile_player_id' => null])->save();

    $this->actingAs($this->owner)->get("/players/{$this->ana->id}")
        ->assertInertia(fn (Assert $page) => $page->where('interests.wishlist', null));
});

test('solo un amigo vinculado puede compartir su lista', function () {
    $this->actingAs($this->other)->put('/me-apetece/compartir', ['shared' => true])->assertForbidden();
    $this->actingAs($this->friend)->put('/me-apetece/compartir', ['shared' => 'quizá'])->assertSessionHasErrors('shared');
    $this->put('/me-apetece/compartir', ['shared' => true])->assertRedirect();

    expect($this->other->fresh()->share_wishlist)->toBeFalse();
});
