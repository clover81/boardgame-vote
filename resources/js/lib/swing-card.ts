import type { Directive } from 'vue';

/*
|--------------------------------------------------------------------------
| Tarjeta colgante
|--------------------------------------------------------------------------
| Cada vez que aparece, la tarjeta llega recién colgada de su ranura,
| inclinada, y vuelve a su sitio con un muelle amortiguado: un balanceo
| corto al otro lado y queda quieta. Después no se mueve.
*/

export type SwingState = {
    angle: number;
    x: number;
    y: number;
    vAngle: number;
    vx: number;
    vy: number;
};

// Una primera oscilación de unos 2° y una segunda, mucho más pequeña.
// El movimiento visible termina en unos 0,65 s, sin un frenazo artificial.
const STIFFNESS = 160;
const DAMPING = 10;
const REST = 0.01;
const MAX_DURATION_MS = 1500;

export const restingState = (): SwingState => ({
    angle: 0,
    x: 0,
    y: 0,
    vAngle: 0,
    vx: 0,
    vy: 0,
});

// Posición al aparecer: inclinada hacia la izquierda desde la ranura y algo
// desplazada a la derecha, como en el gesto de colgarla.
export const entrancePose = (): SwingState => ({
    ...restingState(),
    angle: -8,
    x: 8,
    y: 6,
});

// Un paso del muelle amortiguado hacia la posición de reposo.
export function springStep(state: SwingState, dt: number): SwingState {
    const step = (position: number, velocity: number) => {
        const acceleration = -STIFFNESS * position - DAMPING * velocity;
        const nextVelocity = velocity + acceleration * dt;

        return [position + nextVelocity * dt, nextVelocity] as const;
    };

    const [angle, vAngle] = step(state.angle, state.vAngle);
    const [x, vx] = step(state.x, state.vx);
    const [y, vy] = step(state.y, state.vy);

    return { angle, x, y, vAngle, vx, vy };
}

export function isResting(state: SwingState): boolean {
    return [state.angle, state.x, state.y, state.vAngle, state.vx, state.vy]
        .map(Math.abs)
        .every((value) => value < REST);
}

type SwingElement = HTMLElement & { __swingCleanup?: () => void };

function apply(element: HTMLElement, state: SwingState): void {
    element.style.transform = `translate3d(${state.x}px, ${state.y}px, 0) rotate(${state.angle}deg)`;
}

export const vSwingCard: Directive<SwingElement, boolean | undefined> = {
    mounted(element, binding) {
        if (typeof window === 'undefined' || binding.value === false) {
            return;
        }

        const reducedMotion = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        );

        if (reducedMotion.matches) {
            return;
        }

        let state = entrancePose();
        let frame = 0;
        const start = performance.now();
        let last = start;

        // El pivote está en la ranura de la tarjeta, no en el centro del panel.
        // La clase se pone primero para que la tarjeta sea el offsetParent.
        element.classList.add('is-swinging');
        const slot = element.querySelector<HTMLElement>(':scope > .badge-slot');
        const pivot = slot ? slot.offsetTop + slot.offsetHeight / 2 : 0;
        element.style.transformOrigin = `50% ${pivot}px`;
        apply(element, state);

        const cleanup = () => {
            cancelAnimationFrame(frame);
            element.style.transform = '';
            element.style.transformOrigin = '';
            element.classList.remove('is-swinging');
            delete element.__swingCleanup;
        };

        const tick = (now: number) => {
            if (reducedMotion.matches || now - start >= MAX_DURATION_MS) {
                cleanup();

                return;
            }

            // Recupera el tiempo transcurrido tras un fotograma lento sin
            // alargar artificialmente la animación. Los pasos siguen siendo pequeños.
            let elapsed = Math.max(0, (now - last) / 1000);
            last = now;

            while (elapsed > 0) {
                const dt = Math.min(elapsed, 1 / 120);
                state = springStep(state, dt);
                elapsed -= dt;
            }

            if (isResting(state)) {
                cleanup();

                return;
            }

            apply(element, state);
            frame = requestAnimationFrame(tick);
        };

        frame = requestAnimationFrame(tick);
        element.__swingCleanup = cleanup;
    },
    updated(element, binding) {
        // Si el registro pasa a una cuenta existente, no queda una tarjeta moviéndose.
        // Las actualizaciones del formulario no vuelven a lanzar la entrada.
        if (binding.value === false) {
            element.__swingCleanup?.();
        }
    },
    unmounted(element) {
        element.__swingCleanup?.();
    },
};
