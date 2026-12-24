const minimumMotionMs = 650;

/**
 * Completa el arranque sin cortar el giro en cargas rápidas. La pantalla nativa
 * de Android es estática; esta función solo controla la cubierta web de Clover.
 */
export function finishCloverLaunch(): void {
    const launch = document.getElementById('clover-launch');

    if (!launch) return;

    const ready = () => launch.setAttribute('data-ready', '');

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
                animation.animationName === 'clover-signature-orbit',
        );

    if (!orbit) {
        ready();
        return;
    }

    const elapsed =
        typeof orbit.currentTime === 'number' ? orbit.currentTime : 0;
    const remaining = minimumMotionMs - elapsed;

    if (remaining <= 0) {
        ready();
        return;
    }

    // Durante el breve remate no se puede pulsar una pantalla todavía tapada.
    launch.setAttribute('data-finishing', '');
    window.setTimeout(ready, remaining);
}
