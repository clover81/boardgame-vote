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

// Como en la referencia: vuelve en ~0,2 s, pasa menos de un grado al otro
// lado y a la vista queda quieta en algo menos de medio segundo.
const STIFFNESS = 150;
const DAMPING = 14;
const REST = 0.01;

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

export const vSwingCard: Directive<SwingElement> = {
    mounted(element) {
        if (
            typeof window === 'undefined' ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            return;
        }

        let state = entrancePose();
        let frame = 0;
        let last = performance.now();

        // Se pinta ya inclinada para que no se vea un salto antes de balancearse.
        element.style.transformOrigin = '50% 0';
        element.classList.add('is-swinging');
        apply(element, state);

        const tick = (now: number) => {
            // Pasos pequeños para que el muelle sea estable aunque baje la tasa de fotogramas.
            let elapsed = Math.min((now - last) / 1000, 0.05);
            last = now;

            while (elapsed > 0) {
                const dt = Math.min(elapsed, 1 / 120);
                state = springStep(state, dt);
                elapsed -= dt;
            }

            if (isResting(state)) {
                element.style.transform = '';
                element.style.transformOrigin = '';
                element.classList.remove('is-swinging');

                return;
            }

            apply(element, state);
            frame = requestAnimationFrame(tick);
        };

        frame = requestAnimationFrame(tick);
        element.__swingCleanup = () => cancelAnimationFrame(frame);
    },
    unmounted(element) {
        element.__swingCleanup?.();
    },
};
