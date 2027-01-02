import assert from 'node:assert/strict';
import test from 'node:test';
import {
    appendCandidateDates,
    bestOptionShareText,
    countdownLabel,
    meepleInitials,
    meepleRow,
    remainingAvailability,
    namesList,
    stripSegments,
    applyToDays,
    daySummary,
    draftFromRanges,
    durationLabel,
    heatDescription,
    hourGroups,
    monthGrid,
    paint,
    peopleLabel,
    presets,
    rangesFromDraft,
    sameDraft,
    slotsBetween,
    wallMinutes,
} from '../../resources/js/lib/availability.ts';

/** Día propuesto con medias horas de reloj, como las manda el servidor. */
function day(id, labels, extra = {}) {
    const slots = labels.map((label, index) => {
        const [hour, minute] = label.split(':').map(Number);
        return { index, label, hour, minute };
    });
    return {
        id,
        date: '2027-01-16',
        weekday: 'Sáb',
        day: 16,
        month: 'ene',
        label: 'Sábado 16 de enero',
        short_label: 'Sáb 16 ene',
        start_time: labels[0],
        end_time: extra.end ?? '23:00',
        end_label: extra.end ?? '23:00',
        crosses_midnight: false,
        slots,
        past: false,
        ...extra,
    };
}

function every30(from, count) {
    const [h, m] = from.split(':').map(Number);
    return Array.from({ length: count }, (_, i) => {
        const total = (h * 60 + m + i * 30) % 1440;
        return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
    });
}

const evening = day(1, every30('17:00', 12));
const night = day(2, every30('20:00', 14), {
    end: '03:00',
    end_label: '03:00',
    crosses_midnight: true,
});

await test('ranges and draft round-trip, merging neighbours with the same state', () => {
    const ranges = [
        { window: 1, from: 0, to: 2, state: 'yes' },
        { window: 1, from: 2, to: 4, state: 'yes' },
        { window: 1, from: 6, to: 8, state: 'maybe' },
    ];
    assert.deepEqual(rangesFromDraft(draftFromRanges(ranges)), [
        { window: 1, from: 0, to: 4, state: 'yes' },
        { window: 1, from: 6, to: 8, state: 'maybe' },
    ]);
});

await test('yes wins over maybe when ranges overlap', () => {
    const draft = draftFromRanges([
        { window: 1, from: 0, to: 4, state: 'maybe' },
        { window: 1, from: 2, to: 6, state: 'yes' },
    ]);
    assert.deepEqual(rangesFromDraft(draft), [
        { window: 1, from: 0, to: 2, state: 'maybe' },
        { window: 1, from: 2, to: 6, state: 'yes' },
    ]);
});

await test('painting and clearing leave no empty days behind', () => {
    let draft = paint({}, 1, 0, 4, 'yes');
    draft = paint(draft, 1, 2, 4, 'maybe');
    assert.equal(
        daySummary(evening, draft),
        '17:00–18:00 · 18:00–19:00 (quizá)',
    );
    draft = paint(draft, 1, 0, 4, 'clear');
    assert.deepEqual(draft, {});
    assert.equal(daySummary(evening, draft), 'Sin marcar');
});

await test('wall minutes keep counting after midnight', () => {
    const minutes = wallMinutes(night.slots);
    assert.equal(minutes[0], 20 * 60);
    assert.equal(minutes[8], 24 * 60);
    assert.equal(minutes[13], 26 * 60 + 30);
});

await test('the repeated autumn hour is not a new day', () => {
    // 31‑10‑2027: el reloj pasa dos veces por 02:00–03:00.
    const autumn = day(
        3,
        [
            '01:00',
            '01:30',
            '02:00',
            '02:30',
            '02:00',
            '02:30',
            '03:00',
            '03:30',
        ],
        { end: '04:00', end_label: '04:00' },
    );
    assert.deepEqual(
        wallMinutes(autumn.slots),
        [60, 90, 120, 150, 120, 150, 180, 210],
    );
    // «De 02:00 a 03:00» son las dos horas reales.
    assert.deepEqual(slotsBetween(autumn, '02:00', '03:00'), [2, 6]);
});

await test('the skipped spring hour simply is not there', () => {
    const spring = day(4, ['01:00', '01:30', '03:00', '03:30'], {
        end: '04:00',
        end_label: '04:00',
    });
    assert.deepEqual(slotsBetween(spring, '01:00', '04:00'), [0, 4]);
    assert.deepEqual(slotsBetween(spring, '01:30', '03:30'), [1, 3]);
});

await test('clock ranges select the right slots, also across midnight', () => {
    assert.deepEqual(slotsBetween(evening, '19:00', '23:00'), [4, 12]);
    assert.deepEqual(slotsBetween(evening, '16:00', '18:00'), [0, 2]);
    assert.equal(slotsBetween(evening, '10:00', '12:00'), null);
    assert.deepEqual(slotsBetween(night, '22:00', '01:00'), [4, 10]);
    assert.deepEqual(slotsBetween(night, '00:00', '02:00'), [8, 12]);
});

await test('the same schedule applies to several days at once', () => {
    const other = { ...evening, id: 5 };
    const past = { ...evening, id: 6, past: true };
    const draft = applyToDays(
        {},
        [evening, other, past, night],
        [1, 5, 6, 2],
        { from: '20:00', to: '23:00' },
        'yes',
    );

    assert.deepEqual(rangesFromDraft(draft), [
        { window: 1, from: 6, to: 12, state: 'yes' },
        { window: 2, from: 0, to: 6, state: 'yes' },
        { window: 5, from: 6, to: 12, state: 'yes' },
    ]);

    const all = applyToDays({}, [evening, night], [1, 2], 'all', 'maybe');
    assert.deepEqual(rangesFromDraft(all), [
        { window: 1, from: 0, to: 12, state: 'maybe' },
        { window: 2, from: 0, to: 14, state: 'maybe' },
    ]);
});

await test('presets split the schedule on the hour', () => {
    assert.deepEqual(
        presets(evening).map((p) => p.label),
        ['17:00–23:00', '17:00–20:00', '20:00–23:00'],
    );
    assert.deepEqual(
        presets(night).map((p) => p.label),
        ['20:00–03:00', '20:00–00:00', '00:00–03:00'],
    );
});

await test('hour groups never split an hour across rows', () => {
    const groups = hourGroups(
        day(7, ['17:30', '18:00', '18:30', '19:00']).slots,
    );
    assert.deepEqual(
        groups.map((g) => [g.label, g.slots.length]),
        [
            ['17', 1],
            ['18', 2],
            ['19', 1],
        ],
    );
});

await test('labels say who can in words', () => {
    assert.equal(peopleLabel(1, 0), '1 puede');
    assert.equal(peopleLabel(4, 2), '4 pueden · 2 quizá');
    assert.equal(durationLabel(150), '2 h 30 min');
    assert.equal(durationLabel(600), '10 h');
    assert.equal(durationLabel(30), '30 min');
});

await test('comparing drafts ignores how they were built', () => {
    assert.ok(
        sameDraft(
            paint({}, 1, 0, 4, 'yes'),
            draftFromRanges([
                { window: 1, from: 0, to: 2, state: 'yes' },
                { window: 1, from: 2, to: 4, state: 'yes' },
            ]),
        ),
    );
    assert.ok(
        !sameDraft(paint({}, 1, 0, 4, 'yes'), paint({}, 1, 0, 4, 'maybe')),
    );
});

await test('month grid starts on Monday', () => {
    const weeks = monthGrid(2027, 0); // enero de 2027 empieza en viernes
    assert.deepEqual(weeks[0], [
        null,
        null,
        null,
        null,
        '2027-01-01',
        '2027-01-02',
        '2027-01-03',
    ]);
    assert.equal(weeks.flat().filter(Boolean).length, 31);
});

await test('describes the heat of a day in words, also with only maybes', () => {
    assert.equal(heatDescription(5, 0, 0), 'nadie puede todavía');
    assert.equal(heatDescription(5, 0, 2), 'nadie seguro, 2 quizá');
    assert.equal(heatDescription(5, 1, 0), 'hasta 1 de 5 puede');
    assert.equal(heatDescription(5, 3, 1), 'hasta 3 de 5 pueden y 1 quizá');
});

await test('calendar shortcuts never discard previously selected dates at the limit', () => {
    const selected = ['2027-02-05', '2027-02-06'];
    const candidates = ['2027-01-08', '2027-01-09'];

    assert.deepEqual(appendCandidateDates(selected, candidates, 3), [
        '2027-01-08',
        '2027-02-05',
        '2027-02-06',
    ]);
    assert.deepEqual(appendCandidateDates(selected, candidates, 2), selected);
    assert.deepEqual(appendCandidateDates(selected, selected, 3), selected);
});

await test('countdown to the deadline in Madrid time', () => {
    const now = new Date('2027-01-05T10:00:00Z'); // 11:00 en Madrid
    assert.equal(countdownLabel(null, now), null);
    assert.equal(countdownLabel('2027-01-05T09:00:00Z', now), null);
    assert.equal(
        countdownLabel('2027-01-05T10:45:00Z', now),
        'Cierra en 45 min',
    );
    assert.equal(
        countdownLabel('2027-01-05T19:00:00Z', now),
        'Cierra hoy a las 20:00',
    );
    // 23:30 UTC ya es el día siguiente en Madrid.
    assert.equal(
        countdownLabel('2027-01-05T23:30:00Z', now),
        'Cierra mañana a las 00:30',
    );
    assert.equal(
        countdownLabel('2027-01-08T19:00:00Z', now),
        'Cierra en 3 días',
    );
});

await test('the WhatsApp text for the best option carries numbers, never names', () => {
    const text = bestOptionShareText(
        'Partida larga',
        {
            day_label: 'Sábado 9 de enero',
            time_label: '19:00–23:00',
            yes_count: 4,
            maybe_count: 1,
        },
        7,
    );
    assert.equal(
        text,
        '📅 «Partida larga»: la mejor fecha por ahora es el sábado 9 de enero, 19:00–23:00. Podemos 4 de 7 (y 1 quizá). ¿La cerramos?',
    );
    assert.doesNotMatch(
        bestOptionShareText(
            'x',
            {
                day_label: 'Lunes',
                time_label: '1',
                yes_count: 2,
                maybe_count: 0,
            },
            3,
        ),
        /quizá/,
    );
});

await test('the mini strip places each stretch and highlights the peak of the day', () => {
    // La intensidad va respecto al mejor momento del día, no al total: si
    // como mucho coinciden 2 de 7, ese tramo se ve lleno y el resto, tenue.
    assert.deepEqual(
        stripSegments(
            [
                { from: 0, to: 2, yes: 0, maybe: 0 },
                { from: 2, to: 6, yes: 1, maybe: 0 },
                { from: 6, to: 8, yes: 2, maybe: 0 },
            ],
            8,
            7,
        ),
        [
            { left: 25, width: 50, intensity: 0.5, peak: false },
            { left: 75, width: 25, intensity: 1, peak: true },
        ],
    );
    // Quizá cuenta la mitad.
    assert.deepEqual(
        stripSegments(
            [
                { from: 0, to: 4, yes: 2, maybe: 0 },
                { from: 4, to: 8, yes: 1, maybe: 2 },
            ],
            8,
            4,
        ).map((piece) => piece.peak),
        [true, true],
    );
    assert.deepEqual(
        stripSegments([{ from: 0, to: 2, yes: 1, maybe: 0 }], 0, 3),
        [],
    );
});

await test('meeple initials tell people apart, even when they share a letter', () => {
    const initials = meepleInitials([
        { id: 1, name: 'Olga (tú)' },
        { id: 2, name: 'Ana' },
        { id: 3, name: 'Alberto' },
        { id: 4, name: 'Bea' },
        { id: 5, name: 'ana maría' },
        { id: 6, name: '' },
    ]);
    assert.equal(initials.get(1), 'O');
    assert.equal(initials.get(4), 'B');
    // Ana, Alberto y «ana maría» empiezan igual: dos letras, distintas.
    assert.equal(initials.get(2), 'An');
    assert.equal(initials.get(3), 'Al');
    assert.equal(initials.get(5), 'AM');
    assert.equal(initials.get(6), '?');
});

await test('names of who can, as a short readable list', () => {
    assert.equal(namesList([]), '');
    assert.equal(namesList(['Ana']), 'Ana');
    assert.equal(namesList(['Ana', 'Bea']), 'Ana y Bea');
    assert.equal(namesList(['Ana', 'Bea', 'Carlos']), 'Ana, Bea y Carlos');
});

await test('meeples: yes, then maybe, then the rest, with +N beyond the limit', () => {
    const row = meepleRow(['a', 'b'], ['c'], ['d'], ['e', 'f'], 4);
    assert.deepEqual(
        row.shown.map((m) => `${m.item}:${m.state}`),
        ['a:yes', 'b:yes', 'c:maybe', 'd:no'],
    );
    assert.equal(row.hidden, 2);
    assert.equal(meepleRow([1], [], [], [], 8).hidden, 0);
});

await test('initials remain unique even with identical or very similar names', () => {
    const people = [
        { id: 3, name: 'Andrea' },
        { id: 1, name: 'Ana' },
        { id: 2, name: 'Anabel' },
        { id: 4, name: 'Ana' },
    ];
    const initials = meepleInitials(people);
    assert.equal(new Set(initials.values()).size, people.length);
    assert.deepEqual(initials, meepleInitials([...people].reverse()));
    assert.equal(initials.get(1), 'A1');
});

await test('the countdown remains visible in the last minute', () => {
    assert.equal(
        countdownLabel(
            '2027-01-02T18:00:40Z',
            new Date('2027-01-02T18:00:00Z'),
        ),
        'Cierra en menos de 1 min',
    );
});

await test('pending and no are different even when guests remain anonymous', () => {
    assert.deepEqual(remainingAvailability(7, 5, 3, 1), { no: 1, pending: 2 });
    assert.deepEqual(
        meepleRow(['a'], [], ['b'], ['c']).shown.map((m) => m.state),
        ['yes', 'no', 'pending'],
    );
});
