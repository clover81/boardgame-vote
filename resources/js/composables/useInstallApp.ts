import { computed, ref } from 'vue';

/** Evento que Chrome/Android lanza cuando la web se puede instalar. */
interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

const deferredPrompt = ref<BeforeInstallPromptEvent | null>(null);
const installed = ref(false);

const isStandalone = (): boolean =>
    typeof window !== 'undefined' &&
    (window.matchMedia('(display-mode: standalone)').matches ||
        (navigator as Navigator & { standalone?: boolean }).standalone ===
            true);

const isIos = (): boolean =>
    typeof navigator !== 'undefined' &&
    (/iPad|iPhone|iPod/.test(navigator.userAgent) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1));

/**
 * Se llama una vez al arrancar: el aviso de instalación llega pronto y hay
 * que guardarlo para ofrecerlo cuando la persona lo pida.
 */
export function initializeInstallPrompt(): void {
    if (typeof window === 'undefined') return;

    installed.value = isStandalone();

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt.value = event as BeforeInstallPromptEvent;
    });

    window.addEventListener('appinstalled', () => {
        installed.value = true;
        deferredPrompt.value = null;
    });
}

export function useInstallApp() {
    // En iPhone no hay aviso automático: se explica cómo añadirla a mano.
    const needsIosInstructions = computed(
        () => !installed.value && !deferredPrompt.value && isIos(),
    );

    const canInstall = computed(
        () =>
            !installed.value &&
            (deferredPrompt.value !== null || needsIosInstructions.value),
    );

    const promptInstall = async (): Promise<boolean> => {
        const event = deferredPrompt.value;

        if (!event) return false;

        await event.prompt();
        const { outcome } = await event.userChoice;
        deferredPrompt.value = null;

        if (outcome === 'accepted') installed.value = true;

        return true;
    };

    return { canInstall, needsIosInstructions, promptInstall };
}
