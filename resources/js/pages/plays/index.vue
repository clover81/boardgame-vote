<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { History } from '@lucide/vue';
import { computed, nextTick, onBeforeMount, ref, watch } from 'vue';

import PhotoHero from '@/components/PhotoHero.vue';
import PlayDeleteDialog from '@/components/play-history/PlayDeleteDialog.vue';
import PlayHistoryCard from '@/components/play-history/PlayHistoryCard.vue';
import PlayHistoryFilters from '@/components/play-history/PlayHistoryFilters.vue';
import PlayHistoryStats from '@/components/play-history/PlayHistoryStats.vue';
import PlayHistoryPager from '@/components/PlayHistoryPager.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';
import {
    filterPlayHistory,
    playHistoryGames,
    playHistoryPage,
    playHistoryPlayers,
    playSearchText,
} from '@/lib/play-history';
import { gameSearchTerms } from '@/lib/search-text';
import type {
    PlayHistoryPlay,
    PlayHistoryStats as PlayHistoryStatsData,
    PlayHistorySort,
} from '@/types/play-history';

/*
|--------------------------------------------------------------------------
| Tipos
|--------------------------------------------------------------------------
*/

const props = defineProps<{
    plays: PlayHistoryPlay[];
    stats: PlayHistoryStatsData;
}>();

// Evitar el icono de imagen rota cuando falla una portada de BGG.
const brokenCoverIds = ref<number[]>([]);

const markCoverAsBroken = (gameId: number) => {
    if (!brokenCoverIds.value.includes(gameId)) {
        brokenCoverIds.value.push(gameId);
    }
};

/*
|--------------------------------------------------------------------------
| Filtros
|--------------------------------------------------------------------------
*/

const search = ref('');

const selectedGameId = ref<number | null>(null);

const selectedPlayerId = ref<number | null>(null);

const sortBy = ref<PlayHistorySort>('newest');

// En móvil mantenemos los filtros secundarios plegados.
const showAdvancedFilters = ref(false);
const hasSecondaryFilters = computed(
    () =>
        selectedGameId.value !== null ||
        selectedPlayerId.value !== null ||
        sortBy.value !== 'newest',
);

/*
|--------------------------------------------------------------------------
| Juegos presentes en el historial
|--------------------------------------------------------------------------
*/

const games = computed(() => playHistoryGames(props.plays));

/*
|--------------------------------------------------------------------------
| Jugadores presentes en el historial
|--------------------------------------------------------------------------
*/

const players = computed(() => playHistoryPlayers(props.plays));

watch([games, players], ([availableGames, availablePlayers]) => {
    if (!availableGames.some((game) => game.id === selectedGameId.value)) {
        selectedGameId.value = null;
    }

    if (
        !availablePlayers.some((player) => player.id === selectedPlayerId.value)
    ) {
        selectedPlayerId.value = null;
    }
});

/*
|--------------------------------------------------------------------------
| Partidas filtradas
|--------------------------------------------------------------------------
*/

const historySearchTerms = computed(() => gameSearchTerms(search.value));

const historyUserId = usePage().props.auth.user?.id;
const historyFiltersKey = `play-history-filters:${historyUserId}`;
const playCardReturnKey = `play-card-return:${historyUserId}`;
const currentPage = ref(1);
const historyView = computed(() =>
    JSON.stringify([
        historyFiltersKey,
        [...historySearchTerms.value].sort().join(' '),
        selectedGameId.value,
        selectedPlayerId.value,
        sortBy.value,
        showAdvancedFilters.value,
    ]),
);

const historyPositionContext = computed(() =>
    JSON.stringify([historyView.value, currentPage.value]),
);

watch(
    [search, selectedGameId, selectedPlayerId, sortBy],
    () => {
        currentPage.value = 1;
    },
    { flush: 'sync' },
);

const rememberPlay = (event: MouseEvent, playId: number) =>
    rememberListCard(playCardReturnKey, historyView.value, event, playId);
const restorePlay = () =>
    restoreListCard(playCardReturnKey, historyView.value, 'play-card-link-');

// Recuperar la vista antes de montar las tarjetas de la primera página.
onBeforeMount(() => {
    try {
        const saved = JSON.parse(
            sessionStorage.getItem(historyFiltersKey) ?? '{}',
        );
        if (!saved) return;

        search.value = typeof saved.search === 'string' ? saved.search : '';
        selectedGameId.value =
            games.value.find((game) => game.id === saved.gameId)?.id ?? null;
        selectedPlayerId.value =
            players.value.find((player) => player.id === saved.playerId)?.id ??
            null;
        sortBy.value = saved.sort === 'oldest' ? 'oldest' : 'newest';
        showAdvancedFilters.value = saved.expanded === true;
        const card = JSON.parse(
            sessionStorage.getItem(playCardReturnKey) ?? 'null',
        );
        currentPage.value = playHistoryPage(
            filteredPlays.value,
            saved.page,
            card?.view === historyView.value ? card.cardId : undefined,
        ).page;
    } catch {
        // Si el almacenamiento no está disponible, se usan los filtros iniciales.
    }
});

watch(
    [
        search,
        selectedGameId,
        selectedPlayerId,
        sortBy,
        showAdvancedFilters,
        currentPage,
    ],
    () => {
        try {
            sessionStorage.setItem(
                historyFiltersKey,
                JSON.stringify({
                    search: search.value,
                    gameId: selectedGameId.value,
                    playerId: selectedPlayerId.value,
                    sort: sortBy.value,
                    expanded: showAdvancedFilters.value,
                    page: currentPage.value,
                }),
            );
        } catch {
            // El buscador sigue funcionando sin almacenamiento.
        }
    },
);

// El servidor ordena por fecha e ID descendentes.
const sortedPlays = computed(() =>
    sortBy.value === 'oldest' ? [...props.plays].reverse() : props.plays,
);

const searchablePlayText = computed(
    () => new Map(props.plays.map((play) => [play.id, playSearchText(play)])),
);

const filteredPlays = computed(() =>
    filterPlayHistory(sortedPlays.value, {
        terms: historySearchTerms.value,
        gameId: selectedGameId.value,
        playerId: selectedPlayerId.value,
        searchText: searchablePlayText.value,
    }),
);

const visible = computed(() =>
    playHistoryPage(filteredPlays.value, currentPage.value),
);

watch(
    () => visible.value.page,
    (page) => {
        currentPage.value = page;
    },
);

const resultsStart = ref<HTMLElement | null>(null);
const changePage = async (page: number) => {
    currentPage.value = page;
    await nextTick();
    resultsStart.value?.focus({ preventScroll: true });
    resultsStart.value?.scrollIntoView({ block: 'start' });
};

/*
|--------------------------------------------------------------------------
| Saber si hay filtros activos
|--------------------------------------------------------------------------
*/

const hasActiveFilters = computed(() => {
    return (
        search.value.trim() !== '' ||
        selectedGameId.value !== null ||
        selectedPlayerId.value !== null ||
        sortBy.value !== 'newest'
    );
});

/*
|--------------------------------------------------------------------------
| Limpiar filtros
|--------------------------------------------------------------------------
*/

const historyHeadingHero = ref<InstanceType<typeof PhotoHero> | null>(null);
const historyHeading = computed(
    () => historyHeadingHero.value?.heading ?? null,
);

const clearFilters = async () => {
    search.value = '';
    selectedGameId.value = null;
    selectedPlayerId.value = null;
    sortBy.value = 'newest';

    await nextTick();
    historyHeading.value?.focus();
};

/*
|--------------------------------------------------------------------------
| Eliminar partida
|--------------------------------------------------------------------------
*/

const playToDelete = ref<PlayHistoryPlay | null>(null);
const deletePlayDialogOpen = ref(false);
const deletingPlay = ref(false);
const deleteError = ref('');
let deleteTrigger: HTMLButtonElement | null = null;
let deleteFallback: number | undefined;

const restoreDeleteFocus = (event: Event) => {
    event.preventDefault();

    const nearby = document.getElementById(`play-card-link-${deleteFallback}`);
    const fallback = nearby ?? resultsStart.value ?? historyHeading.value;
    const target = deleteTrigger?.isConnected ? deleteTrigger : fallback;

    target?.focus();
    deleteTrigger = null;
    deleteFallback = undefined;
};

const deletePlay = (play: PlayHistoryPlay, event: MouseEvent) => {
    if (deletingPlay.value) return;
    deleteTrigger = event.currentTarget as HTMLButtonElement;

    const list = filteredPlays.value;
    const index = list.findIndex((item) => item.id === play.id);
    deleteFallback = list[index + 1]?.id ?? list[index - 1]?.id;
    playToDelete.value = play;
    deleteError.value = '';
    deletePlayDialogOpen.value = true;
};

const confirmDeletePlay = () => {
    if (!playToDelete.value || deletingPlay.value) {
        return;
    }

    router.delete(`/plays/${playToDelete.value.id}`, {
        preserveScroll: true,

        onStart: () => {
            deletingPlay.value = true;
            deleteError.value = '';
        },

        onSuccess: () => {
            deletePlayDialogOpen.value = false;
            playToDelete.value = null;
        },

        onNetworkError: () => {
            deleteError.value =
                'No se ha podido confirmar el borrado. Revisa tu conexión y recarga el historial antes de volver a intentarlo.';
            return false;
        },

        onFinish: () => {
            deletingPlay.value = false;
        },
    });
};
</script>

<template>
    <Head title="Historial de partidas" />

    <AppLayout>
        <div
            class="clover-premium history-premium @container/history mx-auto w-full max-w-7xl px-4 py-4 sm:px-6 sm:py-6"
        >
            <!-- ================================================== -->
            <!-- CABECERA                                           -->
            <!-- ================================================== -->

            <PhotoHero
                ref="historyHeadingHero"
                title="Partidas jugadas"
                subtitle="Lo que habéis jugado y quién ganó."
                kicker="Partidas · Clover"
                :icon="History"
            />

            <div
                class="mt-3 mb-4 flex flex-col gap-3 sm:mb-8 sm:flex-row sm:items-center sm:justify-between"
            >
                <Link
                    href="/plays/create?back=%2Fplays"
                    class="premium-primary inline-flex min-h-11 w-full items-center justify-center rounded-xl px-5 py-2.5 font-bold sm:w-auto sm:py-3"
                >
                    + Registrar partida
                </Link>
            </div>

            <!-- ================================================== -->
            <!-- ESTADÍSTICAS                                       -->
            <!-- ================================================== -->

            <PlayHistoryStats :stats="stats" />

            <!-- ================================================== -->
            <!-- FILTROS                                            -->
            <!-- ================================================== -->

            <PlayHistoryFilters
                v-if="plays.length"
                v-model:search="search"
                v-model:game-id="selectedGameId"
                v-model:player-id="selectedPlayerId"
                v-model:sort="sortBy"
                v-model:expanded="showAdvancedFilters"
                :games="games"
                :players="players"
                :visible="visible"
                :filtered-count="filteredPlays.length"
                :total="plays.length"
                :has-active-filters="hasActiveFilters"
                :has-secondary-filters="hasSecondaryFilters"
                @clear="clearFilters"
            />

            <!-- ================================================== -->
            <!-- PARTIDAS                                           -->
            <!-- ================================================== -->

            <div
                v-if="filteredPlays.length"
                ref="resultsStart"
                tabindex="-1"
                class="scroll-mt-24 space-y-3 sm:space-y-4"
            >
                <p class="sr-only" aria-live="polite">
                    Partidas {{ visible.first }} a {{ visible.last }} de
                    {{ filteredPlays.length }}
                </p>
                <PlayHistoryPager
                    :page="visible.page"
                    :pages="visible.pages"
                    label="Páginas del historial, inicio"
                    @change="changePage"
                />
                <PlayHistoryCard
                    v-for="play in visible.items"
                    :key="play.id"
                    :play="play"
                    :cover-broken="brokenCoverIds.includes(play.game.id)"
                    @cover-error="markCoverAsBroken(play.game.id)"
                    @open="rememberPlay($event, play.id)"
                    @delete="deletePlay(play, $event)"
                />
                <PlayHistoryPager
                    :page="visible.page"
                    :pages="visible.pages"
                    label="Páginas del historial, final"
                    @change="changePage"
                />
            </div>

            <!-- ================================================== -->
            <!-- SIN RESULTADOS                                     -->
            <!-- ================================================== -->

            <div
                v-else-if="plays.length"
                class="rounded-2xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700"
            >
                <p class="text-lg font-bold text-zinc-900 dark:text-zinc-100">
                    No hay partidas con estos filtros
                </p>

                <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                    Prueba con otra búsqueda, juego o jugador.
                </p>

                <button
                    type="button"
                    class="mt-4 font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                    @click="clearFilters"
                >
                    Limpiar filtros
                </button>
            </div>

            <!-- ================================================== -->
            <!-- HISTORIAL VACÍO                                    -->
            <!-- ================================================== -->

            <div
                v-else
                class="rounded-2xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700"
            >
                <p class="text-lg font-bold text-zinc-900 dark:text-zinc-100">
                    Todavía no hay partidas registradas
                </p>

                <p class="mt-2 text-zinc-500 dark:text-zinc-400">
                    Registra tu primera partida o abre una votación cerrada para
                    registrar lo que jugasteis.
                </p>

                <div class="mt-5 flex flex-wrap justify-center gap-3">
                    <Link
                        href="/plays/create?back=%2Fplays"
                        class="premium-primary inline-flex min-h-11 items-center justify-center rounded-xl px-5 py-3 font-bold"
                    >
                        Registrar partida
                    </Link>
                    <Link
                        href="/polls?status=closed"
                        class="premium-outline inline-flex min-h-11 items-center justify-center rounded-xl px-5 py-3 font-bold"
                    >
                        Ver votaciones cerradas
                    </Link>
                </div>
            </div>
            <ScrollToTopProgress
                :position-context="historyPositionContext"
                @position-restored="restorePlay"
                compact-on-mobile
            />
        </div>
        <PlayDeleteDialog
            v-model:open="deletePlayDialogOpen"
            :play="playToDelete"
            :deleting="deletingPlay"
            :error="deleteError"
            @confirm="confirmDeletePlay"
            @close-auto-focus="restoreDeleteFocus"
        />
    </AppLayout>
</template>
