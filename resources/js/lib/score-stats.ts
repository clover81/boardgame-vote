// Estadísticas de puntuaciones de la ficha de un juego (ver
// GameScoreStatistics.php): tipos, elección del jugador inicial y geometría
// de la gráfica de evolución.

export interface ScorePoint {
    value: number;
    date: string;
    times: number;
}

export interface ScoreSeriesPoint {
    play_id: number;
    date: string;
    value: number;
}

export interface ScoreSummary {
    plays: number;
    scored: number;
    average: number;
    max: ScorePoint;
    min: ScorePoint;
    series: ScoreSeriesPoint[];
    series_truncated: boolean;
}

export interface PlayerScoreSummary extends ScoreSummary {
    id: number;
    name: string;
}

export interface GroupScoreRecord {
    value: number;
    holders: { id: number; name: string; date: string }[];
}

export interface ScoreVariant {
    key: string;
    expansion: { id: number; name: string } | null;
    individual: {
        players: PlayerScoreSummary[];
        records: { highest: GroupScoreRecord; lowest: GroupScoreRecord } | null;
    } | null;
    team: ScoreSummary | null;
}

export interface GameScoreStats {
    variants: ScoreVariant[];
    self_player_id: number | null;
    series_limit: number;
}

export const variantLabel = (variant: ScoreVariant): string =>
    variant.expansion ? `Con ${variant.expansion.name}` : 'Juego base';

// Primero quien usa la cuenta, si tiene puntos; si no, quien más partidas
// con puntos tiene (y, a igualdad, por nombre).
export const defaultScorePlayerId = (
    players: PlayerScoreSummary[],
    selfPlayerId: number | null,
): number | null => {
    if (selfPlayerId !== null && players.some((p) => p.id === selfPlayerId)) {
        return selfPlayerId;
    }

    return (
        [...players].sort(
            (a, b) => b.scored - a.scored || a.name.localeCompare(b.name, 'es'),
        )[0]?.id ?? null
    );
};

const dateFormatter = new Intl.DateTimeFormat('es-ES', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

// «2026-03-01» como fecha local (sin desfase por zona horaria).
export const formatScoreDate = (iso: string): string => {
    const [year, month, day] = iso.split('-').map(Number);

    return dateFormatter.format(new Date(year, month - 1, day));
};

export const playedTimes = (times: number): string =>
    times > 1 ? `${times} veces` : '';

export interface ChartGeometry {
    points: { x: number; y: number }[];
    path: string;
    yFor: (value: number) => number;
    top: number;
    bottom: number;
}

// Puntos en orden cronológico, repartidos a lo ancho; el eje vertical va
// del mínimo al máximo con un margen (y ±1 si todos valen lo mismo), e
// incluye el cero cuando hay negativos y positivos.
export const chartGeometry = (
    values: number[],
    box: { width: number; height: number; padX: number; padY: number },
): ChartGeometry => {
    let low = Math.min(...values);
    let high = Math.max(...values);
    if (low < 0 && high > 0) {
        low = Math.min(low, 0);
        high = Math.max(high, 0);
    }
    if (low === high) {
        low -= 1;
        high += 1;
    }
    const margin = (high - low) * 0.1;
    const top = high + margin;
    const bottom = low - margin;

    const innerWidth = box.width - box.padX * 2;
    const innerHeight = box.height - box.padY * 2;
    const yFor = (value: number) =>
        box.padY + ((top - value) / (top - bottom)) * innerHeight;
    const step = values.length > 1 ? innerWidth / (values.length - 1) : 0;
    const points = values.map((value, index) => ({
        x: box.padX + (values.length > 1 ? index * step : innerWidth / 2),
        y: yFor(value),
    }));

    return {
        points,
        path: points
            .map((point, index) => `${index ? 'L' : 'M'}${point.x},${point.y}`)
            .join(' '),
        yFor,
        top,
        bottom,
    };
};

// Dónde cae la media respecto a la escala visible. La media es de todo el
// historial y la gráfica puede mostrar solo las últimas partidas: si queda
// fuera, no se dibuja (se indica hacia dónde queda) en lugar de pintar una
// línea a miles de píxeles.
export type AverageMark =
    | { side: 'inside'; y: number }
    | { side: 'above' | 'below'; y: null };

export const averageMark = (
    average: number,
    geometry: Pick<ChartGeometry, 'top' | 'bottom' | 'yFor'>,
): AverageMark | null => {
    if (!Number.isFinite(average)) return null;
    if (average > geometry.top) return { side: 'above', y: null };
    if (average < geometry.bottom) return { side: 'below', y: null };
    return { side: 'inside', y: geometry.yFor(average) };
};

// Índice del punto más cercano a una posición horizontal.
export const nearestIndex = (points: { x: number }[], x: number): number =>
    points.reduce(
        (best, point, index) =>
            Math.abs(point.x - x) < Math.abs(points[best].x - x) ? index : best,
        0,
    );
