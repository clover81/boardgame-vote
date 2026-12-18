<script setup lang="ts">
import { BuildingComplexPlus } from '@lucide/vue';
import type { BggExpansion } from '@/types/games';

defineProps<{
    expansions: BggExpansion[];
}>();

const selectedIds = defineModel<number[]>('selectedIds', { required: true });
</script>

<template>
    <div v-if="expansions.length" class="mt-6">
        <div class="border-t border-zinc-200 pt-5 dark:border-zinc-800">
            <p class="font-bold text-zinc-900 dark:text-zinc-100">
                <BuildingComplexPlus
                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                    :stroke-width="2"
                    aria-hidden="true"
                />
                Expansiones encontradas
            </p>

            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                Marca las expansiones que quieras incluir en la ficha del juego.
                Esto no las marca como propias en BGG.
            </p>

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <label
                    v-for="expansion in expansions"
                    :key="expansion.bgg_id"
                    class="cursor-pointer"
                >
                    <input
                        v-model="selectedIds"
                        type="checkbox"
                        :value="expansion.bgg_id"
                        class="peer sr-only"
                    />

                    <div
                        class="rounded-xl border border-zinc-200 bg-white p-4 transition peer-checked:border-brand peer-checked:bg-brand/5 peer-checked:ring-1 peer-checked:ring-brand peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand dark:border-zinc-800 dark:bg-zinc-900 dark:peer-checked:bg-brand/15"
                    >
                        <div class="flex gap-3">
                            <div class="text-xl">
                                <BuildingComplexPlus
                                    class="inline-block size-5 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                    :stroke-width="2"
                                    aria-hidden="true"
                                />
                            </div>

                            <div>
                                <p
                                    class="font-bold text-zinc-900 dark:text-zinc-100"
                                >
                                    {{ expansion.name }}
                                </p>

                                <p
                                    class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"
                                >
                                    BGG #
                                    {{ expansion.bgg_id }}
                                </p>
                            </div>
                        </div>

                        <p
                            class="mt-3 text-sm font-semibold"
                            :class="
                                selectedIds.includes(expansion.bgg_id)
                                    ? 'text-brand-ink dark:text-highlight-ink'
                                    : 'text-zinc-400'
                            "
                        >
                            {{
                                selectedIds.includes(expansion.bgg_id)
                                    ? '✓ Se añadirá'
                                    : 'No añadir'
                            }}
                        </p>
                    </div>
                </label>
            </div>

            <p class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
                {{ selectedIds.length }}

                {{
                    selectedIds.length === 1
                        ? 'expansión seleccionada'
                        : 'expansiones seleccionadas'
                }}
            </p>
        </div>
    </div>

    <div
        v-else
        class="mt-5 rounded-xl bg-zinc-100 p-4 text-sm text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400"
    >
        BGG no ha devuelto expansiones relacionadas con este juego.
    </div>
</template>
