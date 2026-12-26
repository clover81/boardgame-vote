<?php

namespace App\Support;

use App\Models\Game;
use App\Models\MeetupInvitation;
use App\Models\Play;
use App\Models\Poll;
use App\Models\PollParticipant;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página de una votación para su organizador: participantes, candidatos,
 * resultados, partidas registradas y lo que todavía se puede cambiar.
 */
final class PollShowPage
{
    public static function render(Poll $poll, User $user): Response
    {
        /*
    |--------------------------------------------------------------------------
    | Seguridad
    |--------------------------------------------------------------------------
    */

        abort_unless(
            $poll->created_by ===
                $user->id,
            403
        );

        /*
    |--------------------------------------------------------------------------
    | Cargar datos
    |--------------------------------------------------------------------------
    */

        $poll->load([
            'participants.player:id,color',

            'gameCollections',

            'candidates.game.idealPlayerCounts',

            /*
         * Expansión prevista para el candidato.
         */
            'candidates.expansion',
        ]);

        $meetupAttendance = null;
        $addableGuests = [];
        $leavingParticipants = [];

        if ($poll->meetup_id !== null && in_array($poll->status, ['draft', 'open'], true)) {
            $availableInvitations = MeetupInvitation::query()
                ->where('meetup_id', $poll->meetup_id)
                ->whereHas('meetup', fn ($query) => $query->where('created_by', $poll->created_by))
                ->whereHas('player', fn ($query) => $query
                    ->where('created_by', $poll->created_by)
                    ->where('is_active', true))
                ->with('meetup:id,status')
                ->orderBy('display_name')
                ->get(['id', 'meetup_id', 'player_id', 'display_name', 'first_game', 'second_game', 'responded_at']);

            $meetupAttendance = MeetupPollAttendance::differences($poll, $availableInvitations);
            // Con la votación abierta también: quien confirma tarde puede votar.
            if ($poll->tie_break_for_poll_id === null
                && $availableInvitations->first()?->meetup?->status !== 'cancelled') {
                $addableGuests = $meetupAttendance['missing_invitations']
                    ->map(fn (MeetupInvitation $guest) => $guest->only(['id', 'display_name']))
                    ->values()->all();
            }

            // Quien ya no viene sigue contando en la votación abierta hasta
            // que el organizador lo quite (con sus votos).
            if ($poll->status === 'open' && $poll->tie_break_for_poll_id === null) {
                $leavingParticipants = $meetupAttendance['unconfirmed_participants']
                    ->map(fn (PollParticipant $participant) => [
                        'id' => $participant->id,
                        'display_name' => $participant->display_name,
                        'voted' => $participant->votes()->exists(),
                    ])->values()->all();
            }
            unset($meetupAttendance['missing_invitations'], $meetupAttendance['unconfirmed_participants']);
        }

        /*
    |--------------------------------------------------------------------------
    | Participantes que ya han votado completamente
    |--------------------------------------------------------------------------
    */

        $candidateCount = $poll->candidates->count();
        $requiredVoteCount = $poll->requiredVoteCount($candidateCount);

        $completedParticipants = $poll->participants()
            ->withCompletedVote($requiredVoteCount)
            ->pluck('id')
            ->flip();
        $votedParticipants = $completedParticipants->count();

        /*
    |--------------------------------------------------------------------------
    | Resultados
    |--------------------------------------------------------------------------
    */

        $voteCounts = $poll->status === 'closed'
            ? PollDecision::voteCounts($poll->candidates->modelKeys())
            : collect();
        $results = PollDecision::classification($poll, $voteCounts);
        $hasClearWinner = $results->first()['is_winner'] ?? false;

        $winnerGameId = $hasClearWinner
            ? ($results->first()['game']['id'] ?? null)
            : null;
        $tieBreakOutcome = $poll->tie_break_for_poll_id === null
            ? PollTieBreakOutcome::forOriginal($poll)
            : null;

        if ($winnerGameId === null && isset($tieBreakOutcome['winner']['game_id'])) {
            $winnerGameId = (int) $tieBreakOutcome['winner']['game_id'];
        }

        $canDrawTieBreak = $poll->status === 'closed'
            && $poll->tie_break_for_poll_id === null
            && $tieBreakOutcome !== null
            && $tieBreakOutcome['status'] === 'closed'
            && $tieBreakOutcome['winner'] === null
            && $tieBreakOutcome['has_counted_votes'];

        $originalPoll = $poll->tie_break_for_poll_id !== null
            ? Poll::query()
                ->where('created_by', $poll->created_by)
                ->find($poll->tie_break_for_poll_id, ['id', 'name', 'created_by'])
            : null;

        $canCreateTieBreak = $poll->status === 'closed'
            && $poll->tie_break_for_poll_id === null
            && $tieBreakOutcome === null
            && ! $hasClearWinner
            && $results->where('is_top_tie', true)->count() > 1;

        $candidateGameIds = $poll->candidates->pluck('game_id');
        $roundIds = match (true) {
            $originalPoll !== null => [$poll->id],
            $tieBreakOutcome !== null => [$tieBreakOutcome['poll_id']],
            default => [],
        };

        $registeredPlays = Play::forPollRegistration($originalPoll ?? $poll, $roundIds)
            ->with(['game', 'expansion', 'players'])
            ->orderBy('id')
            ->get();
        $registeredPlay = $registeredPlays->first();

        $linkedPoll = $poll->parent_poll_id !== null
            ? Poll::query()
                ->where('created_by', $poll->created_by)
                ->find($poll->parent_poll_id)
            : Poll::query()
                ->where('created_by', $poll->created_by)
                ->where('parent_poll_id', $poll->id)
                ->first();

        $meetupPosition = $poll->meetupSessionPosition();
        if ($linkedPoll === null && $meetupPosition !== null) {
            $linkedPoll = $poll->otherMeetupPollQuery($meetupPosition)->first(['id', 'name', 'status']);
        }

        // Rehacer: borrar esta votación de la sesión y volver a prepararla.
        $canRedo = $poll->meetup_id !== null && $poll->tie_break_for_poll_id === null;
        $redoBlockReason = ! $canRedo ? null : match (true) {
            $poll->plays()->exists() => 'Ya tiene una partida registrada, así que se conserva.',
            $poll->secondGamePoll()->exists() => 'Rehaz primero la votación de la segunda partida.',
            $poll->tieBreakPoll()->exists() => 'Elimina primero su ronda de desempate.',
            $poll->parent_poll_id !== null && Play::query()->where('poll_id', $poll->parent_poll_id)->exists() => 'Pertenece a una sesión con partidas registradas.',
            default => null,
        };

        /*
    |--------------------------------------------------------------------------
    | Vista
    |--------------------------------------------------------------------------
    */

        // Ampliar una votación solo antes de recibir el primer voto.
        $canAddCandidates = in_array($poll->status, ['draft', 'open'], true)
            && $poll->tie_break_for_poll_id === null
            && ! $poll->votes()->exists();
        $meetup = $canAddCandidates && $poll->meetup_slot !== null ? $poll->meetup : null;
        $gameSuggestions = $meetup !== null && $meetup->created_by === (int) $poll->created_by
            ? MeetupGameSuggestions::forOrganizer($meetup, $poll->meetup_slot) : [];

        $participantCount = $poll->participants->count();
        $openingCapacity = $poll->status === 'draft' && $participantCount >= 2
            ? PollCandidateCapacity::issues($poll, $participantCount)
            : null;
        $additionCapacity = $addableGuests !== []
            ? PollCandidateCapacity::issues($poll, $participantCount + 1)
            : null;

        $availableGames = collect();
        if ($canAddCandidates) {
            $collectionIds = $poll->gameCollections
                ->where('created_by', $user->id)
                ->pluck('id');

            $inPollCollections = fn ($query) => $query
                ->where('game_collections.created_by', $user->id)
                ->whereIn('game_collections.id', $collectionIds);
            $proposedGameIds = $poll->status === 'draft' ? array_keys($gameSuggestions) : [];

            $availableGames = Game::query()
                ->select(['id', 'name', 'image_url', 'min_players', 'max_players'])
                ->withExists(['collections as in_poll_collections' => $inPollCollections])
                ->where('is_active', true)
                ->when($participantCount >= 2, fn ($query) => $query
                    ->where('min_players', '<=', $participantCount)
                    ->where('max_players', '>=', $participantCount))
                ->whereNotIn('id', $candidateGameIds)
                ->where(fn ($query) => $query
                    ->whereHas('collections', $inPollCollections)
                    ->orWhereIntegerInRaw('games.id', $proposedGameIds))
                ->orderBy('name')
                ->get();
        }

        return Inertia::render(
            'polls/show',
            [
                'canAddCandidates' => $canAddCandidates,
                'canRemoveCandidates' => $canAddCandidates && $poll->status === 'draft' && $candidateCount > 1,
                'canRemoveParticipants' => $canAddCandidates && $poll->status === 'draft'
                    && $poll->meetup_id !== null && $poll->participants->count() > 1,
                'canChangeVotingMode' => $canAddCandidates,
                'availableGames' => $availableGames,
                'sharedResultsUrl' => $poll->status === 'closed'
                    ? URL::signedRoute('vote.results.show', ['token' => $poll->token], absolute: false)
                    : null,
                'poll' => [
                    'id' => $poll->id,

                    'name' => $poll->name,

                    'token' => $poll->token,

                    'status' => $poll->status,

                    // Plazo para votar, en hora de Madrid para el formulario.
                    'voting_deadline' => $poll->voting_deadline_at
                        ?->setTimezone('Europe/Madrid')
                        ->format('Y-m-d\TH:i'),
                    'voting_deadline_label' => $poll->voting_deadline_at !== null
                        ? DeadlineLabel::for($poll->voting_deadline_at)
                        : null,
                    'voting_deadline_passed' => $poll->voting_deadline_at?->isPast() ?? false,

                    'is_second_game' => $poll->parent_poll_id !== null,
                    'session_position' => $meetupPosition
                        ?? ($poll->parent_poll_id !== null ? 2 : ($linkedPoll !== null ? 1 : null)),
                    'planned_second_game' => (bool) $poll->planned_second_game,

                    'can_create_tie_break' => $canCreateTieBreak,

                    'redo' => $canRedo ? [
                        'block_reason' => $redoBlockReason,
                        'requires_word' => $poll->status !== 'draft' || $poll->votes()->exists(),
                    ] : null,

                    'tie_break_poll' => $tieBreakOutcome !== null ? [
                        'id' => $tieBreakOutcome['poll_id'],
                        'status' => $tieBreakOutcome['status'],
                    ] : null,

                    'original_poll' => $originalPoll ? [
                        'id' => $originalPoll->id,
                        'name' => $originalPoll->name,
                    ] : null,

                    'linked_poll' => $linkedPoll
                        ? [
                            'id' => $linkedPoll->id,
                            'name' => $linkedPoll->name,
                            'status' => $linkedPoll->status,
                        ]
                        : null,

                    'meetup_id' => $poll->meetup_id,
                    'game_suggestions' => $gameSuggestions,
                    'prepare_second_meetup_game_url' => MeetupPollSlots::prepareSecondGameUrl($poll, $meetupPosition, $linkedPoll),
                    'meetup_attendance' => $meetupAttendance,
                    // Solo merece la pena recargar mientras los invitados aún pueden cambiar respuestas y propuestas.
                    'meetup_accepts_responses' => $poll->status === 'draft' && $poll->meetup?->acceptsResponses() === true,
                    'addable_meetup_guests' => $addableGuests,
                    'leaving_meetup_participants' => $leavingParticipants,
                    // En un borrador se cambian los juegos antes; abierta, se
                    // avisa y decide el organizador para que pueda votar.
                    'meetup_guest_addition_error' => $poll->status === 'draft' ? ($additionCapacity['message'] ?? null) : null,
                    'meetup_guest_addition_warning' => $poll->status === 'open' ? ($additionCapacity['message'] ?? null) : null,
                    'opening_candidate_error' => $openingCapacity['message'] ?? null,
                    'opening_meetup_error' => $poll->status === 'draft'
                        ? MeetupPollSlots::openingError($poll, $poll->meetup)
                        : null,
                    'addition_incompatible_candidate_ids' => $additionCapacity['candidate_ids'] ?? [],
                    'opening_incompatible_candidate_ids' => $openingCapacity['candidate_ids'] ?? [],

                    'can_add_second_game' => $poll->meetup_id === null
                        && $poll->parent_poll_id === null
                        && $poll->tie_break_for_poll_id === null
                        && $poll->status === 'draft'
                        && $linkedPoll === null,

                    'participants_count' => $poll
                        ->participants
                        ->count(),

                    'voted_participants_count' => $votedParticipants,

                    'required_votes' => $requiredVoteCount,

                    'candidate_count' => $candidateCount,

                    'single_choice' => (bool) $poll->single_choice,
                    'ranking_slots' => $poll->ranking_slots,
                    'scoring_version' => (int) $poll->scoring_version,

                    'required_vote_count' => $requiredVoteCount,

                    'has_clear_winner' => $hasClearWinner,

                    'tie_break_outcome' => $tieBreakOutcome,
                    'can_draw_tie_break' => $canDrawTieBreak,

                    'plays' => $registeredPlays->map(fn ($play) => [
                        'id' => $play->id,
                        'played_at' => $play->played_at->format('Y-m-d'),
                        'team_result' => $play->team_result,
                        'team_score' => PlayScores::present($play->team_score),
                        'game' => [
                            'id' => $play->game->id,
                            'name' => $play->game->name,
                        ],
                        'expansion' => $play->expansion
                            ? [
                                'id' => $play->expansion->id,
                                'name' => $play->expansion->name,
                            ]
                            : null,
                        'players' => $play->players->map(fn ($player) => [
                            'id' => $player->id,
                            'name' => $player->name,
                            'is_winner' => $play->isIndividualWinner($player),
                            'score' => PlayScores::participantScore($player),
                        ])->values(),
                    ])->values(),

                    'registered_play' => $registeredPlay
                        ? [
                            'id' => $registeredPlay->id,
                            'played_at' => $registeredPlay->played_at->format('Y-m-d'),
                            'team_result' => $registeredPlay->team_result,
                            'game' => [
                                'id' => $registeredPlay->game->id,
                                'name' => $registeredPlay->game->name,
                                'image_url' => $registeredPlay->game->image_url,
                            ],
                            'expansion' => $registeredPlay->expansion
                                ? [
                                    'id' => $registeredPlay->expansion->id,
                                    'name' => $registeredPlay->expansion->name,
                                ]
                                : null,
                            'players' => $registeredPlay->players
                                ->map(fn ($player) => [
                                    'id' => $player->id,
                                    'name' => $player->name,
                                    'is_winner' => $registeredPlay->isIndividualWinner($player),
                                ])
                                ->values(),
                            'was_candidate' => $candidateGameIds->contains($registeredPlay->game_id),
                            'was_winner' => $winnerGameId !== null
                                && $winnerGameId === $registeredPlay->game_id,
                        ]
                        : null,

                    'collections' => $poll
                        ->gameCollections
                        ->map(
                            fn ($collection) => [
                                'id' => $collection->id,

                                'name' => $collection->name,
                            ]
                        )
                        ->values(),

                    /*
                |--------------------------------------------------------------------------
                | PARTICIPANTES
                |--------------------------------------------------------------------------
                */

                    'participants' => $poll
                        ->participants
                        ->map(
                            function (
                                $participant
                            ) use (
                                $completedParticipants
                            ) {
                                return [
                                    'id' => $participant
                                        ->id,

                                    'display_name' => $participant
                                        ->display_name,

                                    'color' => $participant->player?->color,

                                    'vote_token' => $participant
                                        ->vote_token,

                                    'has_voted' => $completedParticipants->has($participant->id),
                                ];
                            }
                        )
                        ->values(),

                    /*
                |--------------------------------------------------------------------------
                | CANDIDATOS
                |--------------------------------------------------------------------------
                */

                    'candidates' => $poll
                        ->candidates
                        ->map(
                            function (
                                $candidate
                            ) {
                                return [
                                    'id' => $candidate
                                        ->id,

                                    'note' => $candidate
                                        ->note,

                                    /*
                                     * Expansión prevista.
                                     */
                                    'expansion' => $candidate
                                        ->expansion
                                        ? [
                                            'id' => $candidate
                                                ->expansion
                                                ->id,

                                            'name' => $candidate
                                                ->expansion
                                                ->name,
                                        ]
                                        : null,

                                    'game' => [
                                        'id' => $candidate
                                            ->game
                                            ->id,

                                        'name' => $candidate
                                            ->game
                                            ->name,

                                        'image_url' => $candidate
                                            ->game
                                            ->image_url,

                                        'min_players' => $candidate
                                            ->game
                                            ->min_players,

                                        'max_players' => $candidate
                                            ->game
                                            ->max_players,

                                        'min_playtime' => $candidate
                                            ->game
                                            ->min_playtime,

                                        'max_playtime' => $candidate
                                            ->game
                                            ->max_playtime,

                                        'complexity' => $candidate
                                            ->game
                                            ->complexity,

                                        'game_mode' => $candidate
                                            ->game
                                            ->game_mode,

                                        'short_description' => $candidate
                                            ->game
                                            ->short_description,

                                        'ideal_player_counts' => $candidate->game->catalogPlayerRange()['ideal_player_counts'],
                                    ],
                                ];
                            }
                        )
                        ->values(),
                ],

                'has_clear_winner' => $hasClearWinner,

                'results' => $results,
            ]
        );
    }
}
