/**
 * Fundido corto al pasar de una pantalla a otra, como en las apps nativas.
 * Solo en visitas que cambian de página: nunca al guardar un formulario, en
 * las recargas parciales (actualización automática, filtros) ni si el móvil
 * pide reducir el movimiento.
 */
export interface TransitionVisit {
    method?: string;
    only?: string[];
    except?: string[];
    preserveState?: unknown;
    preserveScroll?: unknown;
    prefetch?: boolean;
}

export function wantsViewTransition(
    visit: TransitionVisit,
    reducedMotion: boolean,
): boolean {
    if (reducedMotion) return false;
    if ((visit.method ?? 'get').toLowerCase() !== 'get') return false;
    if (visit.only?.length || visit.except?.length) return false;
    if (visit.preserveState || visit.preserveScroll) return false;
    if (visit.prefetch) return false;

    return true;
}

export function prefersReducedMotion(): boolean {
    return (
        typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}
