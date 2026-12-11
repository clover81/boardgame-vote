import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { initializeInstallPrompt } from '@/composables/useInstallApp';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializeHistoryNavigation } from '@/lib/history-navigation';

// Antes de montar la primera página: distingue las visitas con atrás/adelante
// y hace que las flechas «←» vuelvan atrás de verdad.
initializeHistoryNavigation();

const appName = 'Juegos de mesa · Clover';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
            case name.startsWith('catalog/'):
            case name === 'meetups/public':
            case name === 'meetups/access':
            case name === 'notifications/unsubscribe':
            case name === 'app/start':
            case name.startsWith('alerts/'):
            case name.startsWith('join/'):
            case name === 'vote/show':
            case name === 'auth/Login':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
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
});

// La paleta se recalcula al navegar sin recargar (incluido entrar y salir)
// y tras guardar un formulario que se queda en la misma pantalla, como
// Ajustes → Apariencia. La primera carga ya llega marcada desde la vista Blade.
const applyPalette = (palette: unknown) => {
    document.documentElement.dataset.uiPalette =
        palette === 'calm-blue' ? 'calm-blue' : 'original';
};

router.on('navigate', (event) =>
    applyPalette(event.detail.page.props.ui_palette),
);
router.on('success', (event) =>
    applyPalette(event.detail.page.props.ui_palette),
);

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();

// Guarda el aviso de instalación para ofrecerlo desde el menú.
initializeInstallPrompt();
