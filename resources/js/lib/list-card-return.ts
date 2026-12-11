import { isHistoryVisit } from '@/lib/history-navigation';

export const rememberListCard = (
    key: string,
    view: string,
    event: MouseEvent,
    cardId: number | string,
) => {
    if (
        event.button !== 0 ||
        event.ctrlKey ||
        event.metaKey ||
        event.shiftKey ||
        event.altKey
    )
        return;

    try {
        sessionStorage.setItem(
            key,
            JSON.stringify({
                cardId,
                view,
                keyboard: event.detail === 0,
            }),
        );
    } catch {
        // El enlace funciona también con el almacenamiento deshabilitado.
    }
};

export const restoreListCard = (
    key: string,
    view: string,
    linkPrefix: string,
) => {
    try {
        const saved = JSON.parse(sessionStorage.getItem(key) ?? 'null');
        sessionStorage.removeItem(key);
        if (
            saved?.view !== view ||
            (typeof saved.cardId !== 'number' &&
                typeof saved.cardId !== 'string')
        )
            return;

        const link = document.getElementById(`${linkPrefix}${saved.cardId}`);
        if (!link) return;

        // Si la cuadrícula cambió, la posición guardada puede caer en otra fila.
        // Con atrás/adelante Inertia ya ha recolocado la página.
        const { top, bottom } = link.getBoundingClientRect();
        if (!isHistoryVisit() && (bottom <= 0 || top >= window.innerHeight)) {
            link.scrollIntoView({ block: 'center', behavior: 'instant' });
        }

        if (saved.keyboard) link.focus({ preventScroll: true });
    } catch {
        // El listado se puede navegar sin recuperar la tarjeta.
    }
};
