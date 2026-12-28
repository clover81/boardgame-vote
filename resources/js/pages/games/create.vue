<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { ChevronDown, SlidersHorizontal } from '@lucide/vue';
import { gameDetailsSummary } from '@/lib/game-form-summary';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import GameCollectionsField from '@/components/GameCollectionsField.vue';
import GameFormDetails from '@/components/games/GameFormDetails.vue';
import GameFormLinks from '@/components/games/GameFormLinks.vue';
import GameFormPlayers from '@/components/games/GameFormPlayers.vue';
import BggSearchResults from '@/components/games/BggSearchResults.vue';
import BggSelectedGame from '@/components/games/BggSelectedGame.vue';
import BggLoadNotices from '@/components/games/BggLoadNotices.vue';
import BggImportByUrl from '@/components/games/BggImportByUrl.vue';
import BggExistingGame from '@/components/games/BggExistingGame.vue';
import BggDescription from '@/components/games/BggDescription.vue';
import BggExpansionsPicker from '@/components/games/BggExpansionsPicker.vue';
import { useBggExpansionLookup } from '@/composables/useBggExpansionLookup';
import { useBggSearch } from '@/composables/useBggSearch';
import { bggRange } from '@/lib/bgg-ranges';
import type {
    BggExpansion,
    BggGameDetail,
    BggSearchResult,
    ExistingBggGame,
} from '@/types/games';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';

interface Collection {
    id: number;
    name: string;
    is_default: boolean;
}

interface ExistingGame {
    id: number;
    name: string;
}

interface BggImportedGame {
    bgg_id: number;
    name: string;
    image_url: string | null;
    min_players: number | null;
    max_players: number | null;
    min_playtime: number | null;
    max_playtime: number | null;
    complexity: number | null;
    description: string;
    bgg_url: string;
    expansions: BggExpansion[];
}

const page = usePage();
const backToGames = computed(() => {
    const back = new URLSearchParams(page.url.split('?')[1]).get('back');

    return back?.startsWith('/games?') ? back : '/games';
});

const gameListReturnQuery = computed(() =>
    backToGames.value === '/games'
        ? ''
        : `?back=${encodeURIComponent(backToGames.value)}`,
);

const bggUrl = ref('');
const importingBgg = ref(false);
const bggImportError = ref('');
const bggDescription = ref('');

const existingImportedBggGame = ref<ExistingBggGame | null>(null);

const existingGameForm = useForm({
    collection_ids: [] as number[],
});

const props = defineProps<{
    collections: Collection[];
    default_collection_ids: number[];
    discovery_bgg_id?: number | null;
}>();

// Sin colecciones: al guardar se crea «Mi colección», como avisa el formulario.
const firstCollection = computed(() => props.collections.length === 0);

const availableCollectionsForExisting = computed(() => {
    const existingGame = existingImportedBggGame.value;

    if (!existingGame) {
        return [];
    }

    return props.collections.filter(
        (collection) => !existingGame.collection_ids.includes(collection.id),
    );
});

const form = useForm({
    name: '',

    image_url: '',

    min_players: 1 as number | null,
    max_players: 4 as number | null,

    min_playtime: null as number | null,
    max_playtime: null as number | null,

    complexity: null as number | null,

    game_modes: [] as string[],

    short_description: '',
    additional_information: '',

    bgg_url: '',
    youtube_url: '',

    ideal_player_counts: [] as number[],

    collection_ids: [...props.default_collection_ids] as number[],

    bgg_id: null as number | null,

    bgg_expansion_ids: [] as number[],
});

// Campos que viven en «Más detalles»: si alguno falla, la sección se abre.
const detailFields = [
    'min_players',
    'max_players',
    'ideal_player_counts',
    'min_playtime',
    'max_playtime',
    'complexity',
    'game_modes',
    'short_description',
    'additional_information',
    'image_url',
    'bgg_url',
    'youtube_url',
];
const detailsOpen = ref(false);
const detailsSection = ref<HTMLElement | null>(null);

// Un campo plegado que el navegador da por no válido (p. ej. un enlace mal
// escrito) bloquearía el envío sin avisar: se abre la sección y se señala.
const revealInvalidDetail = (event: Event) => {
    const field = event.target as HTMLInputElement;

    if (detailsOpen.value || !detailsSection.value?.contains(field)) return;

    detailsOpen.value = true;
    void nextTick(() => field.reportValidity());
};
const detailsSummary = computed(() => gameDetailsSummary(form));
watch(
    () => Object.keys(form.errors),
    (keys) => {
        if (
            keys.some((key) =>
                detailFields.some(
                    (field) => key === field || key.startsWith(`${field}.`),
                ),
            )
        ) {
            detailsOpen.value = true;
        }
    },
);

const fillBggPlayerRange = (
    game: Pick<BggGameDetail, 'min_players' | 'max_players'>,
) => {
    const { min, max } = bggRange(game.min_players, game.max_players, 255);

    form.min_players = min;
    form.max_players = max;
};

const fillBggPlaytime = (
    game: Pick<BggGameDetail, 'min_playtime' | 'max_playtime'>,
) => {
    const { min, max } = bggRange(game.min_playtime, game.max_playtime);

    form.min_playtime = min;
    form.max_playtime = max;
};

const {
    query: bggQuery,
    results: bggResults,
    searching: bggSearching,
    hasSearched: bggHasSearched,
    error: bggError,
    search: searchBgg,
} = useBggSearch({ isBusy: () => bggBusy.value });
const bggLoading = ref(false);
const bggBusy = computed(
    () =>
        bggSearching.value ||
        bggLoading.value ||
        importingBgg.value ||
        form.processing ||
        existingGameForm.processing,
);
const selectedBggId = ref<number | null>(null);
const selectedBggGame = ref<BggGameDetail | null>(null);
const existingBggGame = ref<
    (ExistingGame & { collection_ids: number[] }) | null
>(null);
const legacyBggGame = ref<ExistingGame | null>(null);

const collectionsForGame = computed(() => {
    const linked = existingBggGame.value?.collection_ids ?? [];
    return props.collections.filter(
        (collection) => !linked.includes(collection.id),
    );
});
const collectionsToAttach = computed(() =>
    form.collection_ids.filter((id) =>
        collectionsForGame.value.some((collection) => collection.id === id),
    ),
);
const alreadyInAllCollections = computed(
    () =>
        !!existingBggGame.value &&
        props.collections.length > 0 &&
        collectionsForGame.value.length === 0,
);

const {
    expansions: availableBggExpansions,
    loading: bggExpansionsLoading,
    error: bggExpansionsError,
    load: loadSelectedBggExpansions,
    reset: resetBggExpansionLookup,
} = useBggExpansionLookup({
    isBusy: () => bggBusy.value,
    selectedBggId: () => selectedBggGame.value?.bgg_id ?? null,
});

const loadBggGame = async (result: BggSearchResult) => {
    if (bggBusy.value || selectedBggGame.value?.bgg_id === result.bgg_id)
        return;

    selectedBggId.value = result.bgg_id;
    bggLoading.value = true;
    bggError.value = '';

    try {
        const response = await fetch(`/games/bgg/${result.bgg_id}`, {
            headers: {
                Accept: 'application/json',
            },
        });

        const data = await response.json();

        if (!response.ok) {
            bggError.value =
                data?.message ?? 'No se han podido cargar los datos del juego.';
            selectedBggId.value = selectedBggGame.value?.bgg_id ?? null;
            return;
        }

        const game = data.game as BggGameDetail;

        resetBggExpansionLookup();
        selectedBggGame.value = game;
        existingBggGame.value = data.existing_game ?? null;
        legacyBggGame.value = data.legacy_game ?? null;

        // Limpiamos los datos del importador anterior al cambiar de juego.
        existingImportedBggGame.value = null;
        form.bgg_expansion_ids = [];
        bggDescription.value = game.description;

        /*
         * Datos que sí confiamos a BGG.
         */
        form.bgg_id = game.bgg_id;
        form.name = game.name;
        form.image_url = game.image_url ?? '';

        fillBggPlayerRange(game);

        fillBggPlaytime(game);
        form.complexity = game.complexity;
        form.bgg_url = game.bgg_url;

        /*
         * Solo en juegos nuevos precargamos la recomendación BGG.
         * Para los existentes, el backend conserva sus ideales actuales.
         */
        if (data.existing_game || data.legacy_game) {
            form.ideal_player_counts = [];
        } else {
            form.ideal_player_counts = game.suggested_ideal_player_counts ?? [];
        }

        /*
         * NO tocamos:
         *
         * - game_modes
         * - short_description
         * - additional_information
         * - youtube_url
         * - collection_ids
         */
    } catch {
        bggError.value =
            'No se han podido cargar los datos desde BoardGameGeek.';
        selectedBggId.value = selectedBggGame.value?.bgg_id ?? null;
    } finally {
        bggLoading.value = false;
    }
};

const importFromBgg = async () => {
    if (bggBusy.value) return;

    if (!bggUrl.value.trim()) {
        bggImportError.value = 'Introduce una URL de BoardGameGeek.';
        return;
    }

    importingBgg.value = true;
    bggImportError.value = '';

    try {
        const response = await fetch(
            `/games/import/bgg?url=${encodeURIComponent(bggUrl.value)}`,
            {
                headers: {
                    Accept: 'application/json',
                },
            },
        );

        const data = await response.json();

        if (!response.ok) {
            bggImportError.value =
                data?.errors?.url?.[0] ?? 'No se ha podido importar el juego.';
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | YA EXISTE
        |--------------------------------------------------------------------------
        */

        if (data.existing_game) {
            const existingGame: ExistingBggGame = data.existing_game;
            existingImportedBggGame.value = existingGame;

            existingGameForm.clearErrors();
            existingGameForm.collection_ids =
                props.default_collection_ids.filter(
                    (id) => !existingGame.collection_ids.includes(id),
                );
            existingGameForm.defaults();

            // El borrador anterior queda oculto hasta que se recupere.
            return;
        }

        existingImportedBggGame.value = null;
        resetBggExpansionLookup();
        form.bgg_expansion_ids = [];
        existingBggGame.value = null;
        legacyBggGame.value = null;
        selectedBggId.value = null;
        selectedBggGame.value = null;

        const game = data.game as BggImportedGame;

        if (form.bgg_id !== null && form.bgg_id !== game.bgg_id) {
            form.ideal_player_counts = [];
        }
        form.bgg_id = game.bgg_id;

        availableBggExpansions.value = game.expansions ?? [];

        /*
        |--------------------------------------------------------------------------
        | Rellenar formulario
        |--------------------------------------------------------------------------
        */

        form.name = game.name;
        form.image_url = game.image_url ?? '';
        fillBggPlayerRange(game);
        fillBggPlaytime(game);
        form.complexity = game.complexity;
        form.bgg_url = game.bgg_url;

        /*
         * No tocamos game_modes, youtube_url ni
         * additional_information porque BGG no nos da una equivalencia
         * segura para nuestra lógica interna.
         */
        bggDescription.value = game.description;
    } catch {
        bggImportError.value =
            'Se ha producido un error al conectar con BoardGameGeek.';
    } finally {
        importingBgg.value = false;
    }
};

onMounted(() => {
    if (props.discovery_bgg_id) {
        bggUrl.value = String(props.discovery_bgg_id);
        void importFromBgg();
    }
});

const existingGamePanel = ref<InstanceType<typeof BggExistingGame> | null>(
    null,
);

// Al volver, el foco pasa al campo de URL desde el que se importó.
const closeExistingImportedGame = async () => {
    existingImportedBggGame.value = null;
    await nextTick();
    document.getElementById('bgg-import-url')?.focus();
};

const addExistingToCollections = () => {
    if (
        !existingImportedBggGame.value ||
        bggBusy.value ||
        existingGameForm.processing ||
        (!existingGameForm.collection_ids.length && !firstCollection.value)
    ) {
        return;
    }

    existingGameForm.clearErrors();
    existingGameForm.transform((data) => ({
        ...data,
        first_collection: firstCollection.value,
    }));
    existingGameForm.post(
        `/games/${existingImportedBggGame.value.id}/collections/attach${gameListReturnQuery.value}`,
        {
            preserveScroll: 'errors',
            onError: async () => {
                await nextTick();
                existingGamePanel.value?.focusError({ preventScroll: true });
            },
            onNetworkError: () => {
                existingGameForm.setError(
                    'collection_ids',
                    'No se ha podido confirmar si se añadió el juego. Comprueba tu conexión y revisa las colecciones antes de reintentar.',
                );
                void nextTick(() => existingGamePanel.value?.focusError());
                return false;
            },
        },
    );
};

const playerNumbers = computed(() => {
    const limit = Math.min(
        20,
        Math.max(8, Number(form.max_players) || 0, ...form.ideal_player_counts),
    );

    return Array.from({ length: limit }, (_, index) => index + 1);
});

const invalidIdealPlayers = computed(() => {
    const min = Number(form.min_players);
    const max = Number(form.max_players);

    const validRange =
        Number.isInteger(min) &&
        Number.isInteger(max) &&
        min >= 1 &&
        max >= min;

    return form.ideal_player_counts.filter(
        (number) =>
            !Number.isInteger(number) ||
            number < 1 ||
            number > 20 ||
            (validRange && (number < min || number > max)),
    );
});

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
const gameForm = ref<HTMLFormElement | null>(null);

const goToGameForm = () => {
    const target = gameForm.value;
    if (!target) return;

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    target.scrollIntoView({
        behavior: reduceMotion ? 'auto' : 'smooth',
        block: 'start',
    });

    target.focus({ preventScroll: true });
};

const submit = () => {
    if (existingImportedBggGame.value) return;
    if (bggBusy.value || form.processing || existingGameForm.processing) return;

    saveConnectionError.value = '';

    // Los juegos existentes solo se asocian a nuestras colecciones.
    const existingGame = existingBggGame.value;
    if (
        existingGame &&
        !collectionsToAttach.value.length &&
        !firstCollection.value
    )
        return;

    const url = existingGame
        ? `/games/${existingGame.id}/collections/attach${gameListReturnQuery.value}`
        : `/games?back=${encodeURIComponent(backToGames.value)}`;

    form.transform((data) => ({
        ...data,
        ...(existingGame ? { collection_ids: collectionsToAttach.value } : {}),
        first_collection: firstCollection.value,
    })).post(url, {
        preserveScroll: 'errors',
        onError: async () => {
            await nextTick();
            saveError.value?.focus();
        },
        onNetworkError: handleSaveConnectionError,
    });
};

useUnsavedChanges(
    () =>
        form.isDirty ||
        (existingImportedBggGame.value !== null && existingGameForm.isDirty),
);
</script>

<template>
    <Head title="Añadir juego" />

    <div
        class="clover-premium game-form-premium mx-auto w-full max-w-5xl px-4 py-4 sm:px-6 sm:py-6 2xl:max-w-7xl"
    >
        <div class="mb-6">
            <Link
                data-back-link
                :href="backToGames"
                class="-my-3 inline-block py-3 text-sm font-medium text-brand-ink hover:underline dark:text-highlight-ink"
            >
                ← Volver a la colección
            </Link>

            <h1
                class="premium-heading mt-4 text-2xl font-black tracking-tight sm:text-3xl"
            >
                Añadir juego
            </h1>
        </div>

        <section class="premium-panel rounded-3xl p-4 sm:p-6">
            <div>
                <p
                    class="font-black tracking-wide text-brand-ink uppercase dark:text-highlight-ink"
                >
                    BOARDGAMEGEEK
                </p>

                <h2 class="mt-1 text-2xl font-black">Buscar juego</h2>

                <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                    Busca el juego y rellenaremos automáticamente sus datos
                    principales.
                </p>
            </div>

            <div class="mt-5 flex gap-2 sm:gap-3">
                <input
                    v-model="bggQuery"
                    type="search"
                    aria-label="Nombre del juego en BoardGameGeek"
                    placeholder="Ej. The White Castle"
                    class="premium-control min-h-11 min-w-0 flex-1 rounded-xl px-4 py-3"
                    @keydown.enter.prevent="searchBgg"
                />

                <button
                    type="button"
                    :disabled="bggBusy || bggQuery.trim().length < 2"
                    class="premium-primary min-h-11 shrink-0 rounded-xl px-4 py-3 font-bold disabled:cursor-not-allowed disabled:opacity-40 sm:px-5"
                    @click="searchBgg"
                >
                    {{ bggSearching ? 'Buscando...' : 'Buscar' }}
                </button>
            </div>

            <p
                v-if="bggError"
                class="mt-3 text-sm font-semibold text-red-700 dark:text-red-400"
            >
                {{ bggError }}
            </p>

            <BggSearchResults
                v-if="!bggSearching && bggResults.length"
                :results="bggResults"
                :selected-id="selectedBggId"
                :selected-game-id="selectedBggGame?.bgg_id ?? null"
                :busy="bggBusy"
                :loading="bggLoading"
                @use="loadBggGame"
            />

            <BggSelectedGame
                v-if="!existingImportedBggGame && selectedBggGame"
                :game="selectedBggGame"
                :can-load-expansions="
                    !existingBggGame && availableBggExpansions === null
                "
                :expansions-loading="bggExpansionsLoading"
                :expansions-error="bggExpansionsError"
                :expansions-count="availableBggExpansions?.length ?? null"
                :busy="bggBusy"
                :show-continue="!existingBggGame && !legacyBggGame"
                @load-expansions="loadSelectedBggExpansions"
                @continue="goToGameForm"
            />

            <div
                v-if="
                    bggHasSearched &&
                    !bggSearching &&
                    bggQuery.trim().length >= 2 &&
                    !bggResults.length &&
                    !bggError
                "
                class="mt-5 rounded-xl bg-zinc-100 p-5 text-center text-sm text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400"
            >
                No se han encontrado resultados.
            </div>
        </section>

        <BggLoadNotices
            v-if="!existingImportedBggGame"
            :loaded="
                !!form.bgg_id &&
                !existingBggGame &&
                !legacyBggGame &&
                !bggLoading
            "
            :show-continue="!selectedBggGame"
            :existing-name="existingBggGame?.name ?? null"
            :legacy-name="legacyBggGame?.name ?? null"
            @continue="goToGameForm"
        />

        <section class="premium-panel mt-5 rounded-3xl p-4 sm:p-6">
            <!-- ================================================== -->
            <!-- O PEGAR URL                                        -->
            <!-- ================================================== -->

            <BggImportByUrl
                v-model:url="bggUrl"
                :busy="bggBusy"
                :importing="importingBgg"
                :error="bggImportError"
                @import="importFromBgg"
            />

            <BggExistingGame
                v-if="existingImportedBggGame"
                ref="existingGamePanel"
                v-model:collection-ids="existingGameForm.collection_ids"
                :game="existingImportedBggGame"
                :available-collections="availableCollectionsForExisting"
                :first-collection="firstCollection"
                :game-href="`/games/${existingImportedBggGame.id}${gameListReturnQuery}`"
                :errors="Object.values(existingGameForm.errors)"
                :processing="existingGameForm.processing"
                :busy="bggBusy"
                @add="addExistingToCollections"
                @back="closeExistingImportedGame"
            />

            <BggDescription
                v-if="!existingImportedBggGame && bggDescription"
                :description="bggDescription"
            />

            <BggExpansionsPicker
                v-if="
                    !existingImportedBggGame && availableBggExpansions !== null
                "
                v-model:selected-ids="form.bgg_expansion_ids"
                :expansions="availableBggExpansions"
            />
        </section>

        <form
            v-if="!existingImportedBggGame"
            ref="gameForm"
            tabindex="-1"
            class="premium-panel mt-6 scroll-mt-4 space-y-6 rounded-2xl p-4 sm:p-6"
            @invalid.capture="revealInvalidDetail"
            @submit.prevent="submit"
        >
            <div
                v-if="!existingBggGame"
                :inert="form.processing"
                class="space-y-6"
            >
                <!-- Nombre -->

                <div>
                    <label
                        for="create-game-name"
                        class="mb-2 block font-semibold"
                    >
                        Nombre
                    </label>

                    <input
                        id="create-game-name"
                        v-model="form.name"
                        type="text"
                        class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                        placeholder="The White Castle"
                    />

                    <InputError :message="form.errors.name" />
                </div>

                <!-- Casi siempre se rellena desde BoardGameGeek: los detalles
                     van plegados con su resumen y se abren solos si alguno
                     tiene un error. -->
                <div class="premium-divider border-t pt-4">
                    <button
                        type="button"
                        class="flex min-h-11 w-full items-center gap-3 rounded-xl text-left"
                        :aria-expanded="detailsOpen"
                        aria-controls="create-game-details"
                        @click="detailsOpen = !detailsOpen"
                    >
                        <SlidersHorizontal
                            class="size-5 shrink-0 text-brand-ink dark:text-highlight-ink"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block font-bold">Más detalles</span>
                            <span
                                class="premium-metadata block text-sm wrap-anywhere"
                            >
                                {{ detailsSummary }}
                            </span>
                        </span>
                        <ChevronDown
                            class="size-5 shrink-0 transition-transform motion-reduce:transition-none"
                            :class="detailsOpen ? 'rotate-180' : ''"
                            aria-hidden="true"
                        />
                    </button>
                </div>

                <div
                    v-show="detailsOpen"
                    id="create-game-details"
                    ref="detailsSection"
                    class="space-y-6"
                >
                    <GameFormPlayers
                        id-prefix="create-game"
                        v-model:min-players="form.min_players"
                        v-model:max-players="form.max_players"
                        v-model:ideal-player-counts="form.ideal_player_counts"
                        :from-bgg="Boolean(form.bgg_id)"
                        :player-numbers="playerNumbers"
                        :invalid-ideal-players="invalidIdealPlayers"
                        :errors="form.errors"
                        @remove-invalid-ideal-players="
                            removeInvalidIdealPlayers
                        "
                    />

                    <GameFormDetails
                        id-prefix="create-game"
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
                        id-prefix="create-game"
                        v-model:image-url="form.image_url"
                        v-model:bgg-url="form.bgg_url"
                        v-model:youtube-url="form.youtube_url"
                        :name="form.name"
                        :errors="form.errors"
                    />
                </div>
            </div>

            <div
                v-if="alreadyInAllCollections && existingBggGame"
                class="rounded-xl bg-emerald-50 p-4 text-sm dark:bg-emerald-950/30"
            >
                <p>Este juego ya está en todas tus colecciones.</p>
                <Link
                    :href="`/games/${existingBggGame.id}${gameListReturnQuery}`"
                    class="mt-2 inline-flex min-h-11 items-center font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    Ver ficha del juego →
                </Link>
            </div>
            <GameCollectionsField
                :inert="form.processing"
                v-else
                v-model="form.collection_ids"
                :collections="collectionsForGame"
                :first-collection="firstCollection"
                :error="form.errors.collection_ids"
            />

            <div
                v-if="form.hasErrors || saveConnectionError"
                ref="saveError"
                tabindex="-1"
            >
                <AlertError
                    :title="
                        saveConnectionError
                            ? 'No se ha podido confirmar el guardado'
                            : 'No se ha podido añadir el juego'
                    "
                    :errors="[
                        ...Object.values(form.errors),
                        ...(saveConnectionError ? [saveConnectionError] : []),
                    ]"
                />
            </div>

            <p role="status" class="sr-only">
                {{ form.processing ? 'Guardando el juego…' : '' }}
            </p>

            <div
                v-if="!alreadyInAllCollections"
                class="sticky bottom-[calc(var(--bottom-nav-offset,0px)+0.5rem)] z-20 -mx-1 rounded-3xl bg-background/90 p-1 backdrop-blur-md sm:static sm:mx-0 sm:bg-transparent sm:p-0 sm:backdrop-blur-none"
            >
                <button
                    type="submit"
                    :disabled="
                        bggBusy ||
                        (existingBggGame !== null &&
                            !collectionsToAttach.length &&
                            !firstCollection)
                    "
                    class="premium-primary min-h-12 w-full rounded-2xl px-6 py-3.5 font-black disabled:cursor-not-allowed disabled:opacity-50 sm:rounded-xl sm:py-3"
                >
                    {{
                        form.processing
                            ? 'Guardando...'
                            : existingBggGame
                              ? firstCollection
                                  ? 'Añadir a «Mi colección»'
                                  : 'Añadir a mis colecciones'
                              : 'Guardar juego'
                    }}
                </button>
            </div>
        </form>
    </div>
    <ScrollToTopProgress
        :remember-position="false"
        compact-on-mobile
        hide-on-mobile
        hide-near-bottom
        :hide-near-bottom-distance="96"
    />
</template>
