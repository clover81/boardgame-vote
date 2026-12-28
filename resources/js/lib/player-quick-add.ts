import { ACCOUNT_HEADER, currentPageAccount } from './account-guard';

/**
 * Alta rápida de un jugador desde el formulario de una sesión.
 *
 * Es una petición fetch y no una visita de Inertia: el jugador guardado
 * llega en la respuesta de esta petición. Un mensaje flash se guarda en la
 * sesión, que comparten las pestañas, y si dos formularios añaden jugadores a
 * la vez, cada uno podría recibir el del otro.
 *
 * Se mantienen las protecciones de las visitas de Inertia:
 * - la cuenta de la página va en la cabecera, y si en otra pestaña se ha
 *   cambiado de cuenta, el servidor no guarda nada (409);
 * - la misma clave de envío en un reintento devuelve el mismo jugador.
 */
export interface QuickAddedPlayer {
    id: number;
    name: string;
    color: string | null;
}

export type QuickAddOutcome =
    | { kind: 'created'; player: QuickAddedPlayer }
    | { kind: 'invalid'; message: string }
    | { kind: 'failed'; message: string };

export const RETRY_MESSAGE =
    'No se ha podido confirmar si se guardó. Vuelve a pulsar «Guardar jugador»: no se duplicará.';

const xsrfToken = (): string => {
    if (typeof document === 'undefined') return '';
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
};

const failure = (status: number, body: unknown): string => {
    const message = (body as { message?: unknown } | null)?.message;
    if (status === 409 && typeof message === 'string') return message;
    if (status === 401 || status === 419)
        return 'Tu sesión ha caducado. Recarga la página para seguir.';
    if (status === 429)
        return 'Demasiados cambios seguidos. Espera un momento.';

    return RETRY_MESSAGE;
};

export async function quickAddPlayer(
    data: { name: string; submission_key: string | null },
    send: typeof fetch = fetch,
): Promise<QuickAddOutcome> {
    const account = currentPageAccount();
    let response: Response;
    try {
        response = await send('/players', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
                ...(account === null ? {} : { [ACCOUNT_HEADER]: account }),
            },
            body: JSON.stringify(data),
        });
    } catch {
        return { kind: 'failed', message: RETRY_MESSAGE };
    }

    const body: unknown = await response.json().catch(() => null);

    if (response.ok) {
        const player = (body as { player?: Record<string, unknown> } | null)
            ?.player;
        const { id, name, color } = player ?? {};

        return typeof id === 'number' &&
            Number.isInteger(id) &&
            typeof name === 'string' &&
            (typeof color === 'string' || color === null)
            ? { kind: 'created', player: { id, name, color } }
            : { kind: 'failed', message: RETRY_MESSAGE };
    }

    if (response.status === 422) {
        const errors = (body as { errors?: Record<string, unknown> } | null)
            ?.errors;
        const first = Object.values(errors ?? {})
            .flat()
            .find((message) => typeof message === 'string');

        return {
            kind: 'invalid',
            message: typeof first === 'string' ? first : 'Revisa el nombre.',
        };
    }

    return { kind: 'failed', message: failure(response.status, body) };
}

/**
 * La lista de jugadores del formulario con el recién guardado, sin pedirla
 * otra vez al servidor: si la conexión se corta justo después de guardar, el
 * jugador invitado sigue a la vista. Sin repetidos (un reintento devuelve el
 * mismo jugador) y en orden por nombre, como la envía el servidor.
 */
export function withPlayer<T extends QuickAddedPlayer>(
    players: readonly T[],
    player: T,
): T[] {
    return [...players.filter((known) => known.id !== player.id), player].sort(
        (a, b) =>
            a.name.localeCompare(b.name, 'es', { sensitivity: 'base' }) ||
            a.id - b.id,
    );
}
