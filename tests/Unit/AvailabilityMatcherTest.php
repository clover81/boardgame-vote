<?php

use App\Support\Availability\AvailabilityMatcher;

/*
 * Instantes en minutos desde las 00:00 del día 1 (× 60 = segundos), para
 * que las pruebas se lean como horas de reloj.
 */
function tAt(string $hhmm, int $day = 0): int
{
    [$h, $m] = array_map('intval', explode(':', $hhmm));

    return ($day * 24 * 60 + $h * 60 + $m) * 60;
}

/** @return array{window: int, start: int, end: int, state: 'yes'|'maybe'} */
function aSlot(int $window, string $from, string $to, string $state = 'yes', int $day = 0, int $endDay = -1): array
{
    return ['window' => $window, 'start' => tAt($from, $day), 'end' => tAt($to, $endDay < 0 ? $day : $endDay), 'state' => $state];
}

/** @param list<array{window: int, start: int, end: int, state: 'yes'|'maybe'}> $ranges */
function aWho(int $id, array $ranges, bool $responded = true): array
{
    return ['id' => $id, 'responded' => $responded, 'ranges' => $ranges];
}

/** Resumen legible: «18:00–20:00 yes[1,2] maybe[3]». */
function availabilityOption(array $option): string
{
    $clock = fn (int $s) => sprintf('%02d:%02d', intdiv($s, 3600) % 24, intdiv($s % 3600, 60));

    return $clock($option['start']).'–'.$clock($option['end'])
        .' yes['.implode(',', $option['yes']).'] maybe['.implode(',', $option['maybe']).']';
}

$evening = [['id' => 1, 'start' => tAt('17:00'), 'end' => tAt('23:00')]];

it('finds the real interval in which everyone overlaps, not the day', function () use ($evening) {
    $matcher = new AvailabilityMatcher($evening, [
        aWho(1, [aSlot(1, '17:00', '21:00')]),
        aWho(2, [aSlot(1, '18:30', '23:00')]),
    ]);

    expect(array_map('availabilityOption', $matcher->options()))->toBe([
        '18:30–21:00 yes[1,2] maybe[]',
        '18:30–23:00 yes[2] maybe[]',  // 4 h 30 min
        '17:00–21:00 yes[1] maybe[]',  // 4 h
    ]);
});

it('keeps groups with different people even when they overlap in time', function () use ($evening) {
    // 1 y 2 coinciden a primera hora; 2 y 3, al final. Ninguna absorbe a la otra.
    $options = (new AvailabilityMatcher($evening, [
        aWho(1, [aSlot(1, '17:00', '20:00')]),
        aWho(2, [aSlot(1, '17:00', '23:00')]),
        aWho(3, [aSlot(1, '19:00', '23:00')]),
    ]))->options();

    expect(array_map('availabilityOption', $options))->toContain(
        '17:00–20:00 yes[1,2] maybe[]',
        '19:00–23:00 yes[2,3] maybe[]',
        '19:00–20:00 yes[1,2,3] maybe[]',
    );
    // Todos los de cada opción están durante todo el intervalo.
    expect($options[0]['yes'])->toBe([1, 2, 3]);
});

it('does not hide a sure interval inside a longer one with a maybe', function () use ($evening) {
    $options = (new AvailabilityMatcher($evening, [
        aWho(1, [aSlot(1, '18:00', '20:00'), aSlot(1, '20:00', '22:00', 'maybe')]),
        aWho(2, [aSlot(1, '18:00', '22:00')]),
    ]))->options();

    expect(array_map('availabilityOption', $options))->toBe([
        '18:00–20:00 yes[1,2] maybe[]',
        '18:00–22:00 yes[2] maybe[1]',
    ]);
});

it('drops only options that another one beats with the same people', function () use ($evening) {
    // Mismo grupo toda la tarde: una sola opción, no cada trozo.
    $options = (new AvailabilityMatcher($evening, [
        aWho(1, [aSlot(1, '17:00', '19:00'), aSlot(1, '19:00', '23:00')]),
        aWho(2, [aSlot(1, '17:00', '23:00')]),
    ]))->options();

    expect(array_map('availabilityOption', $options))->toBe(['17:00–23:00 yes[1,2] maybe[]']);
});

it('handles several ranges per person and the gaps between them', function () use ($evening) {
    $options = (new AvailabilityMatcher($evening, [
        aWho(1, [aSlot(1, '17:00', '18:00'), aSlot(1, '21:00', '23:00')]),
        aWho(2, [aSlot(1, '17:00', '23:00')]),
    ]))->options();

    expect(array_map('availabilityOption', $options))->toBe([
        '21:00–23:00 yes[1,2] maybe[]',
        '17:00–18:00 yes[1,2] maybe[]',
        '17:00–23:00 yes[2] maybe[]',
    ]);
});

it('treats touching ranges as continuous and never as an overlap', function () use ($evening) {
    $options = (new AvailabilityMatcher($evening, [
        aWho(1, [aSlot(1, '17:00', '19:00')]),
        aWho(2, [aSlot(1, '19:00', '21:00')]),
    ]))->options();

    // Se tocan a las 19:00, pero no coinciden ni un minuto.
    foreach ($options as $option) {
        expect(count($option['yes']))->toBe(1);
    }
});

it('clips ranges to the proposed window', function () use ($evening) {
    $options = (new AvailabilityMatcher($evening, [
        aWho(1, [aSlot(1, '15:00', '18:00')]),
    ]))->options();

    expect(array_map('availabilityOption', $options))->toBe(['17:00–18:00 yes[1] maybe[]']);
});

it('ranks by sure people, then useful duration with no cap, then maybes, then date', function () {
    $windows = [
        ['id' => 1, 'start' => tAt('10:00'), 'end' => tAt('22:00')],
        ['id' => 2, 'start' => tAt('10:00', 1), 'end' => tAt('22:00', 1)],
    ];
    $options = (new AvailabilityMatcher($windows, [
        // Día 1: 2 seguros durante 10 h (partida larga). Día 2: 2 seguros 3 h + 1 quizá.
        aWho(1, [aSlot(1, '10:00', '20:00'), aSlot(2, '18:00', '21:00', 'yes', 1)]),
        aWho(2, [aSlot(1, '10:00', '20:00'), aSlot(2, '18:00', '21:00', 'yes', 1)]),
        aWho(3, [aSlot(2, '18:00', '21:00', 'maybe', 1)]),
    ]))->options();

    expect($options[0]['window'])->toBe(1)
        ->and($options[0]['duration'])->toBe(10 * 3600)
        ->and($options[1]['window'])->toBe(2)
        ->and($options[1]['maybe'])->toBe([3]);
});

it('breaks exact ties by the earliest date', function () {
    $windows = [
        ['id' => 1, 'start' => tAt('18:00'), 'end' => tAt('22:00')],
        ['id' => 2, 'start' => tAt('18:00', 7), 'end' => tAt('22:00', 7)],
    ];
    $options = (new AvailabilityMatcher($windows, [
        aWho(1, [aSlot(2, '18:00', '22:00', 'yes', 7), aSlot(1, '18:00', '22:00')]),
    ]))->options();

    expect(array_column($options, 'window'))->toBe([1, 2]);
});

it('applies the optional minimum duration', function () use ($evening) {
    $participants = [
        aWho(1, [aSlot(1, '17:00', '19:00'), aSlot(1, '20:00', '23:00')]),
        aWho(2, [aSlot(1, '17:00', '23:00')]),
    ];

    $all = (new AvailabilityMatcher($evening, $participants))->options();
    $long = (new AvailabilityMatcher($evening, $participants, 3 * 3600))->options();

    expect(array_map('availabilityOption', $all))->toContain('17:00–19:00 yes[1,2] maybe[]')
        ->and(array_map('availabilityOption', $long))->toBe([
            '20:00–23:00 yes[1,2] maybe[]',
            '17:00–23:00 yes[2] maybe[]',
        ]);
});

it('splits the rest into no and pending without confusing them', function () use ($evening) {
    $options = (new AvailabilityMatcher($evening, [
        aWho(1, [aSlot(1, '18:00', '22:00')]),
        aWho(2, []),                       // «no puedo ningún día»
        aWho(3, [aSlot(1, '21:00', '23:00')]),
        aWho(4, [], responded: false),     // sin responder
    ]))->options();

    expect($options[0])->toMatchArray([
        'yes' => [1, 3],
        'no' => [2],
        'pending' => [4],
    ]);
    expect($options[1])->toMatchArray(['yes' => [1], 'no' => [2, 3], 'pending' => [4]]);
});

it('crosses midnight within the same proposed day', function () {
    $windows = [['id' => 1, 'start' => tAt('20:00'), 'end' => tAt('03:00', 1)]];
    $options = (new AvailabilityMatcher($windows, [
        aWho(1, [aSlot(1, '22:00', '02:00', 'yes', 0, 1)]),
        aWho(2, [aSlot(1, '23:30', '03:00', 'yes', 0, 1)]),
    ]))->options();

    expect($options[0]['start'])->toBe(tAt('23:30'))
        ->and($options[0]['end'])->toBe(tAt('02:00', 1))
        ->and($options[0]['duration'])->toBe(150 * 60);
});

it('returns no options when nobody can', function () use ($evening) {
    expect((new AvailabilityMatcher($evening, [aWho(1, []), aWho(2, [], false)]))->options())->toBe([]);
});

it('builds the heat map with levels and merged stretches', function () {
    $windows = [
        ['id' => 1, 'start' => tAt('17:00'), 'end' => tAt('23:00')],
        ['id' => 2, 'start' => tAt('17:00', 1), 'end' => tAt('23:00', 1)],
    ];
    $days = (new AvailabilityMatcher($windows, [
        aWho(1, [aSlot(1, '17:00', '23:00')]),
        aWho(2, [aSlot(1, '19:00', '23:00'), aSlot(2, '18:00', '20:00', 'maybe', 1)]),
        aWho(3, [aSlot(1, '19:00', '21:00', 'maybe')]),
        aWho(4, [], false),
    ]))->days();

    // Día 1: mejor momento 19–21 con 2 seguros y 1 quizá → 2,5 / 4 → nivel 3.
    expect($days[0])->toMatchArray(['window' => 1, 'level' => 3, 'best_yes' => 2, 'best_maybe' => 1])
        ->and(array_map(fn ($s) => [$s['yes'], $s['maybe']], $days[0]['segments']))
        ->toBe([[1, 0], [2, 1], [2, 0]]);
    // Día 2: solo 1 quizá → 0,5 / 4 → nivel 1.
    expect($days[1])->toMatchArray(['level' => 1, 'best_yes' => 0, 'best_maybe' => 1]);
});

it('keeps level 4 for everyone and 0 for nobody', function () {
    expect(AvailabilityMatcher::level(0, 5))->toBe(0)
        ->and(AvailabilityMatcher::level(0.5, 20))->toBe(1)
        ->and(AvailabilityMatcher::level(5, 5))->toBe(4)
        ->and(AvailabilityMatcher::level(1, 0))->toBe(0);
});

it('every option has all its people during the whole interval (random check)', function () {
    mt_srand(20270101);

    for ($round = 0; $round < 200; $round++) {
        $windows = [['id' => 1, 'start' => tAt('16:00'), 'end' => tAt('02:00', 1)]];
        $participants = [];

        for ($p = 1; $p <= 6; $p++) {
            $ranges = [];
            $cursor = tAt('16:00');
            while (mt_rand(0, 2) > 0 && $cursor < tAt('02:00', 1)) {
                $start = $cursor + mt_rand(0, 6) * 1800;
                $end = min($start + mt_rand(1, 8) * 1800, tAt('02:00', 1));
                if ($start >= $end) {
                    break;
                }
                $ranges[] = ['window' => 1, 'start' => $start, 'end' => $end, 'state' => mt_rand(0, 3) ? 'yes' : 'maybe'];
                $cursor = $end;
            }
            $participants[] = aWho($p, $ranges, mt_rand(0, 5) > 0);
        }

        $options = (new AvailabilityMatcher($windows, $participants))->options();
        $byId = array_column($participants, null, 'id');

        foreach ($options as $option) {
            // Cada minuto del intervalo, cada persona del grupo está en el estado que se le atribuye.
            for ($t = $option['start']; $t < $option['end']; $t += 1800) {
                foreach (['yes' => ['yes'], 'maybe' => ['yes', 'maybe']] as $key => $allowed) {
                    foreach ($option[$key] as $id) {
                        $covered = array_filter($byId[$id]['ranges'], fn ($r) => $r['start'] <= $t && $r['end'] > $t && in_array($r['state'], $allowed, true));
                        expect($covered)->not->toBe([]);
                    }
                }
            }

            // Y es máximo: ampliar media hora a cualquier lado pierde a alguien.
            foreach ([[$option['start'] - 1800, $option['start']], [$option['end'], $option['end'] + 1800]] as [$from, $to]) {
                if ($from < tAt('16:00') || $to > tAt('02:00', 1)) {
                    continue;
                }
                $everyone = array_merge($option['yes'], $option['maybe']);
                $stillAll = array_filter($everyone, fn ($id) => array_filter($byId[$id]['ranges'], fn ($r) => $r['start'] <= $from && $r['end'] >= $to) !== []);
                $sameStates = count($stillAll) === count($everyone)
                    && array_filter($option['yes'], fn ($id) => array_filter($byId[$id]['ranges'], fn ($r) => $r['start'] <= $from && $r['end'] >= $to && $r['state'] === 'yes') === []) === [];
                expect($sameStates)->toBeFalse();
            }
        }
    }
});

it('keeps the intermediate combination between the sure and the possible groups', function () {
    // A puede de 18 a 21 y quizá de 21 a 22; B quizá de 19 a 22. 19–21 con
    // A seguro y B quizá no la mejora ninguna otra opción: debe aparecer.
    $options = (new AvailabilityMatcher([['id' => 1, 'start' => tAt('17:00'), 'end' => tAt('23:00')]], [
        aWho(1, [aSlot(1, '18:00', '21:00'), aSlot(1, '21:00', '22:00', 'maybe')]),
        aWho(2, [aSlot(1, '19:00', '22:00', 'maybe')]),
    ]))->options();

    expect(array_map('availabilityOption', $options))->toEqualCanonicalizing([
        '18:00–21:00 yes[1] maybe[]',
        '19:00–21:00 yes[1] maybe[2]',
        '18:00–22:00 yes[] maybe[1]',
        '19:00–22:00 yes[] maybe[1,2]',
    ]);
});

/**
 * Fuerza bruta: todos los intervalos de media hora del día con quién está
 * seguro y quién es posible, y se quitan los que otro contiene con, como
 * mínimo, las mismas personas seguras y posibles.
 *
 * @return list<string>
 */
function availabilityBruteForce(array $window, array $participants): array
{
    $slot = 1800;
    $all = [];

    for ($start = $window['start']; $start < $window['end']; $start += $slot) {
        for ($end = $start + $slot; $end <= $window['end']; $end += $slot) {
            $yes = $possible = [];
            foreach ($participants as $p) {
                $state = 'yes';
                for ($t = $start; $t < $end; $t += $slot) {
                    $here = null;
                    foreach ($p['ranges'] as $r) {
                        if ($r['start'] <= $t && $r['end'] > $t) {
                            $here = $here === 'yes' || $r['state'] === 'yes' ? 'yes' : 'maybe';
                        }
                    }
                    $state = $here === null ? null : ($state === 'yes' && $here === 'yes' ? 'yes' : ($state === null ? null : 'maybe'));
                    if ($state === null) {
                        break;
                    }
                }
                if ($state !== null) {
                    $possible[] = $p['id'];
                    if ($state === 'yes') {
                        $yes[] = $p['id'];
                    }
                }
            }
            if ($possible !== []) {
                $all[] = compact('start', 'end', 'yes', 'possible');
            }
        }
    }

    $kept = array_filter($all, function ($o) use ($all) {
        foreach ($all as $other) {
            if ($other !== $o && $other['start'] <= $o['start'] && $other['end'] >= $o['end']
                && array_diff($o['yes'], $other['yes']) === [] && array_diff($o['possible'], $other['possible']) === []) {
                return false;
            }
        }

        return true;
    });

    return array_values(array_map(fn ($o) => availabilityOption([
        'start' => $o['start'], 'end' => $o['end'], 'yes' => $o['yes'], 'maybe' => array_values(array_diff($o['possible'], $o['yes'])),
    ]), $kept));
}

it('returns exactly the undominated combinations of a brute-force search (random check)', function () {
    mt_srand(20270102);
    $window = ['id' => 1, 'start' => tAt('17:00'), 'end' => tAt('01:00', 1)];

    for ($round = 0; $round < 150; $round++) {
        $participants = [];
        for ($p = 1; $p <= 5; $p++) {
            $ranges = [];
            $cursor = $window['start'];
            while (mt_rand(0, 3) > 0 && $cursor < $window['end']) {
                $start = $cursor + mt_rand(0, 4) * 1800;
                $end = min($start + mt_rand(1, 6) * 1800, $window['end']);
                if ($start >= $end) {
                    break;
                }
                $ranges[] = ['window' => 1, 'start' => $start, 'end' => $end, 'state' => mt_rand(0, 2) ? 'yes' : 'maybe'];
                $cursor = $end;
            }
            $participants[] = aWho($p, $ranges);
        }

        $found = array_map('availabilityOption', (new AvailabilityMatcher([$window], $participants))->options());

        expect($found)->toEqualCanonicalizing(availabilityBruteForce($window, $participants));
    }
});

it('does not light up a day where nobody overlaps the minimum duration', function () {
    $windows = [
        ['id' => 1, 'start' => tAt('17:00'), 'end' => tAt('23:00')],
        ['id' => 2, 'start' => tAt('17:00', 1), 'end' => tAt('23:00', 1)],
    ];
    // Día 1: los cuatro, pero juntos solo una hora. Día 2: dos, cuatro horas.
    $participants = [
        aWho(1, [aSlot(1, '17:00', '19:00'), aSlot(2, '18:00', '22:00', 'yes', 1)]),
        aWho(2, [aSlot(1, '18:00', '20:00'), aSlot(2, '18:00', '22:00', 'yes', 1)]),
        aWho(3, [aSlot(1, '18:00', '19:00')]),
        aWho(4, [aSlot(1, '18:00', '21:00')]),
    ];

    $free = (new AvailabilityMatcher($windows, $participants))->days();
    expect($free[0])->level->toBe(4)->best_yes->toBe(4)->too_short->toBeFalse();

    $days = (new AvailabilityMatcher($windows, $participants, 4 * 3600))->days();
    expect($days[0])->level->toBe(0)->best_yes->toBe(0)->too_short->toBeTrue()
        ->and($days[1])->level->toBe(2)->best_yes->toBe(2)->too_short->toBeFalse();
});
