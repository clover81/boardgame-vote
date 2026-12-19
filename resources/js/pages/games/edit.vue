<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLink } from '@/lib/back-link';
import { computed, nextTick, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import GameCollectionsField from '@/components/GameCollectionsField.vue';
import GameEditBggLink from '@/components/games/GameEditBggLink.vue';
import GameEditCollections from '@/components/games/GameEditCollections.vue';
import GameEditDangerZone from '@/components/games/GameEditDangerZone.vue';
import GameEditDeleteDialog from '@/components/games/GameEditDeleteDialog.vue';
import GameEditExpansionCard from '@/components/games/GameEditExpansionCard.vue';
import GameEditExpansionDeleteDialog from '@/components/games/GameEditExpansionDeleteDialog.vue';
import GameEditHeader from '@/components/games/GameEditHeader.vue';
import GameFormDetails from '@/components/games/GameFormDetails.vue';
import GameFormLinks from '@/components/games/GameFormLinks.vue';
import GameFormPlayers from '@/components/games/GameFormPlayers.vue';
import BggExpansionsImporter from '@/components/BggExpansionsImporter.vue';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import {
    gameEditNavigation,
    gameExpansionNotice,
    gameIdealPlayerNumbers,
    invalidIdealPlayerCounts,
} from '@/lib/game-edit';
import { getPollReturnUrl } from '@/lib/poll-return';
import AppLayout from '@/layouts/AppLayout.vue';
import type {
    GameEditBggResult as BggSearchResult,
    GameEditCollection as Collection,
    GameEditExpansion as Expansion,
    GameEditGame as Game,
} from '@/types/game-edit';

const props = defineProps<{
    game: Game;
    return_player_id: number | null;
    collections: Collection[];
    game_collection_ids: number[];
    editVersion: string;
    linkedEditVersion: string | null;
    globalFieldsReadOnly: boolean;
    sharedGame: boolean;
}>();

const form = useForm({
    edit_version: props.editVersion,
    original_collection_ids: [...props.game_collection_ids],
    name: props.game.name,

    image_url: props.game.image_url ?? '',

    min_players: props.game.min_players,
    max_players: props.game.max_players,

    min_playtime: props.game.min_playtime,
    max_playtime: props.game.max_playtime,

    complexity: props.game.complexity ? Number(props.game.complexity) : null,

    game_modes: [
        ...(props.game.game_modes ??
            (props.game.game_mode ? [props.game.game_mode] : [])),
    ] as string[],

    short_description: props.game.short_description ?? '',
    additional_information: props.game.additional_information ?? '',

    bgg_url: props.game.bgg_url ?? '',
    youtube_url: props.game.youtube_url ?? '',

    ideal_player_counts: [...props.game.ideal_player_counts],

    collection_ids: [...props.game_collection_ids] as number[],
});

const brokenExpansionCovers = ref<Record<number, string | null>>({});
const bggQuery = ref(props.game.name);
const bggResults = ref<BggSearchResult[]>([]);
const bggSearching = ref(false);
const bggLinkingId = ref<number | null>(null);
const bggError = ref('');
const bggSearchCompleted = ref(false);

const searchBgg = async () => {
    const query = bggQuery.value.trim();

    if (!query || bggSearching.value || bggLinkingId.value !== null) {
        return;
    }

    bggSearching.value = true;
    bggError.value = '';
    bggResults.value = [];
    bggSearchCompleted.value = false;

    try {
        const params = new URLSearchParams({ q: query });
        const response = await fetch(
            `/games/${props.game.id}/bgg-link/search?${params.toString()}`,
            { headers: { Accept: 'application/json' } },
        );
        const data = await response.json();

        if (!response.ok) {
            bggError.value = data?.message ?? 'No se ha podido buscar en BGG';
            return;
        }

        bggResults.value = data.results ?? [];
        bggSearchCompleted.value = true;
    } catch {
        bggError.value = 'No se ha podido conectar con BGG.';
    } finally {
        bggSearching.value = false;
    }
};

const linkWithBgg = (result: BggSearchResult) => {
    if (
        bggLinkingId.value !== null ||
        form.processing ||
        deleting.value ||
        removingCollectionId.value !== null
    ) {
        return;
    }

    bggLinkingId.value = result.id;
    bggError.value = '';

    router.post(
        `/games/${props.game.id}/bgg-link/${result.id}`,
        { edit_version: form.edit_version },
        {
            preserveScroll: true,
            onSuccess: () => {
                bggResults.value = [];
                bggSearchCompleted.value = false;
                if (props.linkedEditVersion !== props.editVersion) {
                    bggError.value =
                        'Se ha vinculado el juego, pero la ficha ha cambiado. Recarga la página antes de guardar.';
                    return;
                }
                form.edit_version = props.linkedEditVersion;
                form.bgg_url = props.game.bgg_url ?? '';
                if (!form.image_url) {
                    form.image_url = props.game.image_url ?? '';
                }
                form.min_playtime ??= props.game.min_playtime;
                form.max_playtime ??= props.game.max_playtime;
                form.complexity ??=
                    props.game.complexity !== null
                        ? Number(props.game.complexity)
                        : null;
            },
            onError: (errors) => {
                bggError.value = String(
                    errors.bgg_link ?? 'No se ha podido vincular el juego.',
                );
            },
            onFinish: () => {
                bggLinkingId.value = null;
            },
        },
    );
};

const editingExpansionId = ref<number | null>(null);
const expansionConnectionError = ref('');
const expansionForm = useForm({
    name: '',
    image_url: '',
    bgg_url: '',
    youtube_url: '',
    notes: '',
    is_active: true,
});

const editExpansion = (expansion: Expansion) => {
    expansionConnectionError.value = '';
    editingExpansionId.value = expansion.id;
    expansionForm.clearErrors();
    expansionForm.name = expansion.name;
    expansionForm.image_url = expansion.image_url ?? '';
    expansionForm.bgg_url = expansion.bgg_url ?? '';
    expansionForm.youtube_url = expansion.youtube_url ?? '';
    expansionForm.notes = expansion.notes ?? '';
    expansionForm.is_active = expansion.is_active;
    expansionForm.defaults();
};

const cancelExpansionEdit = () => {
    editingExpansionId.value = null;
    expansionForm.reset();
    expansionForm.clearErrors();
};

const saveExpansion = (expansion: Expansion) => {
    if (expansionForm.processing) return;

    expansionConnectionError.value = '';
    expansionForm.clearErrors();
    expansionForm.patch(`/games/${props.game.id}/expansions/${expansion.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            editingExpansionId.value = null;
        },
        onNetworkError: () => {
            expansionConnectionError.value =
                'No se ha podido confirmar si se guardó la expansión. Comprueba tu conexión antes de reintentar.';
            return false;
        },
    });
};

const expansionToDelete = ref<Expansion | null>(null);
const expansionDeleteDialogOpen = ref(false);
const deletingExpansion = ref(false);

const deleteExpansion = (expansion: Expansion) => {
    if (deletingExpansion.value) return;

    expansionToDelete.value = expansion;
    expansionDeleteDialogOpen.value = true;
};

const expansionsHeading = ref<HTMLHeadingElement | null>(null);
let expansionDeleted = false;

// Su botón «Eliminar» desaparece con la expansión borrada.
const restoreExpansionDeleteFocus = (event: Event) => {
    if (!expansionDeleted) return;

    event.preventDefault();
    expansionDeleted = false;
    expansionsHeading.value?.focus({ preventScroll: true });
};

const confirmDeleteExpansion = () => {
    if (!expansionToDelete.value || deletingExpansion.value) {
        return;
    }

    router.delete(
        `/games/${props.game.id}/expansions/${expansionToDelete.value.id}`,
        {
            preserveScroll: true,
            onStart: () => {
                deletingExpansion.value = true;
            },
            onSuccess: () => {
                expansionDeleted = true;
                expansionDeleteDialogOpen.value = false;
                expansionToDelete.value = null;
            },
            onFinish: () => {
                deletingExpansion.value = false;
            },
        },
    );
};

const playerNumbers = computed(() =>
    gameIdealPlayerNumbers(form.max_players, form.ideal_player_counts),
);

const invalidIdealPlayers = computed(() =>
    invalidIdealPlayerCounts(
        form.min_players,
        form.max_players,
        form.ideal_player_counts,
    ),
);

const removeInvalidIdealPlayers = () => {
    form.ideal_player_counts = form.ideal_player_counts.filter(
        (number) => !invalidIdealPlayers.value.includes(number),
    );
};

const saveError = ref<HTMLDivElement | null>(null);
const saveConnectionError = ref('');

const handleSaveConnectionError = () => {
    saveConnectionError.value =
        'Comprueba tu conexión. Antes de volver a intentarlo, verifica si los cambios se han guardado.';

    void nextTick(() => saveError.value?.focus());
    return false;
};

const submit = () => {
    if (
        form.processing ||
        deleting.value ||
        removingCollectionId.value !== null ||
        bggLinkingId.value !== null
    ) {
        return;
    }

    saveConnectionError.value = '';

    form.put(updateUrl.value, {
        preserveScroll: true,
        onError: async () => {
            await nextTick();
            saveError.value?.focus();
        },
        onNetworkError: handleSaveConnectionError,
    });
};

const page = usePage();
const navigation = computed(() =>
    gameEditNavigation(
        page.url,
        props.game.id,
        getPollReturnUrl(page.url),
        props.return_player_id,
    ),
);
const gameListReturnQuery = computed(() => navigation.value.listReturnQuery);
const gameBackLink = computed(() => backLink(navigation.value.backHref));
const updateUrl = computed(() => navigation.value.updateUrl);

const deleting = ref(false);
const removingCollectionId = ref<number | null>(null);
const currentCollections = computed(() =>
    props.collections.filter((collection) =>
        props.game_collection_ids.includes(collection.id),
    ),
);

const affectedCollections = computed(() =>
    currentCollections.value.filter(
        (collection) =>
            collection.game_expansions_count > 0 &&
            !form.collection_ids.includes(collection.id),
    ),
);

const detachCollection = (collection: Collection) => {
    if (
        deleting.value ||
        form.processing ||
        removingCollectionId.value !== null ||
        bggLinkingId.value !== null
    ) {
        return;
    }

    removingCollectionId.value = collection.id;
    router.delete(
        `/games/${props.game.id}/collections/${collection.id}${gameListReturnQuery.value}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                form.collection_ids = form.collection_ids.filter(
                    (id) => id !== collection.id,
                );
                form.original_collection_ids =
                    form.original_collection_ids.filter(
                        (id) => id !== collection.id,
                    );
                form.defaults('collection_ids', [...props.game_collection_ids]);
                form.defaults('original_collection_ids', [
                    ...form.original_collection_ids,
                ]);
            },
            onFinish: () => {
                removingCollectionId.value = null;
            },
        },
    );
};

const deleteError = computed(() => {
    const errors = page.props.errors as Record<string, string>;

    return errors.game ?? null;
});

const deleteDialogOpen = ref(false);

const deleteGame = () => {
    if (
        deleting.value ||
        form.processing ||
        removingCollectionId.value !== null ||
        bggLinkingId.value !== null
    ) {
        return;
    }

    deleteDialogOpen.value = true;
};

const confirmDeleteGame = () => {
    if (
        deleting.value ||
        form.processing ||
        removingCollectionId.value !== null ||
        bggLinkingId.value !== null
    ) {
        return;
    }

    router.delete(`/games/${props.game.id}${gameListReturnQuery.value}`, {
        preserveScroll: true,
        onStart: () => {
            deleting.value = true;
            deleteDialogOpen.value = false;
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
};

useUnsavedChanges(
    () =>
        form.isDirty ||
        (editingExpansionId.value !== null && expansionForm.isDirty),
);
</script>

<template>
    <Head :title="`Editar ${game.name}`" />

    <AppLayout>
        <div
            class="clover-premium game-form-premium mx-auto w-full max-w-5xl px-4 py-4 sm:px-6 sm:py-6 2xl:max-w-7xl"
        >
            <GameEditHeader
                :back-link="gameBackLink"
                :game-name="game.name"
                :read-only="globalFieldsReadOnly"
            />

            <GameEditBggLink
                v-model:query="bggQuery"
                :bgg-id="game.bgg_id"
                :bgg-url="game.bgg_url"
                :read-only="globalFieldsReadOnly"
                :results="bggResults"
                :searching="bggSearching"
                :linking-id="bggLinkingId"
                :error="bggError"
                :search-completed="bggSearchCompleted"
                :busy="
                    form.processing || deleting || removingCollectionId !== null
                "
                @search="searchBgg"
                @link="linkWithBgg"
            />

            <form
                class="premium-panel space-y-6 rounded-2xl p-4 sm:p-6"
                @submit.prevent="submit"
            >
                <fieldset
                    :inert="form.processing"
                    :disabled="globalFieldsReadOnly"
                    class="min-w-0 space-y-6 disabled:opacity-60"
                >
                    <div>
                        <label
                            for="edit-game-name"
                            class="mb-2 block font-semibold"
                        >
                            Nombre
                        </label>

                        <input
                            id="edit-game-name"
                            v-model="form.name"
                            type="text"
                            class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                        />

                        <InputError :message="form.errors.name" />
                    </div>

                    <GameFormPlayers
                        id-prefix="edit-game"
                        v-model:min-players="form.min_players"
                        v-model:max-players="form.max_players"
                        v-model:ideal-player-counts="form.ideal_player_counts"
                        :from-bgg="false"
                        :player-numbers="playerNumbers"
                        :invalid-ideal-players="invalidIdealPlayers"
                        :errors="form.errors"
                        @remove-invalid-ideal-players="
                            removeInvalidIdealPlayers
                        "
                    />

                    <GameFormDetails
                        id-prefix="edit-game"
                        v-model:min-playtime="form.min_playtime"
                        v-model:max-playtime="form.max_playtime"
                        v-model:complexity="form.complexity"
                        v-model:game-modes="form.game_modes"
                        v-model:short-description="form.short_description"
                        v-model:additional-information="
                            form.additional_information
                        "
                        :errors="form.errors"
                    />

                    <GameFormLinks
                        id-prefix="edit-game"
                        v-model:image-url="form.image_url"
                        v-model:bgg-url="form.bgg_url"
                        v-model:youtube-url="form.youtube_url"
                        :name="form.name"
                        :errors="form.errors"
                    />
                </fieldset>

                <GameCollectionsField
                    :inert="form.processing"
                    v-model="form.collection_ids"
                    :collections="collections"
                    :error="form.errors.collection_ids"
                />

                <div aria-live="polite">
                    <p
                        v-for="collection in affectedCollections"
                        :key="collection.id"
                        class="mt-2 text-sm text-amber-800 dark:text-amber-300"
                    >
                        <strong>{{ collection.name }}</strong>
                        ·
                        {{
                            gameExpansionNotice(
                                collection.game_expansions_count,
                            )
                        }}
                    </p>
                </div>

                <div
                    v-if="form.hasErrors || saveConnectionError"
                    ref="saveError"
                    tabindex="-1"
                >
                    <AlertError
                        :title="
                            saveConnectionError
                                ? 'No se ha podido confirmar el guardado'
                                : 'No se han podido guardar los cambios'
                        "
                        :errors="[
                            ...Object.values(form.errors),
                            ...(saveConnectionError
                                ? [saveConnectionError]
                                : []),
                        ]"
                    />
                </div>

                <p role="status" class="sr-only">
                    {{ form.processing ? 'Guardando los cambios…' : '' }}
                </p>

                <div
                    class="sticky bottom-[calc(var(--bottom-nav-offset,0px)+0.5rem)] z-20 -mx-1 rounded-3xl bg-background/90 p-1 backdrop-blur-md sm:static sm:mx-0 sm:bg-transparent sm:p-0 sm:backdrop-blur-none"
                >
                    <button
                        type="submit"
                        :disabled="
                            form.processing ||
                            deleting ||
                            removingCollectionId !== null ||
                            bggLinkingId !== null
                        "
                        class="premium-primary min-h-12 w-full rounded-2xl px-6 py-3.5 font-black disabled:cursor-not-allowed disabled:opacity-50 sm:rounded-xl sm:py-3"
                    >
                        {{
                            form.processing
                                ? 'Guardando...'
                                : globalFieldsReadOnly
                                  ? 'Guardar colecciones'
                                  : 'Guardar cambios'
                        }}
                    </button>
                </div>
            </form>

            <BggExpansionsImporter
                v-if="!globalFieldsReadOnly"
                class="mt-10"
                :game-id="game.id"
                :bgg-id="game.bgg_id"
                :disabled="bggLinkingId !== null"
            />

            <section class="premium-panel mt-8 rounded-2xl p-4 sm:p-6">
                <div>
                    <p
                        class="text-xs font-black tracking-wide text-brand-ink uppercase dark:text-highlight-ink"
                    >
                        MI JUEGO
                    </p>

                    <h2
                        ref="expansionsHeading"
                        tabindex="-1"
                        class="mt-1 text-xl font-black"
                    >
                        Expansiones guardadas
                    </h2>

                    <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                        Expansiones disponibles para votaciones y partidas.
                    </p>
                </div>

                <div
                    v-if="!game.expansions.length"
                    class="mt-5 rounded-xl border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                >
                    Este juego todavía no tiene expansiones guardadas.
                </div>

                <div v-else class="mt-6 space-y-4">
                    <GameEditExpansionCard
                        v-for="expansion in game.expansions"
                        :key="expansion.id"
                        v-model:name="expansionForm.name"
                        v-model:image-url="expansionForm.image_url"
                        v-model:bgg-url="expansionForm.bgg_url"
                        v-model:youtube-url="expansionForm.youtube_url"
                        v-model:notes="expansionForm.notes"
                        v-model:is-active="expansionForm.is_active"
                        :expansion="expansion"
                        :editing="editingExpansionId === expansion.id"
                        :read-only="globalFieldsReadOnly"
                        :shared-game="sharedGame"
                        :processing="expansionForm.processing"
                        :errors="expansionForm.errors"
                        :connection-error="expansionConnectionError"
                        :cover-broken="
                            !!expansion.image_url &&
                            brokenExpansionCovers[expansion.id] ===
                                expansion.image_url
                        "
                        @edit="editExpansion(expansion)"
                        @cancel="cancelExpansionEdit"
                        @save="saveExpansion(expansion)"
                        @delete="deleteExpansion(expansion)"
                        @cover-error="
                            brokenExpansionCovers[expansion.id] =
                                expansion.image_url
                        "
                    />
                </div>
            </section>

            <GameEditCollections
                :collections="currentCollections"
                :game-name="game.name"
                :disabled="
                    deleting ||
                    form.processing ||
                    removingCollectionId !== null ||
                    bggLinkingId !== null
                "
                :removing-id="removingCollectionId"
                @remove="detachCollection"
            />

            <hr class="my-10 border-zinc-200 dark:border-zinc-800" />

            <GameEditDangerZone
                v-if="!globalFieldsReadOnly"
                :error="deleteError"
                :disabled="
                    deleting ||
                    form.processing ||
                    removingCollectionId !== null ||
                    bggLinkingId !== null
                "
                :deleting="deleting"
                @delete="deleteGame"
            />
        </div>
        <GameEditDeleteDialog
            v-model:open="deleteDialogOpen"
            :game-name="game.name"
            :deleting="deleting"
            @confirm="confirmDeleteGame"
        />
        <GameEditExpansionDeleteDialog
            v-model:open="expansionDeleteDialogOpen"
            :expansion-name="expansionToDelete?.name"
            :deleting="deletingExpansion"
            @confirm="confirmDeleteExpansion"
            @close-auto-focus="restoreExpansionDeleteFocus"
        />
        <ScrollToTopProgress
            :remember-position="false"
            compact-on-mobile
            hide-on-mobile
        />
    </AppLayout>
</template>
