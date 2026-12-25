<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\Poll;
use Illuminate\Database\Eloquent\Builder;

/**
 * Votaciones ligadas a una sesión: cada sesión tiene hasta dos huecos
 * (primera y segunda partida) y cada hueco, como mucho, una votación.
 */
final class MeetupPollSlots
{
    /** Sufijo con el que se nombraban y se nombran las votaciones de cada turno. */
    public const SUFFIX_PATTERN = '/\s*[·–—-]\s*(?:Juego\s*[12]|(?:Primera|Segunda)\s+partida)\s*$/iu';

    /** Nombre de cada turno, el mismo en la asistencia y en las votaciones. */
    public static function name(?int $slot): string
    {
        return $slot === 2 ? 'Segunda partida' : 'Primera partida';
    }

    /** El nombre de la votación sin el turno del final: «Sábado · Primera partida» → «Sábado». */
    public static function withoutSuffix(string $name): string
    {
        return trim((string) preg_replace(self::SUFFIX_PATTERN, '', $name)) ?: $name;
    }

    /**
     * Una votación en borrador solo se abre si su sesión sigue esperándola:
     * con votación, sin cancelar, sin pasar la fecha y con ese juego
     * todavía programado.
     */
    public static function openingError(Poll $poll, ?Meetup $meetup): ?string
    {
        if ($meetup === null || $poll->meetup_slot === null) {
            return null;
        }

        if ($meetup->skip_voting) {
            return 'Esta sesión está marcada sin votación. Activa la votación en la sesión para poder abrirla.';
        }

        return self::preparationError($meetup, (int) $poll->meetup_slot);
    }

    public static function preparationError(Meetup $meetup, int $slot): ?string
    {
        return match (true) {
            $meetup->status === 'cancelled' => 'La partida está cancelada.',
            $meetup->hasPassed() => 'Ya ha pasado la fecha de la partida.',
            $slot === 2 && ! $meetup->has_second_game => 'La segunda partida ya no está programada.',
            default => null,
        };
    }

    public static function prepareSecondGameUrl(Poll $poll, ?int $position, ?Poll $linkedPoll): ?string
    {
        if ($position !== 1 || $linkedPoll !== null || $poll->meetup === null
            || self::preparationError($poll->meetup, 2) !== null) {
            return null;
        }

        return route('polls.create', ['meetup_id' => $poll->meetup_id, 'meetup_slot' => 2], false);
    }

    /** @return Builder<Poll> */
    public static function poll(Meetup $meetup, int $slot): Builder
    {
        return Poll::query()
            ->where('created_by', $meetup->created_by)
            ->where('meetup_id', $meetup->id)
            ->where('meetup_slot', $slot);
    }

    public static function parent(Meetup $meetup, int $slot): ?Poll
    {
        if ($slot !== 2) {
            return null;
        }

        return self::poll($meetup, 1)
            ->where('status', 'draft')
            ->whereNull('parent_poll_id')
            ->whereNull('tie_break_for_poll_id')
            ->whereDoesntHave('secondGamePoll')
            ->first();
    }
}
