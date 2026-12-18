<script setup lang="ts">
import { Link as ChainIcon } from '@lucide/vue';
import { ref, watch } from 'vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import type { BggSearchResult } from '@/types/games';

const props = defineProps<{
    results: BggSearchResult[];
    selectedId: number | null;
    selectedGameId: number | null;
    busy: boolean;
    loading: boolean;
}>();

const emit = defineEmits<{
    use: [result: BggSearchResult];
}>();

const brokenImages = ref<number[]>([]);

watch(
    () => props.results,
    () => {
        brokenImages.value = [];
    },
);

const markImageBroken = (id: number) => {
    if (!brokenImages.value.includes(id)) {
        brokenImages.value.push(id);
    }
};
</script>

<template>
    <div class="mt-6 grid gap-4 md:grid-cols-2">
        <article
            v-for="result in results"
            :key="result.bgg_id"
            class="flex min-w-0 gap-3 rounded-2xl border border-zinc-200 p-3 transition-colors sm:gap-4 sm:p-4 dark:border-zinc-800"
            :class="
                selectedId === result.bgg_id
                    ? 'border-brand bg-brand/5 dark:bg-brand/15'
                    : 'hover:border-brand'
            "
        >
            <div
                class="h-28 w-20 shrink-0 overflow-hidden rounded-xl bg-zinc-100 sm:h-32 sm:w-24 dark:bg-zinc-900"
            >
                <img
                    v-if="
                        (result.thumbnail_url || result.image_url) &&
                        !brokenImages.includes(result.bgg_id)
                    "
                    :src="result.thumbnail_url || result.image_url || ''"
                    :alt="`Portada de ${result.name}`"
                    loading="lazy"
                    decoding="async"
                    class="h-full w-full object-contain p-1"
                    @error="markImageBroken(result.bgg_id)"
                />
                <div
                    v-else
                    class="flex h-full items-center justify-center"
                    aria-label="Sin portada"
                >
                    <PlayingCardsFanIcon
                        class="size-9 text-brand-ink dark:text-highlight-ink"
                        aria-hidden="true"
                    />
                </div>
            </div>

            <div class="min-w-0 flex-1">
                <h3 class="leading-tight font-black break-words">
                    {{ result.name }}
                </h3>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    BGG #{{ result.bgg_id }}
                    <template v-if="result.year"> · {{ result.year }}</template>
                </p>
                <a
                    :href="result.bgg_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="mt-2 inline-block text-xs font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    Ver en BGG
                    <ChainIcon
                        class="ml-1 inline-block size-4 align-[-0.15em]"
                        aria-hidden="true"
                    />
                </a>
                <div class="mt-4">
                    <button
                        type="button"
                        :disabled="busy || selectedGameId === result.bgg_id"
                        class="rounded-lg bg-highlight px-3 py-2 text-sm font-black text-black transition enabled:hover:opacity-80 disabled:opacity-60 sm:px-4"
                        @click="emit('use', result)"
                    >
                        {{
                            loading && selectedId === result.bgg_id
                                ? 'Cargando…'
                                : selectedId === result.bgg_id &&
                                    selectedGameId !== null
                                  ? '✓ Seleccionado'
                                  : 'Usar este juego'
                        }}
                    </button>
                </div>
            </div>
        </article>
    </div>
</template>
