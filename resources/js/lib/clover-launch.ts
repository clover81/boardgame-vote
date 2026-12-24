const minimumMotionMs = 470;
const fadeMs = 160;

/**
 * Completa el arranque sin cortar el giro en cargas rápidas. La pantalla nativa
 * de Android es estática; esta función solo controla la cubierta web de Clover.
 */
export function finishCloverLaunch(): void {
    const launch = document.getElementById('clover-launch');

    if (!launch) return;

    const restoreTheme = () => {
        document.documentElement.removeAttribute('data-clover-launching');
        document
            .getElementById('clover-launch-theme')
            ?.setAttribute('media', 'not all');
    };
    const ready = (fade = false) => {
        launch.setAttribute('data-ready', '');

        // Las barras conservan el color de lanzamiento hasta que acaba el fundido.
        if (fade) window.setTimeout(restoreTheme, fadeMs);
        else restoreTheme();
    };

    if (
        !document.documentElement.hasAttribute('data-clover-standalone') ||
        window.matchMedia('(prefers-reduced-motion: reduce)').matches ||
        document.visibilityState !== 'visible' ||
        getComputedStyle(launch).visibility === 'hidden'
    ) {
        ready();
        return;
    }

    // El reloj de la animación CSS tiene en cuenta lo que ya ha durado
    // el arranque. No añadimos una espera fija si la carga ha sido lenta.
    const mark = launch.querySelector('.clover-signature-motion');
    const orbit = mark
        ?.getAnimations?.({ subtree: true })
        .find(
            (animation) =>
                'animationName' in animation &&
                animation.animationName === 'clover-launch-orbit',
        );

    if (!orbit) {
        ready();
        return;
    }

    const elapsed =
        typeof orbit.currentTime === 'number' ? orbit.currentTime : 0;
    const remaining = minimumMotionMs - elapsed;

    if (remaining <= 0) {
        ready(true);
        return;
    }

    // Durante el breve remate no se puede pulsar una pantalla todavía tapada.
    launch.setAttribute('data-finishing', '');
    window.setTimeout(() => ready(true), remaining);
}
