<script setup lang="ts">
import { BuildingComplexPlus } from '@lucide/vue';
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
    <section class="mt-8 sm:mt-12">
        <div>
            <p class="font-semibold text-violet-700 dark:text-violet-300">
                EXPANSIONES
            </p>

            <h2 class="mt-1 text-2xl font-bold">
                <BuildingComplexPlus
                    class="mr-1 inline-block size-6 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                    :stroke-width="2"
                    aria-hidden="true"
                />
                Expansiones del juego
            </h2>

            <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                Las expansiones pertenecen al juego base. En las votaciones
                seguirá apareciendo solamente el juego base.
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

        <div v-if="expansions.length" class="mt-6 grid gap-4 md:grid-cols-2">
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
            class="premium-panel premium-metadata mt-6 rounded-2xl border-dashed p-4 text-center text-sm sm:p-6"
        >
            Este juego todavía no tiene expansiones registradas.
        </div>

        <!-- ============================================== -->
        <!-- AÑADIR EXPANSIÓN                              -->
        <!-- ============================================== -->

        <!-- Primero lo que ya hay; después, las formas de añadir más. -->
        <BggExpansionsImporter
            v-if="!readOnly"
            class="mt-6"
            :game-id="gameId"
            :bgg-id="bggId"
        />

        <GameExpansionManualForm v-if="!readOnly" :game-id="gameId" />
    </section>

    <DeleteExpansionDialog
        v-if="canDelete"
        v-model:open="deleteExpansionDialogOpen"
        :expansion-name="expansionToDelete?.name"
        :deleting="deletingExpansion"
        @confirm="confirmDeleteExpansion"
    />
</template>
