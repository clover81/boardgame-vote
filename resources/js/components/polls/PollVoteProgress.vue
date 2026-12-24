<script setup lang="ts">
import { computed } from 'vue';
import AutoRefreshStatus from '@/components/AutoRefreshStatus.vue';

const props = defineProps<{
    voted: number;
    total: number;
    /** Hay una recarga en curso (votos o asistencia). */
    refreshing: boolean;
    failed: boolean;
    lastUpdated: number;
    now: number;
}>();

const emit = defineEmits<{ refresh: [] }>();

const votePercentage = computed(() => {
    if (props.total === 0) {
        return 0;
    }

    return Math.round((props.voted / props.total) * 100);
});
</script>

<template>
    <div class="flex items-center justify-between gap-3">
        <div>
            <h2
                class="mt-1 text-lg font-black text-zinc-900 dark:text-zinc-100"
            >
                Votos recibidos
            </h2>
        </div>

        <p class="text-2xl font-black text-brand-ink dark:text-highlight-ink">
            {{ votePercentage }}%
        </p>
    </div>

    <!-- PROGRESO -->

    <div
        role="progressbar"
        aria-label="Votos recibidos"
        :aria-valuenow="votePercentage"
        :aria-valuetext="`${voted} de ${total} han votado`"
        class="mt-4 h-3 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"
    >
        <div
            class="h-full rounded-full bg-brand motion-safe:transition-[width] dark:bg-highlight"
            :style="{
                width: `${votePercentage}%`,
            }"
        />
    </div>

    <p
        aria-live="polite"
        aria-atomic="true"
        class="mt-2 text-sm font-semibold text-zinc-600 dark:text-zinc-300"
    >
        {{ voted }}&nbsp;de {{ total }}&nbsp;han votado
    </p>

    <!-- Los votos se actualizan solos mientras la votación está abierta. -->
    <AutoRefreshStatus
        class="mt-1"
        :refreshing="refreshing"
        :failed="failed"
        :last-updated="lastUpdated"
        :now="now"
        @refresh="emit('refresh')"
    />

    <div role="status">
        <p
            v-if="total > 0 && voted === total"
            class="mt-3 text-sm font-semibold text-violet-800 dark:text-violet-200"
        >
            Todos han votado. Ya puedes cerrar la votación para ver los
            resultados.
        </p>
    </div>
</template>
