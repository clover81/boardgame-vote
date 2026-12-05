<?php

namespace App\Http\Controllers;

use App\Models\Play;
use App\Models\Poll;
use App\Models\PollParticipant;
use App\Support\PollDecision;
use App\Notifications\PollVoteReceived;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PublicPollController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | MOSTRAR VOTACIÓN PÚBLICA
    |--------------------------------------------------------------------------
    */

    public function redirectParticipant(string $voteToken): RedirectResponse
    {
        $participant = PollParticipant::query()
            ->where('vote_token', $voteToken)
            ->with('poll:id,token')
            ->firstOrFail();

        abort_unless($participant->poll !== null && hash_equals($participant->vote_token, $voteToken), 404);

        return redirect()->route('vote.participant.show', [
            'token' => $participant->poll->token,
            'voteToken' => $participant->vote_token,
        ]);
    }

    public function showForParticipant(
        string $token,
        string $voteToken
    ): Response {
        $poll = Poll::where('token', $token)->firstOrFail();

        $participant = $poll->participants()
            ->where('vote_token', $voteToken)
            ->firstOrFail();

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

        return $this->renderPoll($poll, $participant)->with([
            'currentParticipantId' => $participant->id,
            'voteToken' => $participant->vote_token,
        ]);
    }

    public function showSharedResults(string $token): Response
    {
        $poll = Poll::query()->where('token', $token)->where('status', 'closed')->firstOrFail();
        $poll->setRelation('participants', collect());

        return $this->renderPoll($poll)->with([
            'currentParticipantId' => null,
            'voteToken' => null,
        ]);
    }

    private function renderPoll(Poll $poll, ?PollParticipant $participant = null): Response
    {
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
                ? \App\Support\PollTieBreakOutcome::forOriginal($poll)
                : null;

        $meetupPosition = $poll->meetupSessionPosition();

        return Inertia::render(
            'vote/show',
            [
                'poll' => [
                    'id' =>
                    $poll->id,

                    'name' =>
                    $poll->name,

                    'token' =>
                    $poll->token,

                    'status' =>
                    $poll->status,

                    'session_position' => $meetupPosition
                        ?? ($poll->parent_poll_id !== null ? 2 : ($poll->secondGamePoll()->exists() ? 1 : null)),

                    'single_choice' => (bool) $poll->single_choice,
                    'ranking_slots' => $poll->ranking_slots,
                    'required_vote_count' => $poll->requiredVoteCount($poll->candidates->count()),

                    'has_clear_winner' =>
                    $hasClearWinner,

                    'tie_break_outcome' => $tieBreakOutcome,

                    /*
                    |--------------------------------------------------------------------------
                    | PARTICIPANTES
                    |--------------------------------------------------------------------------
                    */

                    'participants' =>
                    $poll
                        ->participants
                        ->map(
                            function (
                                $participant
                            ) {
                                return [
                                    'id' =>
                                    $participant
                                        ->id,

                                    'display_name' =>
                                    $participant
                                        ->display_name,

                                    // Solo se comparte el color visual del jugador,
                                    // sin exponer la ficha privada ni su identificador.
                                    'color' => $participant->player?->color,

                                    /*
                                         * Necesitamos recuperar
                                         * los votos si entra de nuevo.
                                         */
                                    'votes' =>
                                    $participant
                                        ->votes
                                        ->map(
                                            fn(
                                                $vote
                                            ) => [
                                                'candidate_id' =>
                                                $vote
                                                    ->poll_candidate_id,

                                                'position' =>
                                                $vote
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

                    'candidates' =>
                    $poll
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
                                                    'participant_id' =>
                                                    $participant
                                                        ->id,

                                                    'display_name' =>
                                                    $participant
                                                        ->display_name,

                                                    'play_count' =>
                                                    0,

                                                    'tracked' =>
                                                    false,
                                                ];
                                            }

                                            $playCount = (int) ($playerCounts
                                                ?->get($participant->player_id)->play_count ?? 0);

                                            return [
                                                'participant_id' =>
                                                $participant
                                                    ->id,

                                                'display_name' =>
                                                $participant
                                                    ->display_name,

                                                'play_count' =>
                                                $playCount,

                                                'tracked' =>
                                                true,
                                            ];
                                        }
                                    )
                                    ->values();

                                return [
                                    'id' =>
                                    $candidate
                                        ->id,

                                    'note' => $participant !== null ? $candidate->note : null,

                                    /*
                                         * Aquí está la nueva
                                         * expansión prevista.
                                         */
                                    'expansion' =>
                                    $candidate
                                        ->expansion
                                        ? [
                                            'id' =>
                                            $candidate
                                                ->expansion
                                                ->id,

                                            'name' =>
                                            $candidate
                                                ->expansion
                                                ->name,
                                        ]
                                        : null,

                                    'game' => [
                                        'id' =>
                                        $candidate
                                            ->game
                                            ->id,

                                        'name' =>
                                        $candidate
                                            ->game
                                            ->name,

                                        'image_url' =>
                                        $candidate
                                            ->game
                                            ->image_url,

                                        'min_players' =>
                                        $candidate
                                            ->game
                                            ->min_players,

                                        'max_players' =>
                                        $candidate
                                            ->game
                                            ->max_players,

                                        'min_playtime' =>
                                        $candidate
                                            ->game
                                            ->min_playtime,

                                        'max_playtime' =>
                                        $candidate
                                            ->game
                                            ->max_playtime,

                                        'complexity' =>
                                        $candidate
                                            ->game
                                            ->complexity,

                                        'game_mode' =>
                                        $candidate
                                            ->game
                                            ->game_mode,

                                        'game_modes' =>
                                        $candidate->game->game_modes
                                            ?? ($candidate->game->game_mode
                                                ? [$candidate->game->game_mode]
                                                : []),

                                        'short_description' =>
                                        $candidate
                                            ->game
                                            ->short_description,

                                        'bgg_url' =>
                                        $candidate
                                            ->game
                                            ->bgg_url,

                                        'youtube_url' =>
                                        $candidate
                                            ->game
                                            ->youtube_url,

                                        'ideal_player_counts' =>
                                        $candidate
                                            ->game
                                            ->idealPlayerCounts
                                            ->pluck(
                                                'player_count'
                                            )
                                            ->values(),
                                    ],

                                    /*
                                        |--------------------------------------------------------------------------
                                        | HISTORIAL
                                        |--------------------------------------------------------------------------
                                        */

                                    'history' => [
                                        'total_plays' => (int) ($gameHistory->total_plays ?? 0),

                                        'last_played_at' => $gameHistory?->played_at?->format('Y-m-d'),

                                        'participants' =>
                                        $participantHistory,
                                    ],
                                ];
                            }
                        )
                        ->values(),
                ],

                'results' =>
                $results,

                'linkedSession' => $participant !== null ? $this->linkedSession($poll, $participant, $meetupPosition) : null,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | VOTAR
    |--------------------------------------------------------------------------
    */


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
    private function linkedSession(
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

    public function voteForParticipant(
        Request $request,
        string $token,
        string $voteToken
    ): RedirectResponse {
        return DB::transaction(function () use ($request, $token, $voteToken): RedirectResponse {
            $poll = Poll::where('token', $token)->lockForUpdate()->firstOrFail();

            $participant = $poll->participants()
                ->where('vote_token', $voteToken)
                ->firstOrFail();

            $participantUrl = route('vote.participant.show', [
                'token' => $token,
                'voteToken' => $voteToken,
            ]);

            if ($poll->status !== 'open') {
                return redirect($participantUrl)->withErrors([
                    'vote' => 'La votación ya no está abierta.',
                ]);
            }

            $candidateIds = $poll->candidates()->pluck('id');

            if ($candidateIds->isEmpty()) {
                return redirect($participantUrl)->withErrors([
                    'vote' => 'La votación no tiene juegos candidatos.',
                ]);
            }

            $validated = $request->validate([
                'first_candidate_id' => ['required', 'integer'],
                'second_candidate_id' => ['nullable', 'integer'],
                'third_candidate_id' => ['nullable', 'integer'],
                'single_choice' => ['sometimes', 'boolean'],
                'ranking_slots' => ['sometimes', 'integer', 'between:1,3'],
            ]);

            if (
                isset($validated['single_choice']) &&
                (bool) $validated['single_choice'] !== $poll->single_choice
            ) {
                return redirect($participantUrl)->withErrors([
                    'vote' => 'Ha cambiado el modo de votación. Revisa y confirma de nuevo.',
                ]);
            }

            $requiredCount = $poll->requiredVoteCount($candidateIds->count());

            if (
                isset($validated['ranking_slots']) &&
                (int) $validated['ranking_slots'] !== $requiredCount
            ) {
                return redirect($participantUrl)->withErrors([
                    'vote' => 'Ha cambiado el número de preferencias. Revisa tu voto.',
                ]);
            }

            $fields = [
                1 => 'first_candidate_id',
                2 => 'second_candidate_id',
                3 => 'third_candidate_id',
            ];

            $selected = [];

            for ($position = 1; $position <= $requiredCount; $position++) {
                $field = $fields[$position];

                if (empty($validated[$field])) {
                    return redirect($participantUrl)->withErrors([
                        $field => 'Debes seleccionar esta preferencia.',
                    ]);
                }

                $candidateId = (int) $validated[$field];

                abort_unless($candidateIds->contains($candidateId), 422);

                if (in_array($candidateId, $selected, true)) {
                    return redirect($participantUrl)->withErrors([
                        $field => $position === 2
                            ? 'La primera y segunda opción deben ser distintas.'
                            : 'No puedes elegir dos veces el mismo juego.',
                    ]);
                }

                $selected[] = $candidateId;
            }

            $notifyOrganizer = config('mail.poll_vote_notifications')
                && $participant->votes()->whereBetween('position', [1, $requiredCount])->count() < $requiredCount;

            // Sustituye el voto anterior de forma atómica.
            $participant->votes()->delete();

            foreach ($selected as $index => $candidateId) {
                $participant->votes()->create([
                    'poll_id' => $poll->id,
                    'poll_candidate_id' => $candidateId,
                    'position' => $index + 1,
                ]);
            }

            if ($notifyOrganizer) {
                $completed = $poll->participants()->withCompletedVote($requiredCount)->count();
                $notification = new PollVoteReceived(
                    $poll->id,
                    $poll->name,
                    $participant->display_name,
                    $completed,
                    $poll->participants()->count(),
                );

                DB::afterCommit(fn () => rescue(fn () => $poll->creator?->notify($notification)));
            }

            return redirect($participantUrl)->with('success', 'Voto guardado correctamente.');
        });
    }
}
