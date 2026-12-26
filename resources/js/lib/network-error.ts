/**
 * Aviso común cuando una visita de Inertia se queda sin conexión.
 *
 * Los formularios que ya lo explican a su manera (partidas, votaciones,
 * sesiones…) devuelven false en su onNetworkError: no reciben un segundo
 * aviso. Para el resto:
 *
 * - Un envío no se repite nunca solo, y tampoco se afirma que no se haya
 *   guardado: el servidor pudo guardarlo y perderse solo la respuesta.
 * - Una navegación avisa de que la página no se ha podido abrir, y el acceso
 *   (iniciar o cerrar sesión…), de que no se ha podido contactar.
 * - Lo que va en segundo plano (precargas, recargas sin bloquear) no avisa.
 */
export const SAVE_UNCONFIRMED =
    'No hemos podido confirmar el guardado. Comprueba tu conexión antes de volver a intentarlo.';
export const PAGE_UNREACHABLE =
    'No se ha podido abrir la página. Comprueba tu conexión e inténtalo de nuevo.';

export const SERVER_UNREACHABLE =
    'No hemos podido contactar con el servidor. Comprueba tu conexión e inténtalo de nuevo.';

/** Acceso y cuenta: no guardan datos, y repetirlos no hace daño. */
const AUTH_PATHS = [
    '/login',
    '/logout',
    '/register',
    '/forgot-password',
    '/reset-password',
    '/two-factor-challenge',
    '/user/confirm-password',
    '/email/verification-notification',
];

const isAuthPath = (url: URL | string | undefined) => {
    if (url === undefined) return false;
    const path = new URL(String(url), 'http://localhost').pathname;

    return AUTH_PATHS.some(
        (auth) => path === auth || path.startsWith(`${auth}/`),
    );
};

export interface VisitLike {
    url?: URL | string;
    method?: string;
    prefetch?: boolean;
    async?: boolean;
}

/** Mensaje para la visita sin conexión, o null si no toca avisar aquí. */
export function networkErrorMessage(
    visit: VisitLike | undefined,
): string | null {
    if (visit === undefined || visit.prefetch) return null;

    const method = (visit.method ?? 'get').toLowerCase();
    if (method === 'get') return visit.async ? null : PAGE_UNREACHABLE;
    if (isAuthPath(visit.url)) return SERVER_UNREACHABLE;

    return SAVE_UNCONFIRMED;
}

export interface GuardedVisit extends VisitLike {
    onNetworkError?: (error: unknown) => unknown;
}

/**
 * Envuelve el onNetworkError de esta visita concreta (no de su dirección:
 * un guardado y una recarga a la misma URL pueden ir a la vez). Si el
 * formulario ya lo gestiona (devuelve false), no se añade nada; si no, se
 * muestra el aviso común y se da por gestionado.
 */
export function guardNetworkError(
    visit: GuardedVisit,
    show: (message: string) => void,
): void {
    const own = visit.onNetworkError;

    visit.onNetworkError = (error: unknown) => {
        const handled = own?.(error);
        if (handled === false) return false;

        const message = networkErrorMessage(visit);
        if (message === null) return handled;

        show(message);
        return false;
    };
}
