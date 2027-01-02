<script setup lang="ts">
import { Hourglass } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { countdownLabel } from '@/lib/availability';

/*
 * Cuántos han respondido, en un anillo, y cuánto falta para el plazo. La
 * cuenta atrás se refresca cada minuto mientras la página está abierta.
 */
const props = defineProps<{
    responded: number;
    total: number;
    closesAt?: string | null;
    open: boolean;
    /** Texto cuando está abierta y sin plazo. */
    noDeadline?: string;
}>();

const now = ref(new Date());
let timer: number | undefined;
onMounted(() => {
    timer = window.setInterval(() => (now.value = new Date()), 60_000);
});
onBeforeUnmount(() => window.clearInterval(timer));

const radius = 20;
const circumference = 2 * Math.PI * radius;
const share = computed(() =>
    props.total ? Math.min(1, props.responded / props.total) : 0,
);
const countdown = computed(() =>
    props.open ? countdownLabel(props.closesAt ?? null, now.value) : null,
);
const everyone = computed(
    () => props.total > 0 && props.responded >= props.total,
);
</script>

<template>
    <div class="flex min-w-0 items-center gap-3" data-progress-ring>
        <span class="relative inline-flex size-14 shrink-0" aria-hidden="true">
            <svg viewBox="0 0 48 48" class="size-full -rotate-90">
                <circle
                    cx="24"
                    cy="24"
                    :r="radius"
                    class="av-ring-track"
                    fill="none"
                    stroke-width="5"
                />
                <circle
                    cx="24"
                    cy="24"
                    :r="radius"
                    class="av-ring-fill"
                    fill="none"
                    stroke-width="5"
                    stroke-linecap="round"
                    :stroke-dasharray="circumference"
                    :stroke-dashoffset="circumference * (1 - share)"
                />
            </svg>
            <span
                class="premium-heading absolute inset-0 flex items-center justify-center text-[0.8rem] font-black tabular-nums"
                >{{ responded }}/{{ total }}</span
            >
        </span>
        <span class="min-w-0">
            <span class="premium-heading block text-sm font-black">
                {{
                    everyone
                        ? '¡Han respondido todos!'
                        : `${responded} de ${total} han respondido`
                }}
            </span>
            <span
                v-if="countdown"
                class="premium-metadata flex items-center gap-1 text-xs font-bold"
                data-countdown
            >
                <Hourglass class="size-3.5 shrink-0" aria-hidden="true" />{{
                    countdown
                }}
            </span>
            <span
                v-else-if="open && !closesAt && noDeadline"
                class="premium-metadata block text-xs font-semibold"
                >{{ noDeadline }}</span
            >
        </span>
    </div>
</template>
