/**
 * Enlace a «Avisar de un problema» que lleva la página desde la que se
 * abre, para saber dónde pasó. Solo la ruta: la consulta y el ancla pueden
 * llevar tokens o datos privados (el servidor limpia además la ruta).
 */
export function problemReportHref(current: string): string {
    const path = current.split(/[?#]/)[0];

    return path.startsWith('/settings/problema')
        ? '/settings/problema'
        : `/settings/problema?desde=${encodeURIComponent(path)}`;
}
