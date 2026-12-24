<script setup lang="ts">
import { meetupTurnRange } from '@/lib/meetup-public';
import type { MeetupAttendanceProgress } from '@/types/meetup-public';

defineProps<{
    progress: MeetupAttendanceProgress;
}>();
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
            <!-- Estado de la actualización automática. -->
            <slot />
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
    </section>
</template>
