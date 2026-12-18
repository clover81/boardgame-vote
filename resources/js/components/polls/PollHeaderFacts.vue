<script setup lang="ts">
import { LibraryBig, UsersRound } from '@lucide/vue';

import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

defineProps<{
    status: 'draft' | 'open' | 'closed';
    statusLabel: string;
    /** Con dos juegos, el estado ya lo muestra el selector de juegos. */
    showStatus: boolean;
    participantsCount: number;
    candidatesCount: number;
    requiredVoteCount: number;
    collections: { id: number; name: string }[];
}>();
</script>

<template>
    <div class="mt-3 flex flex-wrap gap-3">
        <!-- ESTADO: con dos juegos ya lo muestra el selector. -->

        <span
            v-if="showStatus"
            class="rounded-full px-3 py-1 text-sm font-semibold"
            :class="{
                'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300':
                    status === 'draft',

                'bg-highlight text-black': status === 'open',

                'bg-purple-100 text-purple-700 dark:bg-purple-950 dark:text-purple-300':
                    status === 'closed',
            }"
        >
            {{ statusLabel }}
        </span>

        <span
            class="rounded-full bg-zinc-100 px-3 py-1 text-sm font-semibold whitespace-nowrap text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
        >
            <UsersRound
                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-violet-600 dark:text-violet-300"
                :stroke-width="2.2"
                role="img"
                aria-label="Jugadores"
            />
            {{ participantsCount }}
            jugadores
        </span>

        <span
            class="rounded-full bg-zinc-100 px-3 py-1 text-sm font-semibold whitespace-nowrap text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
        >
            <PlayingCardsFanIcon
                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                aria-hidden="true"
            />
            {{ candidatesCount }}
            juegos
        </span>
        <span
            v-if="status !== 'closed'"
            class="rounded-full bg-violet-100 px-3 py-1 text-sm font-semibold text-violet-800 dark:bg-violet-950 dark:text-violet-200"
        >
            {{
                requiredVoteCount === 3
                    ? 'Votas 1.ª, 2.ª y 3.ª opción'
                    : requiredVoteCount === 1
                      ? 'Un voto por persona'
                      : 'Votas 1.ª y 2.ª opción'
            }}
        </span>
    </div>

    <!-- Entre las etiquetas y las colecciones: el cambio de puntuación. -->
    <slot />

    <div class="mt-4 flex flex-wrap items-center gap-2">
        <span class="text-sm font-semibold text-zinc-500 dark:text-zinc-400">
            <LibraryBig
                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-violet-600 dark:text-violet-300"
                :stroke-width="2"
                aria-hidden="true"
            />
            Colecciones:
        </span>

        <template v-if="collections.length">
            <span
                v-for="collection in collections"
                :key="collection.id"
                class="premium-pill max-w-full rounded-full px-3 py-1 text-sm font-semibold wrap-anywhere"
            >
                {{ collection.name }}
            </span>
        </template>

        <span v-else class="text-sm text-zinc-500 dark:text-zinc-400">
            Sin colección registrada
        </span>
    </div>
</template>
