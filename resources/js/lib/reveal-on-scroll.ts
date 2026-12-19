import type { Directive } from 'vue';

/**
 * v-reveal: el elemento aparece suavemente la primera vez que entra en
 * pantalla. Si varios entran a la vez (por ejemplo, una fila de la
 * cuadrícula), salen escalonados.
 *
 * Lo que ya está en pantalla al llegar (o justo después, cuando se
 * recupera la posición al volver de una ficha) se muestra directamente:
 * el efecto queda para lo que se va descubriendo al bajar.
 *
 * Es una entrada corta que ocurre una sola vez y nunca se deshace. No va
 * ligada al desplazamiento: en Android, al aparecer y ocultarse la barra de
 * Chrome cambia el alto de la pantalla, y una animación atada al scroll
 * hacía que las tarjetas parpadearan a medio aclarar al subir y bajar.
 *
 * No hace nada si el navegador no tiene IntersectionObserver o si la
 * persona ha pedido reducir las animaciones: el elemento se ve sin más.
 */

const STAGGER_MS = 50;
const MAX_STAGGER_MS = 150;
// Lo que dura la transición más larga (ver .reveal-on-scroll en app.css).
const DURATION_MS = 450;
// Margen tras montar en el que lo visible se muestra sin animar.
const ARRIVAL_WINDOW_MS = 400;

const mountedAt = new WeakMap<Element, number>();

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
    }, delay + DURATION_MS);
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

            let order = 0;

            visible.forEach((element) => {
                observer?.unobserve(element);
                const age =
                    performance.now() - (mountedAt.get(element) ?? -Infinity);

                if (age < ARRIVAL_WINDOW_MS) {
                    element.classList.remove('reveal-on-scroll');

                    return;
                }

                show(element, Math.min(order * STAGGER_MS, MAX_STAGGER_MS));
                order++;
            });
        },
        // Empieza en cuanto la tarjeta asoma, sin dejar huecos al deslizar.
        { rootMargin: '0px 0px -2% 0px', threshold: 0.02 },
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
        if (!element.classList.contains('reveal-on-scroll')) {
            return;
        }

        // Ya visible al montar: se queda tal cual, sin pasar por invisible.
        const rect = element.getBoundingClientRect();

        if (rect.top < window.innerHeight && rect.bottom > 0) {
            element.classList.remove('reveal-on-scroll');

            return;
        }

        mountedAt.set(element, performance.now());
        getObserver().observe(element);
    },
    beforeUnmount(element) {
        observer?.unobserve(element);
    },
};

/**
 * v-image-fade: la imagen se aclara al terminar de cargar en lugar de
 * aparecer de golpe. Si ya estaba en caché, se muestra al instante.
 */
export const vImageFade: Directive<HTMLImageElement> = {
    beforeMount(image) {
        if (!motionAllowed()) {
            return;
        }

        image.classList.add('image-fade');
        const done = () => image.classList.add('is-loaded');
        image.addEventListener('load', done, { once: true });
        image.addEventListener('error', done, { once: true });
    },
    mounted(image) {
        if (image.complete) {
            image.classList.add('is-loaded');
        }
    },
    updated(image) {
        // Si cambia la portada, vuelve a esperar a que cargue.
        if (image.classList.contains('image-fade') && !image.complete) {
            image.classList.remove('is-loaded');
            image.addEventListener(
                'load',
                () => image.classList.add('is-loaded'),
                { once: true },
            );
        }
    },
};
