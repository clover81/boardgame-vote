<script setup lang="ts">
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import type { PlayPollSummary } from '@/types/play-form';

defineProps<{
    poll: PlayPollSummary;
    // El ganador de la votación viene marcado.
    winnerPreselected: boolean;
    hasOtherGames: boolean;
}>();
</script>

<template>
    <div
        class="rounded-2xl border border-violet-200 bg-violet-50 p-5 dark:border-violet-900 dark:bg-violet-950/20"
    >
        <p
            v-if="!poll.has_clear_winner"
            class="mb-2 font-black text-orange-700 dark:text-orange-300"
        >
            {{
                poll.has_recorded_votes
                    ? 'Resultado: empate'
                    : 'No hay votos registrados'
            }}
        </p>

        <p class="font-black text-brand-ink dark:text-violet-300">
            <PlayingCardsFanIcon
                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                aria-hidden="true"
            />
            ¿Qué acabasteis jugando?
        </p>

        <p
            v-if="winnerPreselected"
            class="mt-2 text-sm leading-6 text-zinc-600 dark:text-zinc-300"
        >
            El ganador está seleccionado. Desmárcalo si no lo jugasteis.
        </p>
        <p
            v-else
            class="mt-2 text-sm leading-6 text-zinc-600 dark:text-zinc-300"
        >
            Selecciona los juegos que jugasteis<template v-if="hasOtherGames">
                o añade uno fuera de la votación</template
            >.
        </p>
    </div>
</template>
