<?php

namespace App\Actions\Plays;

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Models\Poll;
use App\Services\MeetupGuestNotifier;
use App\Support\GameLocks;
use App\Support\PlayForm;
use App\Support\PlayScores;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra una o varias partidas, a mano o desde una votación cerrada,
 * comprobando que juegos, jugadores, ganadores y sesión son del usuario.
 */
final class RecordPlays
{
    /** El formulario manual ya se había guardado con la misma clave. */
    public const DUPLICATE = 'duplicate';

    /** Las partidas de la votación ya estaban registradas. */
    public const ALREADY_REGISTERED = 'already_registered';

    public const RECORDED = 'recorded';

    public const GAME_GONE = 'El juego seleccionado ya no está en tu colección: puede que se acabe de quitar o eliminar. Revisa la partida antes de guardarla.';

    public const EXPANSION_GONE = 'La expansión seleccionada ya no está disponible para ese juego: puede que se acabe de eliminar. Revisa la partida antes de guardarla.';

    /**
     * @param  array<string, mixed>  $validated
     * @return array{outcome: self::DUPLICATE|self::ALREADY_REGISTERED|self::RECORDED, game_ids: Collection<int, int>, player_ids: Collection<int, int>, poll_id: int|null, meetup: Meetup|null}
     *
     * @throws ValidationException
     */
    public function handle(int $userId, array $validated): array
    {
        // Las partidas de votaciones mantienen su proteccion original.
        $submissionKey = empty($validated['poll_id'])
            ? ($validated['submission_key'] ?? null)
            : null;

        // Un reintento de algo ya guardado responde con la partida guardada
        // (su juego, jugadores y sesión), no con lo que traiga el reintento.
        if ($submissionKey !== null && ($duplicate = $this->duplicateOf($userId, $submissionKey)) !== null) {
            return $duplicate;
        }

        $meetup = null;
        if (! empty($validated['meetup_id'])) {
            $meetup = empty($validated['poll_id'])
                ? PlayForm::skipVotingMeetup($userId, (int) $validated['meetup_id'])
                : null;

            if ($meetup === null) {
                throw ValidationException::withMessages([
                    'meetup_id' => 'La sesión seleccionada no está disponible.',
                ]);
            }
        }

        if ($submissionKey !== null && count($validated['game_ids']) !== 1) {
            throw ValidationException::withMessages([
                'game_ids' => 'Registra una sola partida por formulario manual.',
            ]);
        }

        $gameIds = collect((array) $validated['game_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        /*
         * Todos los juegos deben pertenecer a alguna
         * colección del usuario.
         */
        $ownedGames =
            Game::query()
                ->whereKey(
                    $gameIds->all()
                )
                ->whereHas(
                    'collections',
                    fn ($query) => $query->where(
                        'game_collections.created_by',
                        $userId
                    )
                )
                ->get(['id', 'game_mode', 'game_modes'])
                ->keyBy('id');

        if ($ownedGames->count() !== $gameIds->count()) {
            throw ValidationException::withMessages([
                'game_ids' => 'El juego seleccionado no pertenece a tu colección.',
            ]);
        }

        /*
         * Todos los jugadores deben existir
         * y pertenecer al usuario autenticado.
         */
        $playerIds =
            collect(
                (array) $validated['player_ids']
            )
                ->map(
                    fn ($id) => (int) $id
                )
                ->unique()
                ->values();

        $existingPlayers =
            Player::query()
                ->where('created_by', $userId)
                ->whereIn(
                    'id',
                    $playerIds
                )
                ->count();

        if (
            $existingPlayers
            !== $playerIds->count()
        ) {
            throw ValidationException::withMessages([
                'player_ids' => 'Alguno de los jugadores seleccionados no existe.',
            ]);
        }

        $teamResults = [];

        foreach ($validated['team_results'] ?? [] as $gameId => $teamResult) {
            if (! ctype_digit((string) $gameId) || ! $gameIds->containsStrict((int) $gameId)
                || ($teamResult !== null && ! $ownedGames->get((int) $gameId)->usesTeamResult())) {
                throw ValidationException::withMessages([
                    'team_results' => 'El resultado del equipo debe corresponder a un juego cooperativo seleccionado.',
                ]);
            }

            $teamResults[(int) $gameId] = $teamResult;
        }

        // Los ganadores deben ser participantes de la partida.
        // Cada juego puede tener ganadores distintos.
        $winnerGroups = [];

        foreach ($validated['winner_player_ids'] ?? [] as $gameId => $winners) {
            if (
                ! ctype_digit((string) $gameId)
                || ! $gameIds->contains((int) $gameId)
            ) {
                throw ValidationException::withMessages([
                    'winner_player_ids' => 'Los ganadores deben corresponder a un juego seleccionado.',
                ]);
            }

            if ($winners !== [] && $ownedGames->get((int) $gameId)->usesTeamResult()) {
                throw ValidationException::withMessages([
                    'winner_player_ids' => 'En las partidas cooperativas se registra el resultado del equipo.',
                ]);
            }

            $winnerIds = array_map('intval', $winners);

            if (
                count($winnerIds) !== count(array_unique($winnerIds))
                || count(array_diff($winnerIds, $playerIds->all())) > 0
            ) {
                throw ValidationException::withMessages([
                    'winner_player_ids' => 'Solo puedes marcar como ganadores a los participantes.',
                ]);
            }

            $winnerGroups[(int) $gameId] = $winnerIds;
        }

        // Puntuaciones opcionales de cada juego: solo de sus participantes,
        // individuales en competitivos y del equipo en cooperativos.
        $scoreGroups = [];

        foreach ($validated['scores'] ?? [] as $gameId => $scores) {
            if (! ctype_digit((string) $gameId) || ! $gameIds->containsStrict((int) $gameId)) {
                throw ValidationException::withMessages([
                    'scores' => 'Las puntuaciones deben corresponder a un juego seleccionado.',
                ]);
            }

            $scoreGroups[(int) $gameId] = PlayScores::forParticipants(
                $scores,
                $playerIds->all(),
                $ownedGames->get((int) $gameId)->usesTeamResult(),
                'scores',
            );
        }

        $teamScores = [];

        foreach ($validated['team_scores'] ?? [] as $gameId => $teamScore) {
            $value = PlayScores::store($teamScore);

            if (! ctype_digit((string) $gameId) || ! $gameIds->containsStrict((int) $gameId)
                || ($value !== null && ! $ownedGames->get((int) $gameId)->usesTeamResult())) {
                throw ValidationException::withMessages([
                    'team_scores' => 'La puntuación del equipo debe corresponder a un juego cooperativo seleccionado.',
                ]);
            }

            $teamScores[(int) $gameId] = $value;
        }

        /*
         * Si procede de una votación:
         *
         * - debe ser nuestra
         * - debe estar cerrada
         */
        $pollId =
            isset($validated['poll_id'])
                ? (int) $validated['poll_id']
                : null;

        /** @var list<Play> $createdPlays */
        $createdPlays = [];

        try {
            $registered = DB::transaction(function () use (
                $userId,
                $gameIds,
                $pollId,
                $validated,
                $playerIds,
                $winnerGroups,
                $teamResults,
                $scoreGroups,
                $teamScores,
                $submissionKey,
                $meetup,
                &$createdPlays
            ): bool {
                // La sesión se vuelve a leer bloqueada: si entretanto dejó de
                // ser sin votación (o se canceló), la partida no se vincula.
                // Mismo bloqueo que al cambiar la modalidad.
                if ($meetup !== null && ! Meetup::query()
                    ->whereKey($meetup->id)
                    ->where('created_by', $userId)
                    ->where('skip_voting', true)
                    ->whereIn('status', ['open', 'closed'])
                    ->lockForUpdate()
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'meetup_id' => 'La sesión seleccionada no está disponible.',
                    ]);
                }

                if ($pollId) {
                    $poll = Poll::query()
                        ->whereKey($pollId)
                        ->where('created_by', $userId)
                        ->where('status', 'closed')
                        ->lockForUpdate()
                        ->first();

                    if (! $poll) {
                        throw ValidationException::withMessages([
                            'poll_id' => 'La votación seleccionada no está disponible.',
                        ]);
                    }

                    if ($poll->tie_break_for_poll_id !== null) {
                        throw ValidationException::withMessages([
                            'poll_id' => 'Registra la partida desde la votación original.',
                        ]);
                    }

                    if (Play::forPollRegistration($poll)->exists()) {
                        return false;
                    }
                }

                // Juegos y expansiones se vuelven a comprobar bloqueados: si
                // se borran (o salen de la colección) a la vez, se explica en
                // lugar de fallar al guardar (GameLocks).
                $stillOwned = GameLocks::inCollections($userId, GameLocks::existing($gameIds->all()));
                if (count($stillOwned) !== $gameIds->count()) {
                    throw ValidationException::withMessages([
                        'game_ids' => self::GAME_GONE,
                    ]);
                }

                $expansionIds = $validated['expansion_ids'] ?? [];

                foreach ($gameIds as $gameId) {
                    $expansionId = $expansionIds[$gameId] ?? null;

                    if ($expansionId !== null) {
                        $expansionId = (int) $expansionId;

                        if (! GameLocks::expansion($expansionId, $gameId)) {
                            throw ValidationException::withMessages([
                                'expansion_ids' => self::EXPANSION_GONE,
                            ]);
                        }
                    }

                    $play = Play::create([
                        'created_by' => $userId,
                        'game_id' => $gameId,
                        'expansion_id' => $expansionId,
                        'poll_id' => $pollId,
                        'meetup_id' => $meetup?->id,
                        'submission_key' => $submissionKey,
                        'played_at' => $validated['played_at'],
                        'notes' => $validated['notes'] ?? null,
                        'team_result' => $teamResults[$gameId] ?? null,
                        'team_score' => $teamScores[$gameId] ?? null,
                    ]);

                    $play->players()->sync(
                        PlayForm::playerWinnerSync(
                            $playerIds->all(),
                            $winnerGroups[$gameId] ?? [],
                            $scoreGroups[$gameId] ?? [],
                        )
                    );

                    $createdPlays[] = $play;
                }

                return true;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Si dos solicitudes llegan simultaneamente, el indice unico
            // garantiza que solamente una pueda registrar la partida.
            if ($submissionKey !== null &&
                ($duplicate = $this->duplicateOf($userId, $submissionKey)) !== null) {
                return $duplicate;
            }

            throw $exception;
        }

        if ($registered && $createdPlays !== []) {
            rescue(fn () => app(MeetupGuestNotifier::class)->playsRecorded(new EloquentCollection($createdPlays)));
        }

        return [
            'outcome' => $registered ? self::RECORDED : self::ALREADY_REGISTERED,
            'game_ids' => $gameIds,
            'player_ids' => $playerIds,
            'poll_id' => $pollId,
            'meetup' => $meetup,
        ];
    }

    /**
     * La partida manual ya guardada con esta clave, con los datos con los
     * que se guardó.
     *
     * @return array{outcome: self::DUPLICATE, game_ids: Collection<int, int>, player_ids: Collection<int, int>, poll_id: null, meetup: Meetup|null}|null
     */
    private function duplicateOf(int $userId, string $submissionKey): ?array
    {
        $play = Play::query()
            ->where('created_by', $userId)
            ->where('submission_key', $submissionKey)
            ->whereNull('poll_id')
            ->with(['players:id', 'meetup'])
            ->first();

        if ($play === null) {
            return null;
        }

        return [
            'outcome' => self::DUPLICATE,
            'game_ids' => collect([(int) $play->game_id]),
            'player_ids' => $play->players->map(fn ($player): int => (int) $player->id)->values(),
            'poll_id' => null,
            'meetup' => $play->meetup,
        ];
    }
}
