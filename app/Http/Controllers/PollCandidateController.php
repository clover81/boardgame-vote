<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Poll;
use App\Support\GameLocks;
use App\Support\MeetupGameSuggestions;
use App\Support\PollReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Juegos candidatos de una votación: añadir mientras no haya votos y quitar
 * en borrador.
 */
final class PollCandidateController extends Controller
{
    public function store(Request $request, Poll $poll): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless((int) $poll->created_by === $userId, 403);

        // Mismo bloqueo que utiliza el guardado de votos.
        return DB::transaction(function () use ($poll, $request, $userId): RedirectResponse {
            $current = Poll::query()
                ->whereKey($poll->id)
                ->where('created_by', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($current->tie_break_for_poll_id !== null) {
                return back()->withErrors([
                    'game_id' => 'No puedes añadir juegos a una ronda de desempate.',
                ]);
            }

            if (! in_array($current->status, ['draft', 'open'], true)) {
                return back()->withErrors([
                    'game_id' => 'No puedes añadir candidatos a una votación cerrada.',
                ]);
            }

            if ($current->votes()->exists()) {
                return back()->withErrors([
                    'game_id' => 'Ya se han recibido votos. No puedes añadir candidatos.',
                ]);
            }

            $validated = $request->validate([
                'game_id' => ['required', 'integer', Rule::exists('games', 'id')],
            ]);

            $ownedCollectionIds = $current->gameCollections()
                ->where('game_collections.created_by', $userId)
                ->pluck('game_collections.id');

            // El juego y su presencia en las colecciones de la votación se
            // comprueban bloqueados, en el mismo orden que al borrarlo: si se
            // borra a la vez, se explica en lugar de fallar al guardar.
            $gameId = (int) $validated['game_id'];
            $exists = GameLocks::existing([$gameId]) !== [];
            $inPoll = $exists && GameLocks::inCollections(
                $userId,
                [$gameId],
                $ownedCollectionIds->map(fn ($id): int => (int) $id)->all(),
            ) !== [];

            $game = $inPoll
                ? Game::query()->whereKey($gameId)->where('is_active', true)->first()
                : null;

            $collectionToAttach = null;
            if ($game === null && $exists && $current->status === 'draft' && $current->meetup_slot !== null) {
                $meetup = $current->meetup;

                if ($meetup?->created_by === $userId
                    && isset(MeetupGameSuggestions::forOrganizer($meetup, $current->meetup_slot)[$gameId])) {
                    $game = MeetupGameSuggestions::games($meetup)->find($gameId);
                    $collectionToAttach = $game?->collections()
                        ->where('game_collections.created_by', $userId)
                        ->where('game_collections.is_public', true)
                        ->orderBy('game_collections.id')
                        ->value('game_collections.id');

                    if ($collectionToAttach === null) {
                        $game = null;
                    }
                }
            }

            if (! $game) {
                return back()->withErrors([
                    'game_id' => 'El juego no pertenece a las colecciones de esta votación.',
                ]);
            }

            // Si ya hay participantes suficientes, el juego
            // debe admitir el número actual de jugadores.
            $participantCount = $current->participants()->count();

            if (
                $participantCount >= 2 &&
                (
                    $participantCount < (int) $game->min_players ||
                    $participantCount > (int) $game->max_players
                )
            ) {
                return back()->withErrors([
                    'game_id' => 'Este juego no admite el número de jugadores de la votación.',
                ]);
            }

            if ($current->candidates()->where('game_id', $game->id)->exists()) {
                return back()->withErrors([
                    'game_id' => 'Este juego ya está incluido en la votación.',
                ]);
            }

            if ($collectionToAttach !== null) {
                $current->gameCollections()->syncWithoutDetaching([$collectionToAttach]);
            }

            $current->candidates()->create(['game_id' => $game->id]);

            return redirect()
                ->route('polls.show', PollReturn::show($current))
                ->with('success', 'Juego añadido a la votación.');
        });
    }

    public function destroy(Request $request, Poll $poll, int $candidate): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless($poll->created_by === $userId, 403);

        return DB::transaction(function () use ($poll, $candidate, $userId) {
            $current = Poll::query()->whereKey($poll->id)
                ->where('created_by', $userId)->lockForUpdate()->firstOrFail();

            if ($current->status !== 'draft' || $current->tie_break_for_poll_id !== null
                || $current->votes()->exists()) {
                return back()->withErrors(['game_id' => 'Solo puedes quitar juegos de un borrador de votación.']);
            }

            $chosen = $current->candidates()->whereKey($candidate)->firstOrFail();
            $candidateCount = $current->candidates()->count();

            if ($candidateCount < 2) {
                return back()->withErrors(['game_id' => 'Añade otro juego antes de quitar el último candidato.']);
            }

            $chosen->delete();

            $slots = $current->requiredVoteCount($candidateCount);
            $maximum = max(1, min(3, $candidateCount - 2));
            if ($slots > $maximum) {
                $current->update([
                    'ranking_slots' => $maximum,
                    'single_choice' => $maximum === 1,
                ]);
            }

            return redirect()->route('polls.show', PollReturn::show($current))
                ->with('success', 'Juego retirado del borrador.');
        }, 3);
    }
}
