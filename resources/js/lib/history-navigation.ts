import { router } from '@inertiajs/vue3';

// La API Navigation todavía no está en los tipos de TypeScript.
type NavigationEntry = { url: string | null; index: number };
type NavigationApi = {
    currentEntry: NavigationEntry | null;
    entries: () => NavigationEntry[];
};

let historyVisit = false;
let refreshAfterBack = false;

/**
 * Indica si la página actual se ha abierto con atrás/adelante (botón,
 * gesto de Android o la flecha de la app). En ese caso Inertia ya
 * recoloca el desplazamiento y no conviene volver a moverlo.
 */
export const isHistoryVisit = () => historyVisit;

const sameScreen = (a: URL, b: URL) =>
    a.origin === b.origin && a.pathname === b.pathname && a.search === b.search;

/**
 * Las flechas «←» de la app enlazan con la pantalla de la que se viene.
 * Si la entrada anterior del historial es justo esa, volvemos atrás de
 * verdad en lugar de apilar otra copia: así el gesto atrás de Android no
 * devuelve a la ficha que se acababa de dejar.
 */
const handleBackLinkClick = (event: MouseEvent) => {
    if (
        event.defaultPrevented ||
        event.button !== 0 ||
        event.ctrlKey ||
        event.metaKey ||
        event.shiftKey ||
        event.altKey
    )
        return;

    const target = event.target;
    if (!(target instanceof Element)) return;

    const link = target.closest<HTMLAnchorElement>('a[data-back-link]');
    if (!link?.href) return;

    const navigation = (window as unknown as { navigation?: NavigationApi })
        .navigation;
    const index = navigation?.currentEntry?.index;
    if (!navigation || typeof index !== 'number' || index < 1) return;

    const previousUrl = navigation.entries()[index - 1]?.url;
    if (!previousUrl) return;

    try {
        if (!sameScreen(new URL(link.href), new URL(previousUrl))) return;
    } catch {
        return;
    }

    // Capturamos el clic antes que el enlace de Inertia.
    event.preventDefault();
    event.stopImmediatePropagation();
    refreshAfterBack = true;
    window.history.back();
};

export const initializeHistoryNavigation = () => {
    if (typeof window === 'undefined') return;

    const entry = performance.getEntriesByType?.('navigation')[0] as
        | PerformanceNavigationTiming
        | undefined;
    historyVisit = entry?.type === 'back_forward';

    window.addEventListener('popstate', () => {
        historyVisit = true;

        // La flecha siempre mostraba datos recién pedidos: al volver con
        // ella se pinta la pantalla guardada y se actualiza sin moverla.
        if (!refreshAfterBack) return;
        refreshAfterBack = false;
        const stop = router.on('navigate', () => {
            stop();
            router.reload();
        });
    });
    router.on('start', () => {
        historyVisit = false;
    });

    document.addEventListener('click', handleBackLinkClick, true);
};
