export const rememberGameCard = (
    key: string,
    view: string,
    event: MouseEvent,
    gameId: number,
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
                gameId,
                view,
                keyboard: event.detail === 0,
            }),
        );
    } catch {
        // El enlace funciona también con el almacenamiento deshabilitado.
    }
};

export const restoreGameCard = (
    key: string,
    view: string,
    linkPrefix: string,
) => {
    try {
        const saved = JSON.parse(sessionStorage.getItem(key) ?? 'null');
        sessionStorage.removeItem(key);
        if (saved?.view !== view || typeof saved.gameId !== 'number') return;

        const link = document.getElementById(`${linkPrefix}${saved.gameId}`);
        if (!link) return;

        // Si la cuadrícula cambió, la posición guardada puede caer en otra fila.
        const { top, bottom } = link.getBoundingClientRect();
        if (bottom <= 0 || top >= window.innerHeight) {
            link.scrollIntoView({ block: 'center', behavior: 'instant' });
        }

        if (saved.keyboard) link.focus({ preventScroll: true });
    } catch {
        // El catálogo se puede navegar sin recuperar la tarjeta.
    }
};
