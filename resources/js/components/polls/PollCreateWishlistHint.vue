<script setup lang="ts">
import { Heart } from '@lucide/vue';
import { computed } from 'vue';
import type { PollCreateGameSort } from '@/types/poll-create';

const props = defineProps<{
    games: number;
    sharedLists: number;
}>();

const sort = defineModel<PollCreateGameSort>('sort', { required: true });

const summary = computed(() => {
    const games =
        props.games === 1 ? '1 juego está' : `${props.games} juegos están`;
    const lists =
        props.sharedLists === 1
            ? 'la lista «Me apetece jugar» que comparte 1 participante'
            : `las listas «Me apetece jugar» que comparten ${props.sharedLists} participantes`;

    return `${games} en ${lists}.`;
});
</script>

<template>
    <!-- Solo con coincidencias: sin listas compartidas no aparece nada. -->
    <div
        class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-zinc-600 dark:text-zinc-300"
        data-wishlist-hint
    >
        <p class="flex min-w-0 items-start gap-1.5" role="status">
            <Heart
                class="mt-[0.2em] size-4 shrink-0 fill-current text-brand-ink"
                :stroke-width="2.2"
                aria-hidden="true"
            />
            <span>{{ summary }}</span>
        </p>
        <button
            v-if="sort !== 'wishlist'"
            type="button"
            class="min-h-11 rounded-lg px-1 font-bold text-brand-ink underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @click="sort = 'wishlist'"
        >
            Ordenar por interesados
        </button>
        <button
            v-else
            type="button"
            class="min-h-11 rounded-lg px-1 font-bold text-brand-ink underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @click="sort = 'name'"
        >
            Volver al orden por nombre
        </button>
    </div>
</template>
