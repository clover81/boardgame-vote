<script setup lang="ts">
import { Heart } from '@lucide/vue';
import { computed } from 'vue';
import { pollWishlistSourcesText } from '@/lib/poll-game-sort';
import type { PollCreateGameSort } from '@/types/poll-create';

const props = defineProps<{
    games: number;
    sharedLists: number;
    ownList: boolean;
    // Se calcula para otros participantes o colecciones: las cifras
    // anteriores ya no valen y no se muestran.
    updating: boolean;
}>();

const sort = defineModel<PollCreateGameSort>('sort', { required: true });

const summary = computed(() => {
    const games =
        props.games === 1 ? '1 juego está' : `${props.games} juegos están`;
    const lists = props.sharedLists === 1 ? 'la lista' : 'las listas';

    return `${games} en ${lists} «Me apetece jugar» de este grupo: ${pollWishlistSourcesText(props.sharedLists, props.ownList)}.`;
});
</script>

<template>
    <!-- Solo con coincidencias: sin listas compartidas no aparece nada. -->
    <div
        class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-zinc-600 dark:text-zinc-300"
        data-wishlist-hint
    >
        <p
            class="flex min-h-11 min-w-0 items-center gap-1.5"
            role="status"
            :aria-busy="updating"
        >
            <Heart
                class="size-4 shrink-0 fill-current text-brand-ink"
                :class="{ 'opacity-50': updating }"
                :stroke-width="2.2"
                aria-hidden="true"
            />
            <span v-if="updating">Actualizando coincidencias…</span>
            <span v-else>{{ summary }}</span>
        </p>
        <button
            v-if="!updating && sort !== 'wishlist'"
            type="button"
            class="min-h-11 rounded-lg px-1 font-bold text-brand-ink underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @click="sort = 'wishlist'"
        >
            Ordenar por interesados
        </button>
        <button
            v-else-if="!updating"
            type="button"
            class="min-h-11 rounded-lg px-1 font-bold text-brand-ink underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            @click="sort = 'name'"
        >
            Volver al orden por nombre
        </button>
    </div>
</template>
