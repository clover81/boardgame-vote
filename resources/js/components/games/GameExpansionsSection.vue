<script setup lang="ts">
import { BuildingComplexPlus, ChevronDown, Plus } from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import BggExpansionsImporter from '@/components/BggExpansionsImporter.vue';
import DeleteExpansionDialog from '@/components/games/DeleteExpansionDialog.vue';
import GameExpansionCard from '@/components/games/GameExpansionCard.vue';
import GameExpansionEditForm from '@/components/games/GameExpansionEditForm.vue';
import GameExpansionManualForm from '@/components/games/GameExpansionManualForm.vue';
import type { GameExpansion } from '@/types/games';

const props = defineProps<{
    gameId: number;
    bggId: number | null;
    expansions: GameExpansion[];
    readOnly: boolean;
    canDelete: boolean;
}>();

const editingId = ref<number | null>(null);

// Las formas de añadir expansiones quedan plegadas: se usan de vez en cuando.
const addOpen = ref(false);

// Al cerrar la edición, el foco vuelve al botón «Editar» de esa expansión.
const closeEdit = async () => {
    const id = editingId.value;
    editingId.value = null;
    await nextTick();
    document
        .querySelector<HTMLElement>(`[data-expansion-edit="${id}"]`)
        ?.focus();
};

const brokenCovers = ref<Record<number, string | null>>({});

const expansionToDelete = ref<GameExpansion | null>(null);
const deleteExpansionDialogOpen = ref(false);
const deletingExpansion = ref(false);

const askDelete = (expansion: GameExpansion) => {
    if (deletingExpansion.value) return;

    expansionToDelete.value = expansion;
    deleteExpansionDialogOpen.value = true;
};

const confirmDeleteExpansion = () => {
    if (!expansionToDelete.value || deletingExpansion.value) {
        return;
    }

    router.delete(
        `/games/${props.gameId}/expansions/${expansionToDelete.value.id}`,
        {
            preserveScroll: true,

            onStart: () => {
                deletingExpansion.value = true;
            },

            onSuccess: () => {
                deleteExpansionDialogOpen.value = false;
                expansionToDelete.value = null;
            },

            onFinish: () => {
                deletingExpansion.value = false;
            },
        },
    );
};
</script>

<template>
    <section class="mt-6 sm:mt-12">
        <div>
            <p
                class="text-xs font-semibold text-violet-700 sm:text-base dark:text-violet-300"
            >
                EXPANSIONES
            </p>

            <h2 class="mt-1 text-xl font-bold sm:text-2xl">
                <BuildingComplexPlus
                    class="mr-1 inline-block size-6 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                    :stroke-width="2"
                    aria-hidden="true"
                />
                Expansiones del juego
            </h2>

            <p class="mt-1 text-sm text-zinc-500 sm:mt-2 dark:text-zinc-400">
                En las votaciones solo aparece el juego base.
            </p>
        </div>

        <p
            v-if="readOnly"
            class="mt-3 text-sm text-zinc-600 dark:text-zinc-300"
        >
            Otra cuenta utiliza esta ficha. Puedes consultar sus expansiones,
            pero no modificarlas.
        </p>

        <!-- LISTADO -->

        <div
            v-if="expansions.length"
            class="mt-3 grid gap-3 sm:mt-6 sm:gap-4 md:grid-cols-2"
        >
            <article
                v-for="expansion in expansions"
                :key="expansion.id"
                class="premium-card overflow-hidden rounded-2xl"
            >
                <GameExpansionCard
                    v-if="readOnly || editingId !== expansion.id"
                    :expansion="expansion"
                    :cover-broken="
                        brokenCovers[expansion.id] === expansion.image_url
                    "
                    :can-edit="!readOnly"
                    :can-delete="canDelete"
                    @edit="editingId = expansion.id"
                    @delete="askDelete(expansion)"
                    @cover-error="
                        brokenCovers[expansion.id] = expansion.image_url
                    "
                />

                <GameExpansionEditForm
                    v-else
                    :game-id="gameId"
                    :expansion="expansion"
                    @close="closeEdit"
                />
            </article>
        </div>

        <div
            v-else
            class="premium-panel premium-metadata mt-3 rounded-2xl border-dashed p-3 text-center text-sm sm:mt-6 sm:p-6"
        >
            Este juego todavía no tiene expansiones registradas.
        </div>

        <!-- ============================================== -->
        <!-- AÑADIR EXPANSIÓN                              -->
        <!-- ============================================== -->

        <!-- Primero lo que ya hay; después, las formas de añadir más. -->
        <template v-if="!readOnly">
            <button
                type="button"
                class="premium-outline mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold sm:mt-6 sm:w-auto"
                :aria-expanded="addOpen"
                aria-controls="game-add-expansions"
                @click="addOpen = !addOpen"
            >
                <Plus class="size-4 shrink-0" aria-hidden="true" />
                Añadir expansiones
                <ChevronDown
                    class="size-4 shrink-0 transition-transform motion-reduce:transition-none"
                    :class="addOpen ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </button>

            <div v-show="addOpen" id="game-add-expansions">
                <BggExpansionsImporter
                    class="mt-3"
                    :game-id="gameId"
                    :bgg-id="bggId"
                />

                <GameExpansionManualForm :game-id="gameId" />
            </div>
        </template>
    </section>

    <DeleteExpansionDialog
        v-if="canDelete"
        v-model:open="deleteExpansionDialogOpen"
        :expansion-name="expansionToDelete?.name"
        :deleting="deletingExpansion"
        @confirm="confirmDeleteExpansion"
    />
</template>
