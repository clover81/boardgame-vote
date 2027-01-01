<?php

namespace App\Support\Availability;

use App\Models\AvailabilityParticipant;
use App\Models\AvailabilityPoll;
use App\Models\AvailabilityRange;
use App\Models\AvailabilityWindow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Datos de una consulta para sus páginas. Las franjas viajan como índices
 * de la rejilla de cada día (media hora real), con su etiqueta local, para
 * que el navegador no tenga que saber nada del cambio de hora.
 *
 * @phpstan-import-type Option from AvailabilityMatcher
 */
final class AvailabilityPollPresenter
{
    /** @var Collection<int, AvailabilityWindow> */
    public readonly Collection $windows;

    /** @var Collection<int, AvailabilityParticipant> */
    public readonly Collection $participants;

    private readonly AvailabilityMatcher $matcher;

    private readonly int $step;

    private readonly string $timezone;

    public function __construct(public readonly AvailabilityPoll $poll)
    {
        $this->timezone = $poll->timezone ?: AvailabilityPollForm::TIMEZONE;
        $this->step = $poll->slot_minutes * 60;
        $this->windows = $poll->windows()->get();
        $this->participants = $poll->participants()->with('ranges')->get();

        $windows = [];
        foreach ($this->windows as $window) {
            $windows[] = ['id' => $window->id, 'start' => $window->starts_at->getTimestamp(), 'end' => $window->ends_at->getTimestamp()];
        }

        $participants = [];
        foreach ($this->participants as $participant) {
            $ranges = [];
            foreach ($participant->ranges as $range) {
                $ranges[] = [
                    'window' => $range->availability_window_id,
                    'start' => $range->starts_at->getTimestamp(),
                    'end' => $range->ends_at->getTimestamp(),
                    'state' => $range->state === 'maybe' ? 'maybe' : 'yes',
                ];
            }
            $participants[] = ['id' => $participant->id, 'responded' => $participant->hasResponded(), 'ranges' => $ranges];
        }

        $this->matcher = new AvailabilityMatcher(
            $windows,
            $participants,
            $poll->min_duration_minutes !== null ? $poll->min_duration_minutes * 60 : null,
        );
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        $poll = $this->poll;

        return [
            'id' => $poll->id,
            'name' => $poll->name,
            'description' => $poll->description,
            'status' => $poll->effectiveStatus(),
            'accepts_responses' => $poll->acceptsResponses(),
            // Todos los días propuestos ya han pasado: terminada para todos.
            'finished' => ! $poll->hasUpcomingWindows(),
            'revision' => $poll->revision,
            'slot_minutes' => $poll->slot_minutes,
            'min_duration_minutes' => $poll->min_duration_minutes,
            'responses_close_at' => $poll->responses_close_at?->toIso8601String(),
            'responses_close_label' => $poll->responses_close_at === null ? null : self::local($poll->responses_close_at, $this->timezone)->isoFormat('dddd D [de] MMMM, H:mm'),
            'responses_close_input' => $poll->responses_close_at?->setTimezone($this->timezone)->format('Y-m-d\TH:i'),
            'meetup_id' => $poll->meetup_id,
            'total' => $this->participants->count(),
            'responded' => $this->participants->filter->hasResponded()->count(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function windows(): array
    {
        return array_values($this->windows->map(function (AvailabilityWindow $window) {
            $date = self::local($window->local_date, $this->timezone, false);
            $slots = [];
            foreach (AvailabilityTime::grid($window->starts_at, $window->ends_at, $this->poll->slot_minutes) as $index => $at) {
                $local = $at->setTimezone($this->timezone);
                $slots[] = ['index' => $index, 'label' => $local->format('H:i'), 'hour' => (int) $local->format('G'), 'minute' => (int) $local->format('i')];
            }

            return [
                'id' => $window->id,
                'date' => $window->local_date->toDateString(),
                'weekday' => ucfirst($date->isoFormat('ddd')),
                'day' => (int) $date->format('j'),
                'month' => $date->isoFormat('MMM'),
                'label' => ucfirst($date->isoFormat('dddd D [de] MMMM')),
                'short_label' => ucfirst($date->isoFormat('ddd D MMM')),
                'start_time' => $window->start_time,
                'end_time' => $window->end_time,
                'end_label' => AvailabilityTime::label($window->ends_at, $this->timezone),
                'crosses_midnight' => $window->ends_at->setTimezone($this->timezone)->toDateString() !== $window->local_date->toDateString(),
                'slots' => $slots,
                'past' => ! $window->ends_at->isFuture(),
            ];
        })->all());
    }

    /**
     * Participantes con sus franjas. Sin $withNames, solo lo propio (para el
     * invitado): el resto se resume en números.
     *
     * @return list<array<string, mixed>>
     */
    public function participants(bool $withLinks = false): array
    {
        return array_values($this->participants->map(fn (AvailabilityParticipant $participant) => [
            'id' => $participant->id,
            'name' => $participant->display_name,
            'color' => $participant->color,
            'player_id' => $participant->player_id,
            'is_organizer' => $participant->is_organizer,
            'responded' => $participant->hasResponded(),
            'unavailable' => $participant->unavailable,
            'answered_by_organizer' => $participant->answered_by_organizer,
            'version' => $participant->version,
            'ranges' => $this->rangesOf($participant),
            'link' => $withLinks && ! $participant->is_organizer ? AvailabilityPersonalLink::url($this->poll, $participant) : null,
        ])->all());
    }

    /** @return list<array{window: int, from: int, to: int, state: string}> */
    public function rangesOf(AvailabilityParticipant $participant): array
    {
        $windows = $this->windows->keyBy('id');

        return array_values($participant->ranges
            ->filter(fn (AvailabilityRange $range) => $windows->has($range->availability_window_id))
            ->map(function (AvailabilityRange $range) use ($windows) {
                $start = $windows->get($range->availability_window_id)->starts_at->getTimestamp();

                return [
                    'window' => $range->availability_window_id,
                    'from' => intdiv($range->starts_at->getTimestamp() - $start, $this->step),
                    'to' => intdiv($range->ends_at->getTimestamp() - $start, $this->step),
                    'state' => $range->state,
                ];
            })->all());
    }

    /**
     * Mejores opciones. Sin nombres (invitados), solo los números.
     *
     * @return list<array<string, mixed>>
     */
    public function options(?int $limit = null, bool $withPeople = true): array
    {
        $windows = $this->windows->keyBy('id');

        // Solo las que aún no han empezado: una opción pasada no sirve para quedar.
        $now = now()->getTimestamp();
        $upcoming = array_values(array_filter($this->matcher->options(), fn (array $option) => $option['start'] > $now));

        return array_map(function (array $option) use ($windows, $withPeople) {
            $window = $windows->get($option['window']);
            $start = CarbonImmutable::createFromTimestampUTC($option['start']);
            $end = CarbonImmutable::createFromTimestampUTC($option['end']);
            $date = self::local($start, $this->timezone);

            return [
                'key' => $this->optionKey($option),
                'window' => $option['window'],
                'from' => intdiv($option['start'] - $window->starts_at->getTimestamp(), $this->step),
                'to' => intdiv($option['end'] - $window->starts_at->getTimestamp(), $this->step),
                'start' => $start->toIso8601String(),
                'end' => $end->toIso8601String(),
                'day_label' => ucfirst($date->isoFormat('dddd D [de] MMMM')),
                'short_day' => ucfirst($date->isoFormat('ddd D MMM')),
                'time_label' => AvailabilityTime::label($start, $this->timezone).'–'.AvailabilityTime::label($end, $this->timezone),
                'duration_minutes' => intdiv($option['duration'], 60),
                'yes_count' => count($option['yes']),
                'maybe_count' => count($option['maybe']),
                ...($withPeople ? [
                    'yes' => $option['yes'],
                    'maybe' => $option['maybe'],
                    'no' => $option['no'],
                    'pending' => $option['pending'],
                ] : []),
            ];
        }, $limit === null ? $upcoming : array_slice($upcoming, 0, $limit));
    }

    /**
     * Clave opaca de una opción: no deja ver quién está en ella (va también
     * a los invitados) y cambia en cuanto cambia el intervalo o las personas,
     * así que sirve para saber si lo revisado sigue igual al convertir.
     *
     * @param  array{window: int, start: int, end: int, yes: list<int>, maybe: list<int>}  $option
     */
    public function optionKey(array $option): string
    {
        $content = implode('|', [$option['window'], $option['start'], $option['end'], implode(',', $option['yes']), implode(',', $option['maybe'])]);
        $hash = hash_hmac('sha256', 'clover-availability-option-v1|'.$this->poll->id.'|'.$content, (string) $this->poll->public_token, true);

        return rtrim(strtr(base64_encode(substr($hash, 0, 16)), '+/', '-_'), '=');
    }

    /** @return list<array{window: int, level: int, best_yes: int, best_maybe: int, too_short: bool, segments: list<array{from: int, to: int, yes: int, maybe: int}>}> */
    public function heat(): array
    {
        $windows = $this->windows->keyBy('id');

        return array_map(function (array $day) use ($windows) {
            $start = $windows->get($day['window'])->starts_at->getTimestamp();

            return [
                ...$day,
                'segments' => array_map(fn (array $segment) => [
                    'from' => intdiv($segment['start'] - $start, $this->step),
                    'to' => intdiv($segment['end'] - $start, $this->step),
                    'yes' => $segment['yes'],
                    'maybe' => $segment['maybe'],
                ], $day['segments']),
            ];
        }, $this->matcher->days());
    }

    /** La mejor opción en una línea, para avisos: «Sábado 9 de enero, 18:00–22:30 (4 pueden)». */
    public function bestLabel(): ?string
    {
        $best = $this->options(1, false)[0] ?? null;

        return $best === null ? null : $best['day_label'].', '.$best['time_label'].' ('.$best['yes_count'].($best['yes_count'] === 1 ? ' puede)' : ' pueden)');
    }

    private static function local(CarbonImmutable $instant, string $timezone, bool $convert = true): CarbonImmutable
    {
        return ($convert ? $instant->setTimezone($timezone) : $instant)->settings(['locale' => 'es']);
    }
}
