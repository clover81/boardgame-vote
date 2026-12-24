<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { isHistoryVisit } from '@/lib/history-navigation';

const props = withDefaults(
    defineProps<{
        rememberPosition?: boolean;
        positionContext?: string;
        hideOnMobile?: boolean;
        compact?: boolean;
        compactOnMobile?: boolean;
        hideNearBottom?: boolean;
        hideNearBottomDistance?: number;
        showAfter?: number;
    }>(),
    {
        rememberPosition: true,
        hideOnMobile: false,
        compact: false,
        compactOnMobile: false,
        hideNearBottom: false,
        showAfter: 180,
    },
);

const emit = defineEmits<{ 'position-restored': [] }>();

const scrollY = ref(0);
const progress = ref(0);
const nearBottom = ref(false);

const circumference = 2 * Math.PI * 20;

const progressOffset = computed(
    () => circumference * (1 - progress.value / 100),
);

const visible = computed(
    () =>
        scrollY.value > props.showAfter &&
        !(props.hideNearBottom && nearBottom.value),
);

let storageKey = '';
let mounted = false;
let restoreFrame = 0;
let resizeObserver: ResizeObserver | null = null;
let lastPositionSave = 0;

const savePosition = (position: number, force = false) => {
    if (!props.rememberPosition || !storageKey) return;

    // Evitar escrituras síncronas en cada evento de scroll.
    const now = Date.now();
    if (!force && now - lastPositionSave < 300) return;

    try {
        const stored =
            props.positionContext === undefined
                ? String(position)
                : JSON.stringify({ context: props.positionContext, position });

        sessionStorage.setItem(storageKey, stored);
        lastPositionSave = now;
    } catch {
        // El botón sigue funcionando aunque no se pueda guardar la posición.
    }
};

// En páginas habituales se desplaza la ventana. Si algún layout usa
// un <main> con desplazamiento propio, usamos ese contenedor en su lugar.
const getScrollHost = (): HTMLElement | null => {
    const content = document.querySelector<HTMLElement>(
        'main[data-slot="sidebar-inset"]',
    );
    if (content && content.scrollHeight > content.clientHeight + 1) {
        const overflowY = window.getComputedStyle(content).overflowY;
        if (overflowY === 'auto' || overflowY === 'scroll') return content;
    }
    return document.scrollingElement as HTMLElement | null;
};

const scrollPageTo = (top: number, behavior: ScrollBehavior = 'auto') => {
    const host = getScrollHost();
    if (host && host !== document.scrollingElement) {
        host.scrollTo({ top, behavior });
    } else {
        window.scrollTo({ top, behavior });
    }
};

const updateScroll = () => {
    const host = getScrollHost();
    scrollY.value = host?.scrollTop ?? window.scrollY;

    const maxScroll = host
        ? Math.max(0, host.scrollHeight - host.clientHeight)
        : Math.max(
              0,
              document.documentElement.scrollHeight - window.innerHeight,
          );

    // Ocultar el botón flotante en el tramo final de formularios largos
    // para evitar que se superponga al botón principal de envío.
    const hideDistance =
        props.hideNearBottomDistance ?? window.innerHeight * 0.85;
    nearBottom.value = maxScroll - scrollY.value <= hideDistance;

    progress.value =
        maxScroll > 0 ? Math.min(100, (scrollY.value / maxScroll) * 100) : 0;

    savePosition(scrollY.value);
};

// Guardar siempre la posición más reciente al salir.
const saveCurrentPosition = () => {
    savePosition(getScrollHost()?.scrollTop ?? window.scrollY, true);
};

const scrollToTop = (event: MouseEvent) => {
    if (event.detail === 0) {
        const content = document.querySelector<HTMLElement>('main');

        if (content) {
            if (!content.hasAttribute('tabindex')) {
                content.setAttribute('tabindex', '-1');
                content.addEventListener(
                    'blur',
                    () => content.removeAttribute('tabindex'),
                    { once: true },
                );
            }

            content.focus({ preventScroll: true });
        }
    }

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;
    scrollPageTo(0, reduceMotion ? 'instant' : 'smooth');
};

onMounted(async () => {
    mounted = true;
    // El catálogo recuerda la posición; un formulario nuevo no debe
    // regresar a una posición antigua con su selección vacía.
    storageKey = `catalog-scroll:${window.location.pathname}`;

    // La página padre restaura filtros y orden al montar.
    await nextTick();
    if (!mounted) return;

    let savedPosition = 0;
    // Con atrás/adelante Inertia ya devuelve la página a su sitio; una
    // segunda recolocación desde aquí haría que la lista diera otro salto.
    if (props.rememberPosition && !isHistoryVisit()) {
        try {
            const stored = sessionStorage.getItem(storageKey);
            if (props.positionContext === undefined) {
                savedPosition = Number(stored ?? 0);
            } else if (stored !== null) {
                const saved = JSON.parse(stored);
                if (
                    saved?.context === props.positionContext &&
                    typeof saved.position === 'number'
                ) {
                    savedPosition = saved.position;
                }
            }
        } catch {
            // Sin una posición guardada se usa el desplazamiento actual.
        }
    }

    // Restaurar después de que Vue haya montado la página.
    restoreFrame = requestAnimationFrame(() => {
        restoreFrame = requestAnimationFrame(() => {
            if (Number.isFinite(savedPosition) && savedPosition > 0) {
                scrollPageTo(savedPosition);
            }

            emit('position-restored');
            updateScroll();
        });
    });

    window.addEventListener('scroll', updateScroll, { passive: true });
    // Captura también el desplazamiento de un contenedor interno, si existe.
    document.addEventListener('scroll', updateScroll, true);
    window.addEventListener('resize', updateScroll);
    window.addEventListener('pagehide', saveCurrentPosition);

    // La altura puede cambiar al abrir Gestión BGG, filtros y resultados sin
    // que se produzca un resize de ventana.
    resizeObserver = new ResizeObserver(updateScroll);
    resizeObserver.observe(document.documentElement);
    const content = document.querySelector<HTMLElement>(
        'main[data-slot="sidebar-inset"]',
    );
    if (content) resizeObserver.observe(content);
});

onBeforeUnmount(() => {
    mounted = false;
    cancelAnimationFrame(restoreFrame);

    saveCurrentPosition();

    window.removeEventListener('pagehide', saveCurrentPosition);
    window.removeEventListener('scroll', updateScroll);
    document.removeEventListener('scroll', updateScroll, true);
    window.removeEventListener('resize', updateScroll);
    resizeObserver?.disconnect();
    resizeObserver = null;
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-300 ease-out motion-reduce:transition-none"
            enter-from-class="translate-y-4 opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition duration-200 motion-reduce:transition-none"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <button
                v-if="visible"
                type="button"
                aria-label="Volver al inicio"
                title="Volver arriba"
                class="clover-scroll-top fixed z-40 mb-[var(--bottom-nav-offset,0px)] items-center justify-center rounded-full bg-hero-deep text-white shadow-xl transition hover:shadow-2xl focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-safe:hover:scale-110 motion-reduce:transition-none dark:focus-visible:outline-highlight"
                :class="[
                    props.hideOnMobile ? 'hidden sm:flex' : 'flex',
                    props.compact
                        ? 'right-2 bottom-3 h-11 w-11 sm:right-2 sm:bottom-4'
                        : props.compactOnMobile
                          ? 'right-2 bottom-3 h-11 w-11 sm:right-2 sm:bottom-8 sm:h-14 sm:w-14'
                          : 'right-2 bottom-3 h-11 w-11 sm:right-2 sm:bottom-8 sm:h-14 sm:w-14',
                ]"
                @click="scrollToTop"
            >
                <svg
                    viewBox="0 0 52 52"
                    class="absolute inset-0 h-full w-full"
                    aria-hidden="true"
                >
                    <!-- Círculo de fondo -->
                    <circle
                        cx="26"
                        cy="26"
                        r="20"
                        fill="none"
                        class="clover-scroll-top-track"
                        stroke="white"
                        stroke-opacity="0.18"
                        stroke-width="3"
                    />

                    <!-- Progreso de lectura -->
                    <circle
                        cx="26"
                        cy="26"
                        r="20"
                        fill="none"
                        class="clover-scroll-top-progress stroke-highlight"
                        stroke-width="3"
                        stroke-linecap="round"
                        :stroke-dasharray="circumference"
                        :stroke-dashoffset="progressOffset"
                        transform="rotate(-90 26 26)"
                    />
                </svg>

                <!-- Flecha -->
                <svg
                    viewBox="0 0 24 24"
                    class="clover-scroll-top-arrow"
                    :class="
                        props.compact
                            ? 'relative h-5 w-5'
                            : props.compactOnMobile
                              ? 'relative h-5 w-5 sm:h-6 sm:w-6'
                              : 'relative h-5 w-5 sm:h-6 sm:w-6'
                    "
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2.5"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M12 19V5" />
                    <path d="m5 12 7-7 7 7" />
                </svg>
            </button>
        </Transition>
    </Teleport>
</template>
