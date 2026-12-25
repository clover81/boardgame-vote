<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Models\Poll;
use App\Models\PollParticipant;
use App\Support\MeetupPollAttendance;
use App\Support\PollCandidateCapacity;
use App\Support\PollReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Jugadores de una votación vinculada a una sesión: quitar a alguien o
 * añadir a un invitado que ha confirmado asistencia. Con la votación ya
 * abierta se añade a quien confirma tarde y se quita a quien ya no viene.
 */
final class PollParticipantController extends Controller
{
    public function destroy(Request $request, Poll $poll, int $participant): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless($poll->created_by === $userId, 403);

        return DB::transaction(function () use ($poll, $participant, $userId) {
            $current = Poll::query()->whereKey($poll->id)
                ->where('created_by', $userId)->lockForUpdate()->firstOrFail();

            $linked = $current->meetup_id !== null && $current->tie_break_for_poll_id === null;
            $draft = $linked && $current->status === 'draft' && ! $current->votes()->exists();
            $open = $linked && $current->status === 'open';

            if (! $draft && ! $open) {
                return back()->withErrors(['poll' => 'Solo puedes quitar jugadores de una votación de sesión en borrador o abierta.']);
            }

            $chosen = $current->participants()->whereKey($participant)->firstOrFail();
            if ($current->participants()->count() < 2) {
                return back()->withErrors(['poll' => 'La votación debe conservar al menos un jugador.']);
            }

            // Abierta, solo sale quien ya no viene: a los confirmados no se
            // les quita el voto.
            if ($open && self::stillComing($current, $chosen)) {
                return back()->withErrors(['poll' => "{$chosen->display_name} sigue confirmado para esta partida."]);
            }

            $hadVotes = $chosen->votes()->exists();
            $chosen->delete();

            return redirect()->route('polls.show', PollReturn::show($current))
                ->with('success', $hadVotes
                    ? "{$chosen->display_name} y su voto se han retirado de la votación."
                    : "{$chosen->display_name} se ha retirado de la votación.");
        }, 3);
    }

    public function storeConfirmedGuest(Request $request, Poll $poll, int $invitation): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless($poll->created_by === $userId, 403);

        return DB::transaction(function () use ($poll, $invitation, $userId) {
            $meetup = Meetup::query()->whereKey($poll->meetup_id)
                ->where('created_by', $userId)->lockForUpdate()->firstOrFail();
            $current = Poll::query()->whereKey($poll->id)
                ->where('created_by', $userId)->where('meetup_id', $meetup->id)
                ->lockForUpdate()->firstOrFail();

            if (! in_array($current->status, ['draft', 'open'], true) || $current->tie_break_for_poll_id !== null
                || $meetup->status === 'cancelled') {
                return back()->withErrors(['poll' => 'Solo puedes añadir invitados a una votación en borrador o abierta de una sesión activa.']);
            }

            $guest = $meetup->invitations()->whereKey($invitation)
                ->whereHas('player', fn ($query) => $query
                    ->where('created_by', $userId)->where('is_active', true))
                ->first();

            if ($guest === null || ! MeetupPollAttendance::isConfirmed($current, $guest)) {
                return back()->withErrors(['poll' => 'Este jugador ya no tiene una confirmación disponible para este juego.']);
            }

            $destination = redirect()->route('polls.show', PollReturn::show($current));
            if ($current->participants()->where('player_id', $guest->player_id)->exists()) {
                return $destination;
            }

            // Con la votación abierta ya no se cambian los juegos: si alguno no
            // admite a tantos, se avisa y el organizador decide añadirlo igual.
            $additionError = PollCandidateCapacity::issues($current, $current->participants()->count() + 1)['message'];
            if ($additionError !== null && $current->status === 'draft') {
                return back()->withErrors(['poll' => $additionError]);
            }

            $current->participants()->create([
                'player_id' => $guest->player_id,
                'display_name' => $guest->display_name,
            ]);

            return $destination->with('success', match (true) {
                $current->status === 'draft' => "{$guest->display_name} se ha añadido a la votación.",
                $additionError !== null => "{$guest->display_name} se ha añadido a la votación y ya puede votar. {$additionError}",
                default => "{$guest->display_name} se ha añadido a la votación y ya puede votar.",
            });
        }, 3);
    }

    private static function stillComing(Poll $poll, PollParticipant $participant): bool
    {
        if ($participant->player_id === null) {
            return false;
        }

        $guest = MeetupInvitation::query()
            ->where('meetup_id', $poll->meetup_id)
            ->where('player_id', $participant->player_id)
            ->first();

        return $guest !== null && MeetupPollAttendance::isConfirmed($poll, $guest);
    }
}
