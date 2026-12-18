<script setup lang="ts">
import { CircleStar } from '@lucide/vue';

import { pendingTieBreakMessage } from '@/lib/poll-tiebreak';
import type { VotePoll, VoteResult } from '@/types/vote';

defineProps<{
    results: VoteResult[];
    /** Juegos que irán al sorteo, si el desempate lo necesita. */
    finalists: string;
    /** Un voto por persona: el empate se explica en votos. */
    singleVote: boolean;
    tieBreakOutcome: VotePoll['tie_break_outcome'];
}>();
</script>

<template>
    <div class="rounded-2xl bg-orange-100 p-5 text-orange-900">
        <p class="font-black">
            <CircleStar
                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em]"
                :stroke-width="2.2"
                aria-hidden="true"
            />
            Empate en primera posición
        </p>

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
    </div>
</template>
