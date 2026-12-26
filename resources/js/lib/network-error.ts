/**
 * Aviso común cuando una visita de Inertia se queda sin conexión.
 *
 * Los formularios que ya lo explican a su manera (partidas, votaciones,
 * sesiones…) devuelven false en su onNetworkError, y así Inertia no lanza
 * el evento común: no reciben un segundo aviso. Para el resto:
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

/** Visitas en curso, por dirección (sin #), para reconocer la que falla. */
export function createVisitLog(limit = 20) {
    const visits = new Map<string, VisitLike>();
    const key = (url: URL | string | undefined) => {
        if (url === undefined) return '';
        const parsed = new URL(String(url), 'http://localhost');
        parsed.hash = '';
        return parsed.href;
    };

    return {
        note(visit: VisitLike) {
            const id = key(visit.url);
            visits.delete(id);
            visits.set(id, visit);
            while (visits.size > limit) {
                visits.delete(visits.keys().next().value as string);
            }
        },
        take(url: string | undefined): VisitLike | undefined {
            const id = key(url);
            const visit = visits.get(id);
            visits.delete(id);
            return visit;
        },
        forget(visit: VisitLike) {
            const id = key(visit.url);
            if (visits.get(id) === visit) visits.delete(id);
        },
    };
}
