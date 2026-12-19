<?php

namespace App\Actions\Polls;

use App\Models\Expansion;
use App\Models\Game;
use App\Models\GameCollection;
use App\Models\Meetup;
use App\Models\Player;
use App\Models\Poll;
use App\Support\MeetupPollSlots;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Crea una votación en borrador con sus colecciones, participantes y
 * candidatos, comprobando que todo pertenece al usuario.
 *
 * Devuelve la votación creada (o la ya guardada con la misma clave de
 * envío) o, si la quedada ya no la admite, la redirección que lo explica.
 */
final class CreatePoll
{
    /**
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException
     */
    public function handle(int $userId, array $validated): Poll|RedirectResponse
    {
        $submissionKey = $validated['submission_key'] ?? null;

        /*
         * Normalizamos IDs.
         */
        $collectionIds =
            collect(
                (array) $validated[
                    'collection_ids'
                ]
            )
                ->map(
                    fn ($id) => (int) $id
                )
                ->unique()
                ->values();

        $playerIds =
            collect(
                (array) $validated[
                    'player_ids'
                ]
            )
                ->map(
                    fn ($id) => (int) $id
                )
                ->unique()
                ->values();

        $candidateIds =
            collect(
                (array) $validated[
                    'candidate_ids'
                ]
            )
                ->map(
                    fn ($id) => (int) $id
                )
                ->unique()
                ->values();

        /*
         * 1. Las colecciones tienen que ser
         * realmente del usuario.
         */
        $ownedCollectionIds =
            GameCollection::query()
                ->where(
                    'created_by',
                    $userId
                )
                ->whereIn(
                    'id',
                    $collectionIds
                )
                ->pluck('id')
                ->map(
                    fn ($id) => (int) $id
                );

        if (
            $ownedCollectionIds->count()
            !== $collectionIds->count()
        ) {
            throw ValidationException::withMessages([
                'collection_ids' => 'Alguna de las colecciones seleccionadas no está disponible.',
            ]);
        }

        /*
         * 2. Los jugadores deben pertenecer al usuario,
         * existir y estar activos.
         */
        $validPlayerIds =
            Player::query()
                ->where('created_by', $userId)
                ->where(
                    'is_active',
                    true
                )
                ->whereIn(
                    'id',
                    $playerIds
                )
                ->pluck('id');

        if (
            $validPlayerIds->count()
            !== $playerIds->count()
        ) {
            throw ValidationException::withMessages([
                'player_ids' => 'Alguno de los jugadores seleccionados no está disponible.',
            ]);
        }

        /*
         * 3. Cada juego candidato debe:
         *
         * - estar activo
         * - estar dentro de alguna de las
         *   colecciones seleccionadas
         * - pertenecer al contexto del usuario
         */
        $validCandidateIds =
            Game::query()
                ->where(
                    'is_active',
                    true
                )
                ->where('min_players', '<=', $playerIds->count())
                ->where('max_players', '>=', $playerIds->count())
                ->whereIn(
                    'id',
                    $candidateIds
                )
                ->whereHas(
                    'collections',
                    function (
                        $query
                    ) use (
                        $ownedCollectionIds,
                        $userId
                    ) {
                        $query
                            ->where(
                                'game_collections.created_by',
                                $userId
                            )
                            ->whereIn(
                                'game_collections.id',
                                $ownedCollectionIds
                            );
                    }
                )
                ->pluck('id')
                ->map(
                    fn ($id) => (int) $id
                );

        if (
            $validCandidateIds->count()
            !== $candidateIds->count()
        ) {
            throw ValidationException::withMessages([
                'candidate_ids' => 'Algún juego candidato no está disponible para las colecciones o el número de jugadores seleccionados.',
            ]);
        }

        /*
         * 4. Validamos juego ↔ expansión.
         *
         * No basta con que la expansión exista:
         * tiene que pertenecer precisamente
         * al juego candidato.
         */
        foreach (
            $candidateIds as $gameId
        ) {
            $expansionId =
                $validated[
                    'candidate_expansion_ids'
                ][$gameId]
                ?? null;

            if (! $expansionId) {
                continue;
            }

            $validExpansion =
                Expansion::query()
                    ->whereKey(
                        $expansionId
                    )
                    ->where(
                        'game_id',
                        $gameId
                    )
                    ->where(
                        'is_active',
                        true
                    )
                    ->exists();

            if (! $validExpansion) {
                throw ValidationException::withMessages([
                    "candidate_expansion_ids.$gameId" => 'La expansión seleccionada no pertenece a este juego.',
                ]);
            }
        }

        /*
         * Todo validado.
         * Cada juego es una votación independiente.
         */
        $parentPollId = isset($validated['parent_poll_id'])
            ? (int) $validated['parent_poll_id']
            : null;

        if ($parentPollId !== null && ! empty($validated['create_second_game'])) {
            throw ValidationException::withMessages([
                'parent_poll_id' => 'Una sesión admite como máximo dos votaciones.',
            ]);
        }

        $suggestedSlots = Poll::suggestedRankingSlots(
            $playerIds->count(),
            $candidateIds->count()
        );

        // Evitar puntuar todos los juegos cuando hay varios.
        $maximumSlots = max(
            1,
            min(3, $candidateIds->count() - 1)
        );

        $rankingSlots = isset($validated['ranking_slots'])
            ? (int) $validated['ranking_slots']
            : $suggestedSlots;

        if ($rankingSlots > $maximumSlots) {
            throw ValidationException::withMessages([
                'ranking_slots' => 'El número de preferencias es demasiado alto para los juegos candidatos.',
            ]);
        }

        try {
            $poll = DB::transaction(
                function () use (
                    $validated,
                    $userId,
                    $ownedCollectionIds,
                    $playerIds,
                    $candidateIds,
                    $parentPollId,
                    $rankingSlots,
                    $submissionKey
                ) {
                    $meetup = null;
                    $meetupSlot = null;

                    if (! empty($validated['meetup_id'])) {
                        $meetup = Meetup::query()
                            ->whereKey($validated['meetup_id'])
                            ->where('created_by', $userId)
                            ->lockForUpdate()
                            ->firstOrFail();

                        $meetupSlot = (int) $validated['meetup_slot'];

                        $existing = MeetupPollSlots::poll(
                            $meetup,
                            $meetupSlot
                        )->first();

                        if ($existing) {
                            if (
                                $submissionKey !== null
                                && $existing->submission_key === $submissionKey
                            ) {
                                return $existing;
                            }

                            Inertia::flash('toast', [
                                'type' => 'info',
                                'message' => 'Esta partida ya tenía una votación. Se ha conservado la que estaba guardada.',
                            ]);

                            return redirect()->route('polls.show', $existing);
                        }

                        $preparationError = MeetupPollSlots::preparationError($meetup, $meetupSlot);
                        if ($preparationError !== null) {
                            return redirect()->route('meetups.show', $meetup)
                                ->withFragment('preparar-juegos')
                                ->with('error', $preparationError);
                        }

                        if (! empty($validated['create_second_game'])) {
                            throw ValidationException::withMessages([
                                'meetup_id' => 'Prepara cada votación desde su quedada.',
                            ]);
                        }

                        $expectedParentId = MeetupPollSlots::parent(
                            $meetup,
                            $meetupSlot
                        )?->id;

                        if ($parentPollId !== $expectedParentId) {
                            throw ValidationException::withMessages([
                                'meetup_id' => 'La primera votación ha cambiado. Vuelve a abrir la preparación desde la partida.',
                            ]);
                        }
                    }

                    if ($parentPollId !== null) {
                        $parent = Poll::query()
                            ->lockForUpdate()
                            ->findOrFail($parentPollId);

                        abort_unless(
                            (int) $parent->created_by === $userId,
                            403
                        );

                        if (
                            $parent->meetup_id !== null
                            && (
                                $meetup === null
                                || $parent->meetup_id !== $meetup->id
                                || $meetupSlot !== 2
                            )
                        ) {
                            throw ValidationException::withMessages([
                                'parent_poll_id' => 'Prepara el segundo juego desde la partida.',
                            ]);
                        }

                        if (
                            $parent->parent_poll_id !== null ||
                            $parent->tie_break_for_poll_id !== null ||
                            $parent->status !== 'draft' ||
                            $parent->secondGamePoll()->exists()
                        ) {
                            if ($submissionKey !== null) {
                                $existing = Poll::query()
                                    ->where('created_by', $userId)
                                    ->where('submission_key', $submissionKey)
                                    ->first();

                                if ($existing !== null) {
                                    return $existing;
                                }
                            }

                            throw ValidationException::withMessages([
                                'parent_poll_id' => 'La segunda votación ya existe o la primera no está en borrador.',
                            ]);
                        }
                    }

                    do {
                        $token =
                            Str::upper(
                                Str::random(6)
                            );
                    } while (
                        Poll::where(
                            'token',
                            $token
                        )->exists()
                    );

                    $poll =
                        Poll::create([
                            'created_by' => $userId,

                            'name' => $validated[
                                    'name'
                                ],

                            'token' => $token,

                            'status' => 'draft',

                            'single_choice' => $rankingSlots === 1,
                            'ranking_slots' => $rankingSlots,
                            'parent_poll_id' => $parentPollId,
                            'submission_key' => $submissionKey,
                            'meetup_id' => $meetup?->id,
                            'meetup_slot' => $meetupSlot,
                            'planned_second_game' => $parentPollId === null
                                && ! empty($validated['create_second_game']),
                        ]);

                    /*
                     * Guardamos las colecciones
                     * usadas en esta sesión.
                     */
                    $collectionRows =
                        $ownedCollectionIds
                            ->map(
                                fn (
                                    $collectionId
                                ) => [
                                    'poll_id' => $poll->id,

                                    'game_collection_id' => $collectionId,
                                ]
                            )
                            ->all();

                    DB::table(
                        'poll_game_collection'
                    )->insertOrIgnore(
                        $collectionRows
                    );

                    /*
                     * Participantes.
                     */
                    $players =
                        Player::query()
                            ->whereIn(
                                'id',
                                $playerIds
                            )
                            ->get();

                    foreach ($players as $player) {
                        $poll
                            ->participants()
                            ->create([
                                'player_id' => $player->id,

                                'display_name' => $player->name,
                            ]);
                    }

                    /*
                     * Candidatos.
                     */
                    foreach (
                        $candidateIds as $gameId
                    ) {
                        $poll
                            ->candidates()
                            ->create([
                                'game_id' => $gameId,

                                'expansion_id' => $validated[
                                        'candidate_expansion_ids'
                                    ][$gameId]
                                    ?? null,

                                'note' => $validated[
                                        'candidate_notes'
                                    ][$gameId]
                                    ?? null,
                            ]);
                    }

                    return $poll;
                }
            );
        } catch (UniqueConstraintViolationException $e) {
            $existing = $submissionKey === null
                ? null
                : Poll::query()
                    ->where('created_by', $userId)
                    ->where('submission_key', $submissionKey)
                    ->first();

            if ($existing === null) {
                throw $e;
            }

            $poll = $existing;
        }

        return $poll;
    }
}
