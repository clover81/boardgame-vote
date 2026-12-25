<?php

namespace App\Services;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\User;
use App\Notifications\MeetupResponseReceived;
use App\Support\MeetupLateJoin;
use App\Support\MeetupPersonalLink;
use App\Support\PushIcon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MeetupResponseService
{
    public static function responseVersion(Meetup $meetup, MeetupInvitation $guest): string
    {
        return hash_hmac('sha256', json_encode([
            'meetup-response', $meetup->id, $guest->id, $guest->player_id,
            $meetup->starts_on->toDateString(), $meetup->timezone, $meetup->first_game_time,
            $meetup->has_second_game, $meetup->second_game_time, $meetup->has_dinner, $meetup->dinner_time,
            $guest->hasResponded(), $guest->first_game, $guest->second_game, $guest->dinner, $guest->comment,
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    /**
     * La credencial pertenece exclusivamente a la invitación de la URL.
     * Se comprueba de nuevo bajo bloqueo antes de guardar.
     *
     * @param  array<string, mixed>  $answers
     * @return array{invitation: MeetupInvitation, changed: bool, joined: list<int>}
     */
    public function respond(
        Meetup $meetup,
        int $invitationId,
        string $token,
        array $answers,
        ?string $expectedVersion = null
    ): array {
        abort_unless(
            preg_match('/\A[a-f0-9]{64}\z/', $token) === 1,
            403
        );

        return DB::transaction(function () use (
            $meetup,
            $invitationId,
            $token,
            $answers,
            $expectedVersion
        ) {
            // Bloquear primero la partida para coordinar
            // respuestas, cierre y cancelación.
            $lockedMeetup = Meetup::query()
                ->whereKey($meetup->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $lockedMeetup->acceptsResponses(),
                409,
                'Esta sesión ya no admite respuestas.'
            );

            // La invitación debe pertenecer a esta partida.
            $invitation = $lockedMeetup->invitations()
                ->whereKey($invitationId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                MeetupPersonalLink::matches($lockedMeetup, $invitation, $token),
                403,
                'El enlace personal no es válido.'
            );

            $stale = $expectedVersion !== null
                && ! hash_equals(self::responseVersion($lockedMeetup, $invitation), $expectedVersion);

            $validator = Validator::make($answers, [
                'first_game' => [
                    'required',
                    Rule::in(MeetupInvitation::ANSWERS),
                ],
                'second_game' => [
                    Rule::excludeIf(! $lockedMeetup->has_second_game),
                    'required',
                    Rule::in(MeetupInvitation::ANSWERS),
                ],
                'dinner' => [
                    Rule::excludeIf(! $lockedMeetup->has_dinner),
                    'required',
                    Rule::in(MeetupInvitation::ANSWERS),
                ],
                'comment' => [
                    'nullable',
                    'string',
                    'max:1000',
                ],
            ]);

            if ($stale && $validator->fails()) {
                throw self::staleResponse();
            }

            $validated = $validator->validate();

            $comment = trim($validated['comment'] ?? '');

            $confirmedBefore = MeetupLateJoin::confirmedSlots($invitation);

            $invitation->fill([
                'first_game' => $validated['first_game'],
                'second_game' => $validated['second_game'] ?? null,
                'dinner' => $validated['dinner'] ?? null,
                'comment' => $comment === '' ? null : $comment,
            ]);

            $wasResponded = $invitation->hasResponded();

            $changed = ! $wasResponded
                || $invitation->isDirty([
                    'first_game',
                    'second_game',
                    'dinner',
                    'comment',
                ]);

            if ($changed && $stale) {
                throw self::staleResponse();
            }

            // Un reintento idéntico no genera otra confirmación.
            if ($changed) {
                $invitation->forceFill([
                    'responded_at' => now(),
                ])->save();
            }

            // Si confirma con la votación ya abierta, entra en ella para votar.
            $joined = $changed ? MeetupLateJoin::join($lockedMeetup, $invitation, $confirmedBefore) : [];
            $joinedText = MeetupLateJoin::describe($lockedMeetup, $joined);

            if (
                $changed
                && $lockedMeetup->notify_by_email
                // Sin aviso de su propia respuesta cuando el organizador participa como jugador.
                && ! self::isOrganizerSelf($lockedMeetup->created_by, $invitation->player_id)
                && (MeetupResponseReceived::enabled() || GuestPushSender::userHasDevices((int) $lockedMeetup->created_by))
            ) {
                $activities = [
                    [
                        'label' => 'Primera partida',
                        'answer' => $invitation->first_game,
                    ],
                ];

                if ($lockedMeetup->has_second_game) {
                    $activities[] = [
                        'label' => 'Segunda partida',
                        'answer' => $invitation->second_game,
                    ];
                }

                if ($lockedMeetup->has_dinner) {
                    $activities[] = [
                        'label' => 'Cena',
                        'answer' => $invitation->dinner,
                    ];
                }

                $counts = $lockedMeetup->invitations()
                    ->toBase()
                    ->selectRaw('COUNT(*) as total, COUNT(responded_at) as completed')
                    ->firstOrFail();

                $notification = new MeetupResponseReceived(
                    $lockedMeetup->id,
                    $lockedMeetup->name,
                    $lockedMeetup->starts_on->format('d/m/Y'),
                    $invitation->display_name,
                    $wasResponded,
                    $activities,
                    $invitation->comment,
                    (int) $counts->completed,
                    (int) $counts->total,
                    $joinedText,
                );

                $push = [
                    'title' => $wasResponded
                        ? $invitation->display_name.' ha cambiado su respuesta'
                        : $invitation->display_name.' ha respondido',
                    'body' => $joinedText !== null
                        ? 'Se ha añadido a '.$joinedText.' de '.$lockedMeetup->name.' para que pueda votar'
                        : $lockedMeetup->name.' · '.$counts->completed.' de '.$counts->total.' han respondido',
                    'url' => route('meetups.show', $lockedMeetup->id),
                    'tag' => 'meetup-response-'.$lockedMeetup->id,
                    'icon' => PushIcon::forPlayer($invitation->player_id, $invitation->display_name, $lockedMeetup->created_by),
                ];

                DB::afterCommit(fn () => rescue(
                    fn () => AccountNotifier::send($lockedMeetup->creator, $push, $notification)
                ));
            }

            return [
                'invitation' => $invitation,
                'changed' => $changed,
                'joined' => $joined,
            ];
        }, 3);
    }

    private static function staleResponse(): ValidationException
    {
        return ValidationException::withMessages([
            'response_version' => 'Han cambiado la asistencia o los horarios. No se ha guardado tu edición. Carga los datos actuales para revisarlos.',
        ]);
    }

    /** ¿Es este jugador el que el organizador ha marcado como suyo? */
    public static function isOrganizerSelf(int|string|null $organizerId, int|string|null $playerId): bool
    {
        return $playerId !== null
            && (int) User::query()->whereKey($organizerId)->value('self_player_id') === (int) $playerId;
    }
}
