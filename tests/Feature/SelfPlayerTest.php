<?php

use App\Jobs\SendAccountPush;
use App\Jobs\SendGuestPush;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Notifications\PollVoteReceived;
use App\Services\GuestPushSender;
use App\Services\MeetupGuestNotifier;
use App\Services\MeetupResponseService;
use App\Support\MeetupPersonalLink;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Minishlink\WebPush\VAPID;

beforeEach(function () {
    $this->withoutVite();
    $keys = VAPID::createVapidKeys();
    config([
        'mail.guest_notifications' => true,
        'mail.default' => 'smtp',
        'services.webpush.public_key' => $keys['publicKey'],
        'services.webpush.private_key' => $keys['privateKey'],
    ]);
    Notification::fake();
    Queue::fake();

    $this->owner = User::factory()->create();
    $this->me = Player::create(['created_by' => $this->owner->id, 'name' => 'Alejandro', 'contact_email' => 'yo@example.com', 'is_active' => true]);
    $this->friend = Player::create(['created_by' => $this->owner->id, 'name' => 'Alejo', 'is_active' => true]);
});

test('el organizador marca qué jugador es él y puede desmarcarlo', function () {
    $this->actingAs($this->owner)->get(route('players.show', $this->me))
        ->assertInertia(fn (Assert $page) => $page->where('selfPlayer.is_self', false)->where('selfPlayer.can_mark', true));

    $this->post(route('players.self.store', $this->me))->assertRedirect(route('players.show', $this->me));
    expect($this->owner->fresh()->self_player_id)->toBe($this->me->id);

    // Una vez marcado, ya no se ofrece en los demás jugadores.
    $this->get(route('players.show', $this->friend))
        ->assertInertia(fn (Assert $page) => $page->where('selfPlayer.is_self', false)->where('selfPlayer.can_mark', false));

    $this->delete(route('players.self.destroy', $this->me))->assertRedirect();
    expect($this->owner->fresh()->self_player_id)->toBeNull();
});

test('no se puede marcar como propio un jugador de otra colección', function () {
    $other = User::factory()->create();

    $this->actingAs($other)->post(route('players.self.store', $this->me))->assertForbidden();
    expect($other->fresh()->self_player_id)->toBeNull();
});

test('en la quedada sales como «Tú», sin invitación a crear cuenta, y los demás sin correo piden añadirlo', function () {
    $this->owner->forceFill(['self_player_id' => $this->me->id])->save();
    $meetup = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sábado', 'starts_on' => now()->addDays(3)->toDateString(), 'status' => 'open']);
    $meetup->invitations()->create(['player_id' => $this->me->id, 'display_name' => 'Alejandro']);
    $meetup->invitations()->create(['player_id' => $this->friend->id, 'display_name' => 'Alejo']);

    $this->actingAs($this->owner)->get(route('meetups.show', $meetup))
        ->assertInertia(fn (Assert $page) => $page
            ->where('invitations.0.account_status', 'self')
            ->where('invitations.1.account_status', 'none')
            ->where('invitations.1.can_invite_account', false));
});

test('como participante no te avisas de lo que haces tú, pero sí de los recordatorios y del cierre por plazo', function () {
    $this->owner->forceFill(['self_player_id' => $this->me->id])->save();
    PushSubscription::create([
        'user_id' => $this->owner->id,
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/mine',
        'endpoint_hash' => PushSubscription::hashEndpoint('https://fcm.googleapis.com/fcm/send/mine'),
        'public_key' => 'key',
        'auth_token' => 'auth',
    ]);
    $meetup = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sábado', 'starts_on' => now()->addDays(3)->toDateString(), 'status' => 'draft', 'notify_by_email' => true]);
    $mine = $meetup->invitations()->create(['player_id' => $this->me->id, 'display_name' => 'Alejandro']);
    $this->friend->update(['contact_email' => 'alejo@example.com']);
    $meetup->invitations()->create(['player_id' => $this->friend->id, 'display_name' => 'Alejo']);

    // Abrir la quedada avisa a los demás, no a ti.
    $this->actingAs($this->owner)->patch(route('meetups.open', $meetup))->assertRedirect();
    Queue::assertNotPushed(SendGuestPush::class);
    Notification::assertSentOnDemandTimes(MeetupPhaseChanged::class, 1);
    Notification::assertSentOnDemand(MeetupPhaseChanged::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'alejo@example.com');

    // Tu propia respuesta no te avisa como organizador.
    app(MeetupResponseService::class)->respond($meetup->fresh(), $mine->id, MeetupPersonalLink::credential($meetup, $mine), ['first_game' => 'yes']);
    Queue::assertNotPushed(SendAccountPush::class);

    // El recordatorio automático sí te llega como a cualquier invitado.
    $meetup->forceFill(['response_deadline_at' => now()->addHours(3)])->save();
    $mine->forceFill(['responded_at' => null])->save();
    app(MeetupGuestNotifier::class)->attendanceReminder($meetup->fresh());
    Queue::assertPushed(SendGuestPush::class, fn (SendGuestPush $job) => $job->playerId === $this->me->id);
    expect(GuestPushSender::forPlayer($this->me->id)->count())->toBe(1);
});

test('un amigo sin el correo confirmado ve el aviso en Inicio y el organizador sabe qué falta', function () {
    $friend = User::factory()->unverified()->create(['email' => 'mikel@example.com', 'profile_player_id' => $this->friend->id]);

    $this->actingAs($friend)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('emailVerification.email', 'mikel@example.com'));

    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('emailVerification', null));
    $this->get(route('players.show', $this->friend))
        ->assertInertia(fn (Assert $page) => $page
            ->where('accountLink.account.verified', false)
            ->where('accountLink.account.email_hint', 'm•••@example.com'));

    $friend->markEmailAsVerified();
    $this->actingAs($friend)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('emailVerification', null));
    $this->actingAs($this->owner)->get(route('players.show', $this->friend))
        ->assertInertia(fn (Assert $page) => $page->where('accountLink.account.email_hint', null));
});

test('el Inicio de un amigo con cuenta muestra sus invitaciones, las partidas del grupo y atajos al grupo', function () {
    $friend = User::factory()->create(['profile_player_id' => $this->friend->id]);
    $open = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Viernes de juegos', 'starts_on' => now('Europe/Madrid')->addDays(2)->toDateString(), 'status' => 'open']);
    $open->invitations()->create(['player_id' => $this->friend->id, 'display_name' => 'Alejo']);
    $other = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sin él', 'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(), 'status' => 'open']);
    $other->invitations()->create(['player_id' => $this->me->id, 'display_name' => 'Alejandro']);
    Meetup::create(['created_by' => $this->owner->id, 'name' => 'Borrador', 'starts_on' => now('Europe/Madrid')->addDays(4)->toDateString(), 'status' => 'draft'])
        ->invitations()->create(['player_id' => $this->friend->id, 'display_name' => 'Alejo']);

    // Sin estadísticas compartidas: solo sus invitaciones.
    $this->actingAs($friend)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('friend.meetups', 1)
            ->where('friend.meetups.0.name', 'Viernes de juegos')
            ->where('friend.meetups.0.action', 'Confirmar asistencia')
            ->where('friend.meetups.0.url', '/group/activity/'.$open->id.'/invitation')
            ->where('friend.group_access', false)
            ->where('friend.group_plays', [])
            ->where('friend.organizes', false));

    $friend->forceFill(['group_statistics_player_id' => $this->friend->id])->save();
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('friend.group_access', true));

    // El organizador no recibe nada de esto.
    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('friend', null));
});

test('el resumen de la ultima quedada de un amigo incluye las partidas sin votacion', function () {
    $friend = User::factory()->create(['profile_player_id' => $this->friend->id]);
    $azul = Game::create(['name' => 'Azul', 'min_players' => 2, 'max_players' => 4]);
    $cascadia = Game::create(['name' => 'Cascadia', 'min_players' => 1, 'max_players' => 4]);
    $past = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sin votación', 'starts_on' => now('Europe/Madrid')->subDays(3)->toDateString(), 'status' => 'closed']);
    $past->forceFill(['skip_voting' => true])->save();
    $past->invitations()->create(['player_id' => $this->friend->id, 'display_name' => 'Alejo']);

    $first = Play::create(['created_by' => $this->owner->id, 'game_id' => $azul->id, 'played_at' => $past->starts_on, 'meetup_id' => $past->id]);
    $first->players()->attach([$this->friend->id => ['is_winner' => true], $this->me->id => ['is_winner' => false]]);
    $second = Play::create(['created_by' => $this->owner->id, 'game_id' => $cascadia->id, 'played_at' => $past->starts_on, 'meetup_id' => $past->id]);
    $second->players()->attach([$this->friend->id => ['is_winner' => false], $this->me->id => ['is_winner' => true]]);
    // Una partida del mismo día sin quedada no se mezcla.
    Play::create(['created_by' => $this->owner->id, 'game_id' => $cascadia->id, 'played_at' => $past->starts_on]);

    $this->actingAs($friend)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('friend.last_meetup.name', 'Sin votación')
            ->where('friend.last_meetup.games', [
                ['game' => 'Azul', 'winners' => ['Alejo'], 'team_result' => null],
                ['game' => 'Cascadia', 'winners' => ['Alejandro'], 'team_result' => null],
            ]));
});

test('sin invitaciones a la vista, el Inicio de un amigo cuenta cómo acabó su última quedada', function () {
    $friend = User::factory()->create(['profile_player_id' => $this->friend->id]);
    $game = Game::create(['name' => 'Azul', 'min_players' => 2, 'max_players' => 4]);
    $past = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sábado pasado', 'starts_on' => now('Europe/Madrid')->subDays(5)->toDateString(), 'status' => 'closed']);
    $past->invitations()->create(['player_id' => $this->friend->id, 'display_name' => 'Alejo']);
    $poll = Poll::create(['created_by' => $this->owner->id, 'name' => 'Sábado pasado', 'token' => 'LAST-MEETUP', 'status' => 'closed', 'ranking_slots' => 2, 'meetup_id' => $past->id, 'meetup_slot' => 1]);
    $play = Play::create(['created_by' => $this->owner->id, 'game_id' => $game->id, 'played_at' => $past->starts_on, 'poll_id' => $poll->id]);
    $play->players()->attach([$this->friend->id => ['is_winner' => true], $this->me->id => ['is_winner' => false]]);
    // Una quedada pasada a la que no fue no cuenta.
    Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sin él', 'starts_on' => now('Europe/Madrid')->subDay()->toDateString(), 'status' => 'closed'])
        ->invitations()->create(['player_id' => $this->me->id, 'display_name' => 'Alejandro']);

    $this->actingAs($friend)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('friend.meetups', 0)
            ->where('friend.last_meetup.name', 'Sábado pasado')
            ->where('friend.last_meetup.url', '/group/activity/'.$past->id.'/invitation')
            ->where('friend.last_meetup.games', [['game' => 'Azul', 'winners' => ['Alejo'], 'team_result' => null]]));

    // Con una invitación a la vista, eso es lo que importa.
    Meetup::create(['created_by' => $this->owner->id, 'name' => 'Próxima', 'starts_on' => now('Europe/Madrid')->addDays(2)->toDateString(), 'status' => 'open'])
        ->invitations()->create(['player_id' => $this->friend->id, 'display_name' => 'Alejo']);
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('friend.last_meetup', null));
});

test('sin el correo confirmado, un amigo no ve sus invitaciones en Inicio', function () {
    $friend = User::factory()->unverified()->create(['profile_player_id' => $this->friend->id]);

    $this->actingAs($friend)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('friend', null));
});

test('un amigo con cuenta ve sus invitaciones también en Quedadas y Votaciones, y vuelve a Inicio desde ellas', function () {
    $friend = User::factory()->create(['profile_player_id' => $this->friend->id]);
    $meetup = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Viernes de juegos', 'starts_on' => now('Europe/Madrid')->addDays(2)->toDateString(), 'status' => 'open']);
    $guest = $meetup->invitations()->create(['player_id' => $this->friend->id, 'display_name' => 'Alejo']);

    $this->actingAs($friend)->get(route('meetups.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('invited', 1)
            ->where('invited.0.url', '/group/activity/'.$meetup->id.'/invitation')
            ->where('guestOnly', true));
    // En confirmación todavía no hay nada que votar.
    // Sin votaciones ni jugadores propios, Votaciones queda en lo suyo.
    $this->get(route('polls.index'))->assertInertia(fn (Assert $page) => $page->has('invitedVotes', 0)->where('guestOnly', true));
    $this->actingAs($this->owner)->get(route('polls.index'))->assertInertia(fn (Assert $page) => $page->where('guestOnly', false));
    $this->actingAs($friend);
    // El organizador no ve invitaciones ajenas en sus listas.
    $this->actingAs($this->owner)->get(route('meetups.index'))->assertInertia(fn (Assert $page) => $page->has('invited', 0)->where('guestOnly', false));

    $url = MeetupPersonalLink::url($meetup, $guest);
    $this->actingAs($friend)->get($url)->assertInertia(fn (Assert $page) => $page->where('journey.account_home_url', '/dashboard'));
    // Con el enlace sin sesión, o con la del organizador, no hay vuelta a Inicio.
    $this->actingAs($this->owner)->get($url)->assertInertia(fn (Assert $page) => $page->where('journey.account_home_url', null));
});

test('tu propio voto no te avisa como organizador, salvo si con él ya han votado todos', function () {
    config(['mail.poll_vote_notifications' => true]);
    $this->owner->forceFill(['self_player_id' => $this->me->id])->save();
    $poll = Poll::create(['created_by' => $this->owner->id, 'name' => 'Juego del sábado', 'token' => 'SELFVOTE01', 'status' => 'open', 'single_choice' => true, 'ranking_slots' => 1]);
    $candidate = $poll->candidates()->create(['game_id' => Game::create(['name' => 'Azul', 'min_players' => 2, 'max_players' => 4, 'game_mode' => 'competitive'])->id]);
    $mine = $poll->participants()->create(['display_name' => 'Alejandro', 'player_id' => $this->me->id]);
    $alejo = $poll->participants()->create(['display_name' => 'Alejo', 'player_id' => $this->friend->id]);

    $this->post(route('vote.participant.store', [$poll->token, $mine->vote_token]), ['first_candidate_id' => $candidate->id])->assertSessionHasNoErrors();
    Notification::assertNothingSent();

    $this->post(route('vote.participant.store', [$poll->token, $alejo->vote_token]), ['first_candidate_id' => $candidate->id])->assertSessionHasNoErrors();
    Notification::assertSentTo($this->owner, PollVoteReceived::class);

    // Si tu voto es el último, sí te avisa de que ya han votado todos.
    $alejo->votes()->delete();
    $mine->votes()->delete();
    $this->post(route('vote.participant.store', [$poll->token, $alejo->vote_token]), ['first_candidate_id' => $candidate->id]);
    Notification::fake();
    $this->post(route('vote.participant.store', [$poll->token, $mine->vote_token]), ['first_candidate_id' => $candidate->id])->assertSessionHasNoErrors();
    Notification::assertSentTo($this->owner, PollVoteReceived::class);
});

test('en Colección, el amigo sin juegos propios ve los juegos del grupo y no la nueva votación', function () {
    $friend = User::factory()->create(['profile_player_id' => $this->friend->id]);
    $shared = GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Juegos de casa']);
    $shared->forceFill(['is_public' => true])->save();
    GameCollection::create(['created_by' => $this->owner->id, 'name' => 'Privada']);
    $game = Game::create(['name' => 'Azul', 'min_players' => 2, 'max_players' => 4, 'is_active' => true]);
    $shared->games()->attach($game);

    $this->actingAs($friend)->get(route('games.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('guestOnly', true)
            ->has('groupCollections', 1)
            ->where('groupCollections.0.name', 'Juegos de casa')
            ->where('groupCollections.0.owner_name', $this->owner->name)
            ->where('groupCollections.0.games_count', 1));

    // Con juegos propios vuelve a su colección de siempre.
    $own = GameCollection::create(['created_by' => $friend->id, 'name' => 'Mis juegos']);
    $own->games()->attach($game);
    $this->get(route('games.index'))->assertInertia(fn (Assert $page) => $page->where('groupCollections', []));

    $this->actingAs($this->owner)->get(route('games.index'))
        ->assertInertia(fn (Assert $page) => $page->where('guestOnly', false)->where('groupCollections', []));
});

test('el menú se simplifica para el amigo que no organiza y vuelve a ser completo en cuanto organiza algo', function () {
    $friend = User::factory()->create(['profile_player_id' => $this->friend->id]);

    $this->actingAs($friend)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('guest_only_nav', true));

    Player::create(['created_by' => $friend->id, 'name' => 'Su primo', 'is_active' => true]);
    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('guest_only_nav', false));

    // Ni el organizador ni una cuenta sin jugador ligado lo tienen.
    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('guest_only_nav', false));
    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('guest_only_nav', false));
});
