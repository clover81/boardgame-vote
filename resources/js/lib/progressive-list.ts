import { nextTick, ref, shallowRef } from 'vue';
import type { Ref } from 'vue';

/**
 * Listas largas de fichas (catálogos con cientos de juegos): se pintan al
 * momento las primeras y el resto por tramos cortos, sin bloquear el móvil.
 * Al terminar están todas en la página, como antes: se pueden buscar con el
 * navegador y recorrer con el lector de pantalla o el teclado.
 *
 * Cada ficha lleva content-visibility: auto, así que el navegador no maqueta
 * ni pinta las que quedan lejos de la pantalla; reservan su altura.
 *
 * Mientras una ficha espera, ocupa su sitio un hueco de su altura. Al salir
 * de la lista se guarda la altura de cada ficha y cuáles estaban a la vista:
 * al volver (atrás, o a la misma vista) esas se pintan primero y huecos y
 * fichas sin pintar miden lo mismo que antes, así que la posición recuperada
 * no se mueve.
 *
 * Si se salta lejos (barra de desplazamiento, tecla Fin), los huecos que
 * entran en la pantalla pasan delante del resto en el siguiente tramo.
 */
export interface ProgressiveList {
    /** ¿Está pintada la ficha? Reactivo solo para quien lo lee. */
    ready(id: number): boolean;
    /** Alto del hueco de una ficha que aún no está pintada. */
    placeholderHeight(id: number): string;
    /**
     * Estilo de la ficha pintada: el navegador no maqueta ni pinta las que
     * están lejos de la pantalla (siguen en la página, para buscar y para el
     * lector de pantalla) y reserva su altura medida.
     */
    itemStyle(id: number): Record<string, string>;
    /** Vigila el hueco de una ficha: si entra en la pantalla, va primero. */
    observe(element: Element, id: number): void;
    unobserve(element: Element): void;
}

export interface ProgressiveListOptions {
    /** Identificadores en el orden de la lista. */
    ids: () => number[];
    /** Clave de la vista: lo guardado solo vale para la misma lista. */
    storageKey: () => string;
    /** La ficha pintada de un juego, para medirla. */
    cardElement: (id: number) => Element | null;
    /** Fichas que se pintan de golpe: más de las que caben en pantalla. */
    initial?: number;
    /** Duración de cada tramo, con margen para el pintado y la maquetación. */
    budgetMs?: number;
}

interface Saved {
    width: number;
    heights: Record<string, number>;
    visible: number[];
    // Bordes y relleno verticales de una ficha (ver itemStyle).
    frame: number;
}

const STORAGE_PREFIX = 'progressive-list:';

// Tras el siguiente pintado (o enseguida si la pestaña está oculta y no
// hay fotogramas).
const afterPaint = (callback: () => void): void => {
    if (document.visibilityState === 'hidden') {
        window.setTimeout(callback, 0);

        return;
    }
    requestAnimationFrame(() => window.setTimeout(callback, 0));
};
const MAX_VISIBLE = 24;

function readSaved(key: string): Saved | null {
    try {
        const saved = JSON.parse(
            sessionStorage.getItem(STORAGE_PREFIX + key) ?? 'null',
        );
        if (
            !saved ||
            typeof saved.heights !== 'object' ||
            !Array.isArray(saved.visible) ||
            typeof saved.frame !== 'number'
        )
            return null;

        // Con otro ancho (al girar el móvil) las alturas ya no sirven, pero
        // las fichas que estaban a la vista sí: se pintan primero igual.
        return saved.width === window.innerWidth
            ? saved
            : { ...saved, width: window.innerWidth, heights: {} };
    } catch {
        return null;
    }
}

export interface ProgressiveListController extends ProgressiveList {
    /** Antes de pintar la lista y cada vez que cambie. */
    sync(): void;
    /** Guarda alturas y fichas a la vista (al salir de esta vista). */
    save(): void;
    stop(): void;
    /** Pinta ya una ficha (la que se recupera al volver) y espera al DOM. */
    reveal(id: number): Promise<void>;
    /** Todas las fichas están pintadas. */
    readonly complete: Ref<boolean>;
}

export function createProgressiveList(
    options: ProgressiveListOptions,
): ProgressiveListController {
    const initial = options.initial ?? 12;
    const budget = options.budgetMs ?? 25;
    const flags = new Map<number, Ref<boolean>>();
    const estimate = ref<number | null>(null);
    const frame = ref<number | null>(null);
    const styles = new Map<
        number,
        { size: string | null; style: Record<string, string> }
    >();
    const complete = shallowRef(false);
    let saved: Saved | null = null;
    let savedKey: string | null = null;
    let batch = 4;
    let running = false;
    let stopped = false;
    // Huecos a la vista (o a punto): se pintan antes que los demás.
    const urgent = new Set<number>();
    const observedIds = new WeakMap<Element, number>();
    let observer: IntersectionObserver | null = null;
    const watcher = (): IntersectionObserver | null => {
        if (observer || typeof IntersectionObserver === 'undefined')
            return observer;
        observer = new IntersectionObserver(
            (entries) => {
                for (const entry of entries) {
                    const id = observedIds.get(entry.target);
                    if (id === undefined) continue;
                    // Si ya pasó de largo, deja de tener prioridad.
                    if (entry.isIntersecting) urgent.add(id);
                    else urgent.delete(id);
                }
            },
            // Media pantalla de margen: llegan pintadas al asomar.
            { rootMargin: '50% 0px' },
        );

        return observer;
    };

    const flag = (id: number): Ref<boolean> => {
        let current = flags.get(id);
        if (!current) {
            current = ref(false);
            flags.set(id, current);
        }

        return current;
    };

    const show = (id: number): void => {
        flag(id).value = true;
    };

    // Sin alturas guardadas, las fichas aún no vistas reservan la altura
    // media de las primeras, que se pintan sin content-visibility hasta
    // medirlas (si no, las que quedan bajo la cabecera medirían 0).
    const measureEstimate = (): void => {
        if (estimate.value !== null && frame.value !== null) return;
        const heights: number[] = [];
        for (const id of options.ids().slice(0, initial)) {
            const card = options.cardElement(id);
            const height = card?.getBoundingClientRect().height ?? 0;
            if (!card || height === 0) continue;
            heights.push(height);
            if (frame.value === null) {
                const style = getComputedStyle(card);
                frame.value = [
                    style.borderTopWidth,
                    style.borderBottomWidth,
                    style.paddingTop,
                    style.paddingBottom,
                ].reduce((sum, value) => sum + (parseFloat(value) || 0), 0);
            }
        }
        if (heights.length && estimate.value === null) {
            estimate.value =
                heights.reduce((sum, height) => sum + height, 0) /
                heights.length;
        }
    };

    const step = async (): Promise<void> => {
        if (stopped) {
            running = false;

            return;
        }

        measureEstimate();
        const waiting = options.ids().filter((id) => !flag(id).value);
        if (waiting.length === 0) {
            running = false;
            complete.value = true;

            return;
        }

        // Primero lo que se ve (en el orden de la lista); después, el resto
        // por orden.
        const seen = urgent.size
            ? waiting.filter((id) => urgent.has(id)).slice(0, MAX_VISIBLE)
            : [];
        const next = seen.length ? seen : waiting.slice(0, batch);
        seen.forEach((id) => urgent.delete(id));
        const started = performance.now();
        next.forEach(show);
        await nextTick();
        // Lo que ha costado crear el tramo: el siguiente se ajusta para que
        // quede en el presupuesto (el pintado posterior es breve, porque lo
        // que queda fuera de la pantalla no se maqueta).
        const elapsed = Math.max(1, performance.now() - started);
        batch = Math.max(
            1,
            Math.min(120, Math.floor((next.length * budget) / elapsed)),
        );

        // Se espera a que el navegador pinte antes del siguiente tramo: entre
        // medias responde a toques y teclas.
        afterPaint(() => void step());
    };

    const start = (): void => {
        if (running || stopped) return;
        running = true;
        complete.value = false;
        window.setTimeout(() => void step(), 0);
    };

    return {
        complete,

        ready: (id) => flag(id).value,

        placeholderHeight: (id) => {
            const height = saved?.heights[id] ?? estimate.value;

            return height === null || height === undefined ? '' : `${height}px`;
        },

        itemStyle(id): Record<string, string> {
            const height = saved?.heights[id] ?? estimate.value;

            // Sin una altura que reservar (las primeras, antes de medirlas),
            // la ficha se pinta entera. contain-intrinsic-size es la altura
            // sin bordes ni relleno; la guardada es la de la ficha entera.
            const size =
                height === null || height === undefined || frame.value === null
                    ? null
                    : `auto ${Math.max(0, height - frame.value)}px`;

            // El mismo objeto mientras no cambie: uno nuevo en cada render
            // obligaría a repintar todas las fichas.
            const cached = styles.get(id);
            if (cached && cached.size === size) return cached.style;
            const style: Record<string, string> = size
                ? { contentVisibility: 'auto', containIntrinsicSize: size }
                : {};
            styles.set(id, { size, style });

            return style;
        },

        sync() {
            const key = options.storageKey();
            if (key !== savedKey) {
                savedKey = key;
                saved = readSaved(key);
                if (saved) frame.value = saved.frame;
            }

            // Las fichas que salen de la lista (al filtrar) se desmontan: si
            // vuelven al quitar el filtro, entran otra vez por tramos y no
            // todas de golpe. Las que siguen en la lista no se tocan.
            const ids = options.ids();
            const present = new Set(ids);
            for (const [id, current] of flags) {
                if (!present.has(id)) current.value = false;
            }

            // Al abrir y al cambiar la lista, lo que se ve se pinta ya.
            ids.slice(0, initial).forEach(show);
            saved?.visible.filter((id) => present.has(id)).forEach(show);
            start();
        },

        save() {
            if (savedKey === null || frame.value === null) return;
            const heights: Record<string, number> = { ...saved?.heights };
            const visible: number[] = [];
            for (const id of options.ids()) {
                if (!flag(id).value) continue;
                const box = options.cardElement(id)?.getBoundingClientRect();
                if (!box || box.height === 0) continue;
                // Sin redondear: cientos de fracciones de píxel sumadas
                // moverían la posición recuperada.
                heights[id] = box.height;
                if (box.bottom > 0 && box.top < window.innerHeight)
                    visible.push(id);
            }
            try {
                sessionStorage.setItem(
                    STORAGE_PREFIX + savedKey,
                    JSON.stringify({
                        width: window.innerWidth,
                        heights,
                        visible: visible.slice(0, MAX_VISIBLE),
                        frame: frame.value,
                    } satisfies Saved),
                );
            } catch {
                // Sin almacenamiento, la lista se pinta igual desde arriba.
            }
        },

        observe(element, id) {
            observedIds.set(element, id);
            watcher()?.observe(element);
        },

        unobserve(element) {
            observedIds.delete(element);
            observer?.unobserve(element);
        },

        async reveal(id) {
            if (!options.ids().includes(id)) return;
            show(id);
            await nextTick();
        },

        stop() {
            stopped = true;
            observer?.disconnect();
            urgent.clear();
        },
    };
}
