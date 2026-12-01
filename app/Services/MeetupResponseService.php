<?php

namespace App\Services;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Notifications\MeetupResponseReceived;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MeetupResponseService
{
    /**
     * El token debe proceder de la sesión privada del invitado.
     * Nunca debe confiarse en un token enviado como campo del formulario.
     *
     * @return array{invitation: MeetupInvitation, changed: bool}
     */
    public function respond(
        Meetup $meetup,
        int $invitationId,
        string $token,
        array $answers
    ): array {
        abort_unless(
            preg_match('/\A[a-f0-9]{64}\z/', $token) === 1,
            403
        );

        $hash = hash('sha256', $token);

        return DB::transaction(function () use (
            $meetup,
            $invitationId,
            $hash,
            $answers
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
                'Esta partida ya no admite respuestas.'
            );

            // La invitación debe pertenecer a esta partida.
            $invitation = $lockedMeetup->invitations()
                ->whereKey($invitationId)
                ->lockForUpdate()
                ->firstOrFail();

            $existingHash = $invitation->response_token_hash;

            if ($existingHash !== null) {
                abort_unless(
                    hash_equals($existingHash, $hash),
                    403,
                    'Esta respuesta pertenece a otro invitado.'
                );
            } else {
                // No reclamar una respuesta ya registrada.
                abort_if($invitation->hasResponded(), 403);

                // Una credencial no puede gestionar dos invitados.
                abort_if(
                    $lockedMeetup->invitations()
                        ->where('response_token_hash', $hash)
                        ->where('id', '<>', $invitation->id)
                        ->exists(),
                    403
                );
            }

            $validated = Validator::make($answers, [
                'first_game' => [
                    'required',
                    Rule::in(MeetupInvitation::ANSWERS),
                ],
                'second_game' => [
                    Rule::excludeIf(!$lockedMeetup->has_second_game),
                    'required',
                    Rule::in(MeetupInvitation::ANSWERS),
                ],
                'dinner' => [
                    Rule::excludeIf(!$lockedMeetup->has_dinner),
                    'required',
                    Rule::in(MeetupInvitation::ANSWERS),
                ],
                'comment' => [
                    'nullable',
                    'string',
                    'max:1000',
                ],
            ])->validate();

            $comment = trim($validated['comment'] ?? '');

            $invitation->fill([
                'first_game' => $validated['first_game'],
                'second_game' => $validated['second_game'] ?? null,
                'dinner' => $validated['dinner'] ?? null,
                'comment' => $comment === '' ? null : $comment,
            ]);

            $wasResponded = $invitation->hasResponded();

            $changed = !$wasResponded
                || $invitation->isDirty([
                    'first_game',
                    'second_game',
                    'dinner',
                    'comment',
                ]);

            // Un reintento idéntico no genera otra confirmación.
            if ($changed) {
                $invitation->forceFill([
                    'response_token_hash' => $hash,
                    'responded_at' => now(),
                ])->save();
            }

            if (
                $changed
                && $lockedMeetup->notify_by_email
                && MeetupResponseReceived::enabled()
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
                    ->selectRaw('COUNT(*) as total, COUNT(responded_at) as completed')
                    ->first();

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
                );

                DB::afterCommit(fn () => rescue(
                    fn () => $lockedMeetup->creator?->notify($notification)
                ));
            }

            return [
                'invitation' => $invitation,
                'changed' => $changed,
            ];
        }, 3);
    }
}
