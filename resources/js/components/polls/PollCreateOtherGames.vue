<script setup lang="ts">
import PollCreateOtherGameCard from '@/components/polls/PollCreateOtherGameCard.vue';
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
    canCollapse: boolean;
    display: boolean;
}>();

const candidateIds = defineModel<number[]>('candidateIds', { required: true });
const showOtherGames = defineModel<boolean>('showOtherGames', {
    required: true,
});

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
        class="mt-8 border-t border-zinc-200 pt-6 dark:border-zinc-800"
    >
        <button
            v-if="canCollapse"
            type="button"
            :aria-expanded="showOtherGames"
            class="font-bold text-brand-ink hover:underline dark:text-highlight-ink"
            @click="showOtherGames = !showOtherGames"
        >
            {{
                showOtherGames
                    ? '− Ocultar otros juegos'
                    : `+ Ver otros juegos compatibles (${games.length})`
            }}
        </button>

        <h2 v-else class="text-lg font-black text-zinc-900 dark:text-zinc-100">
            Juegos compatibles ({{ games.length }})
        </h2>
        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            Juegos que admiten
            {{ playerCount }}
            jugadores.
        </p>

        <div v-if="display" class="mt-5 grid gap-4 sm:grid-cols-2">
            <PollCreateOtherGameCard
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
                @cover-error="emit('coverError', game.id)"
            />
        </div>
        <div
            v-if="display && games.length > displayedGames.length"
            class="mt-4 text-center"
        >
            <button
                type="button"
                class="min-h-11 rounded-xl border border-violet-400/50 px-5 py-2.5 text-sm font-bold text-brand-ink transition hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-highlight-ink dark:hover:bg-violet-950/30"
                @click="emit('more')"
            >
                Mostrar más compatibles (quedan
                {{ games.length - displayedGames.length }})
            </button>
        </div>
    </div>
</template>
