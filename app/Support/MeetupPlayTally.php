<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\Play;
use App\Models\Poll;
use Illuminate\Support\Collection;

/**
 * Partidas registradas y sesiones completadas de muchas sesiones a la vez,
 * para el listado: tres consultas en total, sin construir el recorrido de
 * cada una. Sigue las mismas reglas que MeetupJourney::completed() y
 * MeetupJourney::playedCount() (las pruebas comprueban que coinciden):
 *
 * - Sin votación: cuentan sus partidas registradas para esa sesión; cada
 *   una cubre un turno previsto.
 * - Con votación: cada turno previsto debe tener su votación terminada y una
 *   partida registrada desde ella (o desde su desempate). Una votación o un
 *   desempate abiertos dejan el turno sin resolver.
 * - Una sesión cancelada o en borrador no se completa ni suma partidas.
 *
 * Turnos resueltos y partidas no son lo mismo: una votación puede dar
 * varias partidas.
 */
final class MeetupPlayTally
{
    /**
     * @param  Collection<int, Meetup>  $meetups  sesiones de un mismo organizador
     * @return array<int, array{played: int, resolved: int, completed: bool}> por id de sesión
     */
    public static function forMeetups(Collection $meetups): array
    {
        $active = $meetups->filter(fn (Meetup $meetup) => in_array($meetup->status, ['open', 'closed'], true));
        $tally = $meetups->mapWithKeys(fn (Meetup $meetup) => [$meetup->id => ['played' => 0, 'resolved' => 0, 'completed' => false]])->all();

        if ($active->isEmpty()) {
            return $tally;
        }

        $ownerId = (int) $active->first()->created_by;
        [$skipping, $voting] = $active->partition(fn (Meetup $meetup) => (bool) $meetup->skip_voting);

        // Votación principal de cada turno, como MeetupJourney::slotPolls().
        $polls = $voting->isEmpty() ? collect() : Poll::query()
            ->whereIn('meetup_id', $voting->pluck('id')->all())
            ->where('created_by', $ownerId)
            ->whereIn('meetup_slot', [1, 2])
            ->with('tieBreakPoll:id,tie_break_for_poll_id,status')
            ->orderBy('id')
            ->get(['id', 'meetup_id', 'meetup_slot', 'status'])
            ->groupBy('meetup_id')
            ->map(fn (Collection $group) => $group->keyBy(fn (Poll $poll) => (int) $poll->meetup_slot));

        $pollIds = $polls->flatten()
            ->flatMap(fn (Poll $poll) => array_filter([$poll->id, $poll->tieBreakPoll?->id]))
            ->values()
            ->all();

        // Partidas por votación y, sin votación, por sesión.
        $plays = $pollIds === [] && $skipping->isEmpty() ? collect() : Play::query()
            ->where('created_by', $ownerId)
            ->where(fn ($query) => $query
                ->when($pollIds !== [], fn ($query) => $query->orWhereIn('poll_id', $pollIds))
                ->when($skipping->isNotEmpty(), fn ($query) => $query->orWhere(fn ($query) => $query
                    ->whereNull('poll_id')
                    ->whereIn('meetup_id', $skipping->pluck('id')->all()))))
            ->selectRaw('poll_id, meetup_id, count(*) as total')
            ->groupBy('poll_id', 'meetup_id')
            ->get();

        $byPoll = $plays->whereNotNull('poll_id')
            ->groupBy('poll_id')
            ->map(fn (Collection $rows) => (int) $rows->sum('total'));
        $bySession = $plays->whereNull('poll_id')
            ->groupBy('meetup_id')
            ->map(fn (Collection $rows) => (int) $rows->sum('total'));

        foreach ($skipping as $meetup) {
            $played = $bySession->get($meetup->id, 0);
            $planned = count(MeetupJourney::slotNumbers($meetup));
            $resolved = min($played, $planned);
            $tally[$meetup->id] = ['played' => $played, 'resolved' => $resolved, 'completed' => $resolved === $planned];
        }

        foreach ($voting as $meetup) {
            $slotPolls = $polls->get($meetup->id, collect());
            $slots = MeetupJourney::slotNumbers($meetup);
            $played = 0;
            $resolved = 0;

            foreach ($slots as $slot) {
                /** @var Poll|null $poll */
                $poll = $slotPolls->get($slot);
                $round = $poll?->tieBreakPoll;
                $slotPlays = $poll ? $byPoll->get($poll->id, 0) + ($round ? $byPoll->get($round->id, 0) : 0) : 0;
                $played += $slotPlays;

                $votingOpen = $poll !== null && ($poll->status === 'open'
                    || ($poll->status === 'closed' && $round?->status === 'open'));

                if ($poll !== null && in_array($poll->status, ['open', 'closed'], true) && ! $votingOpen && $slotPlays > 0) {
                    $resolved++;
                }
            }

            $tally[$meetup->id] = ['played' => $played, 'resolved' => $resolved, 'completed' => $resolved === count($slots)];
        }

        return $tally;
    }
}
