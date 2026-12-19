<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\Poll;
use App\Services\MeetupGuestNotifier;
use App\Support\MeetupPollSlots;
use App\Support\PollCandidateCapacity;
use App\Support\PollReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Abrir y cerrar una votación. Ambas acciones bloquean la fila de la
 * votación igual que el guardado de votos.
 */
final class PollStatusController extends Controller
{
    public function open(Request $request, Poll $poll): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless($poll->created_by === $userId, 403);

        return DB::transaction(function () use ($poll, $userId) {
            // La quedada se bloquea antes que la votación, en el mismo orden
            // que al cambiar el modo sin votación, para que no se crucen.
            $meetup = $poll->meetup_id !== null
                ? Meetup::query()->whereKey($poll->meetup_id)->lockForUpdate()->first()
                : null;

            $current = Poll::query()->whereKey($poll->id)
                ->where('created_by', $userId)->lockForUpdate()->firstOrFail();

            if ($current->status !== 'draft') {
                return back();
            }

            $meetupError = MeetupPollSlots::openingError($current, $meetup);
            if ($meetupError !== null) {
                return back()->withErrors(['poll' => $meetupError]);
            }

            if ($current->voting_deadline_at?->isPast()) {
                return back()->withErrors([
                    'poll' => 'El plazo para votar ya ha pasado. Cámbialo o quítalo antes de abrir la votación.',
                ]);
            }

            $playerCount = $current->participants()->count();
            if ($playerCount < 2 || ! $current->candidates()->exists()) {
                return back()->withErrors([
                    'poll' => 'La votación necesita al menos 2 participantes y 1 juego.',
                ]);
            }

            $candidateError = PollCandidateCapacity::issues($current, $playerCount)['message'];
            if ($candidateError !== null) {
                return back()->withErrors(['poll' => $candidateError]);
            }

            $current->update(['status' => 'open']);
            rescue(fn () => app(MeetupGuestNotifier::class)->pollOpened($current));

            return redirect()->route('polls.show', PollReturn::show($current))
                ->with('success', 'Votación abierta correctamente.');
        }, 3);
    }

    public function close(Poll $poll): RedirectResponse
    {
        abort_unless(
            (int) $poll->created_by === (int) request()->user()->id,
            403
        );

        // Compartimos el bloqueo con el guardado de votos:
        // un voto y un cierre no pueden completarse a la vez.
        return DB::transaction(function () use ($poll): RedirectResponse {
            $current = Poll::query()
                ->lockForUpdate()
                ->findOrFail($poll->id);

            abort_unless(
                (int) $current->created_by === (int) request()->user()->id,
                403
            );

            if ($current->status !== 'open') {
                return back();
            }

            $required = $current->requiredVoteCount(
                $current->candidates()->count()
            );

            if ($required === 0) {
                return back()->withErrors([
                    'poll' => 'La votación no tiene juegos candidatos.',
                ]);
            }

            if (! $current->participants()->withCompletedVote($required)->exists()) {
                return back()->withErrors([
                    'poll' => 'Todavía no ha completado su voto ningún participante.',
                ]);
            }

            $current->update(['status' => 'closed']);
            rescue(fn () => app(MeetupGuestNotifier::class)->pollDecided($current));

            return redirect()
                ->route(
                    'polls.show',
                    PollReturn::show($current)
                )
                ->with(
                    'success',
                    'Votación cerrada. Ya puedes ver los resultados.'
                );
        });
    }
}
