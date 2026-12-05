<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Support\MeetupPersonalLink;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Partida de prueba',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'open',
    ]);
    $this->player = Player::create([
        'created_by' => $this->owner->id, 'name' => 'Invitado', 'is_active' => true,
    ]);
    $this->guest = $this->meetup->invitations()->create([
        'player_id' => $this->player->id,
        'display_name' => 'Invitado',
        'first_game' => 'yes',
        'responded_at' => now(),
        'comment' => 'Respuesta de prueba',
    ]);
    $this->deleteUrl = route('meetups.destroy', $this->meetup);
});

test('el propietario puede eliminar una partida en cualquier estado', function (string $status) {
    $this->meetup->update(['status' => $status]);
    $this->actingAs($this->owner)->delete($this->deleteUrl, ['confirmation' => 'ELIMINAR'])
        ->assertSessionHasNoErrors()->assertRedirect(route('meetups.index'));
    $this->assertDatabaseMissing('meetups', ['id' => $this->meetup->id]);
    $this->assertDatabaseMissing('meetup_invitations', ['id' => $this->guest->id]);
    $this->assertDatabaseHas('players', ['id' => $this->player->id]);
})->with(['draft', 'open', 'closed', 'cancelled']);

test('la eliminacion requiere confirmacion exacta', function (array $payload) {
    $this->actingAs($this->owner)->from(route('meetups.show', $this->meetup))
        ->delete($this->deleteUrl, $payload)->assertSessionHasErrors('confirmation');
    $this->assertDatabaseHas('meetups', ['id' => $this->meetup->id]);
    $this->assertDatabaseHas('meetup_invitations', ['id' => $this->guest->id]);
})->with([[[]], [['confirmation' => 'eliminar']], [['confirmation' => 'SI']]]);

test('otra cuenta no puede eliminar la partida', function () {
    $this->actingAs(User::factory()->create())->delete($this->deleteUrl, ['confirmation' => 'ELIMINAR'])
        ->assertForbidden();
    $this->assertDatabaseHas('meetups', ['id' => $this->meetup->id]);
});

test('el borrado requiere iniciar sesion', function () {
    $this->delete($this->deleteUrl, ['confirmation' => 'ELIMINAR'])->assertRedirect(route('login'));
    $this->assertDatabaseHas('meetups', ['id' => $this->meetup->id]);
});

test('se conservan votaciones sus candidatos y partidas jugadas', function () {
    $game = Game::create(['name' => 'Juego de prueba', 'min_players' => 1, 'max_players' => 4]);
    $poll = Poll::create([
        'created_by' => $this->owner->id, 'name' => 'Votación de prueba',
        'token' => 'MEETUP-DELETE-TEST', 'status' => 'closed', 'single_choice' => true,
        'meetup_id' => $this->meetup->id, 'meetup_slot' => 1,
    ]);
    $candidate = $poll->candidates()->create(['game_id' => $game->id]);
    $participant = $poll->participants()->create(['player_id' => $this->player->id, 'display_name' => 'Invitado']);
    $vote = $participant->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $candidate->id, 'position' => 1]);
    $play = Play::create(['created_by' => $this->owner->id, 'poll_id' => $poll->id, 'game_id' => $game->id, 'played_at' => now()->toDateString()]);
    $play->players()->attach($this->player->id);

    $this->actingAs($this->owner)->delete($this->deleteUrl, ['confirmation' => 'ELIMINAR'])
        ->assertSessionHasNoErrors()->assertRedirect(route('meetups.index'));
    $this->assertDatabaseMissing('meetups', ['id' => $this->meetup->id]);
    $this->assertDatabaseHas('polls', ['id' => $poll->id, 'meetup_id' => null, 'meetup_slot' => null]);
    $this->assertDatabaseHas('poll_candidates', ['id' => $candidate->id]);
    $this->assertDatabaseHas('poll_participants', ['id' => $participant->id]);
    $this->assertDatabaseHas('votes', ['id' => $vote->id]);
    $this->assertDatabaseHas('plays', ['id' => $play->id, 'poll_id' => $poll->id]);
    $this->assertDatabaseHas('play_player', ['play_id' => $play->id, 'player_id' => $this->player->id]);
});

test('los enlaces dejan de funcionar al eliminar la partida', function () {
    $commonUrl = route('meetups.public.show', $this->meetup->public_token);
    $personalUrl = MeetupPersonalLink::url($this->meetup, $this->guest->fresh());
    $this->actingAs($this->owner)->delete($this->deleteUrl, ['confirmation' => 'ELIMINAR'])
        ->assertSessionHasNoErrors();
    $this->get($commonUrl)->assertNotFound();
    $this->get($personalUrl)->assertNotFound();
    $this->post($personalUrl.'/respond', ['first_game' => 'yes'])->assertNotFound();
});
