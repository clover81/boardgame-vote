import { watch } from 'vue';

// Avisar al cerrar o recargar sin guardar datos personales en el navegador.
export function useUnsavedChanges(hasChanges: () => boolean) {
    if (typeof window === 'undefined') return;

    watch(
        hasChanges,
        (dirty, _, onCleanup) => {
            if (!dirty) return;

            const warn = (event: BeforeUnloadEvent) => {
                event.preventDefault();
                event.returnValue = '1';
            };

            window.addEventListener('beforeunload', warn);
            onCleanup(() => window.removeEventListener('beforeunload', warn));
        },
        { immediate: true },
    );
}
