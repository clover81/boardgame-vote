<?php

namespace App\Support\Availability;

/**
 * Coincidencias de disponibilidad, sin base de datos: instantes en segundos
 * (UTC) e ids de participante.
 *
 * Cada día propuesto se parte en segmentos en los que nadie cambia de
 * estado. Una opción es un par (intervalo, grupo) máximo:
 *
 * - todo el grupo puede (o quizá puede) durante todo el intervalo;
 * - ampliar el intervalo por cualquier lado sacaría a alguien del grupo;
 * - nadie más puede durante todo el intervalo.
 *
 * Así cada opción es un grupo real disponible a la vez, y se conservan los
 * grupos distintos aunque se solapen en el tiempo: solo se descarta una
 * opción idéntica a otra, nunca una con personas distintas.
 *
 * Orden: más personas que pueden seguro, más duración (sin tope: hay
 * partidas largas), más personas que quizá y, por último, la fecha.
 *
 * @phpstan-type Window array{id: int, start: int, end: int}
 * @phpstan-type Range array{window: int, start: int, end: int, state: 'yes'|'maybe'}
 * @phpstan-type Participant array{id: int, responded: bool, ranges: list<Range>}
 * @phpstan-type Option array{window: int, start: int, end: int, duration: int, yes: list<int>, maybe: list<int>, no: list<int>, pending: list<int>}
 * @phpstan-type Segment array{start: int, end: int, yes: list<int>, maybe: list<int>}
 * @phpstan-type Day array{window: int, level: int, best_yes: int, best_maybe: int, segments: list<array{start: int, end: int, yes: int, maybe: int}>}
 */
final class AvailabilityMatcher
{
    /** @var array<int, list<Segment>> segmentos por día */
    private array $segments = [];

    /** @var list<int> */
    private array $responded = [];

    /** @var list<int> */
    private array $pending = [];

    /**
     * @param  list<Window>  $windows
     * @param  list<Participant>  $participants
     * @param  int|null  $minDuration  duración mínima útil, en segundos
     */
    public function __construct(
        private readonly array $windows,
        private readonly array $participants,
        private readonly ?int $minDuration = null,
    ) {
        foreach ($participants as $participant) {
            if ($participant['responded']) {
                $this->responded[] = $participant['id'];
            } else {
                $this->pending[] = $participant['id'];
            }
        }

        foreach ($windows as $window) {
            $this->segments[$window['id']] = $this->segmentsFor($window);
        }
    }

    /**
     * Mejores opciones, de la mejor a la peor.
     *
     * @return list<Option>
     */
    public function options(?int $limit = null): array
    {
        $options = [];

        foreach ($this->windows as $window) {
            $segments = $this->segments[$window['id']];
            $possible = array_map(fn (array $segment) => self::union($segment['yes'], $segment['maybe']), $segments);
            $sure = array_map(fn (array $segment) => $segment['yes'], $segments);
            $candidates = [];

            // Grupos máximos de quien puede o quizá, y de quien puede seguro:
            // «18–20 los dos seguro» no debe perderse dentro de «18–22, uno quizá».
            foreach ([$possible, $sure] as $sets) {
                foreach (self::maximalPairs($sets) as [$i, $j]) {
                    $option = $this->option($window['id'], $segments, $i, $j);
                    $candidates[$option['start'].':'.$option['end'].':'.implode(',', $option['yes']).'|'.implode(',', $option['maybe'])] = $option;
                }
            }

            foreach (self::undominated(array_values($candidates)) as $option) {
                if ($this->minDuration === null || $option['duration'] >= $this->minDuration) {
                    $options[] = $option;
                }
            }
        }

        usort($options, fn (array $a, array $b) => [count($b['yes']), $b['duration'], count($b['maybe']), $a['start'], $a['end']]
            <=> [count($a['yes']), $a['duration'], count($a['maybe']), $b['start'], $b['end']]);

        return $limit === null ? $options : array_slice($options, 0, $limit);
    }

    /**
     * Mapa de calor: por día, el mejor momento y los tramos con cuántos
     * pueden y quizá. Nivel 0 (nadie) a 4 (casi todos).
     *
     * @return list<Day>
     */
    public function days(): array
    {
        $total = count($this->participants);
        $days = [];

        foreach ($this->windows as $window) {
            $best = ['yes' => 0, 'maybe' => 0];
            $score = 0.0;
            $tramos = [];

            foreach ($this->segments[$window['id']] as $segment) {
                $yes = count($segment['yes']);
                $maybe = count($segment['maybe']);
                $value = $yes + $maybe / 2;

                if ($value > $score || ($value === $score && $yes > $best['yes'])) {
                    $score = $value;
                    $best = ['yes' => $yes, 'maybe' => $maybe];
                }

                $last = array_key_last($tramos);
                if ($last !== null && $tramos[$last]['yes'] === $yes && $tramos[$last]['maybe'] === $maybe) {
                    $tramos[$last]['end'] = $segment['end'];
                } else {
                    $tramos[] = ['start' => $segment['start'], 'end' => $segment['end'], 'yes' => $yes, 'maybe' => $maybe];
                }
            }

            $days[] = [
                'window' => $window['id'],
                'level' => self::level($score, $total),
                'best_yes' => $best['yes'],
                'best_maybe' => $best['maybe'],
                'segments' => $tramos,
            ];
        }

        return $days;
    }

    /** 0: nadie; 1–4: cuartos de los invitados (quizá cuenta la mitad). */
    public static function level(float $score, int $total): int
    {
        if ($score <= 0 || $total === 0) {
            return 0;
        }

        return max(1, min(4, (int) ceil($score / $total * 4)));
    }

    /**
     * Segmentos del día con quién puede y quién quizá en cada uno.
     *
     * @param  Window  $window
     * @return list<Segment>
     */
    private function segmentsFor(array $window): array
    {
        $edges = [$window['start'], $window['end']];
        $ranges = [];

        foreach ($this->participants as $participant) {
            foreach ($participant['ranges'] as $range) {
                $start = max($range['start'], $window['start']);
                $end = min($range['end'], $window['end']);

                if ($range['window'] !== $window['id'] || $end <= $start) {
                    continue;
                }

                $ranges[] = ['id' => $participant['id'], 'start' => $start, 'end' => $end, 'state' => $range['state']];
                $edges[] = $start;
                $edges[] = $end;
            }
        }

        $edges = array_values(array_unique($edges));
        sort($edges);
        $segments = [];

        for ($k = 0; $k < count($edges) - 1; $k++) {
            [$from, $to] = [$edges[$k], $edges[$k + 1]];
            $states = [];

            foreach ($ranges as $range) {
                if ($range['start'] <= $from && $range['end'] >= $to) {
                    // Si alguien solapara «puede» y «quizá», manda «puede».
                    $states[$range['id']] = ($states[$range['id']] ?? null) === 'yes' ? 'yes' : $range['state'];
                }
            }

            ksort($states);
            $segments[] = [
                'start' => $from,
                'end' => $to,
                'yes' => array_keys(array_filter($states, fn (string $state) => $state === 'yes')),
                'maybe' => array_keys(array_filter($states, fn (string $state) => $state === 'maybe')),
            ];
        }

        return $segments;
    }

    /**
     * Tramos [i, j] en los que un grupo está todo el tiempo y que no pueden
     * ampliarse sin sacar a alguien del grupo. El grupo de cada tramo es
     * quien está en todos sus segmentos, así que cada par es único.
     *
     * @param  list<list<int>>  $sets  personas por segmento
     * @return list<array{int, int}>
     */
    private static function maximalPairs(array $sets): array
    {
        $count = count($sets);
        $pairs = [];

        for ($i = 0; $i < $count; $i++) {
            $group = $sets[$i];

            // Si el segmento anterior tiene a todo el grupo, ningún intervalo empieza aquí con él.
            if ($group === [] || ($i > 0 && self::contains($sets[$i - 1], $group))) {
                continue;
            }

            for ($j = $i; $j < $count; $j++) {
                if ($j > $i) {
                    $group = array_values(array_intersect($group, $sets[$j]));
                }

                if ($group === []) {
                    break;
                }

                $extendsRight = $j + 1 < $count && self::contains($sets[$j + 1], $group);
                $extendsLeft = $i > 0 && self::contains($sets[$i - 1], $group);

                if (! $extendsRight && ! $extendsLeft) {
                    $pairs[] = [$i, $j];
                }
            }
        }

        return $pairs;
    }

    /**
     * Quita solo las opciones que otra mejora en todo: contiene su intervalo
     * y tiene, como mínimo, a las mismas personas seguras y posibles. Una
     * opción con alguien distinto siempre se conserva.
     *
     * @param  list<Option>  $options
     * @return list<Option>
     */
    private static function undominated(array $options): array
    {
        return array_values(array_filter($options, function (array $option) use ($options) {
            foreach ($options as $other) {
                if ($other === $option) {
                    continue;
                }

                if ($other['start'] <= $option['start'] && $other['end'] >= $option['end']
                    && self::contains($other['yes'], $option['yes'])
                    && self::contains(self::union($other['yes'], $other['maybe']), self::union($option['yes'], $option['maybe']))) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * Quién está en todo el tramo [i, j]: seguro, quizá, no y pendiente.
     *
     * @param  list<Segment>  $segments
     * @return Option
     */
    private function option(int $windowId, array $segments, int $i, int $j): array
    {
        $yes = $segments[$i]['yes'];
        $possible = self::union($segments[$i]['yes'], $segments[$i]['maybe']);

        for ($k = $i + 1; $k <= $j; $k++) {
            $yes = array_values(array_intersect($yes, $segments[$k]['yes']));
            $possible = array_values(array_intersect($possible, self::union($segments[$k]['yes'], $segments[$k]['maybe'])));
        }

        $start = $segments[$i]['start'];
        $end = $segments[$j]['end'];

        return [
            'window' => $windowId,
            'start' => $start,
            'end' => $end,
            'duration' => $end - $start,
            'yes' => $yes,
            'maybe' => array_values(array_diff($possible, $yes)),
            'no' => array_values(array_diff($this->responded, $possible)),
            'pending' => $this->pending,
        ];
    }

    /**
     * @param  list<int>  $a
     * @param  list<int>  $b
     * @return list<int>
     */
    private static function union(array $a, array $b): array
    {
        $all = array_values(array_unique(array_merge($a, $b)));
        sort($all);

        return $all;
    }

    /**
     * @param  list<int>  $set
     * @param  list<int>  $subset
     */
    private static function contains(array $set, array $subset): bool
    {
        return array_diff($subset, $set) === [];
    }
}
