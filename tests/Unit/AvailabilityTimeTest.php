<?php

use App\Support\Availability\AvailabilityTime;
use App\Support\Availability\NonexistentLocalTime;

const MADRID = 'Europe/Madrid';

it('turns a Madrid evening into real UTC instants in winter and summer', function () {
    [$from, $to] = AvailabilityTime::window('2027-01-16', '17:00', '23:00', MADRID);
    expect($from->toIso8601String())->toBe('2027-01-16T16:00:00+00:00')
        ->and($to->toIso8601String())->toBe('2027-01-16T22:00:00+00:00');

    [$from, $to] = AvailabilityTime::window('2027-07-10', '17:00', '23:00', MADRID);
    expect($from->toIso8601String())->toBe('2027-07-10T15:00:00+00:00')
        ->and($to->toIso8601String())->toBe('2027-07-10T21:00:00+00:00');
});

it('ends on the next day when the end is not after the start', function () {
    [$from, $to] = AvailabilityTime::window('2027-01-16', '20:00', '02:00', MADRID);

    expect($from->toIso8601String())->toBe('2027-01-16T19:00:00+00:00')
        ->and($to->toIso8601String())->toBe('2027-01-17T01:00:00+00:00')
        ->and($from->diffInMinutes($to))->toEqual(360);
});

it('allows a whole day from midnight to midnight, but not longer', function () {
    [$from, $to] = AvailabilityTime::window('2027-01-16', '00:00', '00:00', MADRID);
    expect($from->diffInMinutes($to))->toEqual(1440);
});

it('counts real hours across the spring and autumn clock changes', function () {
    // 28‑03‑2027: de 02:00 se pasa a 03:00; de 00:00 a 04:00 hay 3 h.
    [$from, $to] = AvailabilityTime::window('2027-03-28', '00:00', '04:00', MADRID);
    expect($from->diffInMinutes($to))->toEqual(180);

    // 31‑10‑2027: de 03:00 se vuelve a 02:00; hay 5 h.
    [$from, $to] = AvailabilityTime::window('2027-10-31', '00:00', '04:00', MADRID);
    expect($from->diffInMinutes($to))->toEqual(300);

    // Una noche de sábado que cruza el cambio: 22:00–03:00 dura 4 h y 6 h.
    [$from, $to] = AvailabilityTime::window('2027-03-27', '22:00', '03:00', MADRID);
    expect($from->diffInMinutes($to))->toEqual(240);
    [$from, $to] = AvailabilityTime::window('2027-10-30', '22:00', '03:00', MADRID);
    expect($from->diffInMinutes($to))->toEqual(360);
});

it('rejects a time that does not exist in spring', function () {
    AvailabilityTime::window('2027-03-28', '02:30', '05:00', MADRID);
})->throws(NonexistentLocalTime::class);

it('rejects an end that does not exist in spring', function () {
    AvailabilityTime::window('2027-03-27', '22:00', '02:30', MADRID);
})->throws(NonexistentLocalTime::class);

it('takes the first occurrence of a repeated autumn time', function () {
    $first = AvailabilityTime::wall('2027-10-31', '02:30', MADRID);

    expect($first?->utc()->format('H:i'))->toBe('00:30')
        ->and($first?->format('T'))->toBe('CEST');
});

it('builds slot grids with real steps and labels them in local time', function () {
    [$from, $to] = AvailabilityTime::window('2027-10-31', '01:00', '04:00', MADRID);
    $labels = array_map(fn ($at) => AvailabilityTime::label($at, MADRID), AvailabilityTime::grid($from, $to, 30));

    // El reloj repite 02:00–03:00: 4 h reales, 8 franjas.
    expect($labels)->toBe(['01:00', '01:30', '02:00', '02:30', '02:00', '02:30', '03:00', '03:30']);

    [$from, $to] = AvailabilityTime::window('2027-03-28', '01:00', '04:00', MADRID);
    $labels = array_map(fn ($at) => AvailabilityTime::label($at, MADRID), AvailabilityTime::grid($from, $to, 30));
    expect($labels)->toBe(['01:00', '01:30', '03:00', '03:30']);
});

it('rejects malformed input', function (string $date, string $time) {
    AvailabilityTime::wall($date, $time, MADRID);
})->with([
    ['2027-1-16', '17:00'],
    ['2027-01-16', '24:00'],
    ['2027-01-16', '7:00'],
])->throws(InvalidArgumentException::class);
