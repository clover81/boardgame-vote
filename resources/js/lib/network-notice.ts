import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { createVisitLog, networkErrorMessage } from '@/lib/network-error';
import type { VisitLike } from '@/lib/network-error';

/** Toasters montados ahora mismo (Sonner.vue los apunta). */
let toasters = 0;

export function noteToaster(mounted: boolean): void {
    toasters += mounted ? 1 : -1;
}

const NOTICE_ID = 'clover-network-notice';

/**
 * Páginas sin Toaster (acceso, unirse, votar…): una franja propia, con los
 * colores del tema, que se cierra sola o al tocarla.
 */
function showBanner(message: string): void {
    document.getElementById(NOTICE_ID)?.remove();

    const banner = document.createElement('div');
    banner.id = NOTICE_ID;
    banner.setAttribute('role', 'alert');
    banner.className =
        'fixed inset-x-4 bottom-4 z-[100] mx-auto flex max-w-md items-start gap-3 rounded-lg border border-border bg-popover px-4 py-3 text-sm text-popover-foreground shadow-lg';

    const text = document.createElement('p');
    text.className = 'flex-1';
    text.textContent = message;

    const close = document.createElement('button');
    close.type = 'button';
    close.className =
        'shrink-0 rounded-md px-2 py-1 font-medium text-muted-foreground hover:text-foreground';
    close.textContent = 'Cerrar';
    close.addEventListener('click', () => banner.remove());

    banner.append(text, close);
    document.body.append(banner);
    window.setTimeout(() => banner.remove(), 8000);
}

function showNotice(message: string): void {
    if (toasters > 0) {
        toast.error(message, { id: NOTICE_ID, duration: 8000 });
    } else {
        showBanner(message);
    }
}

/** Aviso común cuando una visita se queda sin conexión (lib/network-error). */
export function initializeNetworkNotice(): void {
    const visits = createVisitLog();

    router.on('before', (event) => {
        visits.note(event.detail.visit as VisitLike);
    });
    router.on('finish', (event) => {
        visits.forget(event.detail.visit as VisitLike);
    });
    router.on('networkError', (event) => {
        const error = event.detail.error as { url?: string } | undefined;
        const message = networkErrorMessage(visits.take(error?.url));

        if (message === null) return;

        // Avisado aquí: sin el error sin capturar de Inertia en la consola.
        event.preventDefault();
        showNotice(message);
    });
}
