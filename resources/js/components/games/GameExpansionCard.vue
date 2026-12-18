<script setup lang="ts">
import { BuildingComplexPlus, Link as ChainIcon, Trash2 } from '@lucide/vue';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import type { GameExpansion } from '@/types/games';

defineProps<{
    expansion: GameExpansion;
    coverBroken: boolean;
    canEdit: boolean;
    canDelete: boolean;
}>();

const emit = defineEmits<{
    edit: [];
    delete: [];
    coverError: [];
}>();
</script>

<template>
    <div class="flex min-w-0">
        <!-- IMAGEN -->
        <div
            v-if="expansion.image_url && !coverBroken"
            class="premium-cover flex w-24 shrink-0 items-center justify-center self-stretch p-2 sm:w-32 sm:p-3"
        >
            <img
                :key="expansion.image_url"
                :src="expansion.image_url"
                :alt="expansion.name"
                loading="lazy"
                decoding="async"
                class="h-full w-full object-contain"
                @error="emit('coverError')"
            />
        </div>

        <!-- PORTADA ALTERNATIVA -->
        <div
            v-else
            class="premium-cover premium-metadata flex w-24 shrink-0 flex-col items-center justify-center gap-2 self-stretch sm:w-32"
        >
            <BuildingComplexPlus
                class="size-8 shrink-0 text-brand-ink-strong dark:text-highlight-ink"
                :stroke-width="2"
                aria-hidden="true"
            />
            <span class="sr-only"> Sin portada disponible </span>
        </div>

        <div class="flex min-w-0 flex-1 flex-col p-4">
            <h3 class="text-base leading-snug font-bold break-words sm:text-lg">
                {{ expansion.name }}
            </h3>

            <p
                v-if="expansion.notes"
                class="mt-2 line-clamp-3 text-sm leading-6 whitespace-pre-line text-zinc-600 dark:text-zinc-300"
            >
                {{ expansion.notes }}
            </p>

            <!-- ENLACES -->

            <div
                v-if="expansion.bgg_url || expansion.youtube_url"
                class="mt-2 flex flex-wrap gap-4"
            >
                <a
                    v-if="expansion.bgg_url"
                    :href="expansion.bgg_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    BGG
                    <ChainIcon
                        class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                        aria-hidden="true"
                    />
                </a>

                <a
                    v-if="expansion.youtube_url"
                    :href="expansion.youtube_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    Tutorial
                    <ChainIcon
                        class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                        aria-hidden="true"
                    />
                </a>
            </div>

            <!-- ACCIONES -->

            <div v-if="canEdit" class="mt-auto flex gap-4 pt-2">
                <button
                    type="button"
                    :data-expansion-edit="expansion.id"
                    class="inline-flex min-h-11 items-center text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
                    @click="emit('edit')"
                >
                    <span
                        class="inline-flex items-center justify-center gap-1.5"
                        ><PencilSparklesIcon
                            class="h-4 w-4 shrink-0"
                        />Editar</span
                    >
                </button>

                <button
                    v-if="canDelete"
                    type="button"
                    class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-red-600 hover:underline dark:text-red-400"
                    :aria-label="`Eliminar ${expansion.name}`"
                    @click="emit('delete')"
                >
                    <Trash2 class="size-4 shrink-0" aria-hidden="true" />
                    Eliminar
                </button>
            </div>
        </div>
    </div>
</template>
