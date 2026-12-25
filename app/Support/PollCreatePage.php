<?php

namespace App\Support;

use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\Poll;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Formulario para crear una votación: jugadores, colecciones y juegos del
 * organizador, y lo que llega ya elegido desde una sesión o desde la
 * primera votación de la sesión.
 */
final class PollCreatePage
{
    /**
     * @param  array<string, mixed>|null  $meetupSource
     */
    public static function render(int $userId, Request $request, ?Poll $parentPoll, ?array $meetupSource): Response
    {
        /*
    |--------------------------------------------------------------------------
    | Jugadores
    |--------------------------------------------------------------------------
    */

        $players = Player::query()
            ->where('created_by', $userId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get([
                'id',
                'name',
            ]);

        /*
    |--------------------------------------------------------------------------
    | Colecciones del usuario
    |--------------------------------------------------------------------------
    */

        $collections =
            GameCollection::query()
                ->where(
                    'created_by',
                    $userId
                )
                ->withCount('games')
                ->orderByDesc(
                    'is_default'
                )
                ->orderBy('name')
                ->get();

        /*
    |--------------------------------------------------------------------------
    | Juegos que pertenecen al menos a una colección del usuario
    |--------------------------------------------------------------------------
    */

        $games = Game::query()
            ->where('is_active', true)

            ->whereHas(
                'collections',
                fn ($query) => $query->where(
                    'game_collections.created_by',
                    $userId
                )
            )

            ->with([
                /*
             * Necesitamos saber a qué colecciones
             * pertenece cada juego.
             */
                'collections' => fn ($query) => $query->where(
                    'game_collections.created_by',
                    $userId
                ),

                'idealPlayerCounts',

                'expansions' => function ($query) {
                    $query
                        ->where(
                            'is_active',
                            true
                        )
                        ->orderBy('name');
                },
            ])
            ->withCount(['plays as total_plays' => fn ($query) => $query
                ->where('created_by', $userId)])
            ->withMax(['plays as last_played_at' => fn ($query) => $query
                ->where('created_by', $userId)], 'played_at')

            ->orderBy('name')
            ->get()

            ->map(
                function (Game $game) {
                    $lastPlayedAt = $game->getAttribute('last_played_at');

                    return [
                        'id' => $game->id,

                        'name' => $game->name,

                        'image_url' => $game->image_url,

                        'min_players' => $game->min_players,

                        'max_players' => $game->max_players,

                        'min_playtime' => $game->min_playtime,

                        'max_playtime' => $game->max_playtime,

                        'complexity' => $game->complexity,

                        'game_mode' => $game->game_mode,

                        'game_modes' => $game->game_modes
                        ?? ($game->game_mode ? [$game->game_mode] : []),

                        /*
                    |--------------------------------------------------------------------------
                    | Colecciones de este juego
                    |--------------------------------------------------------------------------
                    */

                        'collection_ids' => $game
                            ->collections
                            ->pluck('id')
                            ->values(),

                        'ideal_player_counts' => $game->catalogPlayerRange()['ideal_player_counts'],

                        /*
                    |--------------------------------------------------------------------------
                    | Expansiones
                    |--------------------------------------------------------------------------
                    */

                        'expansions' => $game
                            ->expansions
                            ->map(
                                fn ($expansion) => [
                                    'id' => $expansion->id,

                                    'name' => $expansion->name,
                                ]
                            )
                            ->values(),

                        /*
                    |--------------------------------------------------------------------------
                    | Historial
                    |--------------------------------------------------------------------------
                    */

                        'total_plays' => (int) $game->getAttribute('total_plays'),

                        'last_played_at' => $lastPlayedAt
                            ? substr((string) $lastPlayedAt, 0, 10)
                            : null,
                    ];
                }
            )
            ->values();

        $candidateId = $request->integer('game_id');
        $collectionId = $request->integer('collection_id');

        return Inertia::render(
            'polls/create',
            [
                'players' => $players,

                'collections' => $collections
                    ->map(
                        fn ($collection) => [
                            'id' => $collection->id,

                            'name' => $collection->name,

                            'is_default' => $collection
                                ->is_default,

                            'games_count' => $collection
                                ->games_count,
                        ]
                    )
                    ->values(),

                'games' => $games,

                'initialCandidateId' => $parentPoll === null && $games->contains('id', $candidateId)
                    ? $candidateId
                    : null,
                'initialCollectionId' => $parentPoll === null && $meetupSource === null
                    && $collections->contains('id', $collectionId)
                        ? $collectionId
                        : null,
                'submissionKey' => (string) Str::uuid(),
                'meetupSource' => $meetupSource,
                'parentPoll' => $parentPoll
                    ? [
                        'id' => $parentPoll->id,
                        'name' => $parentPoll->name,
                        'player_ids' => $parentPoll->participants()
                            ->pluck('player_id')
                            ->filter()
                            ->values(),
                        'collection_ids' => $parentPoll->gameCollections()
                            ->pluck('game_collections.id')
                            ->values(),
                    ]
                    : null,
            ]
        );
    }

    /**
     * Datos de la sesión desde la que se prepara la votación: nombre
     * propuesto, juegos sugeridos e invitados que han confirmado ese juego.
     *
     * @return array<string, mixed>
     */
    public static function meetupSource(Meetup $meetup, int $slot, int $userId): array
    {
        $activity = $slot === 1 ? 'first_game' : 'second_game';

        $confirmedIds = $meetup->invitations()
            ->where($activity, 'yes')
            ->whereNotNull('responded_at')
            ->whereNotNull('player_id')
            ->pluck('player_id')
            ->all();

        return [
            'id' => $meetup->id,
            'slot' => $slot,
            'name' => $meetup->name,
            'game_suggestions' => MeetupGameSuggestions::forOrganizer($meetup, $slot),
            'poll_name' => Str::limit($meetup->name, 220, '')
                .' · '.MeetupPollSlots::name($slot),
            'player_ids' => Player::query()
                ->where('created_by', $userId)
                ->where('is_active', true)
                ->whereIn('id', $confirmedIds)
                ->orderBy('id')
                ->pluck('id')
                ->all(),
        ];
    }
}
