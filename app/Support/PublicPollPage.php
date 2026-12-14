<?php

namespace App\Support;

use App\Models\Play;
use App\Models\Poll;
use App\Models\PollParticipant;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página pública de una votación (vote/show), compartida por el enlace de
 * voto clásico, los resultados compartidos y el enlace personal de quedada.
 */
final class PublicPollPage
{
    public static function forParticipant(Poll $poll, PollParticipant $participant): Response
    {
        $participant->load('votes');

        // El historial de cada juego necesita a TODOS los jugadores de la
        // votación, no únicamente al participante que abre este enlace.
        // Por privacidad, solo incluimos los votos de quien está autenticado
        // mediante su token personal; nunca enviamos los votos de los demás.
        $allParticipants = $poll->participants()->with('player:id,color')->get();

        $allParticipants->each(function ($pollParticipant) use ($participant) {
            $pollParticipant->setRelation(
                'votes',
                $pollParticipant->id === $participant->id
                    ? $participant->votes
                    : $participant->votes->take(0)
            );
        });

        $poll->setRelation('participants', $allParticipants);

        return self::render($poll, $participant)->with([
            'currentParticipantId' => $participant->id,
            'voteToken' => $participant->vote_token,
        ]);
    }

    public static function sharedResults(Poll $poll): Response
    {
        $poll->setRelation('participants', collect());

        return self::render($poll)->with([
            'currentParticipantId' => null,
            'voteToken' => null,
        ]);
    }

    public static function render(Poll $poll, ?PollParticipant $participant = null): Response
    {
        UiPalette::useOwnerPalette($poll->created_by);

        /*
        |--------------------------------------------------------------------------
        | Cargar relaciones
        |--------------------------------------------------------------------------
        */

        $poll->loadMissing([
            'candidates.game.idealPlayerCounts',

            /*
             * Expansión prevista.
             */
            'candidates.expansion',
        ]);

        $historyByGame = collect();
        $historyByPlayer = collect();
        if ($participant !== null) {
            $history = Play::query()
                ->where('plays.created_by', $poll->created_by)
                ->whereIn('plays.game_id', $poll->candidates->pluck('game_id')->unique());

            $historyByGame = (clone $history)
                ->selectRaw('plays.game_id, COUNT(*) AS total_plays, MAX(plays.played_at) AS played_at')
                ->groupBy('plays.game_id')
                ->get()
                ->keyBy('game_id');

            $historyByPlayer = $history
                ->join('play_player', 'play_player.play_id', '=', 'plays.id')
                ->whereIn('play_player.player_id', $poll->participants->pluck('player_id')->filter()->unique())
                ->selectRaw('plays.game_id, play_player.player_id, COUNT(DISTINCT plays.id) AS play_count')
                ->groupBy('plays.game_id', 'play_player.player_id')
                ->get()
                ->groupBy('game_id')
                ->map(fn ($counts) => $counts->keyBy('player_id'));
        }

        $voteCounts = $poll->status === 'closed' ? PollDecision::voteCounts($poll->candidates->modelKeys()) : collect();

        /*
        |--------------------------------------------------------------------------
        | RESULTADOS
        |--------------------------------------------------------------------------
        */

        $results = PollDecision::classification($poll, $voteCounts);
        $hasClearWinner = $results->first()['is_winner'] ?? false;

        /*
        |--------------------------------------------------------------------------
        | VISTA
        |--------------------------------------------------------------------------
        */

        $tieBreakOutcome = $poll->status === 'closed'
            && $poll->tie_break_for_poll_id === null
                ? PollTieBreakOutcome::forOriginal($poll)
                : null;

        $meetupPosition = $poll->meetupSessionPosition();

        return Inertia::render(
            'vote/show',
            [
                'poll' => [
                    'id' => $poll->id,

                    'name' => $poll->name,

                    'token' => $poll->token,

                    'status' => $poll->status,

                    // Vencido sin votos sigue abierta, pero ya sin hora de cierre.
                    'voting_deadline_label' => $poll->status === 'open' && $poll->voting_deadline_at?->isFuture()
                        ? DeadlineLabel::for($poll->voting_deadline_at)
                        : null,

                    'session_position' => $meetupPosition
                        ?? ($poll->parent_poll_id !== null ? 2 : ($poll->secondGamePoll()->exists() ? 1 : null)),

                    'single_choice' => (bool) $poll->single_choice,
                    'ranking_slots' => $poll->ranking_slots,
                    'scoring_version' => (int) $poll->scoring_version,
                    'required_vote_count' => $poll->requiredVoteCount($poll->candidates->count()),

                    'has_clear_winner' => $hasClearWinner,

                    'tie_break_outcome' => $tieBreakOutcome,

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
                            ) {
                                return [
                                    'id' => $participant
                                        ->id,

                                    'display_name' => $participant
                                        ->display_name,

                                    // Solo se comparte el color visual del jugador,
                                    // sin exponer la ficha privada ni su identificador.
                                    'color' => $participant->player?->color,

                                    /*
                                         * Necesitamos recuperar
                                         * los votos si entra de nuevo.
                                         */
                                    'votes' => $participant
                                        ->votes
                                        ->map(
                                            fn (
                                                $vote
                                            ) => [
                                                'candidate_id' => $vote
                                                    ->poll_candidate_id,

                                                'position' => $vote
                                                    ->position,
                                            ]
                                        )
                                        ->values(),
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
                            ) use (
                                $poll,
                                $historyByGame,
                                $historyByPlayer,
                                $participant
                            ) {
                                $gameHistory = $historyByGame->get($candidate->game_id);
                                $playerCounts = $historyByPlayer->get($candidate->game_id);

                                /*
                                    |--------------------------------------------------------------------------
                                    | HISTORIAL DE LOS JUGADORES DE HOY
                                    |--------------------------------------------------------------------------
                                    */

                                $participantHistory =
                                    $poll
                                        ->participants
                                        ->map(
                                            function (
                                                $participant
                                            ) use (
                                                $playerCounts
                                            ) {
                                                /*
                                                     * Participantes públicos
                                                     * sin Player asociado.
                                                     */
                                                if (
                                                    $participant
                                                        ->player_id ===
                                                    null
                                                ) {
                                                    return [
                                                        'participant_id' => $participant
                                                            ->id,

                                                        'display_name' => $participant
                                                            ->display_name,

                                                        'play_count' => 0,

                                                        'tracked' => false,
                                                    ];
                                                }

                                                $playCount = (int) ($playerCounts
                                                    ?->get($participant->player_id)->play_count ?? 0);

                                                return [
                                                    'participant_id' => $participant
                                                        ->id,

                                                    'display_name' => $participant
                                                        ->display_name,

                                                    'play_count' => $playCount,

                                                    'tracked' => true,
                                                ];
                                            }
                                        )
                                        ->values();

                                return [
                                    'id' => $candidate
                                        ->id,

                                    'note' => $participant !== null ? $candidate->note : null,

                                    /*
                                         * Aquí está la nueva
                                         * expansión prevista.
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

                                        'game_modes' => $candidate->game->game_modes
                                            ?? ($candidate->game->game_mode
                                                ? [$candidate->game->game_mode]
                                                : []),

                                        'short_description' => $candidate
                                            ->game
                                            ->short_description,

                                        'bgg_url' => $candidate
                                            ->game
                                            ->bgg_url,

                                        'youtube_url' => $candidate
                                            ->game
                                            ->youtube_url,

                                        'ideal_player_counts' => $candidate->game->catalogPlayerRange()['ideal_player_counts'],
                                    ],

                                    /*
                                        |--------------------------------------------------------------------------
                                        | HISTORIAL
                                        |--------------------------------------------------------------------------
                                        */

                                    'history' => [
                                        'total_plays' => (int) ($gameHistory->total_plays ?? 0),

                                        'last_played_at' => $gameHistory?->played_at?->format('Y-m-d'),

                                        'participants' => $participantHistory,
                                    ],
                                ];
                            }
                        )
                        ->values(),
                ],

                'results' => $results,

                'linkedSession' => $participant !== null ? self::linkedSession($poll, $participant, $meetupPosition) : null,
            ]
        );
    }

    /**
     * Juegos consultables de la otra votación de la sesión.
     * No incluye enlaces personales ni votos individuales.
     *
     * @return array{
     *     name: string, status: 'open'|'closed', is_tied: bool, session_position: 1|2,
     *     candidates: Collection<int, covariant array{
     *         id: int, is_winner: bool, note: string|null, expansion_name: string|null,
     *         game: array{
     *             name: string, image_url: string|null, min_players: int, max_players: int,
     *             min_playtime: int|null, max_playtime: int|null, short_description: string|null,
     *             youtube_url: string|null, bgg_url: string|null
     *         }
     *     }>
     * }|null
     */
    private static function linkedSession(
        Poll $poll,
        PollParticipant $participant,
        ?int $meetupPosition
    ): ?array {
        $relation = $poll->parent_poll_id !== null
            ? $poll->firstGamePoll()
            : $poll->secondGamePoll();

        $linked = $relation
            ->where('created_by', $poll->created_by)
            ->first();

        $otherPosition = $poll->parent_poll_id !== null ? 1 : 2;

        if (
            $linked === null
            && $meetupPosition !== null
            && $poll->status === 'closed'
            && $participant->player_id !== null
        ) {
            $otherPosition = $meetupPosition === 1 ? 2 : 1;
            $linked = $poll->otherMeetupPollQuery($meetupPosition)
                ->where('status', 'closed')
                ->whereHas('participants', fn ($query) => $query->where('player_id', $participant->player_id))
                ->first();
        }

        $status = $linked?->status;
        if ($linked === null || ! in_array($status, ['open', 'closed'], true)) {
            return null;
        }

        $linked->load([
            'candidates.game',
            'candidates.expansion',
        ]);

        $decision = $status === 'closed'
            ? PollDecision::resolve($linked, PollDecision::voteCounts($linked->candidates->modelKeys()))
            : ['winner_id' => null, 'is_tied' => false];
        $winnerId = $decision['winner_id'];

        return [
            'name' => $linked->name,
            'status' => $status,
            'is_tied' => $decision['is_tied'],
            'session_position' => $otherPosition,
            'candidates' => $linked->candidates
                ->filter(fn ($candidate) => $candidate->game !== null)
                ->sortByDesc(fn ($candidate) => $candidate->id === $winnerId)
                ->map(fn ($candidate) => [
                    'id' => $candidate->id,
                    'is_winner' => $candidate->id === $winnerId,
                    'note' => $candidate->note,
                    'expansion_name' => $candidate->expansion?->name,
                    'game' => [
                        'name' => $candidate->game->name,
                        'image_url' => $candidate->game->image_url,
                        'min_players' => $candidate->game->min_players,
                        'max_players' => $candidate->game->max_players,
                        'min_playtime' => $candidate->game->min_playtime,
                        'max_playtime' => $candidate->game->max_playtime,
                        'short_description' => $candidate->game->short_description,
                        'youtube_url' => $candidate->game->youtube_url,
                        'bgg_url' => $candidate->game->bgg_url,
                    ],
                ])
                ->values(),
        ];
    }
}
