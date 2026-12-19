<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { focusWasLost } from '@/lib/focus';
import { gameExpansionNotice } from '@/lib/game-edit';
import type { GameEditCollection } from '@/types/game-edit';

const props = defineProps<{
    collections: GameEditCollection[];
    gameName: string;
    disabled: boolean;
    removingId: number | null;
}>();

const emit = defineEmits<{ remove: [collection: GameEditCollection] }>();

const heading = ref<HTMLHeadingElement | null>(null);
let removedIndex = -1;

const remove = (collection: GameEditCollection, index: number) => {
    removedIndex = index;
    emit('remove', collection);
};

// El botón «Quitar» desaparece con su colección; los demás siguen
// desactivados hasta que termina la petición.
watch(
    () => props.removingId,
    async (removingId) => {
        if (removingId !== null || removedIndex < 0) return;
        await nextTick();
        const index = removedIndex;
        removedIndex = -1;
        if (!focusWasLost()) return;

        const buttons = [
            ...(heading.value?.parentElement?.querySelectorAll<HTMLButtonElement>(
                'li button',
            ) ?? []),
        ];
        (
            buttons[Math.min(index, buttons.length - 1)] ?? heading.value
        )?.focus();
    },
);
</script>

<template>
    <section
        aria-labelledby="current-collections-title"
        class="premium-panel mt-8 rounded-2xl p-4 sm:mt-10 sm:p-6"
    >
        <h2
            id="current-collections-title"
            ref="heading"
            tabindex="-1"
            class="font-black text-brand-ink dark:text-highlight-ink"
        >
            COLECCIONES
        </h2>

        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
            Quitar de una colección conserva el juego, sus expansiones, partidas
            y participación en votaciones.
        </p>

        <ul class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
            <li
                v-for="(collection, index) in collections"
                :key="collection.id"
                class="flex items-center justify-between gap-4 py-3"
            >
                <div class="min-w-0">
                    <strong>{{ collection.name }}</strong>
                    <p
                        v-if="collection.game_expansions_count"
                        :id="`notice-${collection.id}`"
                        class="mt-1 text-sm text-amber-800 dark:text-amber-300"
                    >
                        {{
                            gameExpansionNotice(
                                collection.game_expansions_count,
                            )
                        }}
                    </p>
                </div>
                <button
                    type="button"
                    :aria-describedby="
                        collection.game_expansions_count
                            ? `notice-${collection.id}`
                            : undefined
                    "
                    :aria-label="`Quitar ${gameName} de ${collection.name}`"
                    :disabled="disabled"
                    class="shrink-0 rounded-xl border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-700 transition hover:border-brand hover:text-brand-ink disabled:cursor-not-allowed disabled:opacity-40 dark:border-zinc-700 dark:text-zinc-200 dark:hover:text-highlight-ink"
                    @click="remove(collection, index)"
                >
                    {{
                        removingId === collection.id ? 'Quitando...' : 'Quitar'
                    }}
                </button>
            </li>
        </ul>
    </section>
</template>
