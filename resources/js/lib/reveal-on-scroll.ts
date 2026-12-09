import type { Directive } from 'vue';

/**
 * v-reveal: el elemento aparece suavemente la primera vez que entra en
 * pantalla. Si varios entran a la vez (por ejemplo, una fila de la
 * cuadrícula), salen escalonados.
 *
 * No hace nada si el navegador no tiene IntersectionObserver o si la
 * persona ha pedido reducir las animaciones: el elemento se ve sin más.
 */

const STAGGER_MS = 70;
const MAX_STAGGER_MS = 280;

let observer: IntersectionObserver | null = null;

const motionAllowed = (): boolean =>
    typeof window !== 'undefined' &&
    'IntersectionObserver' in window &&
    !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const show = (element: HTMLElement, delay: number): void => {
    element.style.transitionDelay = `${delay}ms`;
    element.classList.add('is-revealed');
    // Quita el retraso al terminar para que no afecte a otros efectos.
    window.setTimeout(() => {
        element.style.transitionDelay = '';
    }, delay + 700);
};

const getObserver = (): IntersectionObserver => {
    observer ??= new IntersectionObserver(
        (entries) => {
            const visible = entries
                .filter((entry) => entry.isIntersecting)
                .map((entry) => entry.target as HTMLElement)
                .sort((a, b) => {
                    const ra = a.getBoundingClientRect();
                    const rb = b.getBoundingClientRect();

                    return ra.top - rb.top || ra.left - rb.left;
                });

            visible.forEach((element, order) => {
                observer?.unobserve(element);
                show(element, Math.min(order * STAGGER_MS, MAX_STAGGER_MS));
            });
        },
        { rootMargin: '0px 0px -8% 0px', threshold: 0.12 },
    );

    return observer;
};

export const vReveal: Directive<HTMLElement> = {
    beforeMount(element) {
        if (!motionAllowed()) {
            return;
        }

        element.classList.add('reveal-on-scroll');
    },
    mounted(element) {
        if (element.classList.contains('reveal-on-scroll')) {
            getObserver().observe(element);
        }
    },
    beforeUnmount(element) {
        observer?.unobserve(element);
    },
};
