<script setup lang="ts">
import { Scale, Trophy } from '@lucide/vue';
import { pollTieIsPending } from '@/lib/poll-list';
import type { PollListPoll } from '@/types/poll-list';

// Lo que decidió una votación cerrada, para verlo sin entrar en ella.
// Un empate con la partida ya registrada no está «sin resolver»: se
// decidió al jugar.
defineProps<{
    poll: Pick<PollListPoll, 'winner_game' | 'is_tied' | 'has_registered_play'>;
}>();
</script>

<template>
    <p
        v-if="poll.winner_game"
        class="flex min-w-0 items-start gap-1.5 text-sm text-zinc-700 dark:text-zinc-200"
    >
        <Trophy
            class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-300"
            :stroke-width="2.2"
            aria-hidden="true"
        />
        <span class="min-w-0 break-words">
            Ganó
            <strong class="font-black text-zinc-950 dark:text-white">{{
                poll.winner_game
            }}</strong>
        </span>
    </p>
    <p
        v-else-if="pollTieIsPending(poll)"
        class="flex items-center gap-1.5 text-sm font-semibold text-amber-800 dark:text-amber-200"
    >
        <Scale class="size-4 shrink-0" :stroke-width="2.2" aria-hidden="true" />
        Empate sin resolver
    </p>
    <p
        v-else-if="poll.is_tied"
        class="premium-metadata flex items-center gap-1.5 text-sm"
    >
        <Scale class="size-4 shrink-0" :stroke-width="2.2" aria-hidden="true" />
        Hubo empate en la votación
    </p>
</template>
