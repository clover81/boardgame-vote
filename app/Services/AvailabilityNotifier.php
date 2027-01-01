<?php

namespace App\Services;

use App\Jobs\SendGuestPush;
use App\Models\AvailabilityParticipant;
use App\Models\AvailabilityPoll;
use App\Models\User;
use App\Notifications\MeetupPhaseChanged;
use App\Support\Availability\AvailabilityPersonalLink;
use App\Support\Availability\AvailabilityPollForm;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Avisos de las consultas de disponibilidad con los canales de siempre: al
 * invitado, en su móvil o por correo (con baja), con su enlace personal; al
 * organizador, en los móviles de su cuenta. Todo sale después de confirmar
 * la transacción y se comprueba de nuevo al salir de la cola.
 */
class AvailabilityNotifier
{
    /** @param list<int> $participantIds */
    public function invited(AvailabilityPoll $poll, array $participantIds): void
    {
        $organizer = User::query()->find($poll->created_by, ['id', 'name']);
        $first = self::dayRange($poll);

        $this->send($poll, $this->recipients($poll)->whereIn('id', $participantIds), fn () => [
            'subject' => "Clover · {$organizer?->name} busca fecha para {$poll->name}",
            'eyebrow' => '📅 BUSCANDO FECHA',
            'heading' => '¿Cuándo puedes jugar?',
            'lines' => self::lines("{$organizer?->name} propone {$first}. Marca las horas que te vienen bien.", self::deadlineLine($poll)),
            'action' => 'Marcar mi disponibilidad',
            'kind' => 'availability_invitation',
        ]);
    }

    /** Recordatorio a quien no ha respondido, el día antes del plazo. */
    public function reminder(AvailabilityPoll $poll): void
    {
        $this->send($poll, $this->recipients($poll)->whereNull('responded_at'), fn () => [
            'subject' => "Clover · Falta tu disponibilidad para {$poll->name}",
            'eyebrow' => '⏰ ÚLTIMO DÍA',
            'heading' => '¿Cuándo puedes jugar?',
            'lines' => self::lines('Aún no has marcado tu disponibilidad.', self::deadlineLine($poll)),
            'action' => 'Marcar mi disponibilidad',
            'kind' => 'availability_reminder',
            'deadline' => $poll->responses_close_at?->toIso8601String(),
        ]);
    }

    public function responseReceived(AvailabilityPoll $poll, AvailabilityParticipant $participant, bool $first): void
    {
        $total = $poll->participants()->count();
        $responded = $poll->participants()->whereNotNull('responded_at')->count();
        $payload = [
            'title' => $participant->display_name.($first ? ' ha marcado su disponibilidad' : ' ha cambiado su disponibilidad'),
            'body' => "{$poll->name} · {$responded} de {$total} han respondido",
            'url' => route('availability.show', $poll),
            'tag' => 'availability-'.$poll->id.'-responses',
        ];
        $organizer = User::query()->find($poll->created_by);

        DB::afterCommit(fn () => rescue(fn () => AccountNotifier::send($organizer, $payload, null)));
    }

    /** Al organizador, cuando vence el plazo: ya puede elegir fecha. */
    public function closedByDeadline(AvailabilityPoll $poll, ?string $best): void
    {
        $payload = [
            'title' => 'Ya puedes elegir fecha',
            'body' => $poll->name.($best !== null ? ' · La mejor opción: '.$best : ' · Se ha cerrado el plazo'),
            'url' => route('availability.show', $poll),
            'tag' => 'availability-'.$poll->id,
        ];
        $organizer = User::query()->find($poll->created_by);

        DB::afterCommit(fn () => rescue(fn () => AccountNotifier::send($organizer, $payload, null)));
    }

    /** «8 días, del viernes 8 al sábado 16 de enero». */
    public static function dayRange(AvailabilityPoll $poll): string
    {
        $windows = $poll->relationLoaded('windows') ? $poll->windows : $poll->windows()->get();
        $first = $windows->first()?->local_date->settings(['locale' => 'es']);
        $last = $windows->last()?->local_date->settings(['locale' => 'es']);

        if ($first === null || $last === null) {
            return 'unos días';
        }

        if ($windows->count() === 1) {
            return 'el '.$first->isoFormat('dddd D [de] MMMM');
        }

        return $windows->count().' días, del '.$first->isoFormat($first->month === $last->month ? 'dddd D' : 'dddd D [de] MMMM')
            .' al '.$last->isoFormat('dddd D [de] MMMM');
    }

    /** @return list<string> */
    private static function lines(string $first, ?string $second): array
    {
        return $second === null ? [$first] : [$first, $second];
    }

    public static function deadlineLine(AvailabilityPoll $poll): ?string
    {
        return $poll->responses_close_at === null ? null
            : 'Puedes cambiarla hasta el '.$poll->responses_close_at->setTimezone(AvailabilityPollForm::TIMEZONE)
                ->settings(['locale' => 'es'])->isoFormat('dddd D [a las] H:mm').'.';
    }

    /**
     * Invitados con jugador del organizador, sin el propio organizador, con
     * correo o con algún móvil con avisos.
     *
     * @return Collection<int, AvailabilityParticipant>
     */
    private function recipients(AvailabilityPoll $poll): Collection
    {
        $organizer = User::query()->find($poll->created_by, ['id', 'self_player_id', 'profile_player_id']);
        $own = array_map('intval', array_filter([$organizer?->self_player_id, $organizer?->profile_player_id]));

        $participants = $poll->participants()
            ->whereNotNull('player_id')
            ->where('is_organizer', false)
            ->with('player')
            ->get();

        $withPush = GuestPushSender::enabled() ? GuestPushSender::playersWithDevices($participants->pluck('player_id')) : [];

        return $participants
            ->filter(fn (AvailabilityParticipant $participant) => $participant->player !== null
                && (int) $participant->player->created_by === (int) $poll->created_by
                && ! in_array((int) $participant->player_id, $own, true)
                && ($participant->player->notifiableEmail() !== null || in_array((int) $participant->player_id, $withPush, true)))
            ->values();
    }

    /**
     * @param  Collection<int, AvailabilityParticipant>  $recipients
     * @param  \Closure(): array{subject: string, eyebrow: string, heading: string, lines: list<string>, action: string, kind: string, deadline?: string|null}  $message
     */
    private function send(AvailabilityPoll $poll, Collection $recipients, \Closure $message): void
    {
        $mailEnabled = MeetupPhaseChanged::enabled();
        $pushEnabled = GuestPushSender::enabled();

        if ((! $mailEnabled && ! $pushEnabled) || $poll->status !== 'open' || $recipients->isEmpty()) {
            return;
        }

        $withPush = $pushEnabled ? GuestPushSender::playersWithDevices($recipients->pluck('player_id')) : [];
        $content = $message();
        $line = $poll->name.' · '.ucfirst(self::dayRange($poll));

        foreach ($recipients as $participant) {
            $playerId = (int) $participant->player_id;
            $email = (string) $participant->player?->notifiableEmail();
            $url = AvailabilityPersonalLink::url($poll, $participant);
            $context = [
                'kind' => $content['kind'],
                'invitation' => (int) $participant->id,
                ...(array_key_exists('deadline', $content) ? ['deadline' => $content['deadline']] : []),
            ];

            $notification = $email === '' ? null : new MeetupPhaseChanged(
                playerId: $playerId,
                email: $email,
                subject: $content['subject'],
                eyebrow: $content['eyebrow'],
                heading: $content['heading'],
                meetupLine: $line,
                lines: $content['lines'],
                actionLabel: $content['action'],
                actionUrl: $url,
                unsubscribeUrl: MeetupGuestNotifier::unsubscribeUrl($playerId, $email),
                context: $context,
            );

            if (in_array($playerId, $withPush, true)) {
                $push = new SendGuestPush($playerId, [
                    'title' => $content['heading'],
                    'body' => $poll->name.' · '.($content['lines'][0] ?? ''),
                    'url' => $url,
                    'tag' => 'availability-'.$poll->id,
                ], $mailEnabled ? $notification : null, $context);

                DB::afterCommit(fn () => rescue(fn () => dispatch($push)));

                continue;
            }

            if ($mailEnabled && $notification !== null) {
                DB::afterCommit(fn () => rescue(fn () => Notification::route('mail', $email)->notify($notification)));
            }
        }
    }
}
