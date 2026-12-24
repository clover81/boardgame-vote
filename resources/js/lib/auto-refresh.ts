/**
 * Pantallas que cambian mientras se miran (asistencia, propuestas, votos)
 * piden sus datos solas cada poco, en lugar de un botón «Actualizar».
 */
export const AUTO_REFRESH_INTERVAL_MS = 30_000;

/** Al volver a la pantalla, se actualiza si los datos tienen al menos esto. */
export const AUTO_REFRESH_STALE_MS = 15_000;

export function autoRefreshDue(
    lastUpdated: number,
    now: number,
    after = AUTO_REFRESH_INTERVAL_MS,
): boolean {
    return now - lastUpdated >= after;
}

/** «Actualizado ahora», «hace 1 min», «hace 5 min»… */
export function updatedAgoLabel(lastUpdated: number, now: number): string {
    const minutes = Math.floor(Math.max(0, now - lastUpdated) / 60_000);
    if (minutes < 1) return 'Actualizado ahora';
    if (minutes < 60) return `Actualizado hace ${minutes} min`;
    const hours = Math.floor(minutes / 60);
    return `Actualizado hace ${hours} h`;
}
