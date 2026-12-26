<script setup lang="ts">
import PollCreateIdealGameCard from '@/components/polls/PollCreateIdealGameCard.vue';
import type {
    PollCreateGame,
    PollCreateWishlistInterest,
} from '@/types/poll-create';

defineProps<{
    games: PollCreateGame[];
    displayedGames: PollCreateGame[];
    playerCount: number;
    brokenCoverIds: number[];
    gameSuggestions: Record<number, string[]>;
    recommendationFor: (gameId: number) => string | null;
    wishlistFor?: (gameId: number) => PollCreateWishlistInterest | null;
    expansionIds: Record<string, number | null>;
    notes: Record<string, string>;
    errors: Record<string, string | undefined>;
}>();

const candidateIds = defineModel<number[]>('candidateIds', { required: true });

const emit = defineEmits<{
    more: [];
    coverError: [gameId: number];
    expansion: [gameId: number, expansionId: number | null];
    note: [gameId: number, note: string];
}>();
</script>

<template>
    <div
        v-if="games.length"
        class="mt-7 flex flex-wrap items-baseline justify-between gap-2"
    >
        <h2 class="text-lg font-black text-zinc-900 dark:text-zinc-100">
            Ideales para {{ playerCount }} jugadores
        </h2>
        <span class="text-sm font-semibold text-zinc-500 dark:text-zinc-400"
            >{{ games.length }} juegos</span
        >
    </div>

    <div v-if="games.length" class="mt-6 grid gap-4 sm:grid-cols-2">
        <PollCreateIdealGameCard
            v-for="game in displayedGames"
            :key="game.id"
            v-model:candidate-ids="candidateIds"
            :expansion-id="expansionIds[game.id]"
            @update:expansion-id="emit('expansion', game.id, $event)"
            :note="notes[game.id]"
            @update:note="emit('note', game.id, $event)"
            :game="game"
            :cover-broken="brokenCoverIds.includes(game.id)"
            :suggested-by="gameSuggestions[game.id]"
            :recommendation="recommendationFor(game.id)"
            :wishlist="wishlistFor?.(game.id) ?? null"
            :expansion-error="errors[`candidate_expansion_ids.${game.id}`]"
            @cover-error="emit('coverError', game.id)"
        />
    </div>

    <div v-if="games.length > displayedGames.length" class="mt-4 text-center">
        <button
            type="button"
            class="min-h-11 rounded-xl border border-violet-400/50 px-5 py-2.5 text-sm font-bold text-brand-ink transition hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-highlight-ink dark:hover:bg-violet-950/30"
            @click="emit('more')"
        >
            Mostrar más juegos (quedan
            {{ games.length - displayedGames.length }})
        </button>
    </div>
</template>
