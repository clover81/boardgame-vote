<?php

namespace App\Support;

use App\Models\Play;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Historial de partidas en CSV para guardarlo o abrirlo en una hoja de
 * cálculo. Una fila por jugador y partida, para poder sumar y filtrar; las
 * partidas sin jugadores salen en una fila sin jugador.
 *
 * Pensado para Excel en español y Google Sheets: UTF-8 con BOM, separador
 * «;» y coma decimal.
 */
final class PlayHistoryExport
{
    public const HEADER = [
        'Partida',
        'Fecha',
        'Juego',
        'Expansión',
        'Sesión',
        'Jugador',
        'Ganó',
        'Puntuación',
        'Resultado del equipo',
        'Puntuación del equipo',
        'Notas',
    ];

    public static function filename(): string
    {
        return 'clover-partidas-'.now('Europe/Madrid')->format('Y-m-d').'.csv';
    }

    /** Escribe el CSV en el flujo dado, partida a partida, sin cargarlo todo en memoria. */
    public static function write(User $user, mixed $out): void
    {
        fwrite($out, "\xEF\xBB\xBF");
        self::row($out, self::HEADER);

        Play::query()
            ->where('created_by', $user->id)
            ->with([
                'game:id,name',
                'expansion:id,name',
                'players' => fn ($query) => $query->select('players.id', 'players.name')->orderBy('players.name'),
                'meetup' => fn ($query) => $query->where('created_by', $user->id)->select('id', 'name'),
                'poll' => fn ($query) => $query->where('created_by', $user->id)->select('id', 'name'),
            ])
            ->orderBy('played_at')
            ->orderBy('id')
            ->chunk(200, function ($plays) use ($out) {
                foreach ($plays as $play) {
                    /** @var Play $play */
                    $common = [
                        (string) $play->id,
                        $play->played_at->format('d/m/Y'),
                        $play->game->name,
                        self::relatedName($play, 'expansion'),
                        // La sesión de la partida o, en las antiguas, su votación.
                        self::relatedName($play, 'meetup') ?: self::relatedName($play, 'poll'),
                    ];

                    // La modalidad guardada de la partida, como en su edición:
                    // de equipo, individual o aún sin resultados.
                    $teamMode = PlayScores::savedTeamMode($play);
                    $team = [
                        $teamMode === true ? match ($play->team_result) {
                            'won' => 'Ganado',
                            'lost' => 'Perdido',
                            default => '',
                        } : '',
                        $teamMode === true ? self::number($play->team_score) : '',
                        (string) $play->notes,
                    ];

                    // «No» solo si consta quién ganó; sin ganadores, en blanco.
                    $hasWinner = $teamMode === false
                        && $play->players->contains(fn ($player) => $play->isIndividualWinner($player));

                    if ($play->players->isEmpty()) {
                        self::row($out, [...$common, '', '', '', ...$team]);

                        continue;
                    }

                    foreach ($play->players as $player) {
                        self::row($out, [
                            ...$common,
                            $player->name,
                            // En las cooperativas gana o pierde el equipo, no cada uno.
                            $hasWinner ? ($play->isIndividualWinner($player) ? 'Sí' : 'No') : '',
                            $teamMode === false ? self::number(data_get($player, 'pivot.score')) : '',
                            ...$team,
                        ]);
                    }
                }
            });
    }

    /** @param list<string> $cells */
    private static function row(mixed $out, array $cells): void
    {
        fputcsv($out, array_map(self::safe(...), $cells), ';', '"', '');
    }

    private static function relatedName(Play $play, string $relation): string
    {
        $model = $play->getRelation($relation);
        $name = $model instanceof Model ? $model->getAttribute('name') : null;

        return is_string($name) ? $name : '';
    }

    private static function number(mixed $value): string
    {
        $canonical = PlayScores::canonical($value);

        return $canonical === null ? '' : str_replace('.', ',', $canonical);
    }

    /**
     * Un texto que empieza por = + - @ lo ejecutaría la hoja de cálculo
     * como fórmula: se protege con un apóstrofo. Los números se dejan.
     */
    private static function safe(string $cell): string
    {
        if ($cell !== '' && preg_match('/^[=+\-@\t\r]/', $cell) === 1 && ! preg_match('/^-\d+(,\d+)?$/', $cell)) {
            return "'".$cell;
        }

        return $cell;
    }
}
