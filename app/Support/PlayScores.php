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

    /**
     * Mensajes claros para las puntuaciones de cada campo (p. ej. «scores.*»).
     *
     * @param  list<string>  $fields
     * @return array<string, string>
     */
    public static function messages(array $fields): array
    {
        $messages = [];
        foreach ($fields as $field) {
            $messages[$field.'.numeric'] = 'La puntuación debe ser un número, por ejemplo 12 o 7.5.';
            $messages[$field.'.decimal'] = 'La puntuación admite como mucho 2 decimales.';
            $messages[$field.'.between'] = 'La puntuación debe estar entre -99.999.999,99 y 99.999.999,99.';
        }

        return $messages;
    }

    /**
     * Modalidad que ya tiene una partida por sus resultados guardados:
     * true si es de equipo (resultado o puntuación del equipo), false si
     * tiene puntuaciones individuales y null si aún no tiene ninguna. Así
     * reclasificar el juego no cambia ni borra lo ya registrado. Un cero
     * cuenta como puntuación, y los ganadores individuales (sin resultado ni
     * puntos del equipo) también hacen la partida individual.
     */
    public static function savedTeamMode(Play $play): ?bool
    {
        if ($play->players->contains(fn (Player $player): bool => data_get($player, 'pivot.score') !== null)) {
            return false;
        }

        if ($play->team_result !== null || $play->team_score !== null) {
            return true;
        }

        // Victorias individuales sin resultado del equipo: también es una
        // partida individual, para no ocultarlas ni mezclarlas con puntos
        // del equipo si el juego pasa a cooperativo.
        if ($play->players->contains(fn (Player $player): bool => (bool) data_get($player, 'pivot.is_winner'))) {
            return false;
        }

        return null;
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
