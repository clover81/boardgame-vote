<?php

namespace App\Support;

use App\Models\Play;
use App\Models\Player;
use Illuminate\Validation\ValidationException;

/**
 * Puntuaciones opcionales de una partida: una por participante en juegos
 * competitivos y una del equipo en cooperativos. Nulo es «sin puntuación»,
 * distinto de cero. Los puntos nunca deciden quién gana.
 */
final class PlayScores
{
    public const MAX = 99999999.99;

    /** @return list<string> */
    public static function rules(): array
    {
        return ['nullable', 'numeric', 'decimal:0,2', 'between:-'.self::MAX.','.self::MAX];
    }

    /** Valor para guardar en la columna decimal(10,2). */
    public static function store(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : number_format((float) $value, 2, '.', '');
    }

    /**
     * Valor canónico para comparar y mostrar («12.5», «-3», «0»), igual
     * venga de MySQL («12.50») o de SQLite (12.5).
     */
    public static function canonical(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $text = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    /** Para enviar a la interfaz como número. */
    public static function present(mixed $value): int|float|null
    {
        $canonical = self::canonical($value);

        if ($canonical === null) {
            return null;
        }

        return str_contains($canonical, '.') ? (float) $canonical : (int) $canonical;
    }

    public static function participantScore(Player $participant): int|float|null
    {
        return self::present(data_get($participant, 'pivot.score'));
    }

    /**
     * Puntuación de cada participante con puntos, por id de jugador.
     *
     * @return array<int, int|float>
     */
    public static function ofPlay(Play $play): array
    {
        $scores = [];
        foreach ($play->players as $player) {
            $score = self::participantScore($player);
            if ($score !== null) {
                $scores[(int) $player->id] = $score;
            }
        }
        ksort($scores);

        return $scores;
    }

    /**
     * Puntuaciones individuales de un juego, comprobando que cada una es de
     * un participante y que el juego no es cooperativo.
     *
     * @param  array<int|string, mixed>  $scores
     * @param  array<int, int>  $participantIds
     * @return array<int, string|null>
     *
     * @throws ValidationException
     */
    public static function forParticipants(array $scores, array $participantIds, bool $usesTeamResult, string $field): array
    {
        $result = [];

        foreach ($scores as $playerId => $score) {
            if (! ctype_digit((string) $playerId) || ! in_array((int) $playerId, $participantIds, true)) {
                throw ValidationException::withMessages([
                    $field => 'Solo puedes puntuar a los participantes de la partida.',
                ]);
            }

            $value = self::store($score);

            if ($value !== null && $usesTeamResult) {
                throw ValidationException::withMessages([
                    $field => 'En las partidas cooperativas se registra la puntuación del equipo.',
                ]);
            }

            $result[(int) $playerId] = $value;
        }

        return $result;
    }
}
