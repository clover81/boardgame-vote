<?php

use App\Models\Meetup;
use App\Models\User;
use App\Notifications\MeetupResponseReceived;
use App\Services\MeetupResponseService;
use App\Support\MeetupPersonalLink;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config(['mail.meetup_notifications' => true, 'mail.default' => 'smtp']);

    Notification::fake();

    $this->owner = User::factory()->create();

    $this->meetup = Meetup::create([
        'created_by' => $this->owner->id,
        'name' => 'Sábado de juegos',
        'starts_on' => now('Europe/Madrid')->addDays(3)->toDateString(),
        'status' => 'open',
        'has_second_game' => true,
        'has_dinner' => true,
        'notify_by_email' => true,
    ]);

    $this->guest = $this->meetup->invitations()->create([
        'display_name' => 'Miki',
    ]);

    $this->meetup->invitations()->create([
        'display_name' => 'Otro invitado',
    ]);

    $this->token = MeetupPersonalLink::credential($this->meetup, $this->guest);
    $this->service = app(MeetupResponseService::class);

    $this->answers = [
        'first_game' => 'yes',
        'second_game' => 'maybe',
        'dinner' => 'yes',
        'comment' => 'Llegaré sobre las 20:30.',
    ];
});

test('la primera respuesta notifica exclusivamente al organizador', function () {
    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    Notification::assertSentTo(
        $this->owner,
        MeetupResponseReceived::class,
        fn ($notification) => $notification->playerName === 'Miki'
            && $notification->updated === false
            && $notification->completed === 1
            && $notification->total === 2
            && $notification->comment === 'Llegaré sobre las 20:30.'
            && count($notification->activities) === 3
    );

    Notification::assertCount(1);
});

test('un reintento identico no duplica el correo', function () {
    for ($i = 0; $i < 2; $i++) {
        $this->service->respond(
            $this->meetup,
            $this->guest->id,
            $this->token,
            $this->answers
        );
    }

    Notification::assertCount(1);
});

test('una modificacion real genera una nueva notificacion', function () {
    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        [...$this->answers, 'second_game' => 'yes']
    );

    $sent = Notification::sent(
        $this->owner,
        MeetupResponseReceived::class
    );

    expect($sent)->toHaveCount(2)
        ->and($sent[1]->updated)->toBeTrue()
        ->and($sent[1]->activities[1]['answer'])->toBe('yes');
});

test('cambiar solo el comentario genera una notificacion', function () {
    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        [...$this->answers, 'comment' => 'Cambio de horario']
    );

    Notification::assertCount(2);
});

test('desactivar los correos de una partida no impide responder', function () {
    $this->meetup->update(['notify_by_email' => false]);

    $result = $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    expect($result['changed'])->toBeTrue();

    Notification::assertNothingSent();

    $this->assertDatabaseHas('meetup_invitations', [
        'id' => $this->guest->id,
        'first_game' => 'yes',
    ]);
});

test('la configuracion global desactivada impide enviar correos', function () {
    config(['mail.meetup_notifications' => false]);

    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    Notification::assertNothingSent();
});

test('el correo omite las actividades desactivadas', function () {
    $this->meetup->update([
        'has_second_game' => false,
        'has_dinner' => false,
    ]);

    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    $sent = Notification::sent(
        $this->owner,
        MeetupResponseReceived::class
    );

    expect($sent)->toHaveCount(1)
        ->and($sent[0]->activities)->toHaveCount(1)
        ->and($sent[0]->activities[0]['label'])->toBe('Primera partida');
});

test('la ultima respuesta actualiza el recuento completo', function () {
    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    $other = $this->meetup->invitations()
        ->where('id', '<>', $this->guest->id)
        ->firstOrFail();

    $this->service->respond(
        $this->meetup,
        $other->id,
        MeetupPersonalLink::credential($this->meetup, $other),
        $this->answers
    );

    $sent = Notification::sent(
        $this->owner,
        MeetupResponseReceived::class
    );

    expect($sent[1]->completed)->toBe(2)
        ->and($sent[1]->total)->toBe(2);
});

test('el correo escapa los comentarios y enlaza al panel privado', function () {
    $notification = new MeetupResponseReceived(
        $this->meetup->id,
        $this->meetup->name,
        '05/12/2026',
        'Miki',
        false,
        [['label' => 'Primera partida', 'answer' => 'yes']],
        '<script>alert(1)</script>',
        1,
        2,
    );

    $mail = $notification->toMail($this->owner);

    $html = view($mail->view, $mail->viewData)->render();

    expect($html)
        ->toContain('&lt;script&gt;')
        ->not->toContain('<script>alert(1)</script>')
        ->toContain(route('meetups.show', $this->meetup))
        ->not->toContain($this->meetup->public_token);
});

test('una notificacion pendiente respeta los permisos y preferencias actuales', function () {
    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    $notification = Notification::sent($this->owner, MeetupResponseReceived::class)->sole();

    expect($notification->shouldSend($this->owner, 'mail'))->toBeTrue()
        ->and($notification->shouldSend(User::factory()->create(), 'mail'))->toBeFalse();

    $this->meetup->update(['notify_by_email' => false]);
    expect($notification->shouldSend($this->owner, 'mail'))->toBeFalse();

    $this->meetup->update(['notify_by_email' => true, 'status' => 'cancelled']);
    expect($notification->shouldSend($this->owner, 'mail'))->toBeFalse();

    $this->meetup->update(['status' => 'closed']);
    expect($notification->shouldSend($this->owner, 'mail'))->toBeTrue();

    config(['mail.meetup_notifications' => false]);
    expect($notification->shouldSend($this->owner, 'mail'))->toBeFalse();
});

test('un transporte de desarrollo no genera correos de asistencia', function ($mailer) {
    config(['mail.default' => $mailer]);

    $result = $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    expect($result['changed'])->toBeTrue();
    Notification::assertNothingSent();
})->with(['log', 'array']);

test('el trabajo de notificacion solicita cifrado y reintentos limitados', function () {
    $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    $notification = Notification::sent($this->owner, MeetupResponseReceived::class)->sole();
    $job = new SendQueuedNotifications(
        [$this->owner], $notification, ['mail']
    );

    expect($job->shouldBeEncrypted)->toBeTrue()
        ->and($job->tries)->toBe(3)
        ->and($notification->backoff())->toBe([60, 300]);
});

test('un fallo al encolar el correo conserva la respuesta', function () {
    $this->mock(Dispatcher::class, function ($mock) {
        $mock->shouldReceive('send')->once()
            ->andThrow(new RuntimeException('Fallo simulado de la cola'));
    });

    $result = $this->service->respond(
        $this->meetup,
        $this->guest->id,
        $this->token,
        $this->answers
    );

    expect($result['changed'])->toBeTrue();

    $this->assertDatabaseHas('meetup_invitations', [
        'id' => $this->guest->id,
        'first_game' => 'yes',
        'comment' => $this->answers['comment'],
    ]);
});
