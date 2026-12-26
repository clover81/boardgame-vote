<?php

namespace App\Actions\Plays;

use App\Models\Game;
use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
use App\Support\GameLocks;
use App\Support\PlayForm;
use App\Support\PlayScores;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda la edición de una partida: juego, expansión, fecha, notas,
 * jugadores, ganadores o resultado del equipo y sesión.
 */
final class UpdatePlay
{
    /**
     * Resultado del equipo, ganadores y puntuaciones que se guardan.
     *
     * La modalidad (equipo o individual) sale de lo ya registrado si no
     * cambia el juego, y si no de la clasificación actual del juego. Lo que
     * no se envía se conserva tal cual mientras no cambie el juego; las
     * puntuaciones nunca pasan de un juego a otro.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<int, int>  $selectedIds
     * @return array{0: ?string, 1: array<int, int>, 2: array<int, string|null>, 3: ?string}
     *
     * @throws ValidationException
     */
    private function results(Play $current, Game $game, array $validated, array $selectedIds): array
    {
        $sameGame = (int) $game->id === (int) $current->game_id;
        $savedMode = $sameGame ? PlayScores::savedTeamMode($current) : null;
        $usesTeamResult = $savedMode ?? $game->usesTeamResult();

        // El formulario se abrió con otra modalidad (el juego se ha
        // reclasificado entretanto): mejor recargar que perder datos.
        if (array_key_exists('team_mode', $validated) && (bool) $validated['team_mode'] !== $usesTeamResult) {
            throw ValidationException::withMessages([
                'play_version' => 'La modalidad de '.$game->name.' ha cambiado mientras editabas. Recarga la ficha antes de guardar.',
            ]);
        }

        $savedTeamResult = $sameGame ? $current->team_result : null;
        $teamResult = array_key_exists('team_result', $validated)
            ? $validated['team_result']
            : $savedTeamResult;

        if ($teamResult !== null && ! $usesTeamResult) {
            throw ValidationException::withMessages([
                'team_result' => 'El resultado del equipo solo se aplica a partidas cooperativas.',
            ]);
        }

        if ($usesTeamResult && ! empty($validated['winner_player_ids'])) {
            throw ValidationException::withMessages([
                'winner_player_ids' => 'En las partidas cooperativas se registra el resultado del equipo.',
            ]);
        }

        // Si se borra un resultado de equipo, no recuperar marcas individuales
        // antiguas. Sin resultado de equipo se respeta el historial del cliente.
        $winnerIds = [];
        if (array_key_exists('winner_player_ids', $validated)) {
            $winnerIds = array_map('intval', (array) $validated['winner_player_ids']);
        } elseif ($current->team_result === null) {
            $winnerIds = $current->players
                ->filter(fn (Player $player): bool => (bool) data_get($player, 'pivot.is_winner'))
                ->map(fn (Player $player): int => (int) $player->id)
                ->values()
                ->all();
        }

        $validWinnerIds = array_values(array_intersect($winnerIds, $selectedIds));

        if (
            array_key_exists('winner_player_ids', $validated)
            && count($validWinnerIds) !== count($winnerIds)
        ) {
            throw ValidationException::withMessages([
                'winner_player_ids' => 'Solo puedes marcar como ganadores a los participantes.',
            ]);
        }

        // Conservar los registros antiguos si solo se cambian las notas o los jugadores.
        $winnerIds = $teamResult !== null || ($usesTeamResult && ! $sameGame)
            ? []
            : $validWinnerIds;

        // Puntuaciones individuales: las enviadas, comprobando participantes
        // y modalidad; sin el campo, las guardadas de quien siga jugando.
        if (array_key_exists('scores', $validated)) {
            $scores = PlayScores::forParticipants(
                (array) $validated['scores'],
                $selectedIds,
                $usesTeamResult,
                'scores',
            );
        } elseif ($sameGame) {
            $scores = [];
            foreach ($current->players as $player) {
                $score = PlayScores::store(data_get($player, 'pivot.score'));
                if ($score !== null && in_array((int) $player->id, $selectedIds, true)) {
                    $scores[(int) $player->id] = $score;
                }
            }
        } else {
            $scores = [];
        }

        // Del equipo: la enviada, o sin el campo la guardada.
        if (array_key_exists('team_score', $validated)) {
            $teamScore = PlayScores::store($validated['team_score']);

            if ($teamScore !== null && ! $usesTeamResult) {
                throw ValidationException::withMessages([
                    'team_score' => 'La puntuación del equipo solo se aplica a partidas cooperativas.',
                ]);
            }
        } else {
            $teamScore = $sameGame ? PlayScores::store($current->team_score) : null;
        }

        return [$teamResult, $winnerIds, $scores, $teamScore];
    }

    /**
     * @param  array<string, mixed>  $validated
     *
     * @throws ValidationException
     */
    public function handle(int $userId, Play $play, array $validated): void
    {
        /*
         * Comprobar que todos los jugadores
         * pertenecen al usuario autenticado.
         */
        $ownedPlayersCount = Player::query()
            ->where('created_by', $userId)
            ->whereIn('id', $validated['player_ids'])
            ->count();

        if ($ownedPlayersCount !== count($validated['player_ids'])) {
            throw ValidationException::withMessages([
                'player_ids' => 'Solo puedes seleccionar jugadores de tu cuenta.',
            ]);
        }

        // Sesión: solo en partidas manuales. Se conserva la actual aunque ya
        // no sea elegible; otra nueva tiene que ser propia y sin votación.
        $meetupId = $play->meetup_id;
        if (array_key_exists('meetup_id', $validated)) {
            $requested = $validated['meetup_id'] === null ? null : (int) $validated['meetup_id'];

            if ($play->poll_id !== null && $requested !== null) {
                throw ValidationException::withMessages([
                    'meetup_id' => 'Esta partida es de una votación: su sesión no se cambia.',
                ]);
            }

            if ($requested !== null && $requested !== (int) $play->meetup_id
                && PlayForm::skipVotingMeetup($userId, $requested) === null) {
                throw ValidationException::withMessages([
                    'meetup_id' => 'La sesión seleccionada no está disponible.',
                ]);
            }

            $meetupId = $play->poll_id === null ? $requested : $play->meetup_id;
        }

        $game = PlayForm::editableGames($play, $userId)
            ->findOrFail((int) $validated['game_id']);

        $expansionId = $validated['expansion_id'] ?? null;

        if ($expansionId) {
            $validExpansion = $game
                ->expansions()
                ->whereKey($expansionId)
                ->exists();

            if (! $validExpansion) {
                throw ValidationException::withMessages([
                    'expansion_id' => 'La expansión seleccionada no pertenece a este juego.',
                ]);
            }
        }

        $selectedIds = array_map('intval', $validated['player_ids']);

        $current = DB::transaction(
            function () use (
                $play,
                $game,
                $expansionId,
                $validated,
                $selectedIds,
                $meetupId,
                $userId
            ) {
                // Resultados y puntuaciones se deciden con la partida bloqueada:
                // lo que se conserva sin enviarse es lo que hay ahora mismo.
                $current = Play::query()->whereKey($play->id)->where('created_by', $userId)
                    ->lockForUpdate()->firstOrFail();
                $current->setRelation('players', $current->players()->lockForUpdate()->get());

                // El juego y la expansión, bloqueados como al registrar: si se
                // borran a la vez, se explica en lugar de fallar al guardar.
                // El juego que ya tenía la partida vale aunque no esté en
                // ninguna colección.
                $gameStays = (int) $game->id === (int) $current->game_id
                    ? GameLocks::existing([(int) $game->id]) !== []
                    : GameLocks::inCollections($userId, GameLocks::existing([(int) $game->id])) !== [];
                if (! $gameStays) {
                    throw ValidationException::withMessages(['game_id' => RecordPlays::GAME_GONE]);
                }
                if ($expansionId && ! GameLocks::expansion((int) $expansionId, (int) $game->id)) {
                    throw ValidationException::withMessages(['expansion_id' => RecordPlays::EXPANSION_GONE]);
                }

                // Una sesión nueva se vuelve a leer bloqueada, como al registrar.
                if ($meetupId !== null && $meetupId !== (int) $current->meetup_id && ! Meetup::query()
                    ->whereKey($meetupId)
                    ->where('created_by', $userId)
                    ->where('skip_voting', true)
                    ->whereIn('status', ['open', 'closed'])
                    ->lockForUpdate()
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'meetup_id' => 'La sesión seleccionada no está disponible.',
                    ]);
                }

                if (isset($validated['play_version'])
                    && ! hash_equals(PlayForm::editVersion($current), $validated['play_version'])) {
                    throw ValidationException::withMessages([
                        'play_version' => 'La partida ha cambiado desde que abriste la ficha. Revisa la versión actual antes de guardar.',
                    ]);
                }

                [$teamResult, $winnerIds, $scores, $teamScore] = $this->results($current, $game, $validated, $selectedIds);

                // Se guarda sobre la instancia recién leída y bloqueada: la de
                // la petición puede tener datos antiguos y no escribir un
                // cambio que crea que ya está hecho.
                $current->update([
                    'meetup_id' => $meetupId,

                    'game_id' => $game->id,

                    'expansion_id' => $expansionId,

                    'played_at' => $validated['played_at'],

                    'notes' => $validated['notes'] ?? null,

                    'team_result' => $teamResult,

                    'team_score' => $teamScore,
                ]);

                $current
                    ->players()
                    ->sync(
                        PlayForm::playerWinnerSync(
                            $validated['player_ids'],
                            $winnerIds,
                            $scores,
                        )
                    );

                return $current;
            }
        );

        // La instancia de la petición queda como lo guardado, para las
        // redirecciones que la consultan después.
        $play->setRawAttributes($current->getAttributes(), true);
        $play->setRelations([]);
    }
}
