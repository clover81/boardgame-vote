<?php

namespace App\Support;

use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Formulario para registrar las partidas de una votación cerrada.
 *
 * Una ronda de desempate o una votación ya registrada redirigen.
 */
final class PlayFromPollPage
{
    public static function render(Request $request, Poll $poll): Response|RedirectResponse
    {
        $userId = (int) $request->user()->id;

        abort_unless(
            $poll->created_by ===
                $userId,
            403
        );

        abort_unless(
            $poll->status ===
                'closed',
            404
        );

        // La partida pertenece a la votación original,
        // no a la ronda auxiliar de desempate.
        if ($poll->tie_break_for_poll_id !== null) {
            return redirect()->route('plays.create-from-poll', [
                'poll' => $poll->tie_break_for_poll_id,
                ...PlayReturn::pollQuery($request),
            ]);
        }

        if (Play::forPollRegistration($poll)->exists()) {
            return redirect()
                ->route('polls.show', [$poll, ...PlayReturn::pollQuery($request)])
                ->withErrors([
                    'play' => 'Las partidas de esta votación ya han sido registradas.',
                ]);
        }

        /*
    |--------------------------------------------------------------------------
    | Cargar candidatos + expansión prevista
    |--------------------------------------------------------------------------
    */

        $poll->load([
            'participants:id,poll_id,player_id,display_name',
            'candidates.expansion:id,is_active',
            'candidates.game:id,name',
        ]);

        $decision = PollDecision::resolve($poll, PollDecision::voteCounts($poll->candidates->modelKeys()));
        $winnerCandidate = $poll->candidates->find($decision['winner_id']);
        $hasClearWinner = $winnerCandidate !== null;
        $hasRecordedVotes = $hasClearWinner || $decision['is_tied'];

        $initialGameId = $winnerCandidate?->game_id;
        $initialExpansionId = $winnerCandidate?->expansion?->is_active
            ? $winnerCandidate->expansion_id
            : null;

        $initialPlayerIds = $poll->participants
            ->pluck('player_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        // Mantener los participantes de la votación (incluidos los inactivos)
        // y ofrecer además los jugadores habituales activos de esta cuenta.
        // Los participantes iniciales siguen siendo exclusivamente los de la votación.
        $pollPlayers = $poll->participants
            ->filter(fn ($participant) => $participant->player_id !== null)
            ->map(fn ($participant) => [
                'id' => (int) $participant->player_id,
                'name' => $participant->display_name,
            ])
            ->values();

        $otherActivePlayers = Player::query()
            ->where('created_by', $userId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($player) => [
                'id' => (int) $player->id,
                'name' => $player->name,
            ]);

        $players = $pollPlayers
            ->concat($otherActivePlayers)
            ->unique('id')
            ->values();

        $candidates = $poll->candidates
            ->map(fn ($candidate) => [
                'id' => $candidate->id,
                'game' => [
                    'id' => $candidate->game_id,
                    'name' => $candidate->game->name,
                ],
                'planned_expansion_id' => $candidate->expansion?->is_active
                    ? $candidate->expansion_id
                    : null,
            ])
            ->values();

        $candidatesByGame = $poll->candidates->keyBy('game_id');

        $games = PlayForm::registrationGames($userId)
            ->get()
            ->map(function ($game) use ($candidatesByGame) {
                $candidate = $candidatesByGame->get($game->id);

                return [
                    'id' => $game->id,
                    'name' => $game->name,
                    'image_url' => $game->image_url,
                    'uses_team_result' => $game->usesTeamResult(),
                    'planned_expansion_id' => $candidate?->expansion?->is_active
                        ? $candidate->expansion_id
                        : null,
                    'expansions' => $game->expansions
                        ->map(fn ($expansion) => [
                            'id' => $expansion->id,
                            'name' => $expansion->name,
                        ])
                        ->values(),
                ];
            })
            ->values();

        if (! $games->contains('id', $initialGameId)) {
            $initialGameId = null;
            $initialExpansionId = null;
        }

        $meetup = $poll->meetup_id !== null
            ? $poll->meetup()->where('created_by', $userId)->first(['starts_on', 'timezone', 'status'])
            : null;
        $scheduledDate = $meetup?->starts_on?->toDateString();
        $initialPlayedAt = $scheduledDate !== null
            && $meetup->status !== 'cancelled'
            && $scheduledDate <= now($meetup->timezone)->toDateString()
                ? $scheduledDate
                : null;

        return Inertia::render('plays/create', [
            'poll' => [
                'id' => $poll->id,
                'name' => $poll->name,
                'has_clear_winner' => $hasClearWinner,
                'has_recorded_votes' => $hasRecordedVotes,
            ],
            'candidates' => $candidates,
            'players' => $players,
            'games' => $games,
            'initial_played_at' => $initialPlayedAt,
            'meetup_return_url' => PlayReturn::meetupRegistrationUrl($request, $poll->id),
            'defaults' => [
                'game_ids' => $initialGameId !== null
                    ? [$initialGameId]
                    : [],
                'expansion_ids' => $initialGameId !== null && $initialExpansionId !== null
                    ? [$initialGameId => $initialExpansionId]
                    : [],
                'player_ids' => $initialPlayerIds,
                'played_at' => $initialPlayedAt ?? now()->toDateString(),
            ],
        ]);
    }
}
