import test from 'node:test';
import assert from 'node:assert/strict';
import {
    averageMark,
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

const BOX = { width: 320, height: 168, padX: 14, padY: 18 };

void test('a historical average above the recent range is not drawn and says where it is', () => {
    // 5 partidas antiguas de 1.000 y 60 recientes de 10: la gráfica solo
    // ve las 60 recientes; la media histórica es 86,15.
    const average = (5 * 1000 + 60 * 10) / 65;
    const geometry = chartGeometry(Array(60).fill(10), BOX);
    const mark = averageMark(average, geometry);

    assert.deepEqual(mark, { side: 'above', y: null });
    // Sin la comprobación, la línea quedaría a miles de píxeles.
    assert.ok(Math.abs(geometry.yFor(average)) > 4000);
});

void test('a historical average below the recent range is not drawn either', () => {
    const geometry = chartGeometry([500, 520, 510], BOX);

    assert.deepEqual(averageMark(12, geometry), { side: 'below', y: null });
    assert.deepEqual(averageMark(-40, chartGeometry([-3, -1, 2], BOX)), {
        side: 'below',
        y: null,
    });
});

void test('an average inside the visible range is drawn within the chart box', () => {
    const geometry = chartGeometry([0, 31, -3, 24.5], BOX);
    const mark = averageMark(19.93, geometry);

    assert.equal(mark?.side, 'inside');
    assert.ok(mark.y >= 0 && mark.y <= BOX.height);
});

void test('a constant series keeps its own average inside, and only that', () => {
    const geometry = chartGeometry([7, 7, 7, 7], BOX);

    assert.equal(averageMark(7, geometry)?.side, 'inside');
    assert.ok(Number.isFinite(averageMark(7, geometry).y));
    assert.equal(averageMark(9, geometry)?.side, 'above');
    assert.equal(averageMark(5, geometry)?.side, 'below');
});

void test('extreme values stay finite and inside the box', () => {
    const max = 99999999.99;
    const geometry = chartGeometry([-max, max, 0], BOX);

    for (const point of geometry.points) {
        assert.ok(point.y >= 0 && point.y <= BOX.height);
    }
    assert.equal(averageMark(0, geometry)?.side, 'inside');
    assert.equal(averageMark(Number.NaN, geometry), null);
    assert.equal(averageMark(Number.POSITIVE_INFINITY, geometry), null);
    const tiny = chartGeometry([0.01, 0.02, 0.01], BOX);
    assert.equal(averageMark(0.0133, tiny)?.side, 'inside');
});
