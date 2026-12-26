/**
 * Texto de los enlaces «← Volver a…».
 *
 * El texto se deduce siempre del destino, para que la misma página se
 * llame igual desde cualquier sitio y el texto nunca diga una cosa
 * mientras el enlace lleva a otra.
 */
const LABELS: Array<[RegExp, string]> = [
    [/^\/dashboard(?:[?#]|$)/, 'Volver al inicio'],
    [/^\/meetups\/\d+/, 'Volver a la sesión'],
    [/^\/meetups(?:[?#]|$)/, 'Volver a sesiones'],
    [/^\/polls\/\d+/, 'Volver a la votación'],
    [/^\/polls(?:[?#]|$)/, 'Volver a votaciones'],
    [/^\/games\/\d+/, 'Volver al juego'],
    [/^\/games(?:[?#]|$)/, 'Volver a la colección'],
    [/^\/plays(?:[?#]|$)/, 'Volver a partidas jugadas'],
    [/^\/players\/\d+/, 'Volver al jugador'],
    [/^\/players(?:[?#]|$)/, 'Volver a jugadores'],
    [/^\/statistics(?:[?#]|$)/, 'Volver a estadísticas'],
    [/^\/collections(?:[?#]|$)/, 'Volver a colecciones'],
    [/^\/group(?:\/activity)?(?:[?#]|$)/, 'Volver al grupo'],
];

export const backLabel = (href: string): string => {
    // El servidor a veces da la dirección completa, con dominio.
    const path = href.replace(/^https?:\/\/[^/]+/, '');

    return LABELS.find(([pattern]) => pattern.test(path))?.[1] ?? 'Volver';
};

export type BackLink = { href: string; label: string };

export const backLink = (href: string): BackLink => ({
    href,
    label: backLabel(href),
});

/** Origen «Inicio»: las fichas abiertas desde el panel vuelven a él. */
export const fromDashboard = (pageUrl: string): boolean =>
    new URLSearchParams(pageUrl.split('?')[1] ?? '').get('from') ===
    'dashboard';

// Listados desde los que se abre la ficha de una sesión.
const MEETUP_ORIGINS =
    /^\/(?:dashboard|group\/activity|polls(?:\?[^#\r\n]*)?)$/u;

/** Destino interno conocido al que puede volver la ficha de una sesión. */
export const isMeetupOrigin = (path: string): boolean =>
    MEETUP_ORIGINS.test(path);

/**
 * Origen que trae la dirección de la ficha de una sesión: Inicio
 * (from=dashboard) o, con back=…, Votaciones con sus filtros, Inicio o la
 * actividad del grupo. Un back que no sea uno de esos destinos se trata
 * como «sin origen» (vuelve a Sesiones), nunca como otro sitio.
 */
export type MeetupLinkOrigin =
    | { kind: 'origin'; path: string }
    | { kind: 'invalid' }
    | { kind: 'none' };

export const meetupLinkOrigin = (pageUrl: string): MeetupLinkOrigin => {
    const query = new URLSearchParams(pageUrl.split(/[?#]/)[1] ?? '');
    const back = query.get('back');

    if (back !== null) {
        return isMeetupOrigin(back)
            ? { kind: 'origin', path: back }
            : { kind: 'invalid' };
    }

    return query.get('from') === 'dashboard'
        ? { kind: 'origin', path: '/dashboard' }
        : { kind: 'none' };
};

/** Adónde vuelve la ficha de una sesión según su dirección. */
export const meetupBackPath = (pageUrl: string): string => {
    const origin = meetupLinkOrigin(pageUrl);

    return origin.kind === 'origin' ? origin.path : '/meetups';
};

/** Cuánto vale un origen recordado: lo que dura ir y volver dentro de la sesión. */
export const MEETUP_ORIGIN_TTL = 3 * 60 * 60 * 1000;

const meetupOriginKey = (userId: number | null | undefined, meetupId: number) =>
    `meetup-origin:${userId ?? 'guest'}:${meetupId}`;

type OriginStorage = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;

const browserStorage = (): OriginStorage | null => {
    try {
        return globalThis.sessionStorage ?? null;
    } catch {
        return null;
    }
};

/**
 * Adónde vuelve la ficha de una sesión, distinguiendo cómo se ha llegado:
 *
 * - Con el origen en la dirección (from=dashboard o back=…), ese manda y
 *   se recuerda para los regresos internos.
 * - Con un back no válido, o al entrar de nuevo (escribiendo la dirección,
 *   un aviso, un marcador o recargando una dirección sin origen), vuelve a
 *   Sesiones y se olvida lo recordado.
 * - De vuelta dentro de la app sin origen en la dirección (tras editar la
 *   sesión, abrir una de sus votaciones o registrar la partida), se usa el
 *   origen recordado por esta cuenta para esta sesión, si es reciente, y
 *   carryInUrl pide ponerlo en la dirección para que una recarga o
 *   atrás/adelante lo conserven sin depender de lo guardado.
 */
export const resolveMeetupBack = ({
    meetupId,
    userId,
    pageUrl,
    documentEntry,
    storage = browserStorage(),
    now = Date.now(),
}: {
    meetupId: number;
    userId: number | null | undefined;
    pageUrl: string;
    documentEntry: boolean;
    storage?: OriginStorage | null;
    now?: number;
}): { path: string; carryInUrl: boolean } => {
    const key = meetupOriginKey(userId, meetupId);
    const origin = meetupLinkOrigin(pageUrl);
    // Lo guardado solo ayuda: si el almacenamiento falla, manda la dirección.
    const forget = () => {
        try {
            storage?.removeItem(key);
        } catch {
            // Sin almacenamiento no hay nada que olvidar.
        }
    };

    if (origin.kind === 'origin') {
        try {
            storage?.setItem(
                key,
                JSON.stringify({ path: origin.path, at: now }),
            );
        } catch {
            // El origen sigue en la dirección.
        }

        return { path: origin.path, carryInUrl: false };
    }

    if (origin.kind === 'invalid' || documentEntry) {
        forget();

        return { path: '/meetups', carryInUrl: false };
    }

    try {
        const saved = JSON.parse(storage?.getItem(key) ?? 'null') as {
            path?: unknown;
            at?: unknown;
        } | null;

        if (
            typeof saved?.path === 'string' &&
            isMeetupOrigin(saved.path) &&
            typeof saved.at === 'number' &&
            now - saved.at >= 0 &&
            now - saved.at < MEETUP_ORIGIN_TTL
        ) {
            return { path: saved.path, carryInUrl: true };
        }
    } catch {
        // Algo ilegible o sin almacenamiento: se vuelve a Sesiones.
    }
    forget();

    return { path: '/meetups', carryInUrl: false };
};

/** La misma dirección con el origen explícito (back=…). */
export const withMeetupOrigin = (pageUrl: string, path: string): string => {
    const [beforeHash, hash] = pageUrl.split('#', 2);
    const [base, search = ''] = beforeHash.split('?', 2);
    const query = new URLSearchParams(search);
    query.delete('from');
    query.set('back', path);

    return `${base}?${query}${hash !== undefined ? `#${hash}` : ''}`;
};

// ¿Ha habido alguna visita dentro de la app desde que se cargó la pestaña?
let navigatedInApp = false;

/** La app avisa de cada visita o paso por el historial tras la carga. */
export const noteAppNavigation = (): void => {
    navigatedInApp = true;
};

/**
 * ¿La página actual es la primera que se cargó al abrir o recargar la
 * pestaña (y no una a la que se ha llegado navegando dentro de la app,
 * aunque tenga la misma dirección)?
 */
export const isDocumentEntry = (): boolean => !navigatedInApp;

/** Al abrirla desde Sesiones, la ficha vuelve a Sesiones. */
export const forgetMeetupOrigin = (
    userId: number | null | undefined,
    meetupId: number,
): void => {
    try {
        browserStorage()?.removeItem(meetupOriginKey(userId, meetupId));
    } catch {
        // Sin almacenamiento, la ficha vuelve a Sesiones igualmente.
    }
};

// Ficha de un jugador, con como mucho un nivel de su propio origen (otra
// ficha): «/players/7» o «/players/7?back=%2Fplayers%2F3».
const PLAYER_ORIGIN =
    /^\/players\/([1-9]\d*)(?:\?back=%2Fplayers%2F([1-9]\d*))?$/u;

const playerBackParam = (pageUrl: string): string | null =>
    new URLSearchParams(pageUrl.split(/[?#]/)[1] ?? '').get('back');

/**
 * Adónde vuelve la ficha de un jugador: a la ficha desde la que se abrió
 * («Suele jugar con»), con su origen, o al listado de jugadores.
 */
export const playerBackPath = (pageUrl: string, playerId: number): string => {
    const back = playerBackParam(pageUrl);
    const match = back?.match(PLAYER_ORIGIN);

    return match && Number(match[1]) !== playerId ? back! : '/players';
};

/**
 * Esta ficha con su origen, para que la ficha que se abre desde aquí (o
 * su edición) pueda volver: solo se conserva un nivel, así la dirección no
 * crece sin fin al saltar de jugador en jugador.
 */
export const playerPageWithOrigin = (
    pageUrl: string,
    playerId: number,
): string => {
    const path = `/players/${playerId}`;
    const back = playerBackPath(pageUrl, playerId);
    const origin = back.split('?')[0];

    return origin !== '/players'
        ? `${path}?back=${encodeURIComponent(origin)}`
        : path;
};

/**
 * Esta ficha con todo su origen (hasta dos niveles), para editarla: al
 * guardar o cancelar se vuelve a ella sin perder adónde volvía.
 */
export const playerPageWithFullOrigin = (
    pageUrl: string,
    playerId: number,
): string => {
    const path = `/players/${playerId}`;
    const back = playerBackPath(pageUrl, playerId);

    return back !== '/players'
        ? `${path}?back=${encodeURIComponent(back)}`
        : path;
};

/** La edición de un jugador vuelve a su ficha (con su origen) o al listado. */
export const playerEditBackPath = (
    pageUrl: string,
    playerId: number,
): string => {
    const back = playerBackParam(pageUrl);
    const path = `/players/${playerId}`;
    if (back === null || back.split('?')[0] !== path) return '/players';

    // Se reconstruye: solo pasa el origen que la propia ficha acepta.
    return playerPageWithFullOrigin(back, playerId);
};
