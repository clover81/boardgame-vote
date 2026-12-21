/**
 * Al volver a la app tras un rato en segundo plano, el móvil enseña la
 * pantalla tal como se dejó: el panel no sabía que alguien había confirmado.
 * Si estuvo fuera al menos este tiempo, se vuelven a pedir los datos.
 */
export const RESUME_REFRESH_AFTER_MS = 30_000;

export function shouldRefreshOnResume(
    hiddenAt: number | null,
    now: number,
    after = RESUME_REFRESH_AFTER_MS,
): boolean {
    return hiddenAt !== null && now - hiddenAt >= after;
}

interface ResumeRefreshOptions {
    /** ¿La pantalla actual se puede refrescar sola? */
    eligible: () => boolean;
    refresh: () => void;
    now?: () => number;
}

export function initializeResumeRefresh({
    eligible,
    refresh,
    now = () => Date.now(),
}: ResumeRefreshOptions): void {
    if (typeof document === 'undefined') return;

    let hiddenAt: number | null = document.hidden ? now() : null;

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            hiddenAt = now();
            return;
        }

        const refreshNow = shouldRefreshOnResume(hiddenAt, now());
        hiddenAt = null;
        if (refreshNow && eligible()) refresh();
    });

    // Android puede devolver la página entera desde su caché al reabrir.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted && eligible()) refresh();
    });
}
