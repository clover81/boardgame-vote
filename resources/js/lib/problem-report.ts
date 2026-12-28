/**
 * Enlace a «Avisar de un problema» que lleva la página desde la que se
 * abre, para saber dónde pasó.
 */
export function problemReportHref(current: string): string {
    return current.startsWith('/settings/problema')
        ? '/settings/problema'
        : `/settings/problema?desde=${encodeURIComponent(current)}`;
}
