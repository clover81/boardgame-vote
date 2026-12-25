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
    [/^\/group\/activity(?:[?#]|$)/, 'Volver al grupo'],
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

/**
 * Origen que trae la dirección de la ficha de una sesión: Inicio
 * (from=dashboard), Votaciones con sus filtros o la actividad del grupo
 * (back=…). Solo destinos internos conocidos: nunca otro sitio.
 */
export const meetupLinkOrigin = (pageUrl: string): string | null => {
    const query = new URLSearchParams(pageUrl.split('?')[1] ?? '');
    const back = query.get('back') ?? '';

    if (MEETUP_ORIGINS.test(back)) return back;
    if (query.get('from') === 'dashboard') return '/dashboard';

    return null;
};

/** Adónde vuelve la ficha de una sesión según su dirección. */
export const meetupBackPath = (pageUrl: string): string =>
    meetupLinkOrigin(pageUrl) ?? '/meetups';

const meetupOriginKey = (meetupId: number) => `meetup-origin:${meetupId}`;

/**
 * Como meetupBackPath, pero recordando el origen mientras se va y se
 * vuelve dentro de la sesión (editarla, abrir una votación, registrar la
 * partida…): esas vueltas llegan sin el origen en la dirección.
 */
export const rememberedMeetupBackPath = (
    meetupId: number,
    pageUrl: string,
): string => {
    const explicit = meetupLinkOrigin(pageUrl);

    try {
        if (explicit) {
            sessionStorage.setItem(meetupOriginKey(meetupId), explicit);

            return explicit;
        }

        const saved = sessionStorage.getItem(meetupOriginKey(meetupId)) ?? '';

        return MEETUP_ORIGINS.test(saved) ? saved : '/meetups';
    } catch {
        return explicit ?? '/meetups';
    }
};

/** Al abrirla desde Sesiones, la ficha vuelve a Sesiones. */
export const forgetMeetupOrigin = (meetupId: number): void => {
    try {
        sessionStorage.removeItem(meetupOriginKey(meetupId));
    } catch {
        // Sin almacenamiento, la ficha vuelve a Sesiones igualmente.
    }
};
