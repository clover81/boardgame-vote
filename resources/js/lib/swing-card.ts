import type { Directive } from 'vue';

/*
|--------------------------------------------------------------------------
| Tarjeta colgante
|--------------------------------------------------------------------------
| La tarjeta cuelga de su ranura superior: al arrastrarla gira alrededor de
| ese punto y, al soltarla, vuelve a su sitio con un muelle amortiguado que
| deja un pequeño balanceo. Los campos y botones siguen funcionando igual.
*/

export type SwingState = {
    angle: number;
    x: number;
    y: number;
    vAngle: number;
    vx: number;
    vy: number;
};

export const MAX_ANGLE = 12;
const STIFFNESS = 180;
const DAMPING = 11;
const REST = 0.01;

export const restingState = (): SwingState => ({
    angle: 0,
    x: 0,
    y: 0,
    vAngle: 0,
    vx: 0,
    vy: 0,
});

// Posición al aparecer: la tarjeta llega recién colgada, inclinada, y se
// balancea hasta quedarse quieta.
export const entrancePose = (): SwingState => ({
    ...restingState(),
    angle: 7,
    x: 10,
    y: -8,
});

export type SwingCardOptions = { entrance?: boolean };

const clamp = (value: number, limit: number) =>
    Math.max(-limit, Math.min(limit, value));

// Posición mientras se arrastra: gira alrededor de la ranura y se desplaza un
// poco, con resistencia, para que se note el peso de la tarjeta.
export function dragPose(
    dx: number,
    dy: number,
    distanceFromPivot: number,
): Pick<SwingState, 'angle' | 'x' | 'y'> {
    const lever = Math.max(distanceFromPivot, 120);
    const angle = clamp((-Math.atan(dx / lever) * 180) / Math.PI, MAX_ANGLE);

    return {
        angle,
        x: clamp(dx * 0.18, 28),
        y: clamp(dy * 0.22, 36),
    };
}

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

const INTERACTIVE =
    'input, textarea, select, button, a, label, [role="checkbox"], [contenteditable="true"]';

type SwingElement = HTMLElement & { __swingCleanup?: () => void };

function apply(element: HTMLElement, state: SwingState): void {
    element.style.transform = `translate3d(${state.x}px, ${state.y}px, 0) rotate(${state.angle}deg)`;
}

export const vSwingCard: Directive<SwingElement, SwingCardOptions | undefined> =
    {
        mounted(element, binding) {
            if (
                typeof window === 'undefined' ||
                window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ) {
                return;
            }

            element.style.transformOrigin = '50% 0';
            element.style.touchAction = 'pan-y';
            element.style.willChange = 'transform';

            let state = restingState();
            let frame = 0;
            let pointerId: number | null = null;
            let start = { x: 0, y: 0, distance: 0 };

            const settle = () => {
                cancelAnimationFrame(frame);
                let last = performance.now();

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
                        state = restingState();
                        element.style.transform = '';
                        element.classList.remove('is-swinging');

                        return;
                    }

                    apply(element, state);
                    frame = requestAnimationFrame(tick);
                };

                frame = requestAnimationFrame(tick);
            };

            const onDown = (event: PointerEvent) => {
                if (
                    pointerId !== null ||
                    event.button !== 0 ||
                    (event.target as Element | null)?.closest(INTERACTIVE)
                ) {
                    return;
                }

                cancelAnimationFrame(frame);
                pointerId = event.pointerId;
                const rect = element.getBoundingClientRect();
                start = {
                    x: event.clientX - state.x,
                    y: event.clientY - state.y,
                    distance: event.clientY - rect.top,
                };
                element.setPointerCapture(event.pointerId);
                element.classList.add('is-swinging');
            };

            const onMove = (event: PointerEvent) => {
                if (event.pointerId !== pointerId) {
                    return;
                }

                const pose = dragPose(
                    event.clientX - start.x,
                    event.clientY - start.y,
                    start.distance,
                );
                const previous = state;
                state = {
                    ...pose,
                    vAngle: (pose.angle - previous.angle) * 30,
                    vx: (pose.x - previous.x) * 30,
                    vy: (pose.y - previous.y) * 30,
                };
                apply(element, state);
            };

            const onUp = (event: PointerEvent) => {
                if (event.pointerId !== pointerId) {
                    return;
                }

                pointerId = null;
                settle();
            };

            if (binding.value?.entrance) {
                // Se pinta ya inclinada para que no se vea un salto antes de balancearse.
                state = entrancePose();
                apply(element, state);
                settle();
            }

            element.addEventListener('pointerdown', onDown);
            element.addEventListener('pointermove', onMove);
            element.addEventListener('pointerup', onUp);
            element.addEventListener('pointercancel', onUp);

            element.__swingCleanup = () => {
                cancelAnimationFrame(frame);
                element.removeEventListener('pointerdown', onDown);
                element.removeEventListener('pointermove', onMove);
                element.removeEventListener('pointerup', onUp);
                element.removeEventListener('pointercancel', onUp);
            };
        },
        unmounted(element) {
            element.__swingCleanup?.();
        },
    };
