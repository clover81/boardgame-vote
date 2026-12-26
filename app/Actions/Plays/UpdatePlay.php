<?php

namespace App\Actions\Plays;

use App\Models\Meetup;
use App\Models\Play;
use App\Models\Player;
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

        $sameGame = (int) $game->id === (int) $play->game_id;
        $savedTeamResult = $sameGame ? $play->team_result : null;
        $usesTeamResult = $game->usesTeamResult() || $savedTeamResult !== null;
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
            $winnerIds = array_map('intval', $validated['winner_player_ids']);
        } elseif ($play->team_result === null) {
            $winnerIds = $play->players()
                ->wherePivot('is_winner', true)
                ->pluck('players.id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $selectedIds = array_map('intval', $validated['player_ids']);
        $validWinnerIds = array_values(array_intersect(
            $winnerIds,
            $selectedIds
        ));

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

        // Puntuaciones: las enviadas, comprobando participantes y modalidad;
        // sin el campo, las guardadas si no cambia el juego. Nunca pasan de
        // un juego a otro.
        if (array_key_exists('scores', $validated)) {
            $scores = PlayScores::forParticipants(
                (array) $validated['scores'],
                $selectedIds,
                $usesTeamResult,
                'scores',
            );
        } elseif ($sameGame && ! $usesTeamResult) {
            $scores = $play->players()
                ->wherePivotNotNull('score')
                ->get(['players.id'])
                ->mapWithKeys(fn (Player $player): array => [(int) $player->id => PlayScores::store(data_get($player, 'pivot.score'))])
                ->only($selectedIds)
                ->all();
        } else {
            $scores = [];
        }

        $teamScore = array_key_exists('team_score', $validated)
            ? PlayScores::store($validated['team_score'])
            : ($sameGame ? PlayScores::store($play->team_score) : null);

        if ($teamScore !== null && ! $usesTeamResult) {
            if (array_key_exists('team_score', $validated)) {
                throw ValidationException::withMessages([
                    'team_score' => 'La puntuación del equipo solo se aplica a partidas cooperativas.',
                ]);
            }
            $teamScore = null;
        }

        DB::transaction(
            function () use (
                $play,
                $game,
                $expansionId,
                $validated,
                $winnerIds,
                $teamResult,
                $meetupId,
                $userId,
                $scores,
                $teamScore
            ) {
                // Una sesión nueva se vuelve a leer bloqueada, como al registrar.
                if ($meetupId !== null && $meetupId !== (int) $play->meetup_id && ! Meetup::query()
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

                if (isset($validated['play_version'])) {
                    $current = Play::query()->whereKey($play->id)->where('created_by', $userId)
                        ->lockForUpdate()->firstOrFail();
                    $current->setRelation('players', $current->players()->lockForUpdate()->get());

                    if (! hash_equals(PlayForm::editVersion($current), $validated['play_version'])) {
                        throw ValidationException::withMessages([
                            'play_version' => 'La partida ha cambiado desde que abriste la ficha. Revisa la versión actual antes de guardar.',
                        ]);
                    }
                }

                $play->update([
                    'meetup_id' => $meetupId,

                    'game_id' => $game->id,

                    'expansion_id' => $expansionId,

                    'played_at' => $validated['played_at'],

                    'notes' => $validated['notes'] ?? null,

                    'team_result' => $teamResult,

                    'team_score' => $teamScore,
                ]);

                $play
                    ->players()
                    ->sync(
                        PlayForm::playerWinnerSync(
                            $validated['player_ids'],
                            $winnerIds,
                            $scores,
                        )
                    );
            }
        );
    }
}
