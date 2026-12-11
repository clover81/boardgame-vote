/**
 * Texto de los enlaces «← Volver a…».
 *
 * El texto se deduce siempre del destino, para que la misma página se
 * llame igual desde cualquier sitio y el texto nunca diga una cosa
 * mientras el enlace lleva a otra.
 */
const LABELS: Array<[RegExp, string]> = [
    [/^\/dashboard(?:[?#]|$)/, 'Volver al inicio'],
    [/^\/meetups\/\d+/, 'Volver a la quedada'],
    [/^\/meetups(?:[?#]|$)/, 'Volver a quedadas'],
    [/^\/polls\/\d+/, 'Volver a la votación'],
    [/^\/polls(?:[?#]|$)/, 'Volver a votaciones'],
    [/^\/games\/\d+/, 'Volver al juego'],
    [/^\/games(?:[?#]|$)/, 'Volver a la colección'],
    [/^\/plays(?:[?#]|$)/, 'Volver a partidas jugadas'],
    [/^\/players\/\d+/, 'Volver al jugador'],
    [/^\/players(?:[?#]|$)/, 'Volver a jugadores'],
    [/^\/statistics(?:[?#]|$)/, 'Volver a estadísticas'],
    [/^\/collections(?:[?#]|$)/, 'Volver a colecciones'],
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
