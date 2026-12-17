export function rankGroupItems<T extends { id: number; name: string }>(
    items: readonly T[],
    metric: (item: T) => number | null,
): (T & { position: number | null })[] {
    const sorted = [...items].sort((a, b) => {
        const av = metric(a);
        const bv = metric(b);

        if (av === null && bv !== null) return 1;
        if (bv === null && av !== null) return -1;

        return (
            (bv ?? 0) - (av ?? 0) ||
            a.name.localeCompare(b.name, 'es') ||
            a.id - b.id
        );
    });

    return rankSortedItems(sorted, metric);
}

// La fecha de la última partida ordena la lista general sin romper empates.
export function rankSortedItems<T>(
    sorted: readonly T[],
    metric: (item: T) => number | null,
): (T & { position: number | null })[] {
    let position = 1;

    return sorted.map((item, index) => {
        const value = metric(item);
        if (value === null) return { ...item, position: null };
        if (index > 0 && value !== metric(sorted[index - 1]!)) {
            position = index + 1;
        }
        return { ...item, position };
    });
}

/**
 * Proporción exacta de victorias, para ordenar y decidir empates: con el
 * porcentaje redondeado, 2 de 3 (66,7 %) y 33 de 49 (67,3 %) empatarían.
 */
export function winRatio(player: {
    wins: number;
    known_results: number;
}): number | null {
    return player.known_results > 0 ? player.wins / player.known_results : null;
}

/** "67", "66,7": un decimal solo cuando hace falta. */
export function formatWinRate(player: {
    wins: number;
    known_results: number;
}): string | null {
    if (player.known_results <= 0) return null;

    const tenths = Math.round((player.wins * 1000) / player.known_results);
    return (tenths / 10).toLocaleString('es-ES', {
        maximumFractionDigits: 1,
    });
}
