<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLink } from '@/lib/back-link';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import { BuildingComplexPlus, Handshake, Swords } from '@lucide/vue';
import { Link as ChainIcon } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import GameCollectionsField from '@/components/GameCollectionsField.vue';
import BggExpansionsImporter from '@/components/BggExpansionsImporter.vue';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { getPollReturnUrl } from '@/lib/poll-return';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import AppLayout from '@/layouts/AppLayout.vue';

interface Collection {
    id: number;
    name: string;
    is_default: boolean;
    game_expansions_count: number;
}

interface Expansion {
    id: number;
    bgg_id: number | null;
    name: string;
    image_url: string | null;
    bgg_url: string | null;
    youtube_url: string | null;
    notes: string | null;
    is_active: boolean;
}

interface BggSearchResult {
    id: number;
    name: string;
    year_published: number | null;
}

interface Game {
    id: number;
    bgg_id: number | null;
    name: string;
    image_url: string | null;

    min_players: number;
    max_players: number;

    min_playtime: number | null;
    max_playtime: number | null;

    complexity: string | number | null;

    game_mode: string | null;
    game_modes: string[] | null;

    short_description: string | null;
    additional_information: string | null;

    bgg_url: string | null;
    youtube_url: string | null;

    ideal_player_counts: number[];
    expansions: Expansion[];
}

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
const imagePreviewFailed = ref(false);
watch(
    () => form.image_url,
    () => {
        imagePreviewFailed.value = false;
    },
);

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
                expansionDeleteDialogOpen.value = false;
                expansionToDelete.value = null;
            },
            onFinish: () => {
                deletingExpansion.value = false;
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
const pollReturn = computed(() => getPollReturnUrl(page.url));
const gameSource = computed(() =>
    new URLSearchParams(page.url.split('?')[1]).get('from'),
);
const backToGames = computed(() => {
    const back = new URLSearchParams(page.url.split('?')[1]).get('back');

    return back?.startsWith('/games?') ? back : '/games';
});

const gameListReturnQuery = computed(
    () => `?back=${encodeURIComponent(backToGames.value)}`,
);

const gameBackLink = computed(() => {
    // Abierta desde la ficha: vuelve a la ficha, con su mismo origen.
    if (new URLSearchParams(page.url.split('?')[1]).get('desde') === 'ficha')
        return backLink(updateUrl.value);
    if (pollReturn.value) return backLink(pollReturn.value);
    if (props.return_player_id)
        return backLink(`/players/${props.return_player_id}`);
    if (gameSource.value === 'history') return backLink('/plays');
    if (gameSource.value === 'statistics') return backLink('/statistics');

    return backLink(backToGames.value);
});
const updateUrl = computed(() => {
    const path = `/games/${props.game.id}`;
    if (pollReturn.value)
        return `${path}?poll_return=${encodeURIComponent(pollReturn.value)}`;
    if (props.return_player_id)
        return `${path}?player_return=${props.return_player_id}`;
    if (gameSource.value === 'history' || gameSource.value === 'statistics')
        return `${path}?from=${gameSource.value}`;
    return `${path}${gameListReturnQuery.value}`;
});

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

const expansionNotice = ({ game_expansions_count: count }: Collection) =>
    count === 1
        ? 'Se conservará 1 expansión sin el juego base.'
        : `Se conservarán ${count} expansiones sin el juego base.`;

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
            <div class="mb-6">
                <Link
                    data-back-link
                    :href="gameBackLink.href"
                    class="-my-3 inline-block py-3 text-sm font-medium text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    ← {{ gameBackLink.label }}
                </Link>

                <h1
                    class="premium-heading mt-4 text-2xl font-black tracking-tight sm:text-3xl"
                >
                    Editar juego
                </h1>

                <p class="mt-2 text-zinc-500 dark:text-zinc-400">
                    {{ game.name }}
                </p>

                <div
                    v-if="globalFieldsReadOnly"
                    role="status"
                    class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200"
                >
                    <p class="font-bold">Ficha compartida: datos protegidos</p>
                    <p class="mt-1">
                        Este juego también se utiliza en otra cuenta o en su
                        historial. Puedes cambiar las colecciones de tu cuenta,
                        pero no los datos generales ni las expansiones
                        compartidas.
                    </p>
                </div>
            </div>

            <section
                aria-labelledby="bgg-link-title"
                class="premium-panel mt-5 mb-5 rounded-2xl p-4 sm:mt-6 sm:mb-6 sm:p-6"
            >
                <p
                    class="text-xs font-black tracking-wider text-brand-ink uppercase dark:text-highlight-ink"
                >
                    BOARDGAMEGEEK
                </p>
                <h2 id="bgg-link-title" class="mt-1 text-xl font-black">
                    Datos de BoardGameGeek
                </h2>

                <div
                    v-if="game.bgg_id"
                    class="mt-5 rounded-xl bg-green-50 p-4 dark:bg-green-950/20"
                >
                    <p class="font-bold text-green-700 dark:text-green-300">
                        ✓ Juego vinculado con BGG
                    </p>
                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                        BGG #{{ game.bgg_id }}
                    </p>
                    <a
                        v-if="game.bgg_url"
                        :href="game.bgg_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-3 inline-block text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                    >
                        Ver en BoardGameGeek
                        <ChainIcon
                            class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                            aria-hidden="true"
                        />
                    </a>
                </div>

                <template v-else-if="!globalFieldsReadOnly">
                    <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                        Este juego fue creado manualmente. Puedes buscarlo por
                        nombre, pegar una URL de BGG o escribir directamente su
                        ID.
                    </p>

                    <form class="mt-5" @submit.prevent="searchBgg">
                        <label for="bgg-link-query" class="sr-only"
                            >Nombre, URL o ID de BGG</label
                        >
                        <div class="flex gap-2 sm:gap-3">
                            <input
                                id="bgg-link-query"
                                v-model="bggQuery"
                                type="text"
                                maxlength="255"
                                placeholder="Sky Team, URL o ID de BGG"
                                class="premium-control min-h-11 min-w-0 flex-1 rounded-xl px-4 py-3"
                            />
                            <button
                                type="submit"
                                :disabled="
                                    bggSearching ||
                                    bggLinkingId !== null ||
                                    !bggQuery.trim()
                                "
                                class="premium-primary min-h-11 shrink-0 rounded-xl px-4 py-3 font-bold disabled:cursor-not-allowed disabled:opacity-40 sm:px-5"
                            >
                                <template v-if="bggSearching"
                                    >Buscando...</template
                                >
                                <template v-else
                                    >Buscar<span class="max-[25rem]:hidden">
                                        en BGG</span
                                    ></template
                                >
                            </button>
                        </div>
                    </form>

                    <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                        Al vincularlo se conserva tu juego actual. Solo se
                        rellenarán los datos que estén vacíos.
                    </p>
                    <div
                        v-if="bggError"
                        role="alert"
                        class="mt-4 rounded-xl bg-red-50 p-4 text-sm font-semibold text-red-600 dark:bg-red-950/20 dark:text-red-300"
                    >
                        {{ bggError }}
                    </div>
                    <p
                        v-if="
                            bggSearchCompleted &&
                            !bggResults.length &&
                            !bggError
                        "
                        role="status"
                        class="mt-4 text-sm text-zinc-600 dark:text-zinc-400"
                    >
                        No se han encontrado juegos en BoardGameGeek.
                    </p>

                    <div v-if="bggResults.length" class="mt-5 space-y-3">
                        <article
                            v-for="result in bggResults"
                            :key="result.id"
                            class="flex flex-col gap-4 rounded-xl border border-zinc-200 p-4 transition-all duration-200 focus-within:border-brand focus-within:ring-4 focus-within:ring-brand/20 hover:-translate-y-0.5 hover:border-brand hover:shadow-md motion-reduce:transform-none sm:flex-row sm:items-center sm:justify-between dark:border-zinc-800"
                        >
                            <div class="min-w-0">
                                <h3 class="font-black">{{ result.name }}</h3>
                                <p
                                    class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                                >
                                    BGG #{{ result.id
                                    }}<span v-if="result.year_published">
                                        · {{ result.year_published }}</span
                                    >
                                </p>
                            </div>
                            <button
                                type="button"
                                :disabled="
                                    bggLinkingId !== null ||
                                    form.processing ||
                                    deleting ||
                                    removingCollectionId !== null
                                "
                                class="shrink-0 rounded-xl bg-highlight px-4 py-2.5 font-black text-black disabled:cursor-not-allowed disabled:opacity-40"
                                @click="linkWithBgg(result)"
                            >
                                {{
                                    bggLinkingId === result.id
                                        ? 'Vinculando...'
                                        : 'Vincular y completar'
                                }}
                            </button>
                        </article>
                    </div>
                </template>
            </section>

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

                    <div>
                        <h2 class="mb-3 font-semibold">Jugadores admitidos</h2>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    for="edit-game-min-players"
                                    class="mb-1 block text-sm"
                                >
                                    Mínimo
                                </label>

                                <input
                                    id="edit-game-min-players"
                                    v-model.number="form.min_players"
                                    type="number"
                                    min="1"
                                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                                />
                                <InputError
                                    :message="form.errors.min_players"
                                />
                            </div>

                            <div>
                                <label
                                    for="edit-game-max-players"
                                    class="mb-1 block text-sm"
                                >
                                    Máximo
                                </label>

                                <input
                                    id="edit-game-max-players"
                                    v-model.number="form.max_players"
                                    type="number"
                                    min="1"
                                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                                />
                                <InputError
                                    :message="form.errors.max_players"
                                />
                            </div>
                        </div>
                    </div>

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
                    </div>

                    <div>
                        <h2 class="mb-3 font-semibold">Duración aproximada</h2>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="min-w-0">
                                <label
                                    for="edit-game-min-playtime"
                                    class="mb-1 block text-sm"
                                >
                                    Mínimo (min)
                                </label>
                                <input
                                    id="edit-game-min-playtime"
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
                                    for="edit-game-max-playtime"
                                    class="mb-1 block text-sm"
                                >
                                    Máximo (min)
                                </label>
                                <input
                                    id="edit-game-max-playtime"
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

                    <div>
                        <label
                            for="edit-game-complexity"
                            class="mb-2 block font-semibold"
                        >
                            Dificultad
                        </label>

                        <input
                            id="edit-game-complexity"
                            aria-describedby="edit-game-complexity-hint"
                            v-model.number="form.complexity"
                            type="number"
                            min="1"
                            max="5"
                            step="0.01"
                            class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                        />
                        <p
                            id="edit-game-complexity-hint"
                            class="mt-1.5 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            De 1 (ligero) a 5 (muy exigente), como en
                            BoardGameGeek.
                        </p>
                        <InputError :message="form.errors.complexity" />
                    </div>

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
                            class="mt-2 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            Puedes seleccionar varias modalidades o dejar el
                            juego sin clasificar.
                        </p>

                        <InputError :message="form.errors.game_modes" />
                    </fieldset>

                    <div>
                        <label
                            for="edit-game-description"
                            class="mb-2 block font-semibold"
                        >
                            Descripción corta
                        </label>

                        <textarea
                            id="edit-game-description"
                            v-model="form.short_description"
                            rows="4"
                            class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                        />
                    </div>

                    <div>
                        <label
                            for="edit-game-additional"
                            class="mb-2 block font-semibold"
                        >
                            Información adicional
                        </label>

                        <textarea
                            id="edit-game-additional"
                            v-model="form.additional_information"
                            rows="3"
                            class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                        />
                    </div>

                    <div class="space-y-4">
                        <div
                            class="game-form-premium-cover-section rounded-2xl p-4"
                        >
                            <label
                                for="edit-game-image-url"
                                class="block text-sm font-bold text-zinc-900 dark:text-zinc-100"
                            >
                                Portada del juego
                            </label>
                            <p
                                class="mt-1 text-xs text-zinc-600 dark:text-zinc-300"
                            >
                                Pega la dirección web de la nueva imagen.
                            </p>

                            <input
                                id="edit-game-image-url"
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
                                    for="edit-game-bgg-url"
                                    class="mb-1 block text-sm font-semibold"
                                >
                                    Enlace de BoardGameGeek
                                </label>
                                <input
                                    id="edit-game-bgg-url"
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
                                    for="edit-game-youtube-url"
                                    class="mb-1 block text-sm font-semibold"
                                >
                                    Tutorial de YouTube
                                </label>
                                <input
                                    id="edit-game-youtube-url"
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
                        · {{ expansionNotice(collection) }}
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

                    <h2 class="mt-1 text-xl font-black">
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
                    <article
                        v-for="expansion in game.expansions"
                        :key="expansion.id"
                        class="rounded-2xl border border-zinc-200 p-4 dark:border-zinc-800"
                    >
                        <!-- VISTA -->

                        <div
                            v-if="editingExpansionId !== expansion.id"
                            class="flex gap-4"
                        >
                            <div
                                class="h-28 w-20 shrink-0 overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-900"
                            >
                                <img
                                    v-if="
                                        expansion.image_url &&
                                        brokenExpansionCovers[expansion.id] !==
                                            expansion.image_url
                                    "
                                    :key="expansion.image_url"
                                    :src="expansion.image_url"
                                    :alt="expansion.name"
                                    class="h-full w-full object-contain p-1"
                                    @error="
                                        brokenExpansionCovers[expansion.id] =
                                            expansion.image_url
                                    "
                                />

                                <div
                                    v-else
                                    class="flex h-full items-center justify-center text-2xl"
                                >
                                    <BuildingComplexPlus
                                        class="inline-block size-6 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                        :stroke-width="2"
                                        aria-hidden="true"
                                    />
                                </div>
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="font-black">
                                        {{ expansion.name }}
                                    </p>

                                    <span
                                        v-if="expansion.bgg_id"
                                        class="rounded-full bg-zinc-100 px-2 py-1 text-xs font-black text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                                    >
                                        BGG
                                    </span>

                                    <span
                                        v-if="!expansion.is_active"
                                        class="rounded-full bg-zinc-200 px-2 py-1 text-xs font-bold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                                    >
                                        Inactiva
                                    </span>
                                </div>

                                <p
                                    v-if="expansion.notes"
                                    class="mt-2 text-sm text-zinc-500 dark:text-zinc-400"
                                >
                                    {{ expansion.notes }}
                                </p>

                                <div class="mt-4 flex flex-wrap gap-2">
                                    <a
                                        v-if="expansion.bgg_url"
                                        :href="expansion.bgg_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="rounded-lg border border-zinc-300 px-3 py-2 text-sm font-bold dark:border-zinc-700"
                                    >
                                        Ver en BGG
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
                                        class="rounded-lg border border-zinc-300 px-3 py-2 text-sm font-bold dark:border-zinc-700"
                                    >
                                        Tutorial
                                        <ChainIcon
                                            class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                                            aria-hidden="true"
                                        />
                                    </a>

                                    <button
                                        v-if="!globalFieldsReadOnly"
                                        :disabled="expansionForm.processing"
                                        type="button"
                                        class="rounded-lg bg-brand px-3 py-2 text-sm font-bold text-white"
                                        @click="editExpansion(expansion)"
                                    >
                                        <span
                                            class="inline-flex items-center justify-center gap-1.5"
                                            ><PencilSparklesIcon
                                                class="h-4 w-4 shrink-0 text-brand-ink dark:text-highlight-ink"
                                            />Editar</span
                                        >
                                    </button>

                                    <button
                                        v-if="!sharedGame"
                                        :disabled="expansionForm.processing"
                                        type="button"
                                        class="rounded-lg border border-red-500 px-3 py-2 text-sm font-bold text-red-700 dark:text-red-400"
                                        @click="deleteExpansion(expansion)"
                                    >
                                        Eliminar
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- EDICIÓN -->

                        <form
                            :inert="expansionForm.processing"
                            v-else
                            class="space-y-4"
                            @submit.prevent="saveExpansion(expansion)"
                        >
                            <div>
                                <label class="text-sm font-bold">
                                    Nombre
                                </label>

                                <input
                                    v-model="expansionForm.name"
                                    type="text"
                                    class="mt-1 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                />
                            </div>

                            <div>
                                <label class="text-sm font-bold">
                                    URL imagen
                                </label>

                                <input
                                    v-model="expansionForm.image_url"
                                    type="url"
                                    class="mt-1 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                />
                            </div>

                            <div>
                                <label class="text-sm font-bold">
                                    BoardGameGeek
                                </label>

                                <input
                                    v-model="expansionForm.bgg_url"
                                    type="url"
                                    class="mt-1 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                />
                            </div>

                            <div>
                                <label class="text-sm font-bold">
                                    Tutorial YouTube
                                </label>

                                <input
                                    v-model="expansionForm.youtube_url"
                                    type="url"
                                    class="mt-1 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                />
                            </div>

                            <div>
                                <label class="text-sm font-bold"> Notas </label>

                                <textarea
                                    v-model="expansionForm.notes"
                                    rows="3"
                                    class="mt-1 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                ></textarea>
                            </div>

                            <label class="flex items-center gap-3">
                                <input
                                    v-model="expansionForm.is_active"
                                    type="checkbox"
                                />

                                <span class="text-sm font-bold">
                                    Expansión activa
                                </span>
                            </label>

                            <div
                                v-if="Object.keys(expansionForm.errors).length"
                                role="alert"
                                class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/20 dark:text-red-300"
                            >
                                <p class="font-bold">
                                    No se ha podido guardar la expansión.
                                </p>
                                <p
                                    v-for="(
                                        error, field
                                    ) in expansionForm.errors"
                                    :key="field"
                                    class="mt-1"
                                >
                                    {{ error }}
                                </p>
                            </div>

                            <div class="flex gap-2">
                                <button
                                    type="submit"
                                    :disabled="expansionForm.processing"
                                    class="rounded-xl bg-brand px-5 py-3 font-bold text-white disabled:opacity-50"
                                >
                                    Guardar expansión
                                </button>

                                <button
                                    :disabled="expansionForm.processing"
                                    type="button"
                                    class="rounded-xl border border-zinc-300 px-5 py-3 font-bold dark:border-zinc-700"
                                    @click="cancelExpansionEdit"
                                >
                                    Cancelar
                                </button>
                            </div>
                        </form>
                        <p
                            v-if="
                                editingExpansionId === expansion.id &&
                                expansionConnectionError
                            "
                            role="alert"
                            class="mt-3 text-sm text-red-700 dark:text-red-300"
                        >
                            {{ expansionConnectionError }}
                        </p>
                    </article>
                </div>
            </section>

            <section
                aria-labelledby="current-collections-title"
                class="premium-panel mt-8 rounded-2xl p-4 sm:mt-10 sm:p-6"
            >
                <h2
                    id="current-collections-title"
                    class="font-black text-brand-ink dark:text-highlight-ink"
                >
                    COLECCIONES
                </h2>

                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    Quitar de una colección conserva el juego, sus expansiones,
                    partidas y participación en votaciones.
                </p>

                <ul class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
                    <li
                        v-for="collection in currentCollections"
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
                                {{ expansionNotice(collection) }}
                            </p>
                        </div>
                        <button
                            type="button"
                            :aria-describedby="
                                collection.game_expansions_count
                                    ? `notice-${collection.id}`
                                    : undefined
                            "
                            :aria-label="`Quitar ${game.name} de ${collection.name}`"
                            :disabled="
                                deleting ||
                                form.processing ||
                                removingCollectionId !== null ||
                                bggLinkingId !== null
                            "
                            class="shrink-0 rounded-xl border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-700 transition hover:border-brand hover:text-brand-ink disabled:cursor-not-allowed disabled:opacity-40 dark:border-zinc-700 dark:text-zinc-200 dark:hover:text-highlight-ink"
                            @click="detachCollection(collection)"
                        >
                            {{
                                removingCollectionId === collection.id
                                    ? 'Quitando...'
                                    : 'Quitar'
                            }}
                        </button>
                    </li>
                </ul>
            </section>

            <hr class="my-10 border-zinc-200 dark:border-zinc-800" />

            <section
                v-if="!globalFieldsReadOnly"
                aria-labelledby="danger-zone-title"
                class="rounded-2xl border border-red-200 bg-red-50/50 p-5 sm:p-6 dark:border-red-900 dark:bg-red-950/10"
            >
                <p
                    id="danger-zone-title"
                    class="text-xs font-black tracking-wide text-red-600 dark:text-red-400"
                >
                    ZONA DE PELIGRO
                </p>

                <h2
                    class="mt-2 text-xl font-bold text-red-700 dark:text-red-300"
                >
                    Eliminar juego definitivamente
                </h2>

                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    Solo se puede borrar definitivamente un juego sin partidas
                    ni participación en votaciones. Si tiene historial, puedes
                    quitarlo de tus colecciones sin perder datos.
                </p>

                <p
                    v-if="deleteError"
                    role="alert"
                    class="mt-3 text-sm font-semibold text-red-700 dark:text-red-400"
                >
                    {{ deleteError }}
                </p>

                <button
                    type="button"
                    :disabled="
                        deleting ||
                        form.processing ||
                        removingCollectionId !== null ||
                        bggLinkingId !== null
                    "
                    class="mt-4 rounded-xl bg-red-600 px-5 py-3 font-bold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-40"
                    @click="deleteGame"
                >
                    {{
                        deleting ? 'Eliminando...' : 'Eliminar definitivamente'
                    }}
                </button>
            </section>
        </div>
        <Dialog v-model:open="deleteDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <div
                        class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-red-100 text-2xl dark:bg-red-950"
                        aria-hidden="true"
                    >
                        🗑️
                    </div>

                    <DialogTitle class="text-xl font-black">
                        ¿Eliminar este juego?
                    </DialogTitle>

                    <DialogDescription class="pt-2 text-sm leading-6">
                        Estás a punto de eliminar definitivamente
                        <strong class="font-bold text-foreground">
                            {{ game.name }} </strong
                        >.
                    </DialogDescription>
                </DialogHeader>

                <div
                    class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm leading-6 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300"
                >
                    <p class="font-bold">
                        ⚠️ Esta acción no se puede deshacer.
                    </p>

                    <p class="mt-2">
                        El borrado se bloqueará si el juego tiene partidas o
                        aparece en una votación. Al eliminar un juego sin uso
                        también se eliminarán sus expansiones.
                    </p>
                </div>

                <DialogFooter class="mt-3 gap-2 sm:gap-3">
                    <button
                        type="button"
                        class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold transition hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        @click="deleteDialogOpen = false"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        :disabled="deleting"
                        class="rounded-xl bg-red-600 px-5 py-3 font-bold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                        @click="confirmDeleteGame"
                    >
                        {{ deleting ? 'Eliminando...' : 'Sí, eliminar juego' }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="expansionDeleteDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <div
                        class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-red-100 text-2xl dark:bg-red-950"
                        aria-hidden="true"
                    >
                        <BuildingComplexPlus
                            class="inline-block size-6 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                            :stroke-width="2"
                            aria-hidden="true"
                        />
                    </div>

                    <DialogTitle class="text-xl font-black">
                        ¿Eliminar esta expansión?
                    </DialogTitle>

                    <DialogDescription class="pt-2 text-sm leading-6">
                        Vas a eliminar
                        <strong class="font-bold text-foreground">
                            {{ expansionToDelete?.name }}
                        </strong>
                        del catálogo del juego en todas tus colecciones.
                    </DialogDescription>
                </DialogHeader>

                <div
                    class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                >
                    <p class="font-bold">
                        ⚠️ Esta acción no se puede deshacer.
                    </p>

                    <p class="mt-2">
                        Las partidas y votaciones se conservarán. La expansión
                        dejará de figurar en ambas. Si otra cuenta la utiliza,
                        el borrado se bloqueará.
                    </p>
                </div>

                <DialogFooter class="mt-3 gap-2 sm:gap-3">
                    <button
                        type="button"
                        :disabled="deletingExpansion"
                        class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold transition hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        @click="expansionDeleteDialogOpen = false"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        :disabled="deletingExpansion"
                        class="rounded-xl bg-red-600 px-5 py-3 font-bold text-white transition hover:bg-red-700 disabled:opacity-50"
                        @click="confirmDeleteExpansion"
                    >
                        {{
                            deletingExpansion
                                ? 'Eliminando...'
                                : 'Sí, eliminar expansión'
                        }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <ScrollToTopProgress
            :remember-position="false"
            compact-on-mobile
            hide-on-mobile
        />
    </AppLayout>
</template>
