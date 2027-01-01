import assert from 'node:assert/strict';
import test from 'node:test';
import {
    appendCandidateDates,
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
