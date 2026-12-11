import type { Ref } from 'vue';
import { onBeforeUnmount, watch } from 'vue';

// CloseWatcher aún no está en los tipos de TypeScript.
type CloseWatcherInstance = {
    onclose: (() => void) | null;
    destroy: () => void;
};
type CloseWatcherConstructor = new () => CloseWatcherInstance;

/**
 * Con un menú o una ventana abiertos, el gesto atrás de Android debe
 * cerrarlos sin salir de la pantalla. Chrome lo ofrece con CloseWatcher;
 * donde no existe, todo sigue como antes. Solo se usa en pantallas
 * táctiles: en escritorio Escape ya lo gestiona cada componente.
 */
export function useCloseWatcher(
    open: Readonly<Ref<boolean>>,
    close: () => void,
) {
    if (typeof window === 'undefined') return;

    const CloseWatcher = (
        window as unknown as { CloseWatcher?: CloseWatcherConstructor }
    ).CloseWatcher;
    if (!CloseWatcher || !window.matchMedia('(pointer: coarse)').matches)
        return;

    let watcher: CloseWatcherInstance | null = null;

    const release = () => {
        const current = watcher;
        watcher = null;
        current?.destroy();
    };

    watch(
        open,
        (isOpen) => {
            if (!isOpen) {
                release();
                return;
            }
            if (watcher) return;

            try {
                watcher = new CloseWatcher();
                watcher.onclose = () => {
                    watcher = null;
                    close();
                };
            } catch {
                watcher = null;
            }
        },
        { immediate: true },
    );

    onBeforeUnmount(release);
}
