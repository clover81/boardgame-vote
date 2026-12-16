<?php

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use App\Support\MeetupPersonalLink;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();

    $this->owner = User::factory()->create();
    $this->friend = User::factory()->create();
    $this->outsider = User::factory()->create();

    $this->player = Player::create([
        'created_by' => $this->owner->id,
        'name' => 'Miki',
        'color' => 'yellow',
        'is_active' => true,
    ]);

    $this->friend->forceFill([
        'profile_player_id' => $this->player->id,
        'group_statistics_player_id' => $this->player->id,
    ])->save();

    $this->meetup = function (
        string $name,
        string $status = 'open',
        ?string $date = null,
        ?User $owner = null,
        bool $invite = true
    ) {
        $meetup = Meetup::create([
            'created_by' => ($owner ?? $this->owner)->id,
            'name' => $name,
            'status' => $status,
            'starts_on' => $date
                ?? now('Europe/Madrid')->addDays(3)->toDateString(),
            'first_game_time' => '20:30',
            'has_dinner' => true,
            'dinner_time' => '22:30',
            'description' => 'Nota que no se comparte',
        ]);

        if ($invite) {
            $meetup->invitations()->create([
                'player_id' => $this->player->id,
                'display_name' => 'Miki',
                'first_game' => 'yes',
                'dinner' => 'maybe',
                'comment' => 'Comentario privado',
                'responded_at' => now(),
            ]);
        }

        return $meetup;
    };
});

test('solo aparecen partidas futuras del organizador a las que esta invitado', function () {
    ($this->meetup)('Partida del sábado');

    ($this->meetup)('Borrador', 'draft');
    ($this->meetup)('Cancelada', 'cancelled');

    ($this->meetup)(
        'Pasada',
        'closed',
        now('Europe/Madrid')->subDay()->toDateString()
    );

    ($this->meetup)(
        'Sin invitacion',
        invite: false
    );

    ($this->meetup)(
        'De otro propietario',
        owner: $this->outsider
    );

    $this->actingAs($this->friend)
        ->get('/group/activity')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('group/activity')
            ->has('upcoming', 1)
            ->where('upcoming.0.name', 'Partida del sábado')
            ->has('upcoming.0.activities', 2)
            ->where('upcoming.0.activities.0.time', '20:30')
            ->where('upcoming.0.activities.0.answer', 'yes')
            ->where('upcoming.0.activities.1.answer', 'maybe')
            ->missing('upcoming.0.comment')
            ->missing('upcoming.0.description')
            ->missing('upcoming.0.public_token')
        );
});

test('las partidas cerradas futuras conservan las confirmaciones', function () {
    ($this->meetup)('Partida cerrada', 'closed');

    $this->actingAs($this->friend)
        ->get('/group/activity')
        ->assertInertia(fn (Assert $page) => $page
            ->has('upcoming', 1)
            ->where('upcoming.0.accepts_responses', false)
            ->where('upcoming.0.has_responded', true)
        );
});

test('el resultado de una votacion cerrada se comparte sin tokens ni votos individuales', function () {
    $game = Game::create([
        'name' => 'The White Castle',
        'min_players' => 1,
        'max_players' => 4,
        'game_mode' => 'competitive',
    ]);

    $poll = Poll::create([
        'created_by' => $this->owner->id,
        'name' => 'Votación del viernes',
        'token' => 'GROUP-TEST-CLOSED',
        'status' => 'closed',
        'single_choice' => true,
    ]);

    $candidate = $poll->candidates()->create([
        'game_id' => $game->id,
    ]);

    $participant = $poll->participants()->create([
        'player_id' => $this->player->id,
        'display_name' => 'Miki',
    ]);

    $participant->votes()->create([
        'poll_id' => $poll->id,
        'poll_candidate_id' => $candidate->id,
        'position' => 1,
    ]);

    $this->actingAs($this->friend)
        ->get('/group/activity')
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn (Assert $page) => $page
            ->has('polls', 1)
            ->where('polls.0.winner.name', 'The White Castle')
            ->where('polls.0.is_tied', false)
            ->missing('polls.0.token')
            ->missing('polls.0.vote_token')
            ->missing('polls.0.participants')
            ->missing('polls.0.votes')
        );
});

test('no se comparten votaciones abiertas ajenas o sin participacion', function () {
    foreach ([
        ['OPEN', 'open', $this->owner, true],
        ['FOREIGN', 'closed', $this->outsider, true],
        ['NO-PARTICIPANT', 'closed', $this->owner, false],
    ] as [$token, $status, $owner, $participates]) {
        $poll = Poll::create([
            'created_by' => $owner->id,
            'name' => $token,
            'token' => $token,
            'status' => $status,
            'single_choice' => true,
        ]);

        if ($participates) {
            $poll->participants()->create([
                'player_id' => $this->player->id,
                'display_name' => 'Miki',
            ]);
        }
    }

    $this->actingAs($this->friend)
        ->get('/group/activity')
        ->assertInertia(fn (Assert $page) => $page
            ->where('polls', [])
        );
});

test('una cuenta no autorizada no puede consultar la actividad', function () {
    $this->actingAs($this->outsider)
        ->get('/group/activity')
        ->assertForbidden();
});

test('revocar el permiso retira el acceso a la actividad', function () {
    $this->friend->forceFill([
        'group_statistics_player_id' => null,
    ])->save();

    $this->actingAs($this->friend->fresh())
        ->get('/group/activity')
        ->assertForbidden();
});

test('la actividad requiere iniciar sesion', function () {
    $this->get('/group/activity')
        ->assertRedirect(route('login'));
});

test('el grupo refleja el empate y el sorteo definitivo sin mostrar la ronda separada', function () {
    $games = collect(['Juego A', 'Juego B'])->map(fn ($name) => Game::create([
        'name' => $name, 'min_players' => 1, 'max_players' => 4,
        'game_mode' => 'competitive',
    ]));
    $original = Poll::create([
        'created_by' => $this->owner->id, 'name' => 'Empate del grupo',
        'token' => 'GROUP-TIE-ORIGINAL', 'status' => 'closed', 'single_choice' => true,
    ]);
    $fillRound = function (Poll $poll) use ($games) {
        foreach ($games as $i => $game) {
            $candidate = $poll->candidates()->create(['game_id' => $game->id]);
            $participant = $poll->participants()->create([
                'player_id' => $i === 0 ? $this->player->id : null,
                'display_name' => $i === 0 ? 'Miki' : 'Otro invitado',
            ]);
            $participant->votes()->create([
                'poll_id' => $poll->id, 'poll_candidate_id' => $candidate->id, 'position' => 1,
            ]);
        }
    };
    $fillRound($original);
    $this->actingAs($this->friend)->get('/group/activity')
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('polls', 1)->where('polls.0.is_tied', true)->where('polls.0.winner', null));

    $round = Poll::create([
        'created_by' => $this->owner->id, 'name' => 'Desempate',
        'token' => 'GROUP-TIE-ROUND', 'status' => 'closed', 'single_choice' => true,
        'tie_break_for_poll_id' => $original->id,
    ]);
    $fillRound($round);
    $original->update([
        'tie_break_draw_winner_game_id' => $games[1]->id,
        'tie_break_drawn_at' => now(),
    ]);
    $this->get('/group/activity')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('polls', 1)->where('polls.0.is_tied', false)
        ->where('polls.0.winner.name', 'Juego B'));
});

test('el invitado abre su propia invitacion desde el grupo y actualiza la asistencia', function () {
    $meetup = ($this->meetup)('Partida del grupo');
    $meetup->update(['notify_by_email' => false]);
    $guest = $meetup->invitations()->firstOrFail();
    $other = $meetup->invitations()->create(['display_name' => 'Otro invitado']);
    $url = MeetupPersonalLink::url($meetup, $guest);
    $entry = route('group.activity.invitation', $meetup->id);

    $this->actingAs($this->friend)->get($entry.'?invitation_id='.$other->id)
        ->assertRedirect($url)->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('meetups/public')->where('ownResponse.id', $guest->id)
        ->where('journey.account_home_url', '/dashboard'));
    $this->post($url.'/respond', ['first_game' => 'no', 'dinner' => 'yes'])
        ->assertRedirect($url)->assertSessionHasNoErrors();
    expect($guest->fresh()->first_game)->toBe('no');
    expect($other->fresh()->responded_at)->toBeNull();
    $this->get('/group/activity')->assertInertia(fn (Assert $page) => $page
        ->where('upcoming.0.activities.0.answer', 'no')
        ->missing('upcoming.0.personalLink')->missing('upcoming.0.public_token'));
});

test('la entrada desde el grupo exige una cuenta vinculada y verificada, aunque no compartan las estadísticas', function () {
    $meetup = ($this->meetup)('Partida protegida');
    $entry = route('group.activity.invitation', $meetup->id);
    $this->get($entry)->assertRedirect(route('login'));
    $this->actingAs($this->outsider)->get($entry)->assertForbidden();
    $this->actingAs($this->owner)->get($entry.'?preview_player_id='.$this->player->id)->assertForbidden();
    $this->friend->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->friend->fresh())->get($entry)->assertForbidden();
    // Su propia invitación no depende de que se compartan las estadísticas.
    $this->friend->forceFill(['email_verified_at' => now(), 'group_statistics_player_id' => null])->save();
    $this->actingAs($this->friend->fresh())->get($entry)->assertRedirect();
    $this->friend->forceFill(['group_statistics_player_id' => $this->player->id])->save();
    $this->player->update(['is_active' => false]);
    $this->actingAs($this->friend->fresh())->get($entry)->assertForbidden();
});

test('la entrada no permite abrir partidas ajenas canceladas borradores ni sin invitacion', function () {
    $this->actingAs($this->friend);
    foreach ([
        ($this->meetup)('Ajena', owner: $this->outsider),
        ($this->meetup)('Cancelada', 'cancelled'),
        ($this->meetup)('Borrador', 'draft'),
        ($this->meetup)('Sin invitación', invite: false),
    ] as $meetup) {
        $this->get(route('group.activity.invitation', $meetup->id))->assertNotFound();
    }
});

test('el acceso directo usa la credencial vigente y permite consultar confirmaciones cerradas', function () {
    $meetup = ($this->meetup)('Partida cerrada', 'closed');
    $guest = $meetup->invitations()->firstOrFail();
    $old = MeetupPersonalLink::url($meetup, $guest);
    $guest->forceFill(['response_token_hash' => hash('sha256', random_bytes(32))])->save();
    $new = MeetupPersonalLink::url($meetup, $guest->fresh());
    expect($new)->not->toBe($old);
    $this->actingAs($this->friend)->get(route('group.activity.invitation', $meetup->id))->assertRedirect($new);
    $this->get($old)->assertNotFound();
    $this->get($new)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('meetup.accepting_responses', false)->where('journey.account_home_url', '/dashboard'));
    $this->actingAs($this->outsider)->get($new)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('journey.account_home_url', null));
});

test('la asistencia de whatsapp y del grupo comparte exactamente la misma invitacion', function () {
    $meetup = ($this->meetup)('Respuesta por ambos accesos');
    $meetup->update(['notify_by_email' => false]);
    $guest = $meetup->invitations()->firstOrFail();
    $guest->update(['responded_at' => null, 'first_game' => null, 'dinner' => null, 'comment' => null]);
    $url = MeetupPersonalLink::url($meetup, $guest);
    // Primera confirmación como visitante desde el enlace enviado por WhatsApp.
    $this->post($url.'/respond', ['first_game' => 'yes', 'dinner' => 'no', 'comment' => 'Llego pronto'])
        ->assertRedirect($url)->assertSessionHasNoErrors();
    $this->actingAs($this->friend)->get('/group/activity')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('upcoming.0.has_responded', true)
            ->where('upcoming.0.activities.0.answer', 'yes')
            ->where('upcoming.0.activities.1.answer', 'no'));
    $this->get(route('group.activity.invitation', $meetup->id))->assertRedirect($url);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('ownResponse.comment', 'Llego pronto')->where('hasResponded', true));
    $this->post($url.'/respond', ['first_game' => 'maybe', 'dinner' => 'yes', 'comment' => 'Llegaré tarde'])
        ->assertRedirect($url)->assertSessionHasNoErrors();
    expect($meetup->invitations()->count())->toBe(1);
    expect($guest->fresh()->first_game)->toBe('maybe');
    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('ownResponse.first_game', 'maybe')
        ->where('ownResponse.comment', 'Llegaré tarde'));
});

test('el grupo comprueba el permiso vigente aunque la cuenta ya se haya cargado', function (string $path) {
    $this->actingAs($this->friend);
    $this->friend->fresh()->forceFill(['group_statistics_player_id' => null])->save();

    $this->get($path)->assertForbidden();
})->with(['/group', '/group/statistics', '/group/activity']);

test('retirar solo las estadísticas conserva la invitación personal vigente', function () {
    $meetup = ($this->meetup)('Partida propia');
    $this->actingAs($this->friend);
    $this->friend->fresh()->forceFill(['group_statistics_player_id' => null])->save();

    $this->get(route('group.activity.invitation', $meetup->id))
        ->assertRedirect(MeetupPersonalLink::url($meetup, $meetup->invitations()->firstOrFail()));
});

test('la invitación y el grupo comprueban la vinculación y verificación vigentes', function (array $changes) {
    $meetup = ($this->meetup)('Partida protegida');
    $this->actingAs($this->friend);
    $this->friend->fresh()->forceFill($changes)->save();

    $this->get(route('group.activity.invitation', $meetup->id))->assertForbidden();
    $this->get('/group/statistics')->assertForbidden();
})->with([
    'cuenta desvinculada' => [['profile_player_id' => null, 'group_statistics_player_id' => null]],
    'correo pendiente de verificar' => [['email_verified_at' => null]],
]);
