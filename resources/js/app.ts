import { createInertiaApp, router } from '@inertiajs/vue3';
import { accountVisitHeaders, notePageAccount } from '@/lib/account-guard';
import { createAccountPushCheck } from '@/lib/account-push-device';
import { accountPushState } from '@/lib/push-subscription';
import { status as accountPushStatus } from '@/routes/account-push';
import { noteAppNavigation } from '@/lib/back-link';
import type { Component, DefineComponent } from 'vue';
import { initializeTheme } from '@/composables/useAppearance';
import { initializeInstallPrompt } from '@/composables/useInstallApp';
import { finishCloverLaunch } from '@/lib/clover-launch';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializeHistoryNavigation } from '@/lib/history-navigation';
import { initializeNetworkNotice } from '@/lib/network-notice';
import { pageLayoutKeys } from '@/lib/page-layouts';
import { initializeResumeRefresh } from '@/lib/resume-refresh';
import type { LayoutKey } from '@/lib/page-layouts';
import pageLayoutRules from '@/page-layouts.json';
import {
    prefersReducedMotion,
    wantsViewTransition,
} from '@/lib/view-transition';

// Antes de montar la primera página: distingue las visitas con atrás/adelante
// y hace que las flechas «←» vuelvan atrás de verdad.
initializeHistoryNavigation();

const layoutLoaders: Record<LayoutKey, () => Promise<{ default: Component }>> =
    {
        app: () => import('@/layouts/AppLayout.vue'),
        auth: () => import('@/layouts/AuthLayout.vue'),
        settings: () => import('@/layouts/settings/Layout.vue'),
    };
const loadedLayouts: Partial<Record<LayoutKey, Component>> = {};
const layoutKeys = (name: string) => pageLayoutKeys(name, pageLayoutRules);

const loadLayouts = (name: string) =>
    Promise.all(
        layoutKeys(name).map(async (key) => {
            loadedLayouts[key] ??= (await layoutLoaders[key]()).default;
        }),
    );

const appName = 'Juegos de mesa · Clover';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    // La página y su diseño se descargan a la vez: quien abre un enlace de
    // invitado (votar, sesión, catálogo…) no descarga el menú de la app.
    resolve: async (name) => {
        const pages = import.meta.glob<{ default: DefineComponent }>(
            './pages/**/*.vue',
        );
        const [module] = await Promise.all([
            pages[`./pages/${name}.vue`]?.(),
            loadLayouts(name),
        ]);
        if (!module) throw new Error(`Page not found: ${name}`);

        return module.default;
    },
    layout: (name) => {
        const layouts = layoutKeys(name).map((key) => loadedLayouts[key]);
        if (layouts.length === 0) return null;

        return layouts.length === 1 ? layouts[0] : layouts;
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
    // Cada visita: fundido corto al cambiar de pantalla (lib/view-transition.ts)
    // y la cuenta de la página de origen (lib/account-guard.ts).
    defaults: {
        visitOptions: (_href, options) => ({
            ...(wantsViewTransition(options, prefersReducedMotion())
                ? { viewTransition: true }
                : {}),
            ...accountVisitHeaders(options),
        }),
    },
}).then(finishCloverLaunch);

// La paleta se recalcula al navegar sin recargar (incluido entrar y salir)
// y tras guardar un formulario que se queda en la misma pantalla, como
// Ajustes → Apariencia. La primera carga ya llega marcada desde la vista Blade.
const applyPalette = (palette: unknown) => {
    document.documentElement.dataset.uiPalette =
        palette === 'calm-blue' ? 'calm-blue' : 'original';
};

// Otra cuenta en este móvil: deja de avisar a la anterior (account-push-device).
const checkAccountPush = createAccountPushCheck((account) =>
    accountPushState(accountPushStatus.url(), account),
);

router.on('navigate', (event) => {
    notePageAccount(event.detail.page);
    checkAccountPush(event.detail.page);
    applyPalette(event.detail.page.props.ui_palette);
    // Solo la primera página es una entrada nueva en la pestaña.
    if (event.detail.type !== 'initial') noteAppNavigation();
});
router.on('success', (event) =>
    applyPalette(event.detail.page.props.ui_palette),
);

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
initializeNetworkNotice();

// Guarda el aviso de instalación para ofrecerlo desde el menú.
initializeInstallPrompt();

// Al volver a la app tras un rato fuera, las pantallas de la app (no los
// enlaces de invitado, que ya avisan de novedades) piden sus datos de nuevo.
let currentComponent: string | null = null;
let visiting = false;
router.on('navigate', (event) => {
    currentComponent = event.detail.page.component;
});
router.on('start', () => {
    visiting = true;
});
router.on('finish', () => {
    visiting = false;
});
initializeResumeRefresh({
    eligible: () =>
        !visiting &&
        currentComponent !== null &&
        layoutKeys(currentComponent).includes('app'),
    refresh: () => router.reload(),
});
