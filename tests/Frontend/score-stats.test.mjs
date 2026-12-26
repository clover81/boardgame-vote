import test from 'node:test';
import assert from 'node:assert/strict';
import {
    chartGeometry,
    defaultScorePlayerId,
    formatScoreDate,
    nearestIndex,
    playedTimes,
    variantLabel,
} from '../../resources/js/lib/score-stats.ts';

const player = (id, name, scored) => ({ id, name, scored });

void test('the account player is chosen first, then whoever has more scored plays', () => {
    const players = [
        player(1, 'Bea', 2),
        player(2, 'Ana', 5),
        player(3, 'Cris', 5),
    ];
    assert.equal(defaultScorePlayerId(players, 1), 1);
    assert.equal(defaultScorePlayerId(players, 99), 2);
    assert.equal(defaultScorePlayerId(players, null), 2);
    assert.equal(defaultScorePlayerId([], 1), null);
});

void test('versions are named without mixing base game and expansions', () => {
    assert.equal(variantLabel({ expansion: null }), 'Juego base');
    assert.equal(
        variantLabel({ expansion: { id: 1, name: 'Pabellón' } }),
        'Con Pabellón',
    );
});

void test('dates are read as local days and repeated records say how often', () => {
    assert.equal(formatScoreDate('2026-01-01'), '1 ene 2026');
    assert.equal(playedTimes(1), '');
    assert.equal(playedTimes(3), '3 veces');
});

void test('the chart keeps zero in view when scores cross it and handles a flat series', () => {
    const box = { width: 220, height: 120, padX: 10, padY: 10 };
    const crossing = chartGeometry([-5, 0, 10], box);
    assert.ok(crossing.bottom < -5 && crossing.top > 10);
    assert.equal(crossing.points[0].x, 10);
    assert.equal(crossing.points[2].x, 210);
    assert.ok(
        crossing.points[0].y > crossing.points[2].y,
        'más puntos, más arriba',
    );
    assert.match(crossing.path, /^M10,[\d.]+ L110,[\d.]+ L210,[\d.]+$/);

    const flat = chartGeometry([4, 4], box);
    assert.ok(flat.top > 4 && flat.bottom < 4);
    assert.equal(flat.points[0].y, flat.points[1].y);
    assert.ok(Number.isFinite(flat.points[0].y));
});

void test('the pointer snaps to the nearest play', () => {
    const points = [{ x: 0 }, { x: 50 }, { x: 100 }];
    assert.equal(nearestIndex(points, 20), 0);
    assert.equal(nearestIndex(points, 30), 1);
    assert.equal(nearestIndex(points, 140), 2);
});
