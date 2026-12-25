<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Support\MeetupPersonalLink;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->owner = User::factory()->create();
    $this->players = collect(['Ana', 'Bea', 'Carlos'])->map(fn ($name) => Player::create([
        'created_by' => $this->owner->id, 'name' => $name, 'is_active' => true,
    ]));
    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'open',
        'has_second_game' => true,
    ]);
    $this->guests = $this->players->map(fn (Player $player, int $i) => $this->meetup->invitations()->create([
        'player_id' => $player->id,
        'display_name' => $player->name,
        'first_game' => $i < 2 ? 'yes' : null,
        'second_game' => $i < 2 ? 'yes' : null,
        'responded_at' => $i < 2 ? now() : null,
    ]));
    $this->game = Game::create([
        'name' => 'Azul', 'min_players' => 2, 'max_players' => 4,
        'game_mode' => 'competitive', 'is_active' => true,
    ]);
    $this->poll = function (int $slot, string $status = 'open') {
        $poll = Poll::create([
            'created_by' => $this->owner->id,
            'name' => 'Sábado · Partida '.$slot,
            'token' => Str::upper(Str::random(10)),
            'status' => $status,
            'meetup_id' => $this->meetup->id,
            'meetup_slot' => $slot,
        ]);
        foreach ($this->players->take(2) as $player) {
            $poll->participants()->create(['player_id' => $player->id, 'display_name' => $player->name]);
        }
        $poll->candidates()->create(['game_id' => $this->game->id]);

        return $poll;
    };
    $this->respond = function (int $index, array $answers) {
        $guest = $this->guests[$index]->fresh();

        return $this->post(route('meetups.public.guest.respond', [
            $this->meetup->public_token, $guest->id, MeetupPersonalLink::credential($this->meetup, $guest),
        ]), ['dinner' => null, 'comment' => null, ...$answers]);
    };
});

test('quien confirma con la votación abierta entra en ella y su enlace lo lleva a votar', function () {
    $first = ($this->poll)(1);
    $second = ($this->poll)(2, 'draft');

    ($this->respond)(2, ['first_game' => 'yes', 'second_game' => 'yes'])
        ->assertSessionHas('success', 'Tu respuesta está guardada. La votación ya está abierta: ya puedes votar.');

    // Entra en la abierta; el borrador sigue siendo cosa del organizador.
    expect($first->participants()->where('player_id', $this->players[2]->id)->exists())->toBeTrue()
        ->and($second->participants()->where('player_id', $this->players[2]->id)->exists())->toBeFalse();

    $guest = $this->guests[2]->fresh();
    $this->get(MeetupPersonalLink::url($this->meetup, $guest))
        ->assertInertia(fn (Assert $page) => $page->where('journey.phase', 'voting'));
});

test('solo entra al pasar a «Sí» y respetando el límite de jugadores', function (string $case) {
    $poll = ($this->poll)(1);

    match ($case) {
        'maybe' => ($this->respond)(2, ['first_game' => 'maybe', 'second_game' => 'no']),
        'capacity' => (function () {
            $this->game->update(['max_players' => 2]);
            ($this->respond)(2, ['first_game' => 'yes', 'second_game' => 'no']);
        })(),
        // El organizador lo quitó a propósito: cambiar otra respuesta no lo mete.
        'already_yes' => (function () use ($poll) {
            $poll->participants()->where('player_id', $this->players[1]->id)->delete();
            ($this->respond)(1, ['first_game' => 'yes', 'second_game' => 'no']);
        })(),
        'closed' => (function () use ($poll) {
            $poll->update(['status' => 'closed']);
            ($this->respond)(2, ['first_game' => 'yes', 'second_game' => 'no']);
        })(),
    };

    $player = $case === 'already_yes' ? $this->players[1] : $this->players[2];
    expect(Poll::query()->whereHas('participants', fn ($query) => $query->where('player_id', $player->id))
        ->where('meetup_slot', 1)->exists())->toBeFalse();
})->with(['maybe', 'capacity', 'already_yes', 'closed']);

test('el organizador puede añadir a mano a un confirmado en una votación abierta', function () {
    $poll = ($this->poll)(1);
    $this->guests[2]->update(['first_game' => 'yes', 'second_game' => 'no', 'responded_at' => now()]);

    $this->actingAs($this->owner)->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.addable_meetup_guests', [['id' => $this->guests[2]->id, 'display_name' => 'Carlos']]));

    $this->post(route('polls.confirmed-guests.store', [$poll, $this->guests[2]->id]))
        ->assertSessionHas('success', 'Carlos se ha añadido a la votación y ya puede votar.');

    expect($poll->participants()->count())->toBe(3)->and($poll->fresh()->status)->toBe('open');
});

test('editar la asistencia desde la sesión también lo añade a la votación abierta', function () {
    $poll = ($this->poll)(1);
    $guest = $this->guests[2];

    $this->actingAs($this->owner)
        ->patch(route('meetups.guests.update', [$this->meetup, $guest->id]), [
            'first_game' => 'yes', 'second_game' => 'no',
        ])
        ->assertSessionHas('success', 'Asistencia actualizada. Se ha añadido a la votación de la primera partida para que pueda votar.');

    expect($poll->participants()->where('player_id', $guest->player_id)->exists())->toBeTrue();
});

test('quien ya no viene se puede quitar de la votación abierta con su voto, pero no un confirmado', function () {
    $poll = ($this->poll)(1);
    $bea = $poll->participants()->where('player_id', $this->players[1]->id)->sole();
    $ana = $poll->participants()->where('player_id', $this->players[0]->id)->sole();
    $bea->votes()->create(['poll_id' => $poll->id, 'poll_candidate_id' => $poll->candidates()->value('id'), 'position' => 1]);
    $this->guests[1]->update(['first_game' => 'no']);

    $this->actingAs($this->owner)->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.leaving_meetup_participants', [['id' => $bea->id, 'display_name' => 'Bea', 'voted' => true]]));

    $this->delete(route('polls.participants.destroy', [$poll, $ana->id]))
        ->assertSessionHasErrors(['poll' => 'Ana sigue confirmado para esta partida.']);

    $this->delete(route('polls.participants.destroy', [$poll, $bea->id]))
        ->assertSessionHas('success', 'Bea y su voto se han retirado de la votación.');

    expect($poll->participants()->pluck('display_name')->all())->toBe(['Ana'])
        ->and($poll->votes()->count())->toBe(0);
});

test('en una votación abierta el organizador puede añadirlo aunque un juego no admita a tantos', function () {
    $poll = ($this->poll)(1);
    $this->game->update(['max_players' => 2]);
    $carlos = $this->guests[2];
    ($this->respond)(2, ['first_game' => 'yes', 'second_game' => 'no']);

    expect($poll->participants()->count())->toBe(2);

    $this->get(MeetupPersonalLink::url($this->meetup, $carlos->fresh()))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journeyView.waiting.text', 'Has confirmado cuando la votación ya estaba abierta. El organizador decidirá si te añade; si lo hace, podrás votar aquí mismo.'));

    $this->actingAs($this->owner)->get(route('polls.show', $poll))
        ->assertInertia(fn (Assert $page) => $page
            ->where('poll.meetup_guest_addition_error', null)
            ->where('poll.meetup_guest_addition_warning', '«Azul» no admite 3 jugadores.'));

    $this->post(route('polls.confirmed-guests.store', [$poll, $carlos->id]))
        ->assertSessionHas('success', 'Carlos se ha añadido a la votación y ya puede votar. «Azul» no admite 3 jugadores.');

    expect($poll->participants()->count())->toBe(3);
});
