<script setup lang="ts">
import { PartyPopper } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';

/*
 * Celebración breve al responder por primera vez: unos meeples saltan
 * desde abajo y se lee «¡Hecho!». Con «reducir movimiento» no hay
 * animación, solo el mensaje. No bloquea nada y se va sola.
 */
const props = defineProps<{ show: boolean; message: string }>();
const emit = defineEmits<{ done: [] }>();

const visible = ref(false);
let timer: number | undefined;

// Colores de la paleta de jugadores, repartidos por el ancho.
const meeples = [
    { left: 8, delay: 0, color: 'text-violet-500', rotate: -18 },
    { left: 22, delay: 120, color: 'text-amber-400', rotate: 12 },
    { left: 38, delay: 60, color: 'text-sky-500', rotate: -6 },
    { left: 54, delay: 180, color: 'text-rose-500', rotate: 16 },
    { left: 70, delay: 90, color: 'text-emerald-500', rotate: -12 },
    { left: 86, delay: 150, color: 'text-orange-500', rotate: 8 },
];

const reduced = computed(
    () =>
        typeof window !== 'undefined' &&
        window.matchMedia?.('(prefers-reduced-motion: reduce)').matches,
);

watch(
    () => props.show,
    (show) => {
        if (!show) return;
        visible.value = true;
        window.clearTimeout(timer);
        timer = window.setTimeout(() => {
            visible.value = false;
            emit('done');
        }, 2600);
    },
);

onBeforeUnmount(() => window.clearTimeout(timer));
</script>

<template>
    <Teleport to="body">
        <div
            v-if="visible"
            class="clover-premium availability pointer-events-none fixed inset-0 z-50 overflow-hidden"
            data-celebration
        >
            <template v-if="!reduced">
                <MeepleIcon
                    v-for="(meeple, index) in meeples"
                    :key="index"
                    class="av-hop absolute bottom-0 size-10 drop-shadow-md"
                    :class="meeple.color"
                    :style="{
                        left: `${meeple.left}%`,
                        animationDelay: `${meeple.delay}ms`,
                        '--av-rotate': `${meeple.rotate}deg`,
                    }"
                />
            </template>
            <p
                role="status"
                class="av-toast absolute inset-x-4 top-[max(1rem,env(safe-area-inset-top))] mx-auto flex max-w-sm items-center gap-2 rounded-2xl px-4 py-3 text-sm font-black shadow-lg"
            >
                <PartyPopper class="size-5 shrink-0" aria-hidden="true" />
                {{ message }}
            </p>
        </div>
    </Teleport>
</template>
