<?php

use App\Jobs\SendAccountPush;
use App\Jobs\SendGuestPush;
use App\Models\Game;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\Poll;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\MeetupResponseReceived;
use App\Notifications\PollDeadlinePassedWithoutVotes;
use App\Notifications\PollVoteReceived;
use App\Services\GuestPushSender;
use App\Services\MeetupResponseService;
use App\Support\MeetupJourney;
use App\Support\MeetupPersonalLink;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

beforeEach(function () {
    $this->withoutVite();
    $keys = VAPID::createVapidKeys();
    config([
        'mail.guest_notifications' => true,
        'mail.meetup_notifications' => true,
        'mail.default' => 'smtp',
        'services.webpush.public_key' => $keys['publicKey'],
        'services.webpush.private_key' => $keys['privateKey'],
        'services.webpush.subject' => 'https://example.com',
    ]);
    Notification::fake();
    Queue::fake();

    $this->owner = User::factory()->create();
    $this->endpoint = 'https://fcm.googleapis.com/fcm/send/phone1';
    $this->subscription = [
        'endpoint' => $this->endpoint,
        'keys' => ['p256dh' => 'BPublicKeyFromTheBrowser', 'auth' => 'AuthSecret'],
        'contentEncoding' => 'aes128gcm',
    ];
    $this->device = fn (array $owner, ?string $endpoint = null) => PushSubscription::create([
        ...$owner,
        'endpoint' => $endpoint ?? $this->endpoint,
        'endpoint_hash' => PushSubscription::hashEndpoint($endpoint ?? $this->endpoint),
        'public_key' => 'key',
        'auth_token' => 'auth',
    ]);
});

test('una cuenta activa, consulta y desactiva las notificaciones de su móvil', function () {
    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('push_public_key', config('services.webpush.public_key')));

    $this->postJson(route('account-push.status'), ['endpoint' => $this->endpoint])->assertJson(['subscribed' => false]);
    $this->postJson(route('account-push.store'), $this->subscription)->assertOk()->assertJson(['subscribed' => true]);
    $this->postJson(route('account-push.status'), ['endpoint' => $this->endpoint])->assertJson(['subscribed' => true]);

    expect(PushSubscription::sole())->user_id->toBe($this->owner->id)->player_id->toBeNull();

    $this->deleteJson(route('account-push.destroy'), ['endpoint' => $this->endpoint])
        ->assertJson(['subscribed' => false, 'still_used' => false]);
    expect(PushSubscription::count())->toBe(0);
});

test('otra cuenta no ve ni quita el móvil ajeno, y sin configurar no se puede activar', function () {
    ($this->device)(['user_id' => $this->owner->id]);
    $other = User::factory()->create();

    $this->actingAs($other)->postJson(route('account-push.status'), ['endpoint' => $this->endpoint])->assertJson(['subscribed' => false]);
    // Sigue avisando a la otra cuenta: el navegador no debe retirar el permiso.
    $this->deleteJson(route('account-push.destroy'), ['endpoint' => $this->endpoint])->assertJson(['still_used' => true]);
    expect(PushSubscription::sole()->user_id)->toBe($this->owner->id);

    config(['services.webpush.private_key' => null]);
    $this->postJson(route('account-push.store'), $this->subscription)->assertNotFound();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('push_public_key', null));

    auth()->logout();
    $this->postJson(route('account-push.store'), $this->subscription)->assertUnauthorized();
});

test('el mismo móvil sirve como invitado y con la cuenta, y quitar un uso conserva el otro', function () {
    $player = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $meetup = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sábado', 'starts_on' => now()->addDays(3)->toDateString(), 'status' => 'open']);
    $invite = $meetup->invitations()->create(['player_id' => $player->id, 'display_name' => 'Ana']);
    $params = MeetupJourney::routeParams($meetup, $invite);

    $this->postJson(route('meetups.public.guest.push.store', $params), $this->subscription)->assertOk();
    $this->actingAs($this->owner)->postJson(route('account-push.store'), $this->subscription)->assertOk();

    expect(PushSubscription::sole())->player_id->toBe($player->id)->user_id->toBe($this->owner->id);

    $this->deleteJson(route('account-push.destroy'), ['endpoint' => $this->endpoint])->assertJson(['still_used' => true]);
    expect(PushSubscription::sole())->player_id->toBe($player->id)->user_id->toBeNull();

    $this->postJson(route('account-push.store'), $this->subscription)->assertOk();
    $this->deleteJson(route('meetups.public.guest.push.destroy', $params), ['endpoint' => $this->endpoint])->assertJson(['still_used' => true]);
    expect(PushSubscription::sole())->player_id->toBeNull()->user_id->toBe($this->owner->id);
});

test('quitar los avisos de los móviles de un jugador no apaga los de su cuenta', function () {
    $player = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $friend = User::factory()->create();
    ($this->device)(['player_id' => $player->id, 'user_id' => $friend->id]);
    ($this->device)(['player_id' => $player->id], 'https://fcm.googleapis.com/fcm/send/other');

    $this->actingAs($this->owner)->delete(route('players.alerts.devices.destroy', $player))->assertRedirect();

    expect(PushSubscription::sole())->player_id->toBeNull()->user_id->toBe($friend->id);
});

test('el organizador con el móvil activado recibe la respuesta como notificación, con el correo de respaldo', function () {
    ($this->device)(['user_id' => $this->owner->id]);
    $meetup = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sábado de juegos', 'starts_on' => now()->addDays(3)->toDateString(), 'status' => 'open', 'notify_by_email' => true]);
    $guest = $meetup->invitations()->create(['display_name' => 'Miki']);
    $meetup->invitations()->create(['display_name' => 'Bea']);

    app(MeetupResponseService::class)->respond($meetup, $guest->id, MeetupPersonalLink::credential($meetup, $guest), ['first_game' => 'yes']);

    Notification::assertNothingSent();
    Queue::assertPushed(SendAccountPush::class, fn (SendAccountPush $job) => $job->userId === $this->owner->id
        && $job->payload['title'] === 'Miki ha respondido'
        && $job->payload['body'] === 'Sábado de juegos · 1 de 2 han respondido'
        && $job->payload['url'] === route('meetups.show', $meetup)
        && $job->payload['icon'] === '/icons/meeples/yellow.png'
        && $job->fallback instanceof MeetupResponseReceived);
});

test('la notificación de respuestas llega aunque el correo esté apagado, y respeta la preferencia de la sesión', function () {
    config(['mail.meetup_notifications' => false]);
    ($this->device)(['user_id' => $this->owner->id]);
    $meetup = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sábado', 'starts_on' => now()->addDays(3)->toDateString(), 'status' => 'open', 'notify_by_email' => true]);
    $guest = $meetup->invitations()->create(['display_name' => 'Miki']);

    app(MeetupResponseService::class)->respond($meetup, $guest->id, MeetupPersonalLink::credential($meetup, $guest), ['first_game' => 'yes']);
    Queue::assertPushed(SendAccountPush::class, 1);

    $meetup->update(['notify_by_email' => false]);
    app(MeetupResponseService::class)->respond($meetup, $guest->id, MeetupPersonalLink::credential($meetup, $guest), ['first_game' => 'no']);
    Queue::assertPushed(SendAccountPush::class, 1);
});

test('sin móvil activado, el organizador sigue recibiendo el correo', function () {
    $meetup = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sábado', 'starts_on' => now()->addDays(3)->toDateString(), 'status' => 'open', 'notify_by_email' => true]);
    $guest = $meetup->invitations()->create(['display_name' => 'Miki']);

    app(MeetupResponseService::class)->respond($meetup, $guest->id, MeetupPersonalLink::credential($meetup, $guest), ['first_game' => 'yes']);

    Queue::assertNothingPushed();
    Notification::assertSentTo($this->owner, MeetupResponseReceived::class);
});

test('el organizador recibe en el móvil cada voto completo, aunque el correo de votos esté apagado', function () {
    config(['mail.poll_vote_notifications' => false]);
    ($this->device)(['user_id' => $this->owner->id]);
    $poll = Poll::create(['created_by' => $this->owner->id, 'name' => 'Juego del sábado', 'token' => 'PUSHVOTE01', 'status' => 'open', 'single_choice' => true, 'ranking_slots' => 1]);
    $game = Game::create(['name' => 'Azul', 'min_players' => 2, 'max_players' => 4, 'game_mode' => 'competitive']);
    $candidate = $poll->candidates()->create(['game_id' => $game->id]);
    $ana = $poll->participants()->create(['display_name' => 'Ana']);
    $poll->participants()->create(['display_name' => 'Bea']);

    $this->post(route('vote.participant.store', [$poll->token, $ana->vote_token]), ['first_candidate_id' => $candidate->id])
        ->assertSessionHasNoErrors();

    Notification::assertNothingSent();
    Queue::assertPushed(SendAccountPush::class, fn (SendAccountPush $job) => $job->payload['title'] === 'Ana ha votado'
        && $job->payload['body'] === 'Juego del sábado · 1 de 2 votos'
        && $job->payload['url'] === route('polls.show', $poll)
        && $job->payload['icon'] === '/icons/meeples/pink.png'
        && $job->fallback === null);

    // El último voto es de la votación entera: va el logo.
    $bea = $poll->participants()->where('display_name', 'Bea')->sole();
    $this->post(route('vote.participant.store', [$poll->token, $bea->vote_token]), ['first_candidate_id' => $candidate->id])
        ->assertSessionHasNoErrors();
    Queue::assertPushed(SendAccountPush::class, fn (SendAccountPush $job) => $job->payload['title'] === 'Ya han votado todos: Juego del sábado'
        && $job->payload['icon'] === '/icons/signature-192.png');
});

test('el aviso de plazo vencido sin votos llega al móvil del organizador', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'Europe/Madrid'));
    ($this->device)(['user_id' => $this->owner->id]);
    $poll = Poll::create(['created_by' => $this->owner->id, 'name' => 'Juego del sábado', 'token' => Str::upper(Str::random(10)), 'status' => 'open', 'single_choice' => true, 'ranking_slots' => 1]);
    $poll->participants()->create(['display_name' => 'Ana']);
    $poll->forceFill(['voting_deadline_at' => Carbon::parse('2026-12-10 09:55', 'Europe/Madrid')->utc()])->save();

    $this->artisan('polls:process-deadlines')->assertSuccessful();

    Queue::assertPushed(SendAccountPush::class, fn (SendAccountPush $job) => $job->payload['tag'] === 'poll-deadline-'.$poll->id
        && $job->fallback instanceof PollDeadlinePassedWithoutVotes);
    Carbon::setTestNow();
});

test('un amigo con cuenta recibe los cambios de fase en el móvil de su cuenta, sin duplicados', function () {
    $ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'contact_email' => 'ana@example.com', 'is_active' => true]);
    $friend = User::factory()->create(['profile_player_id' => $ana->id]);
    ($this->device)(['user_id' => $friend->id]);
    $meetup = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sábado de juegos', 'starts_on' => now()->addDays(3)->toDateString(), 'status' => 'draft']);
    $meetup->invitations()->create(['player_id' => $ana->id, 'display_name' => 'Ana']);

    $this->actingAs($this->owner)->patch(route('meetups.open', $meetup))->assertRedirect();

    Notification::assertNothingSent();
    Queue::assertPushed(SendGuestPush::class, 1);
    Queue::assertPushed(SendGuestPush::class, fn (SendGuestPush $job) => $job->playerId === $ana->id && $job->fallback?->email === 'ana@example.com');

    expect(GuestPushSender::forPlayer($ana->id)->count())->toBe(1);
    // El mismo móvil también activado como invitado sigue siendo uno solo.
    PushSubscription::sole()->update(['player_id' => $ana->id]);
    expect(GuestPushSender::forPlayer($ana->id)->count())->toBe(1);
});

test('si la notificación no llega a ningún móvil de la cuenta, sale el correo', function () {
    $fallback = new PollVoteReceived(1, 'Juego', 'Ana', 1, 2);
    $job = new SendAccountPush($this->owner->id, ['title' => 'T', 'body' => 'B', 'url' => '/', 'tag' => 't'], $fallback);

    $job->handle(Mockery::mock(GuestPushSender::class, ['sendToUser' => true]));
    Notification::assertNothingSent();

    $job->handle(Mockery::mock(GuestPushSender::class, ['sendToUser' => false]));
    Notification::assertSentTo($this->owner, PollVoteReceived::class);
});

test('la notificación de prueba dice si llegó o por qué no, y apunta el fallo en el registro', function () {
    ($this->device)(['user_id' => $this->owner->id]);
    $this->actingAs($this->owner);

    $this->postJson(route('account-push.test'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/other'])
        ->assertJson(['delivered' => false, 'reason' => 'Este móvil no tiene activadas las notificaciones de tu cuenta.']);

    $client = Mockery::mock(WebPush::class);
    $client->shouldReceive('sendOneNotification')->once()->andReturn(
        new MessageSentReport(new Psr7Request('POST', $this->endpoint), new Psr7Response(201), true)
    );
    $client->shouldReceive('sendOneNotification')->once()->andReturn(
        new MessageSentReport(new Psr7Request('POST', $this->endpoint), new Psr7Response(403), false, 'invalid JWT')
    );
    app()->instance(GuestPushSender::class, new class($client) extends GuestPushSender
    {
        public function __construct(private WebPush $fake) {}

        protected function client(): WebPush
        {
            return $this->fake;
        }
    });
    Log::spy();

    $this->postJson(route('account-push.test'), ['endpoint' => $this->endpoint])->assertJson(['delivered' => true, 'reason' => null]);
    $this->postJson(route('account-push.test'), ['endpoint' => $this->endpoint])
        ->assertJson(['delivered' => false])
        ->assertJsonPath('reason', fn (string $reason) => str_contains($reason, '403'));

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $context['service'] === 'fcm.googleapis.com'
        && $context['status'] === 403
        && ! str_contains(json_encode($context), 'phone1'));
    expect(PushSubscription::count())->toBe(1);
});

test('si el móvil ya avisaba como invitado de su jugador, la cuenta lo reconoce sin pedir otro permiso', function () {
    $ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $other = Player::create(['created_by' => $this->owner->id, 'name' => 'Leo', 'is_active' => true]);
    $friend = User::factory()->create(['profile_player_id' => $ana->id]);

    // Activado como invitado de otro jugador: no es suyo, no se toca.
    ($this->device)(['player_id' => $other->id]);
    $this->actingAs($friend)->postJson(route('account-push.status'), ['endpoint' => $this->endpoint])->assertJson(['subscribed' => false]);
    expect(PushSubscription::sole()->user_id)->toBeNull();

    // Activado como invitado de su propio jugador: queda ligado a la cuenta.
    PushSubscription::sole()->update(['player_id' => $ana->id]);
    $this->postJson(route('account-push.status'), ['endpoint' => $this->endpoint])->assertJson(['subscribed' => true]);
    expect(PushSubscription::sole())->player_id->toBe($ana->id)->user_id->toBe($friend->id);

    // Igual para el organizador con su propio jugador.
    $me = Player::create(['created_by' => $this->owner->id, 'name' => 'Yo', 'is_active' => true]);
    $this->owner->forceFill(['self_player_id' => $me->id])->save();
    ($this->device)(['player_id' => $me->id], 'https://fcm.googleapis.com/fcm/send/mine');
    $this->actingAs($this->owner)->postJson(route('account-push.status'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/mine'])->assertJson(['subscribed' => true]);
});

test('si la cuenta desactiva un móvil que también avisa como invitado, no se vuelve a ligar solo', function () {
    $ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $friend = User::factory()->create(['profile_player_id' => $ana->id]);
    ($this->device)(['player_id' => $ana->id]);
    $status = fn () => $this->actingAs($friend)->postJson(route('account-push.status'), ['endpoint' => $this->endpoint]);

    // La cuenta reconoce el móvil del invitado.
    $status()->assertJson(['subscribed' => true]);

    // La desactiva: el móvil sigue avisando como invitado.
    $this->deleteJson(route('account-push.destroy'), ['endpoint' => $this->endpoint])
        ->assertJson(['subscribed' => false, 'still_used' => true]);

    // Al volver a Ajustes sigue desactivada.
    $status()->assertJson(['subscribed' => false]);
    $status()->assertJson(['subscribed' => false]);
    expect(PushSubscription::sole())->player_id->toBe($ana->id)->user_id->toBeNull();

    // Si vuelve a activarla a mano, queda activada.
    $this->postJson(route('account-push.store'), $this->subscription)->assertJson(['subscribed' => true]);
    $status()->assertJson(['subscribed' => true]);
    expect(PushSubscription::sole())->player_id->toBe($ana->id)->user_id->toBe($friend->id)->account_declined_by->toBeNull();
});

test('en su enlace personal, la propia cuenta del invitado no ve un segundo interruptor de avisos', function () {
    $ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $friend = User::factory()->create(['profile_player_id' => $ana->id]);
    $meetup = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sábado', 'starts_on' => now()->addDays(3)->toDateString(), 'status' => 'open']);
    $invite = $meetup->invitations()->create(['player_id' => $ana->id, 'display_name' => 'Ana']);
    $url = route('meetups.public.guest', MeetupJourney::routeParams($meetup, $invite));

    $this->get($url)->assertInertia(fn (Assert $page) => $page->whereNot('journey.push', null));
    $this->actingAs($friend)->get($url)->assertInertia(fn (Assert $page) => $page->where('journey.push', null));
});

test('la ficha del jugador cuenta los móviles de su cuenta y no ofrece enlace de avisos si tiene cuenta', function () {
    $ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'is_active' => true]);
    $friend = User::factory()->create(['profile_player_id' => $ana->id]);
    ($this->device)(['user_id' => $friend->id]);

    $this->actingAs($this->owner)->get(route('players.show', $ana))->assertInertia(fn (Assert $page) => $page
        ->where('alerts.devices', 1)
        ->where('alerts.guest_devices', 0)
        ->where('alerts.account', true));
});

test('el organizador que activó los avisos desde su propio enlace de jugador recibe las respuestas en ese móvil, salvo si los desactivó en su cuenta', function () {
    $me = Player::create(['created_by' => $this->owner->id, 'name' => 'Yo', 'is_active' => true]);
    $this->owner->forceFill(['self_player_id' => $me->id])->save();
    $device = ($this->device)(['player_id' => $me->id]);

    expect(GuestPushSender::userHasDevices($this->owner->id))->toBeTrue()
        ->and(GuestPushSender::forUser($this->owner->id)->pluck('id')->all())->toBe([$device->id]);

    $meetup = Meetup::create(['created_by' => $this->owner->id, 'name' => 'Sábado de juegos', 'starts_on' => now()->addDays(3)->toDateString(), 'status' => 'open', 'notify_by_email' => true]);
    $guest = $meetup->invitations()->create(['display_name' => 'Miki']);

    app(MeetupResponseService::class)->respond($meetup, $guest->id, MeetupPersonalLink::credential($meetup, $guest), ['first_game' => 'yes']);

    Notification::assertNothingSent();
    Queue::assertPushed(SendAccountPush::class, fn (SendAccountPush $job) => $job->userId === $this->owner->id);

    // Desactivados en la cuenta: ese móvil sigue siendo solo de invitado.
    $device->forceFill(['account_declined_by' => $this->owner->id])->save();
    expect(GuestPushSender::userHasDevices($this->owner->id))->toBeFalse();

    // Otra cuenta no hereda móviles de un jugador que no es ella.
    expect(GuestPushSender::userHasDevices(User::factory()->create()->id))->toBeFalse();
});
