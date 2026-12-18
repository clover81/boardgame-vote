<script setup lang="ts">
import { Trophy } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';

import {
    pendingTieBreakMessage,
    type SecondPreferenceTieBreak,
} from '@/lib/poll-tiebreak';
import type {
    PollResult,
    PollTieBreakOutcome,
    PollTieBreakWinner,
} from '@/types/poll';

/*
 * Aviso de resultado de una votación cerrada: ganador claro, ganador tras
 * desempate o empate en cabeza con sus acciones (ronda de desempate o
 * sorteo). Las acciones las ejecuta la página.
 */
defineProps<{
    results: PollResult[];
    hasClearWinner: boolean;
    /** Ganador decidido por más segundas opciones, si fue el caso. */
    secondPreferenceTieBreak: SecondPreferenceTieBreak | null;
    finalTieBreakWinner: PollTieBreakWinner | null;
    /** Juegos que entrarían en el sorteo, ya en texto. */
    finalists: string;
    /** Un voto por persona: el empate se explica en votos. */
    singleVote: boolean;
    tieBreakOutcome: PollTieBreakOutcome | null;
    /** Enlace a la ronda de desempate, si existe. */
    tieBreakUrl: string | null;
    tieBreakStatus: string | null;
    canCreateTieBreak: boolean;
    canDrawTieBreak: boolean;
    creatingTieBreak: boolean;
}>();

const emit = defineEmits<{ createTieBreak: []; draw: [] }>();
</script>

<template>
    <div class="mb-5">
        <div
            v-if="hasClearWinner"
            class="rounded-2xl border border-lime-200 bg-[#F7FAED] p-5 text-zinc-900 shadow-sm dark:border-lime-900 dark:bg-lime-950/30 dark:text-zinc-100"
        >
            <p
                class="inline-flex items-center gap-2 rounded-full border border-lime-300 bg-lime-100 px-3 py-1.5 text-xs font-black text-lime-950 uppercase dark:border-lime-700 dark:bg-lime-900/60 dark:text-lime-100"
            >
                <Trophy
                    class="size-4 shrink-0"
                    :stroke-width="2.2"
                    aria-hidden="true"
                />
                Ganador
            </p>

            <p class="mt-3 text-xl font-black break-words">
                {{ results[0].game.name }}
            </p>
            <p
                v-if="secondPreferenceTieBreak"
                class="mt-2 text-sm font-semibold text-lime-900 dark:text-lime-200"
            >
                Desempate resuelto por más segundas opciones ({{
                    secondPreferenceTieBreak.winnerSecondVotes
                }}
                frente a
                {{ secondPreferenceTieBreak.nextBestSecondVotes }}).
            </p>
        </div>

        <div
            v-else-if="finalTieBreakWinner"
            class="rounded-2xl border border-lime-200 bg-[#F7FAED] p-5 text-zinc-900 dark:border-lime-900 dark:bg-lime-950/30 dark:text-zinc-100"
        >
            <p class="font-black">🏆 Ganador definitivo tras desempate</p>
            <p class="mt-2 text-xl font-black break-words">
                {{ finalTieBreakWinner.game_name }}
            </p>
            <p class="mt-2 text-sm">
                <template v-if="finalTieBreakWinner.method === 'draw'">
                    Ganador elegido por sorteo tras persistir el empate ({{
                        finalTieBreakWinner.votes
                    }}
                    {{ finalTieBreakWinner.votes === 1 ? 'voto' : 'votos' }}).
                </template>
                <template v-else>
                    Ganó la ronda adicional con
                    {{ finalTieBreakWinner.votes }}
                    {{ finalTieBreakWinner.votes === 1 ? 'voto' : 'votos' }}.
                </template>
                La clasificación original se conserva.
            </p>
            <Link
                v-if="tieBreakUrl"
                :href="tieBreakUrl"
                class="mt-3 inline-flex min-h-11 items-center text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                Ver resultados del desempate
            </Link>
        </div>

        <div
            v-else
            class="rounded-2xl bg-orange-100 p-5 text-orange-900 dark:bg-orange-950/30 dark:text-orange-200"
        >
            <p class="font-black">🤝 Empate en primera posición</p>

            <p v-if="finalists" class="mt-2 font-bold break-words">
                Finalistas del sorteo · {{ finalists }}
            </p>

            <p v-else class="mt-2 text-sm font-bold break-words">
                {{
                    results
                        .filter((result) => result.is_top_tie)
                        .map((result) => result.game.name)
                        .join(' · ')
                }}
            </p>

            <p v-if="!finalists" class="mt-1 text-sm">
                {{
                    singleVote
                        ? 'Hay varios juegos con el mismo número de votos.'
                        : 'Hay varios juegos con los mismos puntos y el mismo número de primeras y segundas opciones.'
                }}
            </p>

            <p v-if="tieBreakOutcome" class="mt-3 text-sm font-semibold">
                {{ pendingTieBreakMessage(tieBreakOutcome) }}
            </p>

            <div v-if="canCreateTieBreak" class="mt-4">
                <button
                    type="button"
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-4 py-3 text-sm font-bold text-white transition-colors hover:bg-brand-hover disabled:opacity-60 sm:w-auto"
                    :disabled="creatingTieBreak"
                    @click="emit('createTieBreak')"
                >
                    {{
                        creatingTieBreak
                            ? 'Preparando desempate…'
                            : 'Crear votación de desempate'
                    }}
                </button>
                <p class="mt-2 text-xs">
                    Solo participarán los juegos empatados. Los votos originales
                    se conservarán.
                </p>
            </div>

            <Link
                v-else-if="tieBreakUrl"
                :href="tieBreakUrl"
                class="mt-4 inline-flex min-h-11 items-center rounded-xl bg-brand px-4 py-3 text-sm font-bold text-white hover:bg-brand-hover"
            >
                Ver desempate ({{ tieBreakStatus }})
            </Link>

            <div v-if="canDrawTieBreak" class="mt-4">
                <button
                    type="button"
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-4 py-3 text-sm font-bold text-white hover:bg-brand-hover sm:w-auto"
                    @click="emit('draw')"
                >
                    Sortear ganador definitivo
                </button>
                <p class="mt-2 text-xs">
                    El sorteo será entre los juegos empatados en primer lugar.
                </p>
            </div>
        </div>
    </div>
</template>
