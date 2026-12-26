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

export const restoreListCard = async (
    key: string,
    view: string,
    linkPrefix: string,
    // Listas que pintan por tramos: la ficha aún puede no estar en la página.
    ensure?: (cardId: number | string) => Promise<void>,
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

        if (ensure) await ensure(saved.cardId);
        const link = document.getElementById(`${linkPrefix}${saved.cardId}`);
        if (!link) return;

        // Si la cuadrícula cambió, la posición guardada puede caer en otra
        // fila. Con atrás/adelante Inertia ya ha recolocado la página, pero
        // si entre tanto cambió el ancho (al girar el móvil) la ficha puede
        // haber quedado fuera de la pantalla.
        const { top, bottom } = link.getBoundingClientRect();
        if (bottom <= 0 || top >= window.innerHeight) {
            link.scrollIntoView({ block: 'center', behavior: 'instant' });
        }

        if (saved.keyboard) link.focus({ preventScroll: true });
    } catch {
        // El listado se puede navegar sin recuperar la tarjeta.
    }
};
