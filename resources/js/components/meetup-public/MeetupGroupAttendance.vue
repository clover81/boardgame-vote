<script setup lang="ts">
import { RefreshCw } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';

import { focusWasLost } from '@/lib/focus';

import { meetupTurnRange } from '@/lib/meetup-public';
import type { MeetupAttendanceProgress } from '@/types/meetup-public';

const props = defineProps<{
    progress: MeetupAttendanceProgress;
    refreshing: boolean;
    disabled: boolean;
    /** Resultado de la última actualización pedida desde aquí. */
    message: string;
}>();

const emit = defineEmits<{
    refresh: [];
}>();

// El botón se desactiva mientras actualiza: al terminar, devolverle el foco.
const refreshButton = ref<HTMLButtonElement | null>(null);

watch(
    () => props.refreshing,
    async (refreshing, wasRefreshing) => {
        if (refreshing || !wasRefreshing) return;

        await nextTick();

        if (focusWasLost()) refreshButton.value?.focus({ preventScroll: true });
    },
);
</script>

<template>
    <section
        class="vote-premium-panel mt-4 rounded-2xl border bg-white p-4 sm:p-6"
        aria-labelledby="meetup-attendance-progress"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1"
        >
            <h2
                id="meetup-attendance-progress"
                class="min-w-0 text-lg font-black"
            >
                Asistencia del grupo
            </h2>
            <button
                ref="refreshButton"
                type="button"
                class="vote-premium-outline inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-lg border border-violet-200 px-2.5 text-sm font-bold text-brand-ink disabled:opacity-60"
                :disabled="disabled"
                @click="emit('refresh')"
            >
                <RefreshCw class="size-4 shrink-0" aria-hidden="true" />
                {{ refreshing ? 'Actualizando…' : 'Actualizar' }}
            </button>
        </div>
        <p class="text-sm font-semibold text-zinc-700 tabular-nums">
            {{ progress.responded === 1 ? 'Ha respondido' : 'Han respondido' }}
            {{ progress.responded }} de
            {{ progress.total }}
        </p>
        <div class="mt-3 grid gap-2 sm:grid-cols-2">
            <div
                v-for="turn in progress.turns"
                :key="turn.slot"
                class="min-w-0 rounded-xl bg-violet-50 p-3 text-violet-950"
            >
                <p class="text-sm font-bold">
                    {{
                        turn.slot === 1 ? 'Primera partida' : 'Segunda partida'
                    }}
                </p>
                <p
                    v-if="turn.maybe"
                    class="mt-1 text-lg font-black tabular-nums"
                >
                    {{ meetupTurnRange(turn.confirmed, turn.maybe) }}
                    jugadores posibles
                </p>
                <p
                    class="mt-1 flex flex-wrap gap-x-2 gap-y-1 text-sm tabular-nums"
                >
                    <span class="whitespace-nowrap"
                        >{{ turn.confirmed }}
                        {{
                            turn.confirmed === 1 ? 'confirmado' : 'confirmados'
                        }}</span
                    >
                    <span v-if="turn.maybe" class="whitespace-nowrap"
                        >{{ turn.maybe }} quizás</span
                    >
                </p>
            </div>
        </div>
        <p v-if="message" class="mt-2 text-xs text-zinc-600" role="status">
            {{ message }}
        </p>
    </section>
</template>
