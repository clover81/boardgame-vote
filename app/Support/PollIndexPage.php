<?php

namespace App\Support;

use App\Models\GameCollection;
use App\Models\Player;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Listado de votaciones del organizador, con lo que se puede borrar o
 * preparar en cada una y las votaciones de sesiones a las que le invitan.
 */
final class PollIndexPage
{
    public static function render(User $user, Request $request): Response
    {
        $userId = $user->id;

        $collections = GameCollection::query()
            ->where('created_by', $userId)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'is_default']);

        $collectionId = $request->integer('collection_id') ?: null;
        if ($collectionId !== null && ! $collections->contains('id', $collectionId)) {
            $collectionId = null;
        }
        $status = $request->string('status')->toString();
        if (! in_array($status, ['draft', 'open', 'closed'], true)) {
            $status = '';
        }
        $search = trim($request->string('search')->toString());

        $polls = Poll::query()
            ->select([
                'id',
                'name',
                'token',
                'status',
                'created_by',
                'meetup_id',
                'meetup_slot',
                'parent_poll_id',
                'planned_second_game',
                'tie_break_for_poll_id',
                'tie_break_draw_winner_game_id',
                'single_choice',
                'ranking_slots',
                'scoring_version',
                'created_at',
            ])
            ->where('created_by', $userId)
            ->withCount([
                'participants',
                'candidates',
                'votes',
                'tieBreakPoll as tie_break_round_count',
            ])
            ->with([
                'meetup:id,created_by,name,has_second_game,starts_on,timezone,status',
                'meetup.polls' => fn ($query) => $query
                    ->where('created_by', $userId)
                    ->select(['id', 'meetup_id', 'meetup_slot', 'status']),
                'gameCollections' => fn ($query) => $query
                    ->where('game_collections.created_by', $userId)
                    ->select([
                        'game_collections.id',
                        'game_collections.name',
                    ]),
                'secondGamePoll' => fn ($query) => $query
                    ->where('created_by', $userId)
                    ->select(['id', 'parent_poll_id', 'status']),
                'firstGamePoll' => fn ($query) => $query
                    ->where('created_by', $userId)
                    ->select(['id', 'status']),
            ])
            ->when($collectionId, fn ($query, $collectionId) => $query
                ->whereHas('gameCollections', fn ($collectionQuery) => $collectionQuery
                    ->where('game_collections.id', $collectionId)
                    ->where('game_collections.created_by', $userId)))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->latest()
            // Juego 1 y juego 2 se crean en el mismo segundo: sin desempate
            // el orden cambia entre recargas según la base de datos.
            ->orderByDesc('id')
            ->get();

        // Una sola consulta para las partidas de votaciones propias.
        // Los indicadores públicos solo usan partidas del usuario,
        // pero el borrado protege cualquier partida vinculada.
        $playLinks = DB::table('plays')
            ->join('polls as played_poll', 'played_poll.id', '=', 'plays.poll_id')
            ->where('played_poll.created_by', $userId)
            ->select([
                'plays.poll_id',
                'plays.created_by as play_owner_id',
                'played_poll.parent_poll_id',
                'played_poll.tie_break_for_poll_id',
            ])
            ->distinct()
            ->get();

        $playedPollIds = $playLinks
            ->filter(fn ($play) => (int) $play->play_owner_id === (int) $userId)
            ->mapWithKeys(fn ($play) => [(int) ($play->tie_break_for_poll_id ?? $play->poll_id) => true])
            ->all();

        $allPlayedPollIds = $playLinks
            ->pluck('poll_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();

        $originalsWithPlayedSecondIds = $playLinks
            ->pluck('parent_poll_id')
            ->filter(fn ($id) => $id !== null)
            ->mapWithKeys(fn ($id) => [(int) $id => true])
            ->all();

        // Juego ganador de cada votación cerrada, para verlo sin entrar en
        // ella. Un desempate cuenta en su original. Todo en unas pocas
        // consultas para la lista entera.
        $decided = $polls->filter(fn (Poll $poll) => $poll->status === 'closed'
            && $poll->tie_break_for_poll_id === null)->values();
        $decided->load([
            'candidates:id,poll_id,game_id',
            'candidates.game:id,name',
            'tieBreakPoll:id,tie_break_for_poll_id,status,created_by,single_choice,ranking_slots,scoring_version',
            'tieBreakPoll.candidates:id,poll_id,game_id',
            'tieBreakPoll.candidates.game:id,name',
        ]);
        $decisionCounts = PollDecision::voteCountsWithTieBreaks($decided);
        $outcomes = $decided->mapWithKeys(function (Poll $poll) use ($decisionCounts) {
            $result = PollDecision::resolve($poll, $decisionCounts, $decisionCounts);

            return [$poll->id => [
                'winner' => $result['winner_id'] !== null
                    ? $poll->candidates->firstWhere('id', $result['winner_id'])?->game?->name
                    : null,
                'is_tied' => $result['is_tied'],
            ]];
        });

        // La lista agrupa por sesión; un desempate va con la de su original.
        $pollMeetups = $polls->mapWithKeys(fn (Poll $poll) => [
            $poll->id => $poll->meetup !== null
                ? ['id' => $poll->meetup->id, 'name' => $poll->meetup->name]
                : null,
        ]);

        $polls = $polls->map(function (Poll $poll) use (
            $playedPollIds,
            $allPlayedPollIds,
            $originalsWithPlayedSecondIds,
            $pollMeetups,
            $outcomes
        ) {
            $relatedIds = array_values(array_unique(array_filter([
                (int) $poll->parent_poll_id,
                (int) $poll->tie_break_for_poll_id,
            ])));

            $relatedHasPlay = collect($relatedIds)->contains(
                fn ($id) => isset($allPlayedPollIds[$id])
                    || isset($originalsWithPlayedSecondIds[$id])
            );

            $deleteBlockReason = match (true) {
                isset($allPlayedPollIds[(int) $poll->id]) => 'Tiene partidas registradas. No puede eliminarse.',
                $poll->secondGamePoll !== null => 'Elimina primero la votación de la segunda partida.',
                (int) $poll->getAttribute('tie_break_round_count') > 0 => 'Elimina primero su ronda de desempate.',
                $relatedHasPlay => 'Pertenece a una sesión con partidas registradas.',
                default => null,
            };

            $canPrepareSecondGame = $poll->meetup_id === null
                && $poll->parent_poll_id === null
                && $poll->secondGamePoll === null
                && $poll->planned_second_game
                && $poll->status === 'draft';

            $meetupPosition = $poll->meetupSessionPosition();
            $linkedPoll = $poll->parent_poll_id !== null
                ? $poll->firstGamePoll
                : $poll->secondGamePoll;
            if ($linkedPoll === null && $meetupPosition !== null) {
                $linkedPoll = $poll->meetup?->polls->firstWhere('meetup_slot', 3 - $meetupPosition);
            }

            return [
                'id' => $poll->id,
                'name' => $poll->name,
                'token' => $poll->token,
                'status' => $poll->status,
                'session_position' => $meetupPosition ?? match (true) {
                    $poll->parent_poll_id !== null => 2,
                    $poll->secondGamePoll !== null, $canPrepareSecondGame => 1,
                    default => null,
                },
                'can_prepare_second_game' => $canPrepareSecondGame,
                'prepare_second_meetup_game_url' => MeetupPollSlots::prepareSecondGameUrl($poll, $meetupPosition, $linkedPoll),
                'linked_poll_id' => $linkedPoll?->id,
                'linked_poll_status' => $linkedPoll?->status,
                'participants_count' => $poll->participants_count,
                'candidates_count' => $poll->candidates_count,
                'tie_break_for_poll_id' => $poll->tie_break_for_poll_id !== null
                    ? (int) $poll->tie_break_for_poll_id
                    : null,
                'has_registered_play' => isset(
                    $playedPollIds[(int) ($poll->tie_break_for_poll_id ?? $poll->id)]
                ),
                'created_at' => $poll->created_at?->toIso8601String(),
                // La fecha que importa es la de la sesión, no cuándo se creó.
                'meetup_date' => $poll->meetup?->starts_on?->toDateString(),
                'meetup' => $pollMeetups[$poll->id]
                    ?? ($poll->tie_break_for_poll_id !== null
                        ? ($pollMeetups[(int) $poll->tie_break_for_poll_id] ?? null)
                        : null),
                'votes_count' => (int) $poll->votes_count,
                'winner_game' => $outcomes[$poll->id]['winner'] ?? null,
                'is_tied' => $outcomes[$poll->id]['is_tied'] ?? false,
                'delete_block_reason' => $deleteBlockReason,
                'collections' => $poll->gameCollections
                    ->map(fn ($collection) => [
                        'id' => $collection->id,
                        'name' => $collection->name,
                    ])
                    ->values(),
            ];
        });

        return Inertia::render('polls/index', [
            'polls' => $polls,
            // Votaciones abiertas en sesiones de otros a las que le han invitado.
            'invitedVotes' => array_values(array_filter(
                FriendInvitations::forUser($user),
                fn (array $meetup) => $meetup['view'] === 'poll',
            )),
            // Amigo que no organiza: ni votaciones ni jugadores propios. Solo
            // ve sus votaciones abiertas, sin las herramientas del organizador.
            'guestOnly' => ! Poll::query()->where('created_by', $user->id)->exists()
                && ! Player::query()->where('created_by', $user->id)->exists(),
            'collections' => $collections,
            'filters' => [
                'collection_id' => $collectionId,
                'status' => $status,
                'search' => $search,
            ],
        ]);
    }
}
