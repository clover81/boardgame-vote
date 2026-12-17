<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { BuildingComplexPlus, Handshake, Swords } from '@lucide/vue';
import { Link as ChainIcon } from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import GameCollectionsField from '@/components/GameCollectionsField.vue';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface Collection {
    id: number;
    name: string;
    is_default: boolean;
}

interface BggSearchResult {
    bgg_id: number;
    name: string;
    year: number | null;
    image_url: string | null;
    thumbnail_url: string | null;
    bgg_url: string;
}

interface BggGameDetail {
    bgg_id: number;
    name: string;

    image_url: string | null;
    thumbnail_url: string | null;

    year_published: number | null;

    min_players: number | null;
    max_players: number | null;

    min_playtime: number | null;
    max_playtime: number | null;
    playing_time: number | null;

    complexity: number | null;

    suggested_ideal_player_counts: number[];

    description: string;

    bgg_url: string;
}

interface ExistingGame {
    id: number;
    name: string;
}

interface ExistingBggGame {
    id: number;
    name: string;
    image_url: string | null;
    bgg_id: number | null;
    collection_ids: number[];
    collections: {
        id: number;
        name: string;
    }[];
}

interface BggExpansion {
    bgg_id: number;
    name: string;
    bgg_url: string;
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
const availableBggExpansions = ref<BggExpansion[] | null>(null);
const bggExpansionsLoading = ref(false);
const bggExpansionsError = ref('');
let bggExpansionsRequest = 0;

const existingImportedBggGame = ref<ExistingBggGame | null>(null);

const existingGameForm = useForm({
    collection_ids: [] as number[],
});

const props = defineProps<{
    collections: Collection[];
    default_collection_ids: number[];
}>();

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

const fillBggPlayerRange = ({
    min_players,
    max_players,
}: Pick<BggGameDetail, 'min_players' | 'max_players'>) => {
    const min =
        typeof min_players === 'number' &&
        Number.isInteger(min_players) &&
        min_players > 0 &&
        min_players <= 255
            ? min_players
            : null;
    const max =
        typeof max_players === 'number' &&
        Number.isInteger(max_players) &&
        max_players > 0 &&
        max_players <= 255
            ? max_players
            : null;
    const reversed = min !== null && max !== null && min > max;

    form.min_players = reversed ? null : min;
    form.max_players = reversed ? null : max;
};

const fillBggPlaytime = ({
    min_playtime,
    max_playtime,
}: Pick<BggGameDetail, 'min_playtime' | 'max_playtime'>) => {
    const min =
        min_playtime !== null &&
        Number.isInteger(min_playtime) &&
        min_playtime > 0
            ? min_playtime
            : null;
    const max =
        max_playtime !== null &&
        Number.isInteger(max_playtime) &&
        max_playtime > 0
            ? max_playtime
            : null;
    const reversed = min !== null && max !== null && min > max;

    form.min_playtime = reversed ? null : min;
    form.max_playtime = reversed ? null : max;
};

const imagePreviewFailed = ref(false);
watch(
    () => form.image_url,
    () => {
        imagePreviewFailed.value = false;
    },
);

const bggQuery = ref('');
const bggResults = ref<BggSearchResult[]>([]);
const brokenBggImages = ref<number[]>([]);
const bggSearching = ref(false);
const bggHasSearched = ref(false);
const bggLoading = ref(false);
const bggBusy = computed(
    () =>
        bggSearching.value ||
        bggLoading.value ||
        importingBgg.value ||
        form.processing ||
        existingGameForm.processing,
);
const bggError = ref('');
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

const bggPlaytime = (game: BggGameDetail): string => {
    if (game.min_playtime !== null && game.max_playtime !== null) {
        if (game.min_playtime === game.max_playtime) {
            return `${game.min_playtime} min`;
        }

        return `${game.min_playtime}–${game.max_playtime} min`;
    }

    if (game.playing_time !== null) {
        return `${game.playing_time} min`;
    }

    return 'Sin dato';
};

const markBggImageBroken = (id: number) => {
    if (!brokenBggImages.value.includes(id)) {
        brokenBggImages.value.push(id);
    }
};

const loadSelectedBggExpansions = async () => {
    const selected = selectedBggGame.value;
    if (!selected || bggBusy.value || bggExpansionsLoading.value) return;

    const requestId = ++bggExpansionsRequest;
    bggExpansionsLoading.value = true;
    bggExpansionsError.value = '';

    try {
        const response = await fetch(
            `/games/import/bgg?url=${selected.bgg_id}`,
            { headers: { Accept: 'application/json' } },
        );
        const data = await response.json();

        if (
            requestId !== bggExpansionsRequest ||
            selectedBggGame.value?.bgg_id !== selected.bgg_id
        )
            return;

        if (!response.ok) {
            bggExpansionsError.value =
                data?.errors?.url?.[0] ??
                'No se han podido consultar las expansiones.';
            return;
        }

        availableBggExpansions.value = Array.isArray(data.game?.expansions)
            ? data.game.expansions
            : [];
    } catch {
        if (requestId === bggExpansionsRequest) {
            bggExpansionsError.value =
                'No se ha podido conectar con BoardGameGeek.';
        }
    } finally {
        if (requestId === bggExpansionsRequest) {
            bggExpansionsLoading.value = false;
        }
    }
};

const resetBggExpansionLookup = () => {
    bggExpansionsRequest++;
    bggExpansionsLoading.value = false;
    bggExpansionsError.value = '';
    availableBggExpansions.value = null;
};

const searchBgg = async () => {
    if (bggBusy.value) return;

    const query = bggQuery.value.trim();

    if (query.length < 2) {
        bggError.value = 'Escribe al menos 2 caracteres.';
        return;
    }

    bggSearching.value = true;
    bggHasSearched.value = false;
    bggError.value = '';
    bggResults.value = [];
    brokenBggImages.value = [];

    try {
        const response = await fetch(
            `/games/bgg/search?q=${encodeURIComponent(query)}`,
            {
                headers: {
                    Accept: 'application/json',
                },
            },
        );

        const data = await response.json();

        if (!response.ok) {
            bggError.value = data?.message ?? 'No se ha podido buscar en BGG.';
            return;
        }

        bggResults.value = data.results ?? [];
        bggHasSearched.value = true;
    } catch {
        bggError.value = 'No se ha podido conectar con BoardGameGeek.';
    } finally {
        bggSearching.value = false;
    }
};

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

const existingGameError = ref<HTMLDivElement | null>(null);

const addExistingToCollections = () => {
    if (
        !existingImportedBggGame.value ||
        bggBusy.value ||
        existingGameForm.processing ||
        !existingGameForm.collection_ids.length
    ) {
        return;
    }

    existingGameForm.clearErrors();
    existingGameForm.post(
        `/games/${existingImportedBggGame.value.id}/collections/attach${gameListReturnQuery.value}`,
        {
            preserveScroll: 'errors',
            onError: async () => {
                await nextTick();
                existingGameError.value?.focus({ preventScroll: true });
            },
            onNetworkError: () => {
                existingGameForm.setError(
                    'collection_ids',
                    'No se ha podido confirmar si se añadió el juego. Comprueba tu conexión y revisa las colecciones antes de reintentar.',
                );
                void nextTick(() => existingGameError.value?.focus());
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
    if (existingGame && !collectionsToAttach.value.length) return;

    const url = existingGame
        ? `/games/${existingGame.id}/collections/attach${gameListReturnQuery.value}`
        : `/games?back=${encodeURIComponent(backToGames.value)}`;

    form.transform((data) =>
        existingGame
            ? { ...data, collection_ids: collectionsToAttach.value }
            : data,
    ).post(url, {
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

    <AppLayout>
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

                <!-- RESULTADOS -->

                <div
                    v-if="!bggSearching && bggResults.length"
                    class="mt-6 grid gap-4 md:grid-cols-2"
                >
                    <article
                        v-for="result in bggResults"
                        :key="result.bgg_id"
                        class="flex min-w-0 gap-3 rounded-2xl border border-zinc-200 p-3 transition-colors sm:gap-4 sm:p-4 dark:border-zinc-800"
                        :class="
                            selectedBggId === result.bgg_id
                                ? 'border-brand bg-brand/5 dark:bg-brand/15'
                                : 'hover:border-brand'
                        "
                    >
                        <div
                            class="h-28 w-20 shrink-0 overflow-hidden rounded-xl bg-zinc-100 sm:h-32 sm:w-24 dark:bg-zinc-900"
                        >
                            <img
                                v-if="
                                    (result.thumbnail_url ||
                                        result.image_url) &&
                                    !brokenBggImages.includes(result.bgg_id)
                                "
                                :src="
                                    result.thumbnail_url ||
                                    result.image_url ||
                                    ''
                                "
                                :alt="`Portada de ${result.name}`"
                                loading="lazy"
                                decoding="async"
                                class="h-full w-full object-contain p-1"
                                @error="markBggImageBroken(result.bgg_id)"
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
                            <p
                                class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"
                            >
                                BGG #{{ result.bgg_id }}
                                <template v-if="result.year">
                                    · {{ result.year }}</template
                                >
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
                                    :disabled="
                                        bggBusy ||
                                        selectedBggGame?.bgg_id ===
                                            result.bgg_id
                                    "
                                    class="rounded-lg bg-highlight px-3 py-2 text-sm font-black text-black transition enabled:hover:opacity-80 disabled:opacity-60 sm:px-4"
                                    @click="loadBggGame(result)"
                                >
                                    {{
                                        bggLoading &&
                                        selectedBggId === result.bgg_id
                                            ? 'Cargando…'
                                            : selectedBggId === result.bgg_id &&
                                                selectedBggGame
                                              ? '✓ Seleccionado'
                                              : 'Usar este juego'
                                    }}
                                </button>
                            </div>
                        </div>
                    </article>
                </div>

                <section
                    v-if="!existingImportedBggGame && selectedBggGame"
                    class="mt-6 overflow-hidden rounded-2xl border border-zinc-200 bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900"
                >
                    <div class="grid gap-0 sm:grid-cols-[180px_1fr]">
                        <!-- PORTADA -->

                        <div
                            class="flex min-h-64 items-center justify-center bg-zinc-200 dark:bg-zinc-800"
                        >
                            <img
                                v-if="selectedBggGame.image_url"
                                :src="selectedBggGame.image_url"
                                :alt="selectedBggGame.name"
                                class="h-full max-h-72 w-full object-contain"
                            />

                            <span v-else class="text-4xl">
                                <PlayingCardsFanIcon
                                    class="mr-1 inline-block size-10 shrink-0 align-[-0.14em] text-brand-ink dark:text-highlight-ink"
                                    aria-hidden="true"
                                />
                            </span>
                        </div>

                        <!-- DATOS -->

                        <div class="p-5 sm:p-6">
                            <div
                                class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between"
                            >
                                <div>
                                    <p
                                        class="text-xs font-black tracking-wide text-brand-ink uppercase dark:text-highlight-ink"
                                    >
                                        Juego seleccionado
                                    </p>

                                    <h3 class="mt-1 text-2xl font-black">
                                        {{ selectedBggGame.name }}
                                    </h3>

                                    <p
                                        class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                                    >
                                        BGG #{{ selectedBggGame.bgg_id }}

                                        <template
                                            v-if="
                                                selectedBggGame.year_published
                                            "
                                        >
                                            ·
                                            {{ selectedBggGame.year_published }}
                                        </template>
                                    </p>
                                </div>

                                <span
                                    class="w-fit rounded-full bg-zinc-100 px-3 py-1 text-xs font-black text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                                >
                                    BGG
                                </span>
                            </div>

                            <!-- DATOS PRINCIPALES -->

                            <div
                                class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4"
                            >
                                <div
                                    class="rounded-xl bg-white p-3 dark:bg-zinc-950"
                                >
                                    <p
                                        class="text-xs text-zinc-500 dark:text-zinc-400"
                                    >
                                        Jugadores
                                    </p>

                                    <p class="mt-1 font-black">
                                        {{ selectedBggGame.min_players ?? '?' }}
                                        –
                                        {{ selectedBggGame.max_players ?? '?' }}
                                    </p>
                                </div>

                                <div
                                    class="rounded-xl bg-white p-3 dark:bg-zinc-950"
                                >
                                    <p
                                        class="text-xs text-zinc-500 dark:text-zinc-400"
                                    >
                                        Duración
                                    </p>

                                    <p class="mt-1 font-black">
                                        {{ bggPlaytime(selectedBggGame) }}
                                    </p>
                                </div>

                                <div
                                    class="rounded-xl bg-white p-3 dark:bg-zinc-950"
                                >
                                    <p
                                        class="text-xs text-zinc-500 dark:text-zinc-400"
                                    >
                                        Complejidad
                                    </p>

                                    <p class="mt-1 font-black">
                                        {{ selectedBggGame.complexity ?? '?' }}
                                        <span
                                            v-if="
                                                selectedBggGame.complexity !==
                                                null
                                            "
                                            class="font-normal text-zinc-400"
                                        >
                                            / 5
                                        </span>
                                    </p>
                                </div>

                                <div
                                    class="rounded-xl bg-white p-3 dark:bg-zinc-950"
                                >
                                    <p
                                        class="text-xs text-zinc-500 dark:text-zinc-400"
                                    >
                                        Ideal BGG
                                    </p>

                                    <div
                                        v-if="
                                            selectedBggGame
                                                .suggested_ideal_player_counts
                                                .length
                                        "
                                        class="mt-1 flex flex-wrap gap-1"
                                    >
                                        <span
                                            v-for="number in selectedBggGame.suggested_ideal_player_counts"
                                            :key="number"
                                            class="flex h-7 min-w-7 items-center justify-center rounded-full bg-highlight px-2 text-sm font-black text-black"
                                        >
                                            {{ number }}
                                        </span>
                                    </div>

                                    <p v-else class="mt-1 font-black">—</p>
                                </div>
                            </div>

                            <p
                                class="mt-5 text-sm text-zinc-500 dark:text-zinc-400"
                            >
                                Estos datos se han copiado al formulario. Puedes
                                modificarlos antes de guardar el juego.
                            </p>
                            <button
                                v-if="
                                    !existingBggGame &&
                                    availableBggExpansions === null
                                "
                                type="button"
                                :disabled="bggExpansionsLoading || bggBusy"
                                class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-brand px-4 py-2.5 text-sm font-bold text-brand-ink transition hover:bg-brand/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50 sm:mr-3 sm:w-auto dark:border-highlight/70 dark:bg-zinc-900 dark:text-highlight-ink dark:hover:bg-brand/20 dark:focus-visible:outline-highlight"
                                @click="loadSelectedBggExpansions"
                            >
                                {{
                                    bggExpansionsLoading
                                        ? 'Consultando expansiones...'
                                        : 'Consultar expansiones (opcional)'
                                }}
                            </button>

                            <p
                                v-if="bggExpansionsError"
                                role="alert"
                                class="mt-2 text-sm font-semibold text-red-600 dark:text-red-300"
                            >
                                {{ bggExpansionsError }}
                            </p>

                            <p
                                v-if="availableBggExpansions !== null"
                                class="mt-2 text-sm text-zinc-600 dark:text-zinc-300"
                            >
                                {{ availableBggExpansions.length }}
                                {{
                                    availableBggExpansions.length === 1
                                        ? 'expansión encontrada'
                                        : 'expansiones encontradas'
                                }}. Puedes revisarlas más abajo.
                            </p>

                            <button
                                v-if="!existingBggGame && !legacyBggGame"
                                type="button"
                                class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-5 py-2.5 text-sm font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:w-auto"
                                @click="goToGameForm"
                            >
                                Continuar: revisar y guardar ↓
                            </button>
                        </div>
                    </div>
                </section>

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

            <div
                v-if="
                    !existingImportedBggGame &&
                    form.bgg_id &&
                    !existingBggGame &&
                    !legacyBggGame &&
                    !bggLoading
                "
                class="mt-5 rounded-2xl border border-green-200 bg-green-50 p-4 dark:border-green-900 dark:bg-green-950/20"
            >
                <p class="font-black text-green-700 dark:text-green-300">
                    ✓ Datos cargados desde BoardGameGeek
                </p>

                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
                    Revisa ahora los datos y completa los campos propios de tu
                    colección.
                </p>

                <button
                    v-if="!selectedBggGame"
                    type="button"
                    class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-5 py-2.5 text-sm font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:w-auto"
                    @click="goToGameForm"
                >
                    Continuar: revisar y guardar ↓
                </button>
            </div>

            <div
                v-if="!existingImportedBggGame && existingBggGame"
                class="mt-5 rounded-2xl border border-orange-200 bg-orange-50 p-4 dark:border-orange-900 dark:bg-orange-950/20"
            >
                <p class="font-black text-orange-700 dark:text-orange-300">
                    Este juego ya está importado desde BGG
                </p>

                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
                    {{ existingBggGame.name }} ya existe. Puedes añadirlo a
                    otras colecciones conservando sus datos, su historial y las
                    asociaciones que ya tiene. Si puedes editar la ficha,
                    gestiona allí sus expansiones.
                </p>
            </div>

            <div
                v-if="!existingImportedBggGame && legacyBggGame"
                role="status"
                class="mt-5 rounded-2xl border border-orange-200 bg-orange-50 p-4 dark:border-orange-900 dark:bg-orange-950/20"
            >
                <p class="font-black text-orange-700 dark:text-orange-300">
                    ⚠ Ya tienes "{{ legacyBggGame.name }}" en tu colección.
                </p>

                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
                    Al guardar no se creará otro juego. Se vinculará tu juego
                    actual con BoardGameGeek, conservando tus datos manuales y
                    tu historial.
                </p>
            </div>

            <section class="premium-panel mt-5 rounded-3xl p-4 sm:p-6">
                <!-- ================================================== -->
                <!-- O PEGAR URL                                        -->
                <!-- ================================================== -->

                <div>
                    <p class="font-bold text-zinc-900 dark:text-zinc-100">
                        <ChainIcon
                            class="mr-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                            aria-hidden="true"
                        />
                        O pegar URL / ID
                    </p>

                    <div class="mt-3 flex gap-2 sm:gap-3">
                        <input
                            v-model="bggUrl"
                            type="text"
                            aria-label="URL o ID de BoardGameGeek"
                            class="premium-control min-h-11 min-w-0 flex-1 rounded-xl px-4 py-3"
                            placeholder="URL o ID de BGG"
                            @keyup.enter.prevent="importFromBgg"
                        />

                        <button
                            type="button"
                            :disabled="bggBusy"
                            class="premium-outline min-h-11 shrink-0 rounded-xl px-4 py-3 font-bold disabled:opacity-50 sm:px-5"
                            @click="importFromBgg"
                        >
                            {{ importingBgg ? 'Importando...' : 'Importar' }}
                        </button>
                    </div>

                    <p
                        v-if="bggImportError"
                        class="mt-3 text-sm font-semibold text-red-700 dark:text-red-400"
                    >
                        {{ bggImportError }}
                    </p>
                </div>

                <div
                    v-if="existingImportedBggGame"
                    class="mt-6 rounded-2xl border-2 border-[#FF6B00] bg-orange-50 p-6 dark:bg-orange-950/20"
                >
                    <div class="flex flex-col gap-5 sm:flex-row">
                        <!-- PORTADA -->

                        <div
                            class="h-32 w-28 shrink-0 overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-900"
                        >
                            <img
                                v-if="existingImportedBggGame.image_url"
                                :src="existingImportedBggGame.image_url"
                                :alt="existingImportedBggGame.name"
                                class="h-full w-full object-cover"
                            />

                            <div
                                v-else
                                class="flex h-full items-center justify-center text-3xl"
                            >
                                <PlayingCardsFanIcon
                                    class="mr-1 inline-block size-8 shrink-0 align-[-0.14em] text-brand-ink dark:text-highlight-ink"
                                    aria-hidden="true"
                                />
                            </div>
                        </div>

                        <div class="flex-1">
                            <p
                                class="font-black text-orange-700 dark:text-orange-400"
                            >
                                ✓ YA ESTÁ EN EL CATÁLOGO
                            </p>

                            <h3
                                class="mt-1 text-2xl font-black text-zinc-900 dark:text-zinc-100"
                            >
                                {{ existingImportedBggGame.name }}
                            </h3>

                            <p
                                class="mt-2 text-sm text-zinc-600 dark:text-zinc-300"
                            >
                                {{
                                    existingImportedBggGame.collection_ids
                                        .length
                                        ? 'Puedes añadir el juego a otras colecciones.'
                                        : 'Añádelo a una de tus colecciones para abrir su ficha.'
                                }}
                            </p>

                            <p
                                class="mt-2 text-sm text-zinc-600 dark:text-zinc-300"
                            >
                                Aquí solo se añade el juego. Si puedes editar su
                                ficha, gestiona allí sus expansiones.
                            </p>

                            <!-- YA ESTÁ -->

                            <div
                                v-if="
                                    existingImportedBggGame.collections.length
                                "
                                class="mt-4"
                            >
                                <p
                                    class="text-sm font-bold text-zinc-500 dark:text-zinc-400"
                                >
                                    Actualmente está en:
                                </p>

                                <div class="mt-2 flex flex-wrap gap-2">
                                    <span
                                        v-for="collection in existingImportedBggGame.collections"
                                        :key="collection.id"
                                        class="rounded-full bg-highlight px-3 py-1 text-sm font-bold text-black"
                                    >
                                        ✓
                                        {{ collection.name }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- AÑADIR A OTRAS -->

                    <div
                        v-if="availableCollectionsForExisting.length"
                        class="mt-6 border-t border-orange-200 pt-5 dark:border-orange-900"
                    >
                        <p class="font-bold text-zinc-900 dark:text-zinc-100">
                            Añadir a otras colecciones
                        </p>

                        <div
                            :inert="existingGameForm.processing"
                            class="mt-4 grid gap-3 sm:grid-cols-2"
                        >
                            <label
                                v-for="collection in availableCollectionsForExisting"
                                :key="collection.id"
                                class="cursor-pointer"
                            >
                                <input
                                    v-model="existingGameForm.collection_ids"
                                    type="checkbox"
                                    :value="collection.id"
                                    class="peer sr-only"
                                />

                                <div
                                    class="rounded-xl border border-zinc-200 bg-white p-4 font-semibold transition peer-checked:border-brand peer-checked:bg-brand/5 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand dark:border-zinc-800 dark:bg-zinc-900 dark:peer-checked:bg-brand/15"
                                >
                                    {{ collection.name }}
                                </div>
                            </label>
                        </div>

                        <div
                            v-if="existingGameForm.hasErrors"
                            ref="existingGameError"
                            tabindex="-1"
                            class="mt-3"
                        >
                            <AlertError
                                title="Revisa la incorporación del juego"
                                :errors="Object.values(existingGameForm.errors)"
                            />
                        </div>

                        <button
                            type="button"
                            :disabled="
                                bggBusy ||
                                existingGameForm.processing ||
                                existingGameForm.collection_ids.length === 0
                            "
                            class="mt-5 rounded-xl bg-brand px-5 py-3 font-bold text-white transition hover:opacity-90 disabled:opacity-40"
                            @click="addExistingToCollections"
                        >
                            {{
                                existingGameForm.processing
                                    ? 'Añadiendo...'
                                    : 'Añadir a colecciones'
                            }}
                        </button>
                    </div>

                    <!-- YA ESTÁ EN TODAS -->

                    <div
                        v-else
                        class="mt-6 rounded-xl bg-green-100 p-4 text-sm font-semibold text-green-800 dark:bg-green-950/30 dark:text-green-300"
                    >
                        ✓ Este juego ya está incluido en todas tus colecciones.
                    </div>

                    <button
                        type="button"
                        class="mt-5 block font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                        :disabled="bggBusy"
                        @click="existingImportedBggGame = null"
                    >
                        Volver al formulario anterior
                    </button>

                    <Link
                        v-if="existingImportedBggGame.collection_ids.length > 0"
                        :href="`/games/${existingImportedBggGame.id}${gameListReturnQuery}`"
                        class="mt-5 inline-block font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                    >
                        Ver ficha del juego →
                    </Link>
                </div>

                <div
                    v-if="!existingImportedBggGame && bggDescription"
                    class="mt-5 rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900"
                >
                    <p class="font-bold text-zinc-900 dark:text-zinc-100">
                        Descripción recibida de BGG
                    </p>

                    <p
                        class="mt-2 max-h-48 overflow-y-auto text-sm leading-6 whitespace-pre-line text-zinc-600 dark:text-zinc-300"
                    >
                        {{ bggDescription }}
                    </p>

                    <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                        La descripción de BGG puede estar en inglés. Tu
                        descripción corta en español sigue siendo editable
                        manualmente.
                    </p>
                </div>

                <!-- ================================================== -->
                <!-- EXPANSIONES BGG                                    -->
                <!-- ================================================== -->

                <div
                    v-if="
                        !existingImportedBggGame &&
                        availableBggExpansions?.length
                    "
                    class="mt-6"
                >
                    <div
                        class="border-t border-zinc-200 pt-5 dark:border-zinc-800"
                    >
                        <p class="font-bold text-zinc-900 dark:text-zinc-100">
                            <BuildingComplexPlus
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                :stroke-width="2"
                                aria-hidden="true"
                            />
                            Expansiones encontradas
                        </p>

                        <p
                            class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            Marca las expansiones que quieras incluir en la
                            ficha del juego. Esto no las marca como propias en
                            BGG.
                        </p>

                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            <label
                                v-for="expansion in availableBggExpansions"
                                :key="expansion.bgg_id"
                                class="cursor-pointer"
                            >
                                <input
                                    v-model="form.bgg_expansion_ids"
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
                                            form.bgg_expansion_ids.includes(
                                                expansion.bgg_id,
                                            )
                                                ? 'text-brand-ink dark:text-highlight-ink'
                                                : 'text-zinc-400'
                                        "
                                    >
                                        {{
                                            form.bgg_expansion_ids.includes(
                                                expansion.bgg_id,
                                            )
                                                ? '✓ Se añadirá'
                                                : 'No añadir'
                                        }}
                                    </p>
                                </div>
                            </label>
                        </div>

                        <p
                            class="mt-4 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            {{ form.bgg_expansion_ids.length }}

                            {{
                                form.bgg_expansion_ids.length === 1
                                    ? 'expansión seleccionada'
                                    : 'expansiones seleccionadas'
                            }}
                        </p>
                    </div>
                </div>

                <div
                    v-else-if="
                        !existingImportedBggGame &&
                        availableBggExpansions !== null
                    "
                    class="mt-5 rounded-xl bg-zinc-100 p-4 text-sm text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400"
                >
                    BGG no ha devuelto expansiones relacionadas con este juego.
                </div>
            </section>

            <form
                v-if="!existingImportedBggGame"
                ref="gameForm"
                tabindex="-1"
                class="premium-panel mt-6 scroll-mt-4 space-y-6 rounded-2xl p-4 sm:p-6"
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

                    <!-- Jugadores admitidos -->

                    <div>
                        <h2 class="mb-3 font-semibold">Jugadores admitidos</h2>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    for="create-game-min-players"
                                    class="mb-1 block text-sm"
                                >
                                    Mínimo
                                </label>

                                <input
                                    id="create-game-min-players"
                                    v-model.number="form.min_players"
                                    type="number"
                                    min="1"
                                    required
                                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                                />
                                <InputError
                                    :message="form.errors.min_players"
                                />
                            </div>

                            <div>
                                <label
                                    for="create-game-max-players"
                                    class="mb-1 block text-sm"
                                >
                                    Máximo
                                </label>

                                <input
                                    id="create-game-max-players"
                                    v-model.number="form.max_players"
                                    type="number"
                                    min="1"
                                    required
                                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                                />
                                <InputError
                                    :message="form.errors.max_players"
                                />
                            </div>
                        </div>
                    </div>

                    <p
                        v-if="
                            form.bgg_id &&
                            (form.min_players === null ||
                                form.max_players === null)
                        "
                        class="text-sm text-amber-700 dark:text-amber-300"
                    >
                        BGG no ha indicado un intervalo válido. Completa el
                        número de jugadores antes de guardar.
                    </p>

                    <!-- Jugadores ideales -->

                    <div>
                        <h2 class="font-semibold">Número ideal de jugadores</h2>

                        <p
                            class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            Puedes seleccionar varios.
                        </p>

                        <p
                            v-if="invalidIdealPlayers.length"
                            role="alert"
                            class="mt-2 text-sm font-semibold text-amber-700 dark:text-amber-300"
                        >
                            Revisa los números ideales
                            {{ invalidIdealPlayers.join(', ') }}. Deben ser
                            enteros entre 1 y 20 y estar dentro del rango de
                            jugadores del juego.
                        </p>

                        <button
                            v-if="invalidIdealPlayers.length"
                            type="button"
                            class="mt-2 text-sm font-semibold underline"
                            @click="removeInvalidIdealPlayers"
                        >
                            Quitar números ideales no válidos
                        </button>

                        <div class="mt-3 flex flex-wrap gap-2">
                            <label
                                v-for="number in playerNumbers"
                                :key="number"
                                class="cursor-pointer"
                            >
                                <input
                                    v-model="form.ideal_player_counts"
                                    type="checkbox"
                                    :value="number"
                                    class="peer sr-only"
                                />

                                <span
                                    class="flex h-11 w-11 items-center justify-center rounded-full border font-semibold peer-checked:border-highlight peer-checked:bg-highlight peer-checked:text-black"
                                >
                                    {{ number }}
                                </span>
                            </label>
                        </div>

                        <p
                            v-if="
                                form.bgg_id && form.ideal_player_counts.length
                            "
                            class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
                        >
                            Sugerido según las votaciones de jugadores de
                            BoardGameGeek. Puedes modificarlo.
                        </p>

                        <InputError
                            :message="form.errors.ideal_player_counts"
                        />
                    </div>

                    <!-- Duración -->

                    <div>
                        <h2 class="mb-3 font-semibold">Duración aproximada</h2>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="min-w-0">
                                <label
                                    for="create-game-min-playtime"
                                    class="mb-1 block text-sm"
                                >
                                    Mínimo (min)
                                </label>
                                <input
                                    id="create-game-min-playtime"
                                    v-model.number="form.min_playtime"
                                    type="number"
                                    min="1"
                                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                                />
                                <InputError
                                    :message="form.errors.min_playtime"
                                />
                            </div>

                            <div class="min-w-0">
                                <label
                                    for="create-game-max-playtime"
                                    class="mb-1 block text-sm"
                                >
                                    Máximo (min)
                                </label>
                                <input
                                    id="create-game-max-playtime"
                                    v-model.number="form.max_playtime"
                                    type="number"
                                    min="1"
                                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                                />
                                <InputError
                                    :message="form.errors.max_playtime"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Dificultad -->

                    <div>
                        <label
                            for="create-game-complexity"
                            class="mb-2 block font-semibold"
                        >
                            Dificultad
                        </label>

                        <input
                            id="create-game-complexity"
                            aria-describedby="create-game-complexity-hint"
                            v-model.number="form.complexity"
                            type="number"
                            min="1"
                            max="5"
                            step="0.01"
                            class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                            placeholder="Ej: 2.82"
                        />
                        <p
                            id="create-game-complexity-hint"
                            class="mt-1.5 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            De 1 (ligero) a 5 (muy exigente), como en
                            BoardGameGeek.
                        </p>
                        <InputError :message="form.errors.complexity" />
                    </div>

                    <!-- Modalidades de juego -->

                    <div>
                        <fieldset>
                            <legend class="mb-3 font-semibold">
                                Modalidades de juego
                            </legend>

                            <div class="space-y-3">
                                <label
                                    class="flex cursor-pointer items-center gap-3"
                                >
                                    <input
                                        v-model="form.game_modes"
                                        type="checkbox"
                                        value="competitive"
                                        class="h-5 w-5 accent-brand"
                                    />
                                    <span
                                        ><Swords
                                            class="mr-1 inline h-3.5 w-3.5 shrink-0 text-orange-400"
                                        />
                                        Competitivo</span
                                    >
                                </label>

                                <label
                                    class="flex cursor-pointer items-center gap-3"
                                >
                                    <input
                                        v-model="form.game_modes"
                                        type="checkbox"
                                        value="cooperative"
                                        class="h-5 w-5 accent-brand"
                                    />
                                    <span
                                        ><Handshake
                                            class="mr-1 inline h-3.5 w-3.5 shrink-0 text-blue-500"
                                        />
                                        Cooperativo</span
                                    >
                                </label>

                                <label
                                    class="flex cursor-pointer items-center gap-3"
                                >
                                    <input
                                        v-model="form.game_modes"
                                        type="checkbox"
                                        value="semi_cooperative"
                                        class="h-5 w-5 accent-brand"
                                    />
                                    <span
                                        ><span
                                            class="mr-1 inline-block w-3.5"
                                            aria-hidden="true"
                                        />
                                        Semicooperativo</span
                                    >
                                </label>
                            </div>

                            <p
                                class="mt-3 text-sm text-zinc-500 dark:text-zinc-400"
                            >
                                Puedes seleccionar varias modalidades. Si no las
                                conoces, puedes dejarlas sin marcar.
                            </p>

                            <InputError :message="form.errors.game_modes" />
                        </fieldset>
                    </div>

                    <!-- Descripción -->

                    <div>
                        <label
                            for="create-game-description"
                            class="mb-2 block font-semibold"
                        >
                            Descripción corta
                        </label>

                        <textarea
                            id="create-game-description"
                            v-model="form.short_description"
                            rows="4"
                            class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                            placeholder="¿De qué va el juego?"
                        />
                    </div>

                    <!-- Información adicional -->

                    <div>
                        <label
                            for="create-game-additional"
                            class="mb-2 block font-semibold"
                        >
                            Información adicional
                        </label>

                        <textarea
                            id="create-game-additional"
                            v-model="form.additional_information"
                            rows="3"
                            class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                            placeholder="Expansiones, variantes, notas..."
                        />
                    </div>

                    <!-- URLs -->

                    <div class="space-y-4">
                        <div
                            class="game-form-premium-cover-section rounded-2xl p-4"
                        >
                            <label
                                for="create-game-image-url"
                                class="block text-sm font-bold text-zinc-900 dark:text-zinc-100"
                            >
                                Portada del juego
                            </label>
                            <p
                                class="mt-1 text-xs text-zinc-600 dark:text-zinc-300"
                            >
                                Pega la dirección web de la imagen.
                            </p>

                            <input
                                id="create-game-image-url"
                                v-model.trim="form.image_url"
                                type="url"
                                inputmode="url"
                                autocomplete="off"
                                placeholder="https://..."
                                class="premium-control game-form-premium-cover-input mt-3 block min-h-12 w-full min-w-0 rounded-xl px-3 py-3 text-base"
                            />
                            <InputError :message="form.errors.image_url" />

                            <div
                                class="premium-cover game-form-premium-preview mt-3 rounded-xl p-3"
                            >
                                <p
                                    class="mb-2 text-xs font-bold text-zinc-600 dark:text-zinc-300"
                                >
                                    Vista previa de la portada
                                </p>
                                <img
                                    v-if="form.image_url && !imagePreviewFailed"
                                    :src="form.image_url"
                                    :alt="`Portada de ${form.name}`"
                                    loading="lazy"
                                    class="mx-auto h-36 max-w-full object-contain"
                                    @error="imagePreviewFailed = true"
                                />
                                <p
                                    v-else
                                    class="py-3 text-center text-sm text-zinc-500 dark:text-zinc-400"
                                >
                                    {{
                                        form.image_url
                                            ? 'No se puede mostrar esta imagen.'
                                            : 'Introduce una URL para ver la imagen.'
                                    }}
                                </p>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="min-w-0">
                                <label
                                    for="create-game-bgg-url"
                                    class="mb-1 block text-sm font-semibold"
                                >
                                    Enlace de BoardGameGeek
                                </label>
                                <input
                                    id="create-game-bgg-url"
                                    v-model="form.bgg_url"
                                    type="url"
                                    inputmode="url"
                                    autocomplete="off"
                                    placeholder="https://boardgamegeek.com/…"
                                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                                />
                                <InputError :message="form.errors.bgg_url" />
                            </div>

                            <div class="min-w-0">
                                <label
                                    for="create-game-youtube-url"
                                    class="mb-1 block text-sm font-semibold"
                                >
                                    Tutorial de YouTube
                                </label>
                                <input
                                    id="create-game-youtube-url"
                                    v-model="form.youtube_url"
                                    type="url"
                                    inputmode="url"
                                    autocomplete="off"
                                    placeholder="https://youtube.com/…"
                                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                                />
                                <InputError
                                    :message="form.errors.youtube_url"
                                />
                            </div>
                        </div>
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
                            ...(saveConnectionError
                                ? [saveConnectionError]
                                : []),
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
                                !collectionsToAttach.length)
                        "
                        class="premium-primary min-h-12 w-full rounded-2xl px-6 py-3.5 font-black disabled:cursor-not-allowed disabled:opacity-50 sm:rounded-xl sm:py-3"
                    >
                        {{
                            form.processing
                                ? 'Guardando...'
                                : existingBggGame
                                  ? 'Añadir a mis colecciones'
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
    </AppLayout>
</template>
