<script setup lang="ts">
import PhotoHero from '@/components/PhotoHero.vue';
import { History } from '@lucide/vue';
import { shortExpansionName } from '@/lib/expansion-name';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import { playerNameColor } from '@/lib/player-colors';
import { gameSearchTerms, normalizeSearchText } from '@/lib/search-text';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { BuildingComplexPlus, Trash2 } from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import {
    CalendarHeart,
    NotebookPen,
    SlidersHorizontal,
    Trophy,
} from '@lucide/vue';
import { computed, nextTick, onBeforeMount, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import PlayHistoryPager from '@/components/PlayHistoryPager.vue';
import { playHistoryPage } from '@/lib/play-history';
import PlayTeamResultBadge from '@/components/PlayTeamResultBadge.vue';
import type { TeamResult } from '@/lib/play-results';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

/*
|--------------------------------------------------------------------------
| Tipos
|--------------------------------------------------------------------------
*/

interface Player {
    id: number;
    name: string;
    is_winner: boolean;
}

interface Game {
    id: number;
    name: string;
    image_url: string | null;
}

interface Expansion {
    id: number;
    name: string;
}

interface Play {
    id: number;
    played_at: string;
    team_result: TeamResult | null;
    notes: string | null;
    poll: { id: number; name: string } | null;

    game: Game;

    expansion: Expansion | null;

    players: Player[];
}

interface Stats {
    total_plays: number;
    unique_games: number;
    unique_players: number;
}

const props = defineProps<{
    plays: Play[];
    stats: Stats;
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

const sortBy = ref<'newest' | 'oldest'>('newest');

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

const games = computed(() => {
    const map = new Map<number, Game>();

    for (const play of props.plays) {
        map.set(play.game.id, play.game);
    }

    return Array.from(map.values()).sort((a, b) =>
        a.name.localeCompare(b.name, 'es'),
    );
});

/*
|--------------------------------------------------------------------------
| Jugadores presentes en el historial
|--------------------------------------------------------------------------
*/

const players = computed(() => {
    const map = new Map<number, Player>();

    for (const play of props.plays) {
        for (const player of play.players) {
            map.set(player.id, player);
        }
    }

    return Array.from(map.values()).sort((a, b) =>
        a.name.localeCompare(b.name, 'es'),
    );
});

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
    () =>
        new Map(
            props.plays.map((play) => [
                play.id,
                normalizeSearchText(
                    [
                        play.game.name,
                        play.expansion?.name ?? '',
                        play.notes ?? '',
                        play.poll?.name ?? '',
                        ...play.players.map((player) => player.name),
                    ].join(' '),
                ),
            ]),
        ),
);

const filteredPlays = computed(() => {
    const terms = historySearchTerms.value;
    const gameId = selectedGameId.value;
    const playerId = selectedPlayerId.value;
    const plays = sortedPlays.value;

    if (!terms.length && gameId === null && playerId === null) return plays;

    const searchableText = terms.length ? searchablePlayText.value : null;

    return plays.filter(
        (play) =>
            (gameId === null || play.game.id === gameId) &&
            (playerId === null ||
                play.players.some((player) => player.id === playerId)) &&
            (!searchableText ||
                terms.every((term) =>
                    searchableText.get(play.id)?.includes(term),
                )),
    );
});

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
| Formatear fecha
|--------------------------------------------------------------------------
*/

const historyDateFormatter = new Intl.DateTimeFormat('es-ES', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

const formatDate = (date: string): string =>
    historyDateFormatter.format(new Date(`${date}T12:00:00`));

/*
|--------------------------------------------------------------------------
| Eliminar partida
|--------------------------------------------------------------------------
*/

const playToDelete = ref<Play | null>(null);
const deletePlayDialogOpen = ref(false);
const deletingPlay = ref(false);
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

const deletePlay = (play: Play, event: MouseEvent) => {
    if (deletingPlay.value) return;
    deleteTrigger = event.currentTarget as HTMLButtonElement;

    const list = filteredPlays.value;
    const index = list.findIndex((item) => item.id === play.id);
    deleteFallback = list[index + 1]?.id ?? list[index - 1]?.id;
    playToDelete.value = play;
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
        },

        onSuccess: () => {
            deletePlayDialogOpen.value = false;
            playToDelete.value = null;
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

            <div class="mb-4 grid grid-cols-3 gap-2 sm:mb-6 sm:gap-4">
                <!-- PARTIDAS -->

                <div
                    class="premium-panel history-premium-counter flex min-w-0 flex-col rounded-2xl px-3 py-2.5 sm:p-5"
                >
                    <p
                        class="text-xs leading-snug font-semibold text-zinc-500 sm:text-sm dark:text-zinc-400"
                    >
                        Partidas
                    </p>

                    <p
                        class="premium-heading mt-auto pt-1 text-2xl font-black tabular-nums sm:pt-2 sm:text-3xl"
                    >
                        {{ stats.total_plays }}
                    </p>
                </div>

                <!-- JUEGOS -->

                <div
                    class="premium-panel history-premium-counter flex min-w-0 flex-col rounded-2xl px-3 py-2.5 sm:p-5"
                >
                    <p
                        class="text-xs leading-snug font-semibold text-zinc-500 sm:text-sm dark:text-zinc-400"
                    >
                        Juegos<span class="max-sm:sr-only"> distintos</span>
                    </p>

                    <p
                        class="premium-heading mt-auto pt-1 text-2xl font-black tabular-nums sm:pt-2 sm:text-3xl"
                    >
                        {{ stats.unique_games }}
                    </p>
                </div>

                <!-- JUGADORES -->

                <div
                    class="premium-panel history-premium-counter flex min-w-0 flex-col rounded-2xl px-3 py-2.5 sm:p-5"
                >
                    <p
                        class="text-xs leading-snug font-semibold text-zinc-500 sm:text-sm dark:text-zinc-400"
                    >
                        Jugadores<span class="max-sm:sr-only"> distintos</span>
                    </p>

                    <p
                        class="premium-heading mt-auto pt-1 text-2xl font-black tabular-nums sm:pt-2 sm:text-3xl"
                    >
                        {{ stats.unique_players }}
                    </p>
                </div>
            </div>

            <!-- ================================================== -->
            <!-- FILTROS                                            -->
            <!-- ================================================== -->

            <section
                v-if="plays.length"
                class="premium-panel mb-4 rounded-2xl p-3 sm:mb-6 sm:p-5"
            >
                <!-- BUSCAR -->

                <div>
                    <label
                        for="history-search"
                        class="text-sm font-bold text-zinc-800 max-sm:sr-only dark:text-zinc-200"
                    >
                        Buscar
                    </label>

                    <input
                        id="history-search"
                        v-model="search"
                        type="search"
                        class="premium-control min-h-11 w-full rounded-xl px-3 py-2.5 sm:mt-2"
                        placeholder="Buscar juego, jugador, nota…"
                    />
                </div>

                <!-- En móvil, los filtros secundarios no ocupan espacio al entrar. -->
                <button
                    type="button"
                    class="premium-secondary mt-2 inline-flex min-h-11 items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold @min-[38rem]/history:hidden"
                    :aria-expanded="showAdvancedFilters"
                    aria-controls="history-advanced-filters"
                    @click="showAdvancedFilters = !showAdvancedFilters"
                >
                    <SlidersHorizontal
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{
                        showAdvancedFilters ? 'Ocultar filtros' : 'Más filtros'
                    }}
                    <span v-if="hasSecondaryFilters" class="text-xs"
                        >(activos)</span
                    >
                </button>

                <div
                    id="history-advanced-filters"
                    class="mt-4 gap-3 @min-[38rem]/history:grid @min-[38rem]/history:grid-cols-3"
                    :class="showAdvancedFilters ? 'grid' : 'hidden'"
                >
                    <!-- JUEGO -->

                    <div>
                        <label
                            for="history-game"
                            class="text-sm font-bold text-zinc-800 dark:text-zinc-200"
                        >
                            Juego
                        </label>

                        <select
                            id="history-game"
                            v-model="selectedGameId"
                            class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                        >
                            <option :value="null">Todos los juegos</option>

                            <option
                                v-for="game in games"
                                :key="game.id"
                                :value="game.id"
                            >
                                {{ game.name }}
                            </option>
                        </select>
                    </div>

                    <!-- JUGADOR -->

                    <div>
                        <label
                            for="history-player"
                            class="text-sm font-bold text-zinc-800 dark:text-zinc-200"
                        >
                            Jugador
                        </label>

                        <select
                            id="history-player"
                            v-model="selectedPlayerId"
                            class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                        >
                            <option :value="null">Todos los jugadores</option>

                            <option
                                v-for="player in players"
                                :key="player.id"
                                :value="player.id"
                            >
                                {{ player.name }}
                            </option>
                        </select>
                    </div>

                    <!-- ORDEN -->

                    <div>
                        <label
                            for="history-sort"
                            class="text-sm font-bold text-zinc-800 dark:text-zinc-200"
                        >
                            Orden
                        </label>

                        <select
                            id="history-sort"
                            v-model="sortBy"
                            class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                        >
                            <option value="newest">Más recientes</option>

                            <option value="oldest">Más antiguas</option>
                        </select>
                    </div>
                </div>

                <!-- RESULTADOS -->

                <div
                    class="premium-divider mt-3 flex flex-wrap items-center justify-between gap-2 border-t pt-2 sm:mt-5 sm:pt-4"
                >
                    <p
                        aria-live="polite"
                        class="text-sm text-zinc-500 dark:text-zinc-400"
                    >
                        <template v-if="visible.pages > 1">
                            {{ visible.first }}–{{ visible.last }} de
                        </template>
                        <template v-else>Mostrando</template>

                        <strong class="text-zinc-900 dark:text-zinc-100">
                            {{ filteredPlays.length }}
                        </strong>

                        partidas
                        <template v-if="filteredPlays.length !== plays.length">
                            ({{ plays.length }} en total)
                        </template>
                    </p>

                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                        @click="clearFilters"
                    >
                        Limpiar filtros
                    </button>
                </div>
            </section>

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
                <article
                    v-for="play in visible.items"
                    :key="play.id"
                    class="premium-card overflow-hidden rounded-2xl"
                >
                    <!-- La portada y los datos principales comparten una sola fila. -->
                    <div
                        class="grid grid-cols-[6rem_minmax(0,1fr)] items-start gap-x-3 gap-y-2 p-3 @min-[38rem]/history:grid-cols-[9rem_minmax(0,1fr)] @min-[38rem]/history:gap-x-5 @min-[38rem]/history:p-4"
                    >
                        <div
                            class="premium-cover flex w-24 shrink-0 items-center justify-center rounded-xl p-2 @min-[38rem]/history:row-span-2 @min-[38rem]/history:w-36 @min-[38rem]/history:p-3"
                        >
                            <img
                                v-if="
                                    play.game.image_url &&
                                    !brokenCoverIds.includes(play.game.id)
                                "
                                :src="play.game.image_url"
                                :alt="`Portada de ${play.game.name}`"
                                loading="lazy"
                                class="max-h-36 w-full object-contain @min-[38rem]/history:max-h-44"
                                @error="markCoverAsBroken(play.game.id)"
                            />
                            <div
                                v-else
                                class="flex min-h-20 items-center justify-center text-center text-xs text-zinc-500 @min-[38rem]/history:min-h-28 dark:text-zinc-400"
                            >
                                <PlayingCardsFanIcon
                                    class="inline-block size-5 shrink-0 align-[-0.14em] text-violet-600 @min-[38rem]/history:mr-1 @min-[38rem]/history:size-4 dark:text-violet-300"
                                    aria-hidden="true"
                                />
                                <span
                                    class="sr-only @min-[38rem]/history:not-sr-only"
                                    >Sin portada</span
                                >
                            </div>
                        </div>

                        <div class="min-w-0 flex-1">
                            <Link
                                :id="`play-card-link-${play.id}`"
                                :href="`/games/${play.game.id}?from=history`"
                                @click="rememberPlay($event, play.id)"
                                class="premium-card-title block text-lg leading-snug font-bold wrap-anywhere transition sm:text-xl"
                            >
                                {{ play.game.name }}
                            </Link>
                            <p
                                class="premium-metadata mt-1 text-sm font-semibold"
                            >
                                <CalendarHeart
                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-lime-700 dark:text-highlight-ink"
                                    :stroke-width="2.2"
                                    aria-hidden="true"
                                />
                                {{ formatDate(play.played_at) }}
                            </p>

                            <Link
                                v-if="play.poll"
                                :href="`/polls/${play.poll.id}?from=history`"
                                @click="rememberPlay($event, play.id)"
                                class="mt-2 inline-block max-w-full text-sm font-semibold break-words text-violet-700 hover:underline dark:text-violet-300"
                            >
                                Votación: {{ play.poll.name }}
                            </Link>

                            <p
                                v-if="play.expansion"
                                class="mt-2 text-sm font-semibold break-words text-violet-700 dark:text-violet-300"
                            >
                                <BuildingComplexPlus
                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                    :stroke-width="2"
                                    aria-hidden="true"
                                />
                                {{
                                    shortExpansionName(
                                        play.game.name,
                                        play.expansion.name,
                                    )
                                }}
                            </p>
                        </div>

                        <div
                            class="col-span-2 min-w-0 @min-[38rem]/history:col-span-1 @min-[38rem]/history:col-start-2"
                        >
                            <p
                                class="text-xs font-bold tracking-wide text-zinc-500 uppercase dark:text-zinc-400"
                            >
                                Participantes ({{ play.players.length }})
                            </p>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                <span
                                    v-for="player in play.players"
                                    :key="player.id"
                                    class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-semibold text-zinc-700 sm:text-sm dark:bg-zinc-800 dark:text-zinc-200"
                                >
                                    <span
                                        :class="[
                                            'inline-flex items-center gap-1.5',
                                            playerNameColor(player.name),
                                        ]"
                                        ><MeepleIcon
                                            class="h-3.5 w-3.5 shrink-0"
                                        />{{ player.name }}</span
                                    >
                                    <span
                                        v-if="player.is_winner"
                                        class="ml-1 inline-flex items-center text-amber-600 dark:text-amber-400"
                                        title="Ganador de la partida"
                                    >
                                        <Trophy
                                            class="h-4 w-4"
                                            aria-hidden="true"
                                        />
                                        <span class="sr-only"
                                            >Ganador de la partida</span
                                        >
                                    </span>
                                </span>
                                <span
                                    v-if="play.players.length === 0"
                                    class="text-xs text-zinc-500 dark:text-zinc-400"
                                >
                                    Sin participantes registrados
                                </span>
                            </div>
                        </div>
                    </div>

                    <PlayTeamResultBadge
                        v-if="play.team_result"
                        :result="play.team_result"
                        class="mx-3 mb-3 sm:mx-4"
                    />

                    <!-- Las notas siguen disponibles sin alargar todas las tarjetas. -->
                    <details
                        v-if="play.notes"
                        class="premium-divider mx-3 border-t sm:mx-4"
                    >
                        <summary
                            class="cursor-pointer py-3 text-sm font-semibold text-zinc-600 hover:text-brand-ink dark:text-zinc-300 dark:hover:text-highlight-ink"
                        >
                            <NotebookPen
                                class="mr-1 inline-block size-4 align-[-0.14em] text-brand-ink dark:text-highlight-ink"
                                aria-hidden="true"
                            />
                            Ver notas de la partida
                        </summary>
                        <p
                            class="pb-3 text-sm leading-relaxed break-words whitespace-pre-line text-zinc-700 dark:text-zinc-300"
                        >
                            {{ play.notes }}
                        </p>
                    </details>

                    <div
                        class="premium-divider mx-3 flex flex-wrap items-center gap-x-4 gap-y-2 border-t py-3 text-sm sm:mx-4"
                    >
                        <Link
                            :href="`/games/${play.game.id}?from=history`"
                            @click="rememberPlay($event, play.id)"
                            class="-my-2 inline-flex min-h-11 items-center font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                        >
                            Ver ficha →
                        </Link>
                        <Link
                            :href="`/plays/${play.id}/edit`"
                            @click="rememberPlay($event, play.id)"
                            class="-my-2 inline-flex min-h-11 items-center font-semibold text-zinc-600 hover:underline dark:text-zinc-300"
                        >
                            <span
                                class="inline-flex items-center justify-center gap-1.5"
                                ><PencilSparklesIcon
                                    class="h-4 w-4 shrink-0 text-violet-500 dark:text-highlight-ink"
                                />Editar</span
                            >
                        </Link>
                        <button
                            type="button"
                            class="-my-2 ml-auto inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 font-semibold text-zinc-500 hover:bg-red-50 hover:text-red-700 dark:text-zinc-400 dark:hover:bg-red-950/40 dark:hover:text-red-300"
                            :aria-label="`Eliminar partida de ${play.game.name} del ${formatDate(play.played_at)}`"
                            @click="deletePlay(play, $event)"
                        >
                            <Trash2
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            Eliminar
                        </button>
                    </div>
                </article>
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
        <Dialog v-model:open="deletePlayDialogOpen">
            <DialogContent
                class="sm:max-w-md"
                @close-auto-focus="restoreDeleteFocus"
            >
                <DialogHeader>
                    <div
                        class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-red-100 text-2xl dark:bg-red-950"
                        aria-hidden="true"
                    >
                        <PlayingCardsFanIcon
                            class="mr-1 inline-block size-6 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                            aria-hidden="true"
                        />
                    </div>

                    <DialogTitle class="text-xl font-black">
                        ¿Eliminar esta partida?
                    </DialogTitle>

                    <DialogDescription class="pt-2 text-sm leading-6">
                        Vas a eliminar la partida de
                        <strong class="font-bold text-foreground">
                            {{ playToDelete?.game.name }}
                        </strong>
                        registrada el
                        <strong class="font-bold text-foreground">
                            {{
                                playToDelete
                                    ? formatDate(playToDelete.played_at)
                                    : ''
                            }} </strong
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
                        Se eliminará este registro del historial de partidas,
                        pero el juego seguirá disponible en tu colección.
                    </p>
                </div>

                <DialogFooter class="mt-3 gap-2 sm:gap-3">
                    <button
                        type="button"
                        :disabled="deletingPlay"
                        class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold transition hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        @click="deletePlayDialogOpen = false"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        :disabled="deletingPlay"
                        class="rounded-xl bg-red-600 px-5 py-3 font-bold text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                        @click="confirmDeletePlay"
                    >
                        {{
                            deletingPlay
                                ? 'Eliminando...'
                                : 'Sí, eliminar partida'
                        }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
