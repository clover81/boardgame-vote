<?php

namespace App\Services;

use App\Jobs\SendGuestPush;
use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Play;
use App\Models\Poll;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Support\DeadlineLabel;
use App\Support\GuestNoticeRelevance;
use App\Support\MeetupJourney;
use App\Support\MeetupPollSlots;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Avisa por correo a los invitados de una sesión cada vez que pasa de fase,
 * con su enlace personal para seguir sin depender de que alguien les escriba.
 *
 * Solo reciben aviso los jugadores con correo guardado por el organizador
 * que no se hayan dado de baja; nunca el propio organizador. Los envíos se
 * encolan al confirmarse la transacción y un fallo nunca rompe la acción.
 */
final class MeetupGuestNotifier
{
    /** La sesión se ha abierto: toca confirmar asistencia. */
    public function meetupOpened(Meetup $meetup): void
    {
        $this->sendInvitation($meetup, $this->recipients($meetup));
    }

    /**
     * Invitados añadidos con la sesión ya abierta: reciben la misma
     * invitación que el resto al abrirla. Solo ellos, y solo si aún se
     * aceptan respuestas.
     *
     * @param  list<int>  $invitationIds
     */
    public function guestsAdded(Meetup $meetup, array $invitationIds): void
    {
        // Con el plazo vencido o la fecha pasada ya no podrían responder.
        if (! $meetup->acceptsResponses() || $invitationIds === []) {
            return;
        }

        $this->sendInvitation($meetup, $this->recipients($meetup)
            ->filter(fn (MeetupInvitation $guest) => in_array((int) $guest->id, $invitationIds, true)));
    }

    /** @param Collection<int, MeetupInvitation> $recipients */
    private function sendInvitation(Meetup $meetup, Collection $recipients): void
    {
        $this->send($meetup, $recipients, fn (MeetupInvitation $guest) => [
            'subject' => "Clover · Te invitan a {$meetup->name}",
            'eyebrow' => '📅 NUEVA SESIÓN DE JUEGOS',
            'heading' => "¿Te apuntas a {$meetup->name}?",
            'lines' => ['Confirma si vienes y propón a qué te apetece jugar.'],
            'action' => 'Confirmar asistencia',
            'url' => MeetupJourney::phaseUrl($meetup, $guest, 'attendance'),
            'kind' => 'invitation',
            'calendar' => true,
        ]);
    }

    /**
     * Recordatorio a quien aún no ha confirmado: cuando el plazo está a
     * punto de vencer o, sin plazo, unos días antes de la sesión.
     */
    public function attendanceReminder(Meetup $meetup): void
    {
        $pending = $this->recipients($meetup, withOrganizerSelf: true)
            ->filter(fn (MeetupInvitation $guest) => $guest->responded_at === null);
        $deadline = $meetup->response_deadline_at;
        $day = DeadlineLabel::day($meetup->starts_on, $meetup->timezone ?: 'Europe/Madrid');

        $this->send($meetup, $pending, fn (MeetupInvitation $guest) => [
            'subject' => $deadline !== null
                ? "Clover · Último aviso para confirmar {$meetup->name}"
                : "Clover · ¿Vienes a {$meetup->name}?",
            'eyebrow' => $deadline !== null ? '⏰ QUEDA POCO' : '📅 RECORDATORIO',
            'heading' => "¿Vienes a {$meetup->name}?",
            'lines' => [$deadline !== null
                ? 'El plazo para confirmar acaba '.self::deadlineLabel($meetup).' y aún no has respondido.'
                : "La sesión es {$day} y aún no has respondido. Así el organizador sabe para cuántos preparar."],
            'action' => 'Confirmar ahora',
            'url' => MeetupJourney::phaseUrl($meetup, $guest, 'attendance'),
            'kind' => 'attendance_reminder',
            'deadline' => $deadline?->toIso8601String(),
        ]);
    }

    /**
     * El mismo día, por la mañana: a qué hora y a qué se juega, a quien
     * confirmó alguna partida. Si aún le falta votar, se lo recuerda.
     */
    public function dayReminder(Meetup $meetup): void
    {
        if (! in_array($meetup->status, ['open', 'closed'], true)) {
            return;
        }

        $coming = $this->recipients($meetup, withOrganizerSelf: true)
            ->filter(fn (MeetupInvitation $guest) => self::confirmedSlots($meetup, $guest) !== []);

        $this->send($meetup, $coming, function (MeetupInvitation $guest) use ($meetup) {
            $lines = self::dayLines($meetup, $guest);

            return [
                'subject' => "Clover · Hoy: {$meetup->name}",
                'eyebrow' => '🎲 HOY SE JUEGA',
                'heading' => '¡Hoy es la sesión!',
                'lines' => $lines,
                'action' => 'Ver juegos y tutoriales',
                'url' => MeetupJourney::phaseUrl($meetup, $guest),
                'kind' => 'day_reminder',
            ];
        });
    }

    /** @return list<int> */
    private static function confirmedSlots(Meetup $meetup, MeetupInvitation $guest): array
    {
        if ($guest->responded_at === null) {
            return [];
        }

        return array_values(array_filter(
            $meetup->has_second_game ? [1, 2] : [1],
            fn (int $slot) => $guest->{$slot === 2 ? 'second_game' : 'first_game'} === 'yes',
        ));
    }

    /**
     * «Primera partida a las 17:00: Azul.», una línea por partida a la que
     * viene, y «Aún te falta votar…» si tiene alguna votación pendiente.
     *
     * @return list<string>
     */
    private static function dayLines(Meetup $meetup, MeetupInvitation $guest): array
    {
        $summaries = collect(MeetupJourney::forGuest($meetup, $guest)->slotSummaries())->keyBy('slot');
        $lines = [];
        $missingVote = false;

        foreach (self::confirmedSlots($meetup, $guest) as $slot) {
            $time = $slot === 2 ? $meetup->second_game_time : $meetup->first_game_time;
            $label = $meetup->has_second_game ? MeetupPollSlots::name($slot) : 'Partida';
            $line = $label.($time ? ' a las '.substr($time, 0, 5) : '');
            $winner = $meetup->skip_voting ? null : ($summaries[$slot]['winner'] ?? null);
            $lines[] = $line.($winner !== null ? ": {$winner}." : '.');
            $missingVote = $missingVote || ($summaries[$slot]['needs_vote'] ?? false);
        }

        if ($missingVote) {
            $lines[] = 'Aún te falta votar: hazlo antes de que se cierre la votación.';
        }

        return $lines;
    }

    /** «hoy a las 21:00», «mañana a las 9:30» o «el viernes 12 a las 21:00». */
    public static function deadlineLabel(Meetup $meetup): string
    {
        return $meetup->response_deadline_at === null
            ? ''
            : DeadlineLabel::for($meetup->response_deadline_at, $meetup->timezone ?: 'Europe/Madrid');
    }

    public function meetupCancelled(Meetup $meetup): void
    {
        $this->send($meetup, $this->recipients($meetup), fn (MeetupInvitation $guest) => [
            'subject' => "Clover · {$meetup->name} se cancela",
            'eyebrow' => '❌ SESIÓN CANCELADA',
            'heading' => "{$meetup->name} queda cancelada",
            'lines' => ['El organizador ha cancelado la sesión. ¡Otra vez será!'],
            'action' => 'Ver la sesión',
            'url' => MeetupJourney::phaseUrl($meetup, $guest),
            'kind' => 'cancelled',
        ]);
    }

    /** Se abre la votación de un turno (o su desempate). */
    public function pollOpened(Poll $poll): void
    {
        [$meetup, $slot] = $this->meetupFor($poll);
        if ($meetup === null) {
            return;
        }

        $tieBreak = $poll->tie_break_for_poll_id !== null;
        $turn = $this->turnLabel($meetup, $slot);

        $lines = [$tieBreak
            ? "Varios juegos han empatado{$turn}. Elige tu favorito para decidirlo."
            : "Ordena los juegos que más te apetecen{$turn}."];

        if ($poll->voting_deadline_at !== null) {
            $lines[] = 'Tienes hasta '.DeadlineLabel::for($poll->voting_deadline_at, $meetup->timezone ?: 'Europe/Madrid').'.';
        }

        $this->send($meetup, $this->pollRecipients($meetup, $poll), fn (MeetupInvitation $guest) => [
            'subject' => $tieBreak
                ? "Clover · Desempate en {$meetup->name}"
                : "Clover · Ya puedes votar en {$meetup->name}",
            'eyebrow' => $tieBreak ? '⚖️ DESEMPATE' : '🗳️ VOTACIÓN ABIERTA',
            'heading' => $tieBreak
                ? 'Hay empate: vota en el desempate'
                : '¡Ya puedes votar a qué jugamos!',
            'lines' => $lines,
            'action' => 'Votar ahora',
            'url' => MeetupJourney::phaseUrl($meetup, $guest, 'voting', $slot),
            'kind' => 'poll_opened',
            'deadline' => $poll->voting_deadline_at?->toIso8601String(),
            'slot' => $slot,
            'poll' => (int) $poll->id,
        ]);
    }

    /**
     * Recordatorio a quien aún no ha completado su voto cuando el plazo de la
     * votación está a punto de vencer.
     */
    public function votingReminder(Poll $poll): void
    {
        [$meetup, $slot] = $this->meetupFor($poll);
        if ($meetup === null || $poll->status !== 'open') {
            return;
        }

        $required = $poll->requiredVoteCount($poll->candidates()->count());
        $voted = $poll->participants()->withCompletedVote($required)->pluck('player_id')->filter()->map(fn ($id) => (int) $id);

        $pending = $this->pollRecipients($meetup, $poll, withOrganizerSelf: true)
            ->reject(fn (MeetupInvitation $guest) => $voted->contains((int) $guest->player_id));
        $deadline = $poll->voting_deadline_at;
        $turn = $this->turnLabel($meetup, $slot);

        $this->send($meetup, $pending, fn (MeetupInvitation $guest) => [
            'subject' => $deadline !== null
                ? "Clover · Último aviso para votar en {$meetup->name}"
                : "Clover · Aún no has votado en {$meetup->name}",
            'eyebrow' => $deadline !== null ? '⏰ QUEDA POCO' : '🗳️ RECORDATORIO',
            'heading' => 'Aún no has votado',
            'lines' => [$deadline !== null
                ? 'La votación se cierra '.DeadlineLabel::for($deadline, $meetup->timezone ?: 'Europe/Madrid').'. Si no votas, se decidirá sin tu voto.'
                : "Ordena los juegos que más te apetecen{$turn}: tu voto cuenta para decidir a qué jugamos."],
            'action' => 'Votar ahora',
            'url' => MeetupJourney::phaseUrl($meetup, $guest, 'voting', $slot),
            'kind' => 'voting_reminder',
            'deadline' => $deadline?->toIso8601String(),
            'slot' => $slot,
            'poll' => (int) $poll->id,
        ]);
    }

    /**
     * Se cierra una votación, su desempate o se sortea el ganador: se avisa
     * del resultado final, o de que hay empate pendiente de resolver.
     */
    public function pollDecided(Poll $poll, bool $byDeadline = false): void
    {
        [$meetup, $slot] = $this->meetupFor($poll);
        if ($meetup === null) {
            return;
        }

        $original = $poll->tie_break_for_poll_id !== null ? $poll->originalPoll : $poll;
        if ($original === null) {
            return;
        }

        $result = GuestNoticeRelevance::pollResult($original);
        if ($result === null || (! $result['has_winner'] && $poll->tie_break_for_poll_id === null)) {
            return;
        }

        $turn = $this->turnLabel($meetup, $slot);

        $this->send($meetup, $this->pollRecipients($meetup, $original, withOrganizerSelf: $byDeadline), fn (MeetupInvitation $guest) => [
            // Sin destripar el ganador: se descubre en la web, con su confeti.
            'subject' => $result['has_winner']
                ? "Clover · ¡Ya hay ganador en {$meetup->name}!"
                : "Clover · Sigue el empate en {$meetup->name}",
            'eyebrow' => '🏆 RESULTADO',
            'heading' => $result['has_winner']
                ? '¿A qué jugaremos? 🥁'
                : 'El desempate también ha quedado igualado',
            'lines' => [$result['has_winner']
                ? "La votación{$turn} ya tiene ganador. Entra para descubrirlo… ¿será el que tú querías? 😉"
                : 'El organizador lo decidirá por sorteo. Te avisaremos con el resultado.'],
            'action' => $result['has_winner'] ? 'Descubrir el ganador' : 'Ver el resultado',
            'url' => MeetupJourney::phaseUrl($meetup, $guest, 'result', $slot),
            'kind' => 'poll_decided',
            'poll' => (int) $original->id,
            'result' => $result['version'],
            'slot' => $slot,
        ]);
    }

    /**
     * Partidas recién registradas. Se avisa a los jugadores de la partida
     * que estaban invitados a la sesión.
     *
     * @param  EloquentCollection<int, Play>  $plays
     */
    public function playsRecorded(EloquentCollection $plays): void
    {
        $plays->loadMissing(['game:id,name', 'players:id,name', 'poll.originalPoll']);

        $plays->toBase()
            ->groupBy(fn (Play $play) => $this->meetupForPlay($play)->id ?? 0)
            ->filter(fn (Collection $group, int|string $meetupId) => (int) $meetupId !== 0)
            ->each(function (Collection $meetupPlays): void {
                /** @var Play $first */
                $first = $meetupPlays->first();
                $meetup = $this->meetupForPlay($first);
                if ($meetup === null) {
                    return;
                }

                $playerIds = $meetupPlays->flatMap(fn (Play $play) => $play->players->modelKeys())->unique();
                $recipients = $this->recipients($meetup)
                    ->filter(fn (MeetupInvitation $guest) => $playerIds->contains($guest->player_id));

                $versions = $meetupPlays->mapWithKeys(fn (Play $play) => [
                    $play->id => GuestNoticeRelevance::playVersion($play),
                ])->all();
                $lines = array_values($meetupPlays->map(fn (Play $play) => $this->playSummary($play))->all());
                $slot = $first->poll !== null ? MeetupJourney::slotForPoll($meetup, $first->poll) : null;
                // Si se registran a la vez las dos partidas, el aviso es de las dos.
                $slots = $meetupPlays->map(fn (Play $play) => $play->poll !== null ? MeetupJourney::slotForPoll($meetup, $play->poll) : null)->unique();
                $tagSlot = $slots->count() === 1 ? $slots->first() : null;

                $this->send($meetup, $recipients, fn (MeetupInvitation $guest) => [
                    'subject' => "Clover · Partida registrada en {$meetup->name}",
                    'eyebrow' => '🎲 PARTIDA REGISTRADA',
                    'heading' => '¡Ya está apuntada la partida!',
                    'lines' => $lines,
                    'action' => 'Ver la partida',
                    'url' => MeetupJourney::phaseUrl($meetup, $guest, 'play', $slot),
                    'kind' => 'plays',
                    'plays' => $versions,
                    'slot' => $tagSlot,
                ]);
            });
    }

    /*
    |--------------------------------------------------------------------------
    | Destinatarios y envío
    |--------------------------------------------------------------------------
    */

    /** @return Collection<int, MeetupInvitation> */
    private function recipients(Meetup $meetup, bool $withOrganizerSelf = false): Collection
    {
        // El organizador no recibe como invitado los avisos de lo que hace él
        // (abrir, cancelar, votación, resultado, partidas). Los recordatorios y
        // los cierres por plazo sí le llegan si participa con su jugador.
        $organizer = User::query()->whereKey($meetup->created_by)->first(['id', 'profile_player_id', 'self_player_id']);
        $organizerPlayerIds = array_map('intval', array_filter([
            $organizer?->profile_player_id,
            $withOrganizerSelf ? null : $organizer?->self_player_id,
        ]));

        $invitations = $meetup->invitations()
            ->whereNotNull('player_id')
            ->with('player')
            ->orderBy('id')
            ->get();

        $withPush = GuestPushSender::enabled() ? GuestPushSender::playersWithDevices($invitations->pluck('player_id')) : [];

        return $invitations
            ->filter(fn (MeetupInvitation $guest) => $guest->player !== null
                && (int) $guest->player->created_by === (int) $meetup->created_by
                && ! in_array((int) $guest->player_id, $organizerPlayerIds, true)
                && ($guest->player->notifiableEmail() !== null || in_array((int) $guest->player_id, $withPush, true)))
            // Sin quitar repetidos por correo: dos jugadores pueden compartir
            // dirección (una familia) y cada uno tiene su enlace personal y su
            // derecho a cada aviso (p. ej., solo uno está en la votación).
            ->values();
    }

    /** @return Collection<int, MeetupInvitation> */
    private function pollRecipients(Meetup $meetup, Poll $poll, bool $withOrganizerSelf = false): Collection
    {
        $playerIds = $poll->participants()->whereNotNull('player_id')->pluck('player_id')->map(fn ($id) => (int) $id);

        return $this->recipients($meetup, $withOrganizerSelf)->filter(fn (MeetupInvitation $guest) => $playerIds->contains((int) $guest->player_id));
    }

    /**
     * Cada notificación sustituye en el móvil a la anterior con la misma
     * etiqueta. La votación, el resultado y la partida de cada juego van con
     * la suya, para que abrir la del segundo no borre la del primero; los
     * avisos de la sesión (invitación, recordatorio, cancelación) con la
     * general.
     */
    public static function pushTag(Meetup $meetup, ?int $slot): string
    {
        return 'meetup-'.$meetup->id.($slot !== null ? '-'.$slot : '');
    }

    /** «Sábado de juegos · Viernes 12 de diciembre», con la fecha vigente. */
    public static function meetupLine(Meetup $meetup): string
    {
        return $meetup->name.' · '.ucfirst($meetup->starts_on->settings(['locale' => 'es'])->isoFormat('dddd D [de] MMMM'));
    }

    /**
     * @param  Collection<int, MeetupInvitation>  $recipients
     * @param  \Closure(MeetupInvitation): array{subject: string, eyebrow: string, heading: string, lines: list<string>, action: string, url: string, kind: string, poll?: int, slot?: int|null, deadline?: string|null, calendar?: bool, plays?: array<int, string>, result?: string}  $message
     */
    private function send(Meetup $meetup, Collection $recipients, \Closure $message): void
    {
        $mailEnabled = MeetupPhaseChanged::enabled();
        $pushEnabled = GuestPushSender::enabled();

        if ((! $mailEnabled && ! $pushEnabled) || $meetup->status === 'draft' || $recipients->isEmpty()) {
            return;
        }

        $withPush = $pushEnabled ? GuestPushSender::playersWithDevices($recipients->pluck('player_id')) : [];

        $meetupLine = self::meetupLine($meetup);

        foreach ($recipients as $guest) {
            $email = (string) $guest->player?->notifiableEmail();
            $content = $message($guest);
            // Para comprobar, al salir de la cola, que el aviso sigue teniendo sentido.
            $context = [
                'kind' => $content['kind'],
                'invitation' => (int) $guest->id,
                'poll' => $content['poll'] ?? null,
                ...(isset($content['result']) ? ['result' => $content['result']] : []),
                ...(isset($content['plays']) ? ['plays' => $content['plays']] : []),
                // El plazo que anuncia un recordatorio: si cambia, el aviso sobra.
                ...(array_key_exists('deadline', $content) ? ['deadline' => $content['deadline']] : []),
            ];

            $notification = $email === '' ? null : new MeetupPhaseChanged(
                playerId: (int) $guest->player_id,
                email: $email,
                subject: $content['subject'],
                eyebrow: $content['eyebrow'],
                heading: $content['heading'],
                meetupLine: $meetupLine,
                lines: $content['lines'],
                actionLabel: $content['action'],
                actionUrl: $content['url'],
                unsubscribeUrl: self::unsubscribeUrl((int) $guest->player_id, $email),
                calendarInvitationId: ($content['calendar'] ?? false) ? (int) $guest->id : null,
                context: $context,
            );

            // Con notificaciones activas en el móvil no se duplica con el
            // correo: este solo sale si la notificación no llega. Cuentan
            // también los móviles de la cuenta ligada a ese jugador.
            if (in_array((int) $guest->player_id, $withPush, true)) {
                $push = new SendGuestPush((int) $guest->player_id, [
                    'title' => $content['heading'],
                    'body' => $meetup->name.' · '.($content['lines'][0] ?? ''),
                    'url' => $content['url'],
                    'tag' => self::pushTag($meetup, $content['slot'] ?? null),
                ], $mailEnabled ? $notification : null, $context);

                DB::afterCommit(fn () => rescue(fn () => dispatch($push)));

                continue;
            }

            if ($mailEnabled && $notification !== null) {
                DB::afterCommit(fn () => rescue(
                    fn () => Notification::route('mail', $email)->notify($notification)
                ));
            }
        }
    }

    /**
     * Enlace firmado de baja. Lleva una huella del correo para que un enlace
     * antiguo no dé de baja una dirección nueva.
     */
    public static function unsubscribeUrl(int $playerId, string $email): string
    {
        return URL::signedRoute('player-notifications.unsubscribe', [
            'player' => $playerId,
            'email' => self::emailFingerprint($email),
        ]);
    }

    public static function emailFingerprint(string $email): string
    {
        return substr(hash_hmac('sha256', 'clover-unsubscribe:'.mb_strtolower($email), (string) config('app.key')), 0, 20);
    }

    /*
    |--------------------------------------------------------------------------
    | Utilidades
    |--------------------------------------------------------------------------
    */

    /** @return array{0: Meetup|null, 1: 1|2|null} */
    private function meetupFor(Poll $poll): array
    {
        $original = $poll->tie_break_for_poll_id !== null ? $poll->originalPoll : $poll;
        $meetup = $original?->meetup;

        if ($meetup === null || in_array($meetup->status, ['draft', 'cancelled'], true)) {
            return [null, null];
        }

        $slot = MeetupJourney::slotForPoll($meetup, $poll);

        return $slot === null ? [null, null] : [$meetup, $slot];
    }

    private function meetupForPlay(Play $play): ?Meetup
    {
        if ($play->poll !== null) {
            [$meetup] = $this->meetupFor($play->poll);

            return $meetup;
        }

        // Sesiones sin votación: solo la sesión para la que se registró.
        if ($play->meetup_id === null) {
            return null;
        }

        return Meetup::query()
            ->whereKey($play->meetup_id)
            ->where('created_by', $play->created_by)
            ->where('skip_voting', true)
            ->whereIn('status', ['open', 'closed'])
            ->first();
    }

    private function turnLabel(Meetup $meetup, ?int $slot): string
    {
        if (! $meetup->has_second_game || $slot === null) {
            return '';
        }

        return $slot === 1 ? ' de la 1.ª partida' : ' de la 2.ª partida';
    }

    private function playSummary(Play $play): string
    {
        $game = $play->game->name ?? 'La partida';

        if ($play->team_result === 'won') {
            return "{$game}: ¡ganasteis todos juntos!";
        }

        if ($play->team_result === 'lost') {
            return "{$game}: esta vez ganó el juego.";
        }

        $winners = $play->players
            ->filter(fn ($player) => (bool) $player->pivot->is_winner)
            ->pluck('name')
            ->values();

        return match ($winners->count()) {
            0 => "{$game}: partida registrada.",
            1 => "{$game}: ganó {$winners->first()}.",
            default => "{$game}: ganaron ".$winners->slice(0, -1)->implode(', ').' y '.$winners->last().'.',
        };
    }
}
