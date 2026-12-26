<?php

namespace App\Support;

use App\Models\Game;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Estadísticas de puntuaciones de un juego sobre todo el historial del
 * usuario (el mismo que ve en la ficha), no solo la página visible.
 *
 * - Se separan juego base y cada expansión: no se comparan puntos de
 *   partidas distintas.
 * - Individuales y del equipo van aparte, según lo registrado en cada
 *   partida (como PlayScores::savedTeamMode); la clasificación actual del
 *   juego solo decide las partidas sin ningún resultado, que cuentan como
 *   «sin puntos» en su modalidad.
 * - Las partidas sin puntos no entran en medias ni récords; un cero sí.
 * - Máxima y mínima se muestran sin llamarlas «mejor»: en algunos juegos
 *   gana quien menos puntos tiene.
 *
 * Son dos consultas fijas con funciones de ventana: el coste no crece con el
 * número de jugadores, y la evolución se limita a las últimas
 * SERIES_LIMIT partidas con puntos de cada jugador y versión.
 */
final class GameScoreStatistics
{
    public const SERIES_LIMIT = 60;

    /**
     * @return array<string, mixed>|null null si el juego no tiene puntuaciones
     */
    public static function for(Game $game, int $userId, ?int $selfPlayerId): ?array
    {
        $fallbackIndividual = $game->usesTeamResult() ? '0' : '1';
        // Misma regla que PlayScores::savedTeamMode, en SQL.
        $individual = '(exists (select 1 from play_player sx where sx.play_id = p.id and sx.score is not null)'
            .' or (p.team_result is null and p.team_score is null'
            .' and (exists (select 1 from play_player wx where wx.play_id = p.id and wx.is_winner = 1) or 1 = '.$fallbackIndividual.')))';

        $plays = fn (): Builder => DB::table('plays as p')
            ->where('p.created_by', $userId)
            ->where('p.game_id', $game->id);

        // Cada bloque sale de una sola sentencia: totales (funciones de
        // ventana sobre todas sus filas, con y sin puntos), récords y
        // evolución reciente. Una sentencia lee una instantánea coherente
        // en MySQL y en SQLite, sin bloquear escrituras: un registro, una
        // edición o un borrado simultáneos no pueden dejar unos totales sin
        // sus récords. El nombre del jugador y de la expansión van en la
        // misma lectura.
        $wanted = fn (Builder $query): Builder => $query
            ->whereNotNull('r.score')
            ->where(fn (Builder $rows) => $rows
                ->where('r.rn_max', 1)
                ->orWhere('r.rn_min', 1)
                ->orWhere('r.rn_recent', '<=', self::SERIES_LIMIT));

        // Individuales, por versión y jugador.
        $individualRows = DB::query()
            ->fromSub($plays()
                ->join('play_player as pp', 'pp.play_id', '=', 'p.id')
                ->join('players as pl', 'pl.id', '=', 'pp.player_id')
                ->leftJoin('expansions as e', 'e.id', '=', 'p.expansion_id')
                ->whereRaw($individual)
                ->select([
                    'p.id as play_id', 'p.played_at', 'p.expansion_id', 'e.name as expansion_name',
                    'pp.player_id', 'pl.name as player_name', 'pp.score',
                    ...self::windows('p.expansion_id, pp.player_id', 'pp.score'),
                ]), 'r')
            ->tap($wanted)
            ->get();

        // Del equipo, por versión.
        $teamRows = DB::query()
            ->fromSub($plays()
                ->leftJoin('expansions as e', 'e.id', '=', 'p.expansion_id')
                ->whereRaw('not '.$individual)
                ->select([
                    'p.id as play_id', 'p.played_at', 'p.expansion_id', 'e.name as expansion_name',
                    'p.team_score as score',
                    ...self::windows('p.expansion_id', 'p.team_score'),
                ]), 'r')
            ->tap($wanted)
            ->get();

        // Los totales de cada grupo viajan en su fila de la máxima.
        $individualTotals = $individualRows->filter(fn (\stdClass $row): bool => (int) $row->rn_max === 1)->values();
        $teamTotals = $teamRows->filter(fn (\stdClass $row): bool => (int) $row->rn_max === 1)->values();

        if ($individualTotals->isEmpty() && $teamTotals->isEmpty()) {
            return null;
        }

        $names = $individualTotals->pluck('player_name', 'player_id');
        $expansions = $individualRows->merge($teamRows)
            ->whereNotNull('expansion_id')
            ->pluck('expansion_name', 'expansion_id');
        $variantKeys = $individualTotals->pluck('expansion_id')
            ->merge($teamTotals->pluck('expansion_id'))
            ->map(fn ($id): ?int => $id === null ? null : (int) $id)
            ->unique()
            ->sortBy(fn (?int $id): string => $id === null ? '' : '1'.mb_strtolower((string) ($expansions[$id] ?? '')))
            ->values();

        $variants = $variantKeys->map(function (?int $expansionId) use ($individualTotals, $individualRows, $teamTotals, $teamRows, $names, $expansions): array {
            $sameVariant = fn (\stdClass $row): bool => ($row->expansion_id === null ? null : (int) $row->expansion_id) === $expansionId;

            $players = $individualTotals->filter($sameVariant)
                ->map(function (\stdClass $total) use ($individualRows, $sameVariant, $names): array {
                    $rows = $individualRows->filter($sameVariant)
                        ->where('player_id', $total->player_id);

                    return [
                        'id' => (int) $total->player_id,
                        'name' => (string) ($names[(int) $total->player_id] ?? ''),
                        ...self::summary($total, $rows),
                    ];
                })
                ->sortBy(fn (array $player): string => mb_strtolower($player['name']))
                ->values();

            $team = $teamTotals->first($sameVariant);

            return [
                'key' => $expansionId === null ? 'base' : 'expansion-'.$expansionId,
                'expansion' => $expansionId === null ? null : [
                    'id' => $expansionId,
                    'name' => (string) ($expansions[$expansionId] ?? 'Expansión'),
                ],
                'individual' => $players->isEmpty() ? null : [
                    'players' => $players->all(),
                    'records' => $players->count() < 2 ? null : [
                        'highest' => self::groupRecord($players->all(), 'max'),
                        'lowest' => self::groupRecord($players->all(), 'min'),
                    ],
                ],
                'team' => $team === null ? null : self::summary($team, $teamRows->filter($sameVariant)),
            ];
        })->all();

        return [
            'variants' => $variants,
            'self_player_id' => $selfPlayerId,
            'series_limit' => self::SERIES_LIMIT,
        ];
    }

    /**
     * Totales del grupo, orden de máxima y mínima (sin puntos al final, la
     * primera fecha en un empate), orden reciente de las filas con puntos y
     * veces que se repite cada valor.
     *
     * @param  literal-string  $partition
     * @param  literal-string  $score
     * @return list<Expression<literal-string&non-falsy-string>>
     */
    private static function windows(string $partition, string $score): array
    {
        $nullsLast = 'case when '.$score.' is null then 1 else 0 end';

        return [
            new Expression('count(*) over (partition by '.$partition.') as plays'),
            new Expression('count('.$score.') over (partition by '.$partition.') as scored'),
            new Expression('avg('.$score.') over (partition by '.$partition.') as average'),
            new Expression('row_number() over (partition by '.$partition.' order by '.$nullsLast.', '.$score.' desc, p.played_at asc, p.id asc) as rn_max'),
            new Expression('row_number() over (partition by '.$partition.' order by '.$nullsLast.', '.$score.' asc, p.played_at asc, p.id asc) as rn_min'),
            new Expression('row_number() over (partition by '.$partition.', '.$nullsLast.' order by p.played_at desc, p.id desc) as rn_recent'),
            new Expression('count(*) over (partition by '.$partition.', '.$score.') as times'),
        ];
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return array<string, mixed>
     */
    private static function summary(\stdClass $total, Collection $rows): array
    {
        $point = fn (\stdClass $row): array => [
            'value' => PlayScores::present($row->score),
            'date' => substr((string) $row->played_at, 0, 10),
            'times' => (int) $row->times,
        ];
        $series = $rows->filter(fn (\stdClass $row): bool => (int) $row->rn_recent <= self::SERIES_LIMIT)
            ->sortBy([['played_at', 'asc'], ['play_id', 'asc']])
            ->map(fn (\stdClass $row): array => [
                'play_id' => (int) $row->play_id,
                'date' => substr((string) $row->played_at, 0, 10),
                'value' => PlayScores::present($row->score),
            ])
            ->values();

        return [
            'plays' => (int) $total->plays,
            'scored' => (int) $total->scored,
            'average' => PlayScores::present(round((float) $total->average, 2)),
            'max' => $point($rows->firstWhere('rn_max', 1)),
            'min' => $point($rows->firstWhere('rn_min', 1)),
            'series' => $series->all(),
            'series_truncated' => (int) $total->scored > $series->count(),
        ];
    }

    /**
     * Récord del grupo: el valor más alto (o más bajo) y quién lo tiene, con
     * la primera fecha de cada uno (en un empate figuran todos).
     *
     * @param  array<int, array<string, mixed>>  $list
     * @return array{value: int|float|null, holders: array<int, array<string, mixed>>}
     */
    private static function groupRecord(array $list, string $key): array
    {
        $players = collect($list);
        $values = $players->map(fn (array $player): float => (float) $player[$key]['value']);
        $best = $key === 'max' ? $values->max() : $values->min();

        $holders = $players->filter(fn (array $player): bool => (float) $player[$key]['value'] === $best)
            ->sortBy(fn (array $player): string => $player[$key]['date'].mb_strtolower($player['name']))
            ->map(fn (array $player): array => [
                'id' => $player['id'],
                'name' => $player['name'],
                'date' => $player[$key]['date'],
            ])
            ->values()
            ->all();

        return ['value' => PlayScores::present($best), 'holders' => $holders];
    }
}
