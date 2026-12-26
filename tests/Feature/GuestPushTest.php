<?php

use App\Jobs\SendDevicePush;
use App\Jobs\SendGuestPush;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\Poll;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Services\GuestPushSender;
use App\Services\MeetupGuestNotifier;
use App\Support\MeetupJourney;
use App\Support\PushIcon;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

beforeEach(function () {
    $this->withoutVite();
    $keys = VAPID::createVapidKeys();
    config([
        'mail.guest_notifications' => true,
        'mail.default' => 'smtp',
        'services.webpush.public_key' => $keys['publicKey'],
        'services.webpush.private_key' => $keys['privateKey'],
        'services.webpush.subject' => 'https://example.com',
    ]);
    Notification::fake();
    Queue::fake();

    $this->owner = User::factory()->create();
    $this->ana = Player::create(['created_by' => $this->owner->id, 'name' => 'Ana', 'contact_email' => 'ana@example.com', 'is_active' => true]);
    $this->miki = Player::create(['created_by' => $this->owner->id, 'name' => 'Miki', 'is_active' => true]);

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'draft',
    ]);
    $this->anaInvite = $this->meetup->invitations()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana']);
    $this->mikiInvite = $this->meetup->invitations()->create(['player_id' => $this->miki->id, 'display_name' => 'Miki']);

    $this->pushUrl = fn ($invite) => route('meetups.public.guest.push.store', MeetupJourney::routeParams($this->meetup->fresh(), $invite));
    $this->subscription = fn (string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123') => [
        'endpoint' => $endpoint,
        'keys' => ['p256dh' => 'BPublicKeyFromTheBrowser', 'auth' => 'AuthSecret'],
        'contentEncoding' => 'aes128gcm',
    ];
    $this->subscribe = fn (Player $player, string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123') => PushSubscription::create([
        'player_id' => $player->id,
        'endpoint' => $endpoint,
        'endpoint_hash' => PushSubscription::hashEndpoint($endpoint),
        'public_key' => 'key',
        'auth_token' => 'auth',
    ]);
});

test('a guest can turn on phone notifications from their personal link', function () {
    $this->meetup->update(['status' => 'open']);

    $this->postJson(($this->pushUrl)($this->mikiInvite), ($this->subscription)())->assertOk();

    expect(PushSubscription::sole())
        ->player_id->toBe($this->miki->id)
        ->endpoint->toBe('https://fcm.googleapis.com/fcm/send/abc123');
});

test('the same phone moves to the last player who turned it on', function () {
    $this->meetup->update(['status' => 'open']);

    $this->postJson(($this->pushUrl)($this->mikiInvite), ($this->subscription)())->assertOk();
    $this->postJson(($this->pushUrl)($this->anaInvite), ($this->subscription)())->assertOk();

    expect(PushSubscription::count())->toBe(1)
        ->and(PushSubscription::sole()->player_id)->toBe($this->ana->id);
});

test('al abrir el enlace en un móvil compartido, la re-sincronización no quita los avisos a otro jugador', function () {
    $this->meetup->update(['status' => 'open']);

    // Ana activa los avisos en este móvil.
    $this->postJson(($this->pushUrl)($this->anaInvite), ($this->subscription)())->assertJson(['subscribed' => true]);

    // Miki abre su enlace en el mismo móvil: el navegador tiene permiso, pero
    // no es suyo y no se le pasa.
    $this->postJson(($this->pushUrl)($this->mikiInvite), [...($this->subscription)(), 'resync' => true])
        ->assertJson(['subscribed' => false]);
    expect(PushSubscription::sole()->player_id)->toBe($this->ana->id);

    // Ana, al volver, lo ve activado.
    $this->postJson(($this->pushUrl)($this->anaInvite), [...($this->subscription)(), 'resync' => true])
        ->assertJson(['subscribed' => true]);

    // Sin registro en el servidor, la re-sincronización no liga a nadie:
    // hace falta un toque.
    PushSubscription::query()->delete();
    $this->postJson(($this->pushUrl)($this->mikiInvite), [...($this->subscription)(), 'resync' => true])
        ->assertJson(['subscribed' => false]);
    expect(PushSubscription::count())->toBe(0);

    // Activarlo con un toque sí lo pasa a quien lo activa.
    $this->postJson(($this->pushUrl)($this->anaInvite), ($this->subscription)())->assertJson(['subscribed' => true]);
    expect(PushSubscription::sole()->player_id)->toBe($this->ana->id);
});

test('only browser push services are accepted as destinations', function (string $endpoint) {
    $this->meetup->update(['status' => 'open']);

    $this->postJson(($this->pushUrl)($this->mikiInvite), ($this->subscription)($endpoint))
        ->assertUnprocessable()->assertJsonValidationErrors('endpoint');

    expect(PushSubscription::count())->toBe(0);
})->with([
    'internal address' => ['https://127.0.0.1/hook'],
    'plain http' => ['http://fcm.googleapis.com/fcm/send/x'],
    'look-alike domain' => ['https://fcm.googleapis.com.evil.test/x'],
    'other site' => ['https://example.com/push'],
]);

test('push cannot be turned on with a wrong link or when it is not configured', function () {
    $this->meetup->update(['status' => 'open']);
    $params = MeetupJourney::routeParams($this->meetup, $this->mikiInvite);

    $this->postJson(route('meetups.public.guest.push.store', [...$params, 'credential' => str_repeat('0', 64)]), ($this->subscription)())
        ->assertNotFound();

    config(['services.webpush.private_key' => null]);
    $this->postJson(($this->pushUrl)($this->mikiInvite), ($this->subscription)())->assertNotFound();
});

test('a guest can turn notifications off, only for their own phone', function () {
    $this->meetup->update(['status' => 'open']);
    ($this->subscribe)($this->miki);
    ($this->subscribe)($this->ana, 'https://fcm.googleapis.com/fcm/send/ana');

    $this->deleteJson(route('meetups.public.guest.push.destroy', MeetupJourney::routeParams($this->meetup, $this->mikiInvite)), [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/ana',
    ])->assertOk()->assertJson(['still_used' => true]);
    // El móvil sigue avisando a Ana: el navegador no debe retirar el permiso.
    expect(PushSubscription::count())->toBe(2);

    $this->deleteJson(route('meetups.public.guest.push.destroy', MeetupJourney::routeParams($this->meetup, $this->mikiInvite)), [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123',
    ])->assertOk()->assertJson(['still_used' => false]);
    expect(PushSubscription::pluck('player_id')->all())->toBe([$this->ana->id]);
});

test('the guest page offers notifications only when they are configured', function () {
    $this->meetup->update(['status' => 'open']);
    $journey = fn () => MeetupJourney::forGuest($this->meetup->fresh(), $this->mikiInvite)->toArray();

    expect($journey()['push'])->toMatchArray(['public_key' => config('services.webpush.public_key')]);

    config(['services.webpush.public_key' => null]);
    expect($journey()['push'])->toBeNull();
});

test('guests with notifications get a push instead of the email, with the email as fallback', function () {
    ($this->subscribe)($this->ana);
    ($this->subscribe)($this->miki, 'https://fcm.googleapis.com/fcm/send/miki');

    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();

    Notification::assertNothingSent();
    Queue::assertPushed(SendGuestPush::class, 2);
    Queue::assertPushed(SendGuestPush::class, fn (SendGuestPush $job) => $job->playerId === $this->ana->id
        && $job->payload['title'] === '¿Te apuntas a Sábado de juegos?'
        && str_contains($job->payload['url'], '/invitation/')
        && $job->fallback?->email === 'ana@example.com');
    // Miki no tiene correo: sin respaldo.
    Queue::assertPushed(SendGuestPush::class, fn (SendGuestPush $job) => $job->playerId === $this->miki->id && $job->fallback === null);
});

test('without notifications configured, guests keep getting the email', function () {
    ($this->subscribe)($this->ana);
    config(['services.webpush.private_key' => null]);

    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();

    Queue::assertNothingPushed();
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class);
});

test('the push job falls back to the email when no phone receives it', function () {
    $fallback = new MeetupPhaseChanged(
        playerId: $this->ana->id, email: 'ana@example.com', subject: 'S', eyebrow: 'E', heading: 'H',
        meetupLine: 'M', lines: ['L'], actionLabel: 'A', actionUrl: 'https://example.com', unsubscribeUrl: 'https://example.com/baja',
    );
    $job = new SendGuestPush($this->ana->id, ['title' => 'H', 'body' => 'B', 'url' => '/', 'tag' => 't'], $fallback);

    $job->handle(Mockery::mock(GuestPushSender::class, ['send' => true]));
    Notification::assertNothingSent();

    $job->handle(Mockery::mock(GuestPushSender::class, ['send' => false]));
    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class);
});

test('the sender forgets phones that no longer accept notifications', function () {
    ($this->subscribe)($this->ana, 'https://fcm.googleapis.com/fcm/send/gone');
    ($this->subscribe)($this->ana, 'https://fcm.googleapis.com/fcm/send/ok');

    $client = Mockery::mock(WebPush::class);
    $client->shouldReceive('sendOneNotification')->andReturnUsing(function ($subscription) {
        $endpoint = $subscription->getEndpoint();
        $gone = str_ends_with($endpoint, 'gone');

        return new MessageSentReport(new Psr7Request('POST', $endpoint), new Psr7Response($gone ? 410 : 201), ! $gone);
    });

    $sender = new class($client) extends GuestPushSender
    {
        public function __construct(private WebPush $fake) {}

        protected function client(): WebPush
        {
            return $this->fake;
        }
    };

    expect($sender->send($this->ana->id, ['title' => 'H', 'body' => 'B', 'url' => '/', 'tag' => 't']))->toBeTrue()
        ->and(PushSubscription::pluck('endpoint')->all())->toBe(['https://fcm.googleapis.com/fcm/send/ok'])
        ->and(PushSubscription::sole()->last_delivered_at)->not->toBeNull();
});

test('the organizer sees who gets notifications on the phone', function () {
    $this->meetup->update(['status' => 'open']);
    ($this->subscribe)($this->miki);

    $this->actingAs($this->owner)->get(route('meetups.show', $this->meetup))
        ->assertInertia(fn ($page) => $page
            ->where('invitations.0.push_alerts', false)
            ->where('invitations.1.push_alerts', true));
});

test('una notificación en cola no sale, ni por correo, si la sesión se cancela mientras espera', function () {
    $this->meetup->update(['status' => 'open']);
    $guest = $this->meetup->invitations()->where('player_id', $this->ana->id)->first();
    $fallback = new MeetupPhaseChanged(
        playerId: $this->ana->id, email: 'ana@example.com', subject: 'S', eyebrow: 'E', heading: 'H',
        meetupLine: 'M', lines: ['L'], actionLabel: 'A', actionUrl: 'https://example.com', unsubscribeUrl: 'https://example.com/baja',
        context: ['kind' => 'invitation', 'invitation' => $guest->id],
    );
    $job = new SendGuestPush($this->ana->id, ['title' => 'H', 'body' => 'B', 'url' => '/', 'tag' => 't'], $fallback,
        ['kind' => 'invitation', 'invitation' => $guest->id]);

    $this->meetup->update(['status' => 'cancelled']);

    $sender = Mockery::mock(GuestPushSender::class);
    $sender->shouldNotReceive('send');
    $job->handle($sender);

    Notification::assertNothingSent();
});

test('el envío a un móvil concreto no llega a los demás móviles del jugador', function () {
    ($this->subscribe)($this->ana, 'https://fcm.googleapis.com/fcm/send/tablet');
    $new = ($this->subscribe)($this->ana, 'https://fcm.googleapis.com/fcm/send/new-phone');

    $sent = [];
    $client = Mockery::mock(WebPush::class);
    $client->shouldReceive('sendOneNotification')->andReturnUsing(function ($subscription) use (&$sent) {
        $sent[] = $subscription->getEndpoint();

        return new MessageSentReport(new Psr7Request('POST', $subscription->getEndpoint()), new Psr7Response(201), true);
    });

    $sender = new class($client) extends GuestPushSender
    {
        public function __construct(private WebPush $fake) {}

        protected function client(): WebPush
        {
            return $this->fake;
        }
    };

    (new SendDevicePush($new->id, ['title' => 'H', 'body' => 'B', 'url' => '/', 'tag' => 't']))->handle($sender);

    expect($sent)->toBe(['https://fcm.googleapis.com/fcm/send/new-phone']);
});

test('las votaciones del primer y segundo juego llegan con su propia etiqueta y no se sustituyen', function () {
    $this->meetup->update(['status' => 'closed', 'has_second_game' => true]);
    ($this->subscribe)($this->ana);

    $polls = collect([1, 2])->map(function (int $slot) {
        $poll = Poll::create([
            'created_by' => $this->owner->id,
            'name' => "Sábado de juegos · Juego {$slot}",
            'token' => Str::upper(Str::random(10)),
            'status' => 'open',
            'single_choice' => true,
            'ranking_slots' => 1,
            'meetup_id' => $this->meetup->id,
            'meetup_slot' => $slot,
        ]);
        $poll->participants()->create(['player_id' => $this->ana->id, 'display_name' => 'Ana']);

        return $poll;
    });

    foreach ($polls as $poll) {
        app(MeetupGuestNotifier::class)->pollOpened($poll);
    }

    $tags = [];
    Queue::assertPushed(SendGuestPush::class, function (SendGuestPush $job) use (&$tags) {
        $tags[] = $job->payload['tag'];

        return true;
    });

    $id = $this->meetup->id;
    expect($tags)->toBe(["meetup-{$id}-1", "meetup-{$id}-2"])
        ->and(MeetupGuestNotifier::pushTag($this->meetup, null))->toBe("meetup-{$id}");
});

test('tras desactivar los avisos de invitado, volver al enlace no los reactiva aunque la cuenta siga usando el móvil', function () {
    $this->meetup->update(['status' => 'open']);
    $user = User::factory()->create();
    $this->ana->update(['created_by' => $this->owner->id]);

    // Avisos de invitado y de cuenta en el mismo móvil.
    $this->postJson(($this->pushUrl)($this->anaInvite), ($this->subscription)())->assertJson(['subscribed' => true]);
    PushSubscription::sole()->update(['user_id' => $user->id]);

    // Desactiva solo los de invitado: el móvil sigue para la cuenta.
    $this->deleteJson(route('meetups.public.guest.push.destroy', MeetupJourney::routeParams($this->meetup->fresh(), $this->anaInvite)),
        ['endpoint' => ($this->subscription)()['endpoint']])
        ->assertJson(['subscribed' => false, 'still_used' => true]);
    expect(PushSubscription::sole())->player_id->toBeNull()->user_id->toBe($user->id);

    // Recarga el enlace: la comprobación automática no le liga de nuevo.
    $this->postJson(($this->pushUrl)($this->anaInvite), [...($this->subscription)(), 'resync' => true])
        ->assertJson(['subscribed' => false]);
    expect(PushSubscription::sole())->player_id->toBeNull()->user_id->toBe($user->id);

    // Solo un toque explícito los vuelve a activar, sin quitárselos a la cuenta.
    $this->postJson(($this->pushUrl)($this->anaInvite), ($this->subscription)())->assertJson(['subscribed' => true]);
    expect(PushSubscription::sole())->player_id->toBe($this->ana->id)->user_id->toBe($user->id);
});

/** Deserializa el objeto como si se hubiera encolado antes de existir $context. */
function withoutContext(object $object): object
{
    $serialized = serialize($object);
    $class = get_class($object);
    $prefix = 'O:'.strlen($class).':"'.$class.'":';

    // Quita la propiedad y descuenta una del total de la clase.
    $serialized = preg_replace('/s:7:"context";(N|a:\d+:\{[^}]*\});/', '', $serialized, 1, $removed);
    expect($removed)->toBe(1);
    $serialized = preg_replace_callback('/^'.preg_quote($prefix, '/').'(\d+):/',
        fn (array $m) => $prefix.((int) $m[1] - 1).':', $serialized);

    return unserialize($serialized);
}

test('los avisos encolados antes de existir el contexto se siguen enviando', function () {
    $notification = withoutContext(new MeetupPhaseChanged(
        playerId: $this->ana->id, email: 'ana@example.com', subject: 'S', eyebrow: 'E', heading: 'H',
        meetupLine: 'Línea encolada', lines: ['L'], actionLabel: 'A', actionUrl: 'https://example.com', unsubscribeUrl: 'https://example.com/baja',
    ));
    $notifiable = (new AnonymousNotifiable)->route('mail', 'ana@example.com');

    expect($notification->shouldSend($notifiable, 'mail'))->toBeTrue()
        ->and((string) $notification->toMail($notifiable)->render())->toContain('Línea encolada');

    $job = withoutContext(new SendGuestPush($this->ana->id, ['title' => 'H', 'body' => 'B', 'url' => '/', 'tag' => 't'], $notification));
    $job->handle(Mockery::mock(GuestPushSender::class, ['send' => false]));

    Notification::assertSentTo(new AnonymousNotifiable, MeetupPhaseChanged::class);
});

test('regenerar el enlace descarta el aviso móvil pendiente y su correo de respaldo', function () {
    ($this->subscribe)($this->ana);
    $this->actingAs($this->owner)->patch(route('meetups.open', $this->meetup))->assertRedirect();
    $job = Queue::pushed(SendGuestPush::class)->sole();
    expect($job->fallback)->not->toBeNull();

    $this->post(route('meetups.guests.recovery', [$this->meetup, $this->anaInvite->id]))
        ->assertSessionHasNoErrors()->assertRedirect();

    $sender = Mockery::mock(GuestPushSender::class);
    $sender->shouldNotReceive('send');
    $job->handle($sender);
    Notification::assertNothingSent();
});

test('al activar los avisos llega lo pendiente; sin nada pendiente, la bienvenida; al re-sincronizar, nada', function () {
    $payloads = fn () => Queue::pushed(SendDevicePush::class)->map(fn (SendDevicePush $job) => $job->payload)->values();

    $this->meetup->update(['status' => 'open']);

    // Sin responder: le recuerda que confirme, con su enlace.
    $this->postJson(($this->pushUrl)($this->anaInvite), ($this->subscription)())->assertOk();
    expect($payloads()->last())->toMatchArray([
        'title' => 'Tienes pendiente: Sábado de juegos',
        'body' => '¿Vienes? Confirma tu asistencia.',
        'url' => MeetupJourney::phaseUrl($this->meetup->fresh(), $this->anaInvite, 'attendance'),
    ]);

    // Ya respondió y no hay votación: la bienvenida de siempre.
    $this->anaInvite->update(['responded_at' => now(), 'first_game' => 'yes']);
    $this->postJson(($this->pushUrl)($this->anaInvite), ($this->subscription)())->assertOk();
    expect($payloads()->last())->toMatchArray(['title' => 'Avisos activados', 'url' => route('app.start')]);

    // Abrir el enlace re-sincroniza el permiso sin que nadie toque nada.
    $count = $payloads()->count();
    $this->postJson(($this->pushUrl)($this->anaInvite), [...($this->subscription)(), 'resync' => true])->assertOk();
    expect($payloads())->toHaveCount($count);
});

test('una cuenta que activa los avisos recibe lo pendiente de su jugador', function () {
    $this->meetup->update(['status' => 'open']);
    $account = User::factory()->create(['profile_player_id' => $this->ana->id]);

    $this->actingAs($account)->postJson(route('account-push.store'), ($this->subscription)())->assertOk();

    Queue::assertPushed(SendDevicePush::class, fn (SendDevicePush $job) => $job->payload['title'] === 'Tienes pendiente: Sábado de juegos');
});

test('each player gets their own meeple as the large icon, with the status bar badge', function () {
    ($this->subscribe)($this->ana, 'https://fcm.googleapis.com/fcm/send/ok');

    $sent = [];
    $client = Mockery::mock(WebPush::class);
    $client->shouldReceive('sendOneNotification')->andReturnUsing(function ($subscription, $message) use (&$sent) {
        $sent[] = json_decode($message, true);

        return new MessageSentReport(new Psr7Request('POST', $subscription->getEndpoint()), new Psr7Response(201), true);
    });

    $sender = new class($client) extends GuestPushSender
    {
        public function __construct(private WebPush $fake) {}

        protected function client(): WebPush
        {
            return $this->fake;
        }
    };

    $this->ana->update(['color' => 'teal']);
    $sender->send($this->ana->id, ['title' => 'H', 'body' => 'B', 'url' => '/', 'tag' => 't']);
    // Quien protagoniza el aviso manda sobre el destinatario.
    $sender->send($this->ana->id, ['title' => 'H', 'body' => 'B', 'url' => '/', 'tag' => 't', 'icon' => PushIcon::meeple('red')]);
    $this->ana->update(['color' => null]);
    $sender->send($this->ana->id, ['title' => 'H', 'body' => 'B', 'url' => '/', 'tag' => 't']);

    expect($sent)->toHaveCount(3)
        ->and($sent[0]['icon'])->toBe('/icons/meeples/teal.png')
        ->and($sent[1]['icon'])->toBe('/icons/meeples/red.png')
        // Ana sin color guardado usa el mismo color de respaldo que la app.
        ->and($sent[2]['icon'])->toBe('/icons/meeples/pink.png')
        ->and($sent[0]['badge'])->toBe('/icons/badge-96.png')
        ->and(public_path('icons/badge-96.png'))->toBeFile();

    foreach ([...PushIcon::COLORS, 'neutral'] as $color) {
        expect(public_path("icons/meeples/{$color}.png"))->toBeFile();
    }
    expect(public_path(ltrim(PushIcon::LOGO, '/')))->toBeFile()
        ->and(PushIcon::meeple(null, 'Desconocido'))->toBe('/icons/meeples/neutral.png')
        ->and(PushIcon::meeple('no-existe', 'Miki'))->toBe('/icons/meeples/yellow.png');
});

test('the meeple follows the same colour order as the app', function () {
    // Sin color propio, manda el de un jugador del organizador con ese nombre.
    Player::create(['created_by' => $this->owner->id, 'name' => ' Bea ', 'color' => 'lime', 'is_active' => true]);
    $loose = Player::create(['created_by' => $this->owner->id, 'name' => 'Sin color', 'is_active' => true]);

    expect(PushIcon::forPlayer(null, 'bea', $this->owner->id))->toBe('/icons/meeples/lime.png')
        ->and(PushIcon::forPlayer(null, 'Bea', User::factory()->create()->id))->toBe('/icons/meeples/neutral.png')
        ->and(PushIcon::forPlayer($loose->id, 'Bea'))->toBe('/icons/meeples/lime.png')
        ->and(PushIcon::forPlayer($loose->id))->toBe('/icons/meeples/neutral.png');
});

test('every colour of the app has its notification meeple', function () {
    $source = (string) file_get_contents(resource_path('js/lib/player-colors.ts'));
    preg_match('/playerColorOptions = \[(.*?)\] as const/s', $source, $options);
    preg_match_all("/id: '([a-z]+)'/", $options[1] ?? '', $ids);
    preg_match('/const fallbackNames[^{]*\{(.*?)\};/s', $source, $fallback);
    preg_match_all("/(\w+): '([a-z]+)'/", $fallback[1] ?? '', $names);

    expect($ids[1])->toBe(PushIcon::COLORS)
        ->and(array_combine($names[1], $names[2]))->toBe((new ReflectionClassConstant(PushIcon::class, 'FALLBACK_NAMES'))->getValue());
});

test('el aviso del día de la sesión llega al móvil con el correo solo de respaldo', function () {
    $this->meetup->update(['status' => 'open', 'starts_on' => now('Europe/Madrid')->toDateString(), 'first_game_time' => '23:59']);
    $this->anaInvite->update(['first_game' => 'yes', 'responded_at' => now()]);
    $this->mikiInvite->update(['first_game' => 'yes', 'responded_at' => now()]);
    ($this->subscribe)($this->ana);
    ($this->subscribe)($this->miki, 'https://fcm.googleapis.com/fcm/send/miki');

    app(MeetupGuestNotifier::class)->dayReminder($this->meetup->fresh());

    Queue::assertPushed(SendGuestPush::class, 2);
    Queue::assertPushed(SendGuestPush::class, fn (SendGuestPush $job) => $job->playerId === $this->ana->id
        && $job->payload['title'] === '¡Hoy es la sesión!'
        && $job->payload['body'] === 'Sábado de juegos · Partida a las 23:59.'
        && $job->fallback !== null
        && $job->context['kind'] === 'day_reminder');
    Notification::assertNothingSent();
});

/*
 * Re-sincronizar lee el dueño del móvil y después guarda. Si entretanto el
 * invitado desactiva sus avisos (en otra pestaña) o el móvil pasa a otro
 * jugador, no debe volver a activarse ni reasignarse: solo se refrescan
 * las claves si el dueño sigue siendo el mismo al guardar.
 */
test('la re-sincronización no reactiva ni reasigna lo cambiado entretanto', function (string $change) {
    $this->meetup->update(['status' => 'open']);
    ($this->subscribe)($this->ana);

    // Justo después de la primera consulta sobre el móvil (antes, la lectura
    // del dueño; ahora, la propia actualización condicionada), otra petición
    // lo cambia.
    $done = false;
    DB::listen(function ($query) use (&$done, $change) {
        if ($done || ! str_contains($query->sql, 'push_subscriptions')) {
            return;
        }
        $done = true;
        $change === 'desactivado'
            ? DB::table('push_subscriptions')->delete()
            : DB::table('push_subscriptions')->update(['player_id' => $this->miki->id]);
    });

    $this->postJson(($this->pushUrl)($this->anaInvite), [...($this->subscription)(), 'resync' => true])
        ->assertJson(['subscribed' => false]);

    if ($change === 'desactivado') {
        expect(PushSubscription::count())->toBe(0);
    } else {
        expect(PushSubscription::sole()->player_id)->toBe($this->miki->id);
    }
})->with(['desactivado', 'de otro jugador']);
