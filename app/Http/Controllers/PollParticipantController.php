<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\Poll;
use App\Support\MeetupPollAttendance;
use App\Support\PollCandidateCapacity;
use App\Support\PollReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Jugadores de un borrador vinculado a una quedada: quitar a alguien o
 * añadir a un invitado que ha confirmado asistencia.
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

            if ($current->status !== 'draft' || $current->meetup_id === null
                || $current->tie_break_for_poll_id !== null || $current->votes()->exists()) {
                return back()->withErrors(['poll' => 'Solo puedes quitar jugadores de un borrador vinculado a una partida.']);
            }

            $chosen = $current->participants()->whereKey($participant)->firstOrFail();
            if ($current->participants()->count() < 2) {
                return back()->withErrors(['poll' => 'El borrador debe conservar al menos un jugador.']);
            }

            $chosen->delete();

            return redirect()->route('polls.show', PollReturn::show($current))
                ->with('success', "{$chosen->display_name} se ha retirado de la votación.");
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

            if ($current->status !== 'draft' || $current->tie_break_for_poll_id !== null
                || $meetup->status === 'cancelled') {
                return back()->withErrors(['poll' => 'Solo puedes añadir invitados a un borrador de una partida activa.']);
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

            $additionError = PollCandidateCapacity::issues($current, $current->participants()->count() + 1)['message'];
            if ($additionError !== null) {
                return back()->withErrors(['poll' => $additionError]);
            }

            $current->participants()->create([
                'player_id' => $guest->player_id,
                'display_name' => $guest->display_name,
            ]);

            return $destination->with('success', "{$guest->display_name} se ha añadido a la votación.");
        }, 3);
    }
}
