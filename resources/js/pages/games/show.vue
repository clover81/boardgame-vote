<script setup lang="ts">
import { backLink } from '@/lib/back-link';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import { BuildingComplexPlus, Link as ChainIcon, Trash2 } from '@lucide/vue';

import RollingDicesIcon from '@/components/icons/RollingDicesIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

import { computed, ref } from 'vue';

import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import BggExpansionsImporter from '@/components/BggExpansionsImporter.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { getPollReturnUrl } from '@/lib/poll-return';
import GameInfoPanel from '@/components/games/GameInfoPanel.vue';
import GameAbout from '@/components/games/GameAbout.vue';
import GameHistorySection from '@/components/games/GameHistorySection.vue';
import type { GameDetails, GameExpansion, GameHistory } from '@/types/games';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

interface Collection {
    id: number;
    name: string;
    is_default: boolean;
}

const props = defineProps<{
    game: GameDetails;
    sharedGame: boolean;
    globalFieldsReadOnly: boolean;
    return_player_id: number | null;

    history: GameHistory;

    collections: Collection[];
}>();

const page = usePage();
const pollReturn = computed(() => getPollReturnUrl(page.url));

// Cada pagina del historial tiene su propio contexto de desplazamiento.
const gamePositionContext = computed(() =>
    JSON.stringify([
        page.props.auth.user?.id,
        props.game.id,
        props.return_player_id,
        props.history.current_page,
    ]),
);

const gameSource = computed(() =>
    new URLSearchParams(page.url.split('?')[1]).get('from'),
);
const fromHistory = computed(() => gameSource.value === 'history');

const backToGames = computed(() => {
    const query = page.url.split('?')[1] ?? '';
    const params = new URLSearchParams(query);
    const back = params.get('back');

    // Solo permitir regresar al catálogo privado.
    if (back === '/games' || back?.startsWith('/games?')) {
        return back;
    }

    return '/games';
});

const gameBackLink = computed(() => {
    if (pollReturn.value) return backLink(pollReturn.value);
    if (props.return_player_id)
        return backLink(`/players/${props.return_player_id}`);
    if (fromHistory.value) return backLink('/plays');
    if (gameSource.value === 'statistics') return backLink('/statistics');
    if (gameSource.value === 'dashboard') return backLink('/dashboard');

    return backLink(backToGames.value);
});

const gameEditUrl = computed(() => {
    const path = `/games/${props.game.id}/edit`;
    const url = (query: string) => `${path}?${query}&desde=ficha`;
    if (pollReturn.value)
        return url(`poll_return=${encodeURIComponent(pollReturn.value)}`);
    if (props.return_player_id)
        return url(`player_return=${props.return_player_id}`);
    if (fromHistory.value || gameSource.value === 'statistics')
        return url(`from=${gameSource.value}`);
    return url(`back=${encodeURIComponent(backToGames.value)}`);
});

const createPollUrl = computed(() => {
    const query = new URLSearchParams({
        game_id: String(props.game.id),
        back: page.url,
    });

    return `/polls/create?${query}`;
});

const registerPlayUrl = computed(() => {
    const query = new URLSearchParams({
        game_id: String(props.game.id),
        back: page.url,
    });
    if (props.return_player_id)
        query.set('player_id', String(props.return_player_id));

    return `/plays/create?${query}`;
});

const brokenExpansionCovers = ref<Record<number, string | null>>({});

/*
|--------------------------------------------------------------------------
| Nueva expansión
|--------------------------------------------------------------------------
*/
const manualExpansionOpen = ref(false);

const expansionForm = useForm({
    name: '',
    image_url: '',
    bgg_url: '',
    youtube_url: '',
    notes: '',
});

const submitExpansion = () => {
    expansionForm.post(`/games/${props.game.id}/expansions`, {
        preserveScroll: true,

        onSuccess: () => {
            expansionForm.reset();
            manualExpansionOpen.value = false;
        },
    });
};

/*
|--------------------------------------------------------------------------
| Editar expansión
|--------------------------------------------------------------------------
*/

const editingExpansionId = ref<number | null>(null);

const editExpansionForm = useForm({
    name: '',
    image_url: '',
    bgg_url: '',
    youtube_url: '',
    notes: '',
});

const startEditingExpansion = (expansion: GameExpansion) => {
    editingExpansionId.value = expansion.id;

    editExpansionForm.name = expansion.name;

    editExpansionForm.image_url = expansion.image_url ?? '';

    editExpansionForm.bgg_url = expansion.bgg_url ?? '';

    editExpansionForm.youtube_url = expansion.youtube_url ?? '';

    editExpansionForm.notes = expansion.notes ?? '';
};

const cancelEditingExpansion = () => {
    editingExpansionId.value = null;

    editExpansionForm.reset();
    editExpansionForm.clearErrors();
};

const updateExpansion = (expansion: GameExpansion) => {
    editExpansionForm.patch(
        `/games/${props.game.id}/expansions/${expansion.id}`,
        {
            preserveScroll: true,

            onSuccess: () => {
                cancelEditingExpansion();
            },
        },
    );
};

/*
|--------------------------------------------------------------------------
| Eliminar expansión
|--------------------------------------------------------------------------
*/

const expansionToDelete = ref<GameExpansion | null>(null);
const deleteExpansionDialogOpen = ref(false);
const deletingExpansion = ref(false);

const deleteExpansion = (expansion: GameExpansion) => {
    if (deletingExpansion.value) return;

    expansionToDelete.value = expansion;
    deleteExpansionDialogOpen.value = true;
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
    <Head :title="game.name" />

    <AppLayout>
        <div
            class="clover-premium mx-auto w-full max-w-6xl px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
        >
            <!-- VOLVER -->

            <Link
                data-back-link
                :href="gameBackLink.href"
                class="-my-3 inline-block py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                ← {{ gameBackLink.label }}
            </Link>

            <!-- CABECERA -->

            <div
                class="mt-3 flex flex-col gap-3 sm:mt-6 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="min-w-0">
                    <h1
                        class="premium-heading text-2xl font-black tracking-tight wrap-anywhere sm:text-3xl"
                    >
                        {{ game.name }}
                    </h1>

                    <div
                        v-if="collections.length"
                        class="mt-3 flex flex-wrap gap-2"
                    >
                        <div
                            v-for="collection in collections"
                            :key="collection.id"
                            class="premium-pill max-w-full rounded-xl px-3 py-1.5 text-xs font-bold wrap-anywhere"
                        >
                            <!-- Quitarlo de una colección se hace en Editar: aquí
                                 un toque sin querer lo sacaba de la colección. -->
                            {{ collection.name }}
                        </div>
                    </div>
                </div>

                <!-- En móvil: la acción principal a lo ancho y las otras dos debajo. -->
                <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                    <Link
                        :href="registerPlayUrl"
                        class="premium-primary col-span-2 inline-flex min-h-11 items-center justify-center rounded-xl px-3 py-2.5 text-center text-sm font-bold sm:px-5 sm:py-3 sm:text-base"
                    >
                        <PlayingCardsFanIcon
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-current"
                            aria-hidden="true"
                        />
                        Registrar partida
                    </Link>

                    <Link
                        v-if="game.is_active"
                        :href="createPollUrl"
                        class="premium-outline inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-center text-sm font-bold sm:px-5 sm:py-3 sm:text-base"
                    >
                        <RollingDicesIcon
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        Nueva votación
                    </Link>

                    <Link
                        :href="gameEditUrl"
                        :class="{ 'col-span-2': !game.is_active }"
                        class="premium-outline inline-flex min-h-11 items-center justify-center rounded-xl px-3 py-2.5 text-center text-sm font-bold sm:px-5 sm:py-3 sm:text-base"
                    >
                        <span
                            class="inline-flex items-center justify-center gap-1.5"
                            ><PencilSparklesIcon
                                class="h-4 w-4 shrink-0 text-violet-500 dark:text-highlight-ink"
                            />Editar</span
                        >
                    </Link>
                </div>
            </div>

            <GameInfoPanel :game="game" />

            <GameAbout :game="game" />

            <!-- ================================================== -->
            <!-- EXPANSIONES                                        -->
            <!-- ================================================== -->

            <section class="mt-8 sm:mt-12">
                <div>
                    <p
                        class="font-semibold text-violet-700 dark:text-violet-300"
                    >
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
                        Las expansiones pertenecen al juego base. En las
                        votaciones seguirá apareciendo solamente el juego base.
                    </p>
                </div>

                <p
                    v-if="globalFieldsReadOnly"
                    class="mt-3 text-sm text-zinc-600 dark:text-zinc-300"
                >
                    Otra cuenta utiliza esta ficha. Puedes consultar sus
                    expansiones, pero no modificarlas.
                </p>

                <!-- LISTADO -->

                <div
                    v-if="game.expansions.length"
                    class="mt-6 grid gap-4 md:grid-cols-2"
                >
                    <article
                        v-for="expansion in game.expansions"
                        :key="expansion.id"
                        class="premium-card overflow-hidden rounded-2xl"
                    >
                        <div
                            v-if="
                                globalFieldsReadOnly ||
                                editingExpansionId !== expansion.id
                            "
                            class="flex min-w-0"
                        >
                            <!-- IMAGEN -->
                            <div
                                v-if="
                                    expansion.image_url &&
                                    brokenExpansionCovers[expansion.id] !==
                                        expansion.image_url
                                "
                                class="premium-cover flex w-24 shrink-0 items-center justify-center self-stretch p-2 sm:w-32 sm:p-3"
                            >
                                <img
                                    :key="expansion.image_url"
                                    :src="expansion.image_url"
                                    :alt="expansion.name"
                                    loading="lazy"
                                    decoding="async"
                                    class="h-full w-full object-contain"
                                    @error="
                                        brokenExpansionCovers[expansion.id] =
                                            expansion.image_url
                                    "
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
                                <span class="sr-only">
                                    Sin portada disponible
                                </span>
                            </div>

                            <div class="flex min-w-0 flex-1 flex-col p-4">
                                <h3
                                    class="text-base leading-snug font-bold break-words sm:text-lg"
                                >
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
                                    v-if="
                                        expansion.bgg_url ||
                                        expansion.youtube_url
                                    "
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

                                <div
                                    v-if="!globalFieldsReadOnly"
                                    class="mt-auto flex gap-4 pt-2"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
                                        @click="
                                            startEditingExpansion(expansion)
                                        "
                                    >
                                        <span
                                            class="inline-flex items-center justify-center gap-1.5"
                                            ><PencilSparklesIcon
                                                class="h-4 w-4 shrink-0"
                                            />Editar</span
                                        >
                                    </button>

                                    <button
                                        v-if="!sharedGame"
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-red-600 hover:underline dark:text-red-400"
                                        :aria-label="`Eliminar ${expansion.name}`"
                                        @click="deleteExpansion(expansion)"
                                    >
                                        <Trash2
                                            class="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        Eliminar
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- ====================================== -->
                        <!-- EDITAR EXPANSIÓN                       -->
                        <!-- ====================================== -->

                        <form
                            v-else
                            class="p-5"
                            @submit.prevent="updateExpansion(expansion)"
                        >
                            <h3 class="font-bold">Editar expansión</h3>

                            <div class="mt-4 space-y-4">
                                <input
                                    v-model="editExpansionForm.name"
                                    type="text"
                                    class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                    placeholder="Nombre"
                                />

                                <input
                                    v-model="editExpansionForm.image_url"
                                    type="url"
                                    class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                    placeholder="URL de imagen"
                                />

                                <input
                                    v-model="editExpansionForm.bgg_url"
                                    type="url"
                                    class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                    placeholder="URL de BoardGameGeek"
                                />

                                <input
                                    v-model="editExpansionForm.youtube_url"
                                    type="url"
                                    class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                    placeholder="URL de tutorial"
                                />

                                <textarea
                                    v-model="editExpansionForm.notes"
                                    rows="3"
                                    class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                    placeholder="Notas..."
                                />
                            </div>

                            <div class="mt-5 flex gap-3">
                                <button
                                    type="submit"
                                    :disabled="editExpansionForm.processing"
                                    class="rounded-xl bg-brand px-4 py-2 font-bold text-white disabled:opacity-50"
                                >
                                    Guardar
                                </button>

                                <button
                                    type="button"
                                    class="rounded-xl border px-4 py-2 font-semibold"
                                    @click="cancelEditingExpansion"
                                >
                                    Cancelar
                                </button>
                            </div>
                        </form>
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
                    v-if="!globalFieldsReadOnly"
                    class="mt-6"
                    :game-id="game.id"
                    :bgg-id="game.bgg_id"
                />

                <div v-if="!globalFieldsReadOnly" class="mt-6">
                    <button
                        type="button"
                        :aria-expanded="manualExpansionOpen"
                        aria-controls="manual-expansion-form"
                        class="rounded-xl border border-zinc-300 px-5 py-3 text-sm font-bold text-zinc-800 transition hover:border-brand hover:text-brand-ink dark:border-zinc-700 dark:text-zinc-200 dark:hover:text-highlight-ink"
                        @click="manualExpansionOpen = !manualExpansionOpen"
                    >
                        {{
                            manualExpansionOpen
                                ? '− Ocultar formulario manual'
                                : '+ Añadir manualmente'
                        }}
                    </button>
                </div>

                <form
                    v-if="!globalFieldsReadOnly && manualExpansionOpen"
                    id="manual-expansion-form"
                    class="premium-panel mt-4 rounded-2xl p-4 sm:p-6"
                    @submit.prevent="submitExpansion"
                >
                    <h3 class="text-lg font-bold">+ Añadir expansión</h3>

                    <div class="mt-5 grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="text-sm font-semibold">
                                Nombre *
                            </label>

                            <input
                                v-model="expansionForm.name"
                                type="text"
                                class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                placeholder="Ej: Matcha"
                            />

                            <p
                                v-if="expansionForm.errors.name"
                                class="mt-2 text-sm text-red-700 dark:text-red-400"
                            >
                                {{ expansionForm.errors.name }}
                            </p>
                        </div>

                        <div>
                            <label class="text-sm font-semibold">
                                Imagen
                            </label>

                            <input
                                v-model="expansionForm.image_url"
                                type="url"
                                class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                placeholder="https://..."
                            />
                        </div>

                        <div>
                            <label class="text-sm font-semibold">
                                BoardGameGeek
                            </label>

                            <input
                                v-model="expansionForm.bgg_url"
                                type="url"
                                class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                placeholder="https://boardgamegeek.com/..."
                            />
                        </div>

                        <div>
                            <label class="text-sm font-semibold">
                                Tutorial YouTube
                            </label>

                            <input
                                v-model="expansionForm.youtube_url"
                                type="url"
                                class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                                placeholder="https://youtube.com/..."
                            />
                        </div>
                    </div>

                    <div class="mt-4">
                        <label class="text-sm font-semibold"> Notas </label>

                        <textarea
                            v-model="expansionForm.notes"
                            rows="3"
                            class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                            placeholder="Información sobre la expansión..."
                        />
                    </div>

                    <button
                        type="submit"
                        :disabled="expansionForm.processing"
                        class="mt-5 rounded-xl bg-brand px-5 py-3 font-bold text-white transition hover:opacity-90 disabled:opacity-50"
                    >
                        {{
                            expansionForm.processing
                                ? 'Guardando...'
                                : 'Añadir expansión'
                        }}
                    </button>
                </form>
            </section>

            <GameHistorySection :game-name="game.name" :history="history" />
            <ScrollToTopProgress
                :position-context="gamePositionContext"
                compact-on-mobile
            />
        </div>
        <Dialog v-if="!sharedGame" v-model:open="deleteExpansionDialogOpen">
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
                            {{ expansionToDelete?.name }} </strong
                        >.
                    </DialogDescription>
                </DialogHeader>

                <div
                    class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                >
                    <p class="font-bold">
                        ⚠️ Esta acción no se puede deshacer.
                    </p>

                    <p class="mt-2">
                        Se eliminará de las fichas del juego en tus colecciones.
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
                        @click="deleteExpansionDialogOpen = false"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        :disabled="deletingExpansion"
                        class="rounded-xl bg-red-600 px-5 py-3 font-bold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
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
    </AppLayout>
</template>
