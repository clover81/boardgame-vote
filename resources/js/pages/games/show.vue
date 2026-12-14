<script setup lang="ts">
import GameModeIcons from '@/components/GameModeIcons.vue';
import { backLink } from '@/lib/back-link';
import { shortExpansionName } from '@/lib/expansion-name';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerNameColor } from '@/lib/player-colors';
import {
    BuildingComplexPlus,
    LibraryBig,
    Link as ChainIcon,
    CalendarHeart,
    UsersRound,
    Trophy,
    HourglassCog,
    BrainCog,
    NotebookPen,
    Trash2,
} from '@lucide/vue';

import RollingDicesIcon from '@/components/icons/RollingDicesIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

import { computed, nextTick, ref } from 'vue';

import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import PlayTeamResultBadge from '@/components/PlayTeamResultBadge.vue';
import type { TeamResult } from '@/lib/play-results';
import BggExpansionsImporter from '@/components/BggExpansionsImporter.vue';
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

/*
|--------------------------------------------------------------------------
| Expansión
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| Juego
|--------------------------------------------------------------------------
*/

interface Game {
    id: number;
    is_active: boolean;
    bgg_id: number | null;
    name: string;
    image_url: string | null;

    min_players: number;
    max_players: number;

    min_playtime: number | null;
    max_playtime: number | null;

    complexity: string | number | null;
    game_mode: string | null;
    game_modes: string[];

    short_description: string | null;
    full_description: string | null;
    additional_information: string | null;

    bgg_url: string | null;
    youtube_url: string | null;

    ideal_player_counts: number[];

    expansions: Expansion[];
}

/*
|--------------------------------------------------------------------------
| Historial
|--------------------------------------------------------------------------
*/

interface HistoryPlayer {
    id: number;
    name: string;
    is_winner: boolean;
}

interface HistoryExpansion {
    id: number;
    name: string;
}

interface HistoryPlay {
    id: number;
    played_at: string;
    team_result: TeamResult | null;
    notes: string | null;

    expansion: HistoryExpansion | null;

    players: HistoryPlayer[];
}

interface History {
    total_plays: number;
    last_played_at: string | null;
    current_page: number;
    last_page: number;
    plays: HistoryPlay[];
}
interface Collection {
    id: number;
    name: string;
    is_default: boolean;
}

const props = defineProps<{
    game: Game;
    return_player_id: number | null;

    history: History;

    collections: Collection[];
}>();

const page = usePage();
const pollReturn = computed(() => getPollReturnUrl(page.url));

const historyHeading = ref<HTMLHeadingElement | null>(null);

// Cada pagina del historial tiene su propio contexto de desplazamiento.
const gamePositionContext = computed(() =>
    JSON.stringify([
        page.props.auth.user?.id,
        props.game.id,
        props.return_player_id,
        props.history.current_page,
    ]),
);

const gameHistoryPageUrl = (number: number) => {
    const [path, search] = page.url.split('?');
    const query = new URLSearchParams(search);
    if (number === 1) query.delete('plays_page');
    else query.set('plays_page', String(number));

    return query.size ? `${path}?${query}` : path;
};

const focusGameHistory = async () => {
    await nextTick();
    historyHeading.value?.scrollIntoView({ block: 'start' });
    historyHeading.value?.focus({ preventScroll: true });
};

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

const removingCollectionId = ref<number | null>(null);
const coverHasError = ref(false);

const brokenExpansionCovers = ref<Record<number, string | null>>({});

const detachCollection = (collection: Collection) => {
    if (removingCollectionId.value !== null) {
        return;
    }

    removingCollectionId.value = collection.id;
    router.delete(
        `/games/${props.game.id}/collections/${collection.id}?back=${encodeURIComponent(backToGames.value)}`,
        {
            preserveScroll: true,
            onFinish: () => {
                removingCollectionId.value = null;
            },
        },
    );
};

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

const startEditingExpansion = (expansion: Expansion) => {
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

const updateExpansion = (expansion: Expansion) => {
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

const expansionToDelete = ref<Expansion | null>(null);
const deleteExpansionDialogOpen = ref(false);
const deletingExpansion = ref(false);

const deleteExpansion = (expansion: Expansion) => {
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

/*
|--------------------------------------------------------------------------
| Fecha
|--------------------------------------------------------------------------
*/

const formatDate = (date: string | null): string => {
    if (!date) {
        return 'Sin partidas';
    }

    return new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${date}T12:00:00`));
};

/*
|--------------------------------------------------------------------------
| Tipo de juego
|--------------------------------------------------------------------------
*/

const formatGameMode = (modes: string[], maxPlayers: number): string => {
    const labels: Record<string, string> = {
        competitive: 'Competitivo',
        cooperative: 'Cooperativo',
        semi_cooperative: 'Semicooperativo',
    };

    if (modes.length === 0) {
        return maxPlayers === 1 ? 'Solitario' : 'Sin clasificar';
    }

    return modes.map((mode) => labels[mode] ?? mode).join(' · ');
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
                            class="premium-pill flex max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-xl px-3 py-1.5 text-xs wrap-anywhere"
                        >
                            <p class="font-bold">{{ collection.name }}</p>
                            <button
                                type="button"
                                class="-my-1.5 inline-flex min-h-10 items-center px-1 underline underline-offset-2 disabled:cursor-wait disabled:opacity-50"
                                :aria-label="`Quitar ${game.name} de ${collection.name}`"
                                :disabled="removingCollectionId !== null"
                                @click="detachCollection(collection)"
                            >
                                {{
                                    removingCollectionId === collection.id
                                        ? 'Quitando…'
                                        : 'Quitar'
                                }}
                            </button>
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

            <!-- ================================================== -->
            <!-- INFORMACIÓN PRINCIPAL                              -->
            <!-- ================================================== -->

            <div
                class="mt-4 grid items-start gap-4 sm:mt-8 sm:gap-8 md:grid-cols-2"
            >
                <!-- PORTADA -->

                <div
                    class="premium-card mx-auto w-full max-w-md overflow-hidden rounded-3xl"
                >
                    <img
                        v-if="game.image_url && !coverHasError"
                        :src="game.image_url"
                        :alt="game.name"
                        class="premium-cover aspect-square max-h-72 w-full object-contain p-3 sm:max-h-none sm:p-4 md:aspect-[3/4]"
                        @error="coverHasError = true"
                    />

                    <div
                        v-else
                        class="premium-cover flex h-28 items-center justify-center text-5xl sm:aspect-square sm:h-auto md:aspect-[3/4]"
                    >
                        <PlayingCardsFanIcon
                            class="mr-1 inline-block size-12 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                            aria-hidden="true"
                        />
                    </div>
                </div>

                <!-- CARACTERÍSTICAS -->

                <div class="premium-panel rounded-2xl p-4 sm:p-6">
                    <h2 class="text-xl font-bold">Características</h2>

                    <div class="mt-4 grid grid-cols-2 gap-2 sm:mt-5 sm:gap-3">
                        <div
                            class="premium-pill min-w-0 rounded-xl p-2.5 sm:p-4"
                        >
                            <p
                                class="premium-metadata text-xs font-bold uppercase"
                            >
                                Jugadores
                            </p>

                            <p
                                class="premium-heading mt-1 text-base font-black wrap-anywhere sm:text-lg"
                            >
                                <UsersRound
                                    class="mr-1 inline-block size-5 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                                    :stroke-width="2.2"
                                    role="img"
                                    aria-label="Jugadores"
                                />
                                {{
                                    game.min_players === game.max_players
                                        ? game.min_players
                                        : `${game.min_players}–${game.max_players}`
                                }}
                            </p>
                        </div>

                        <div
                            class="premium-pill min-w-0 rounded-xl p-2.5 sm:p-4"
                        >
                            <p
                                class="premium-metadata text-xs font-bold uppercase"
                            >
                                Duración
                            </p>

                            <p
                                class="premium-heading mt-1 text-base font-black wrap-anywhere sm:text-lg"
                            >
                                <HourglassCog
                                    class="mr-1 inline-block size-5 shrink-0 align-[-0.15em] text-[#1D4ED8] dark:text-highlight-ink"
                                    :stroke-width="2.2"
                                    role="img"
                                    aria-label="Duración"
                                />
                                <template
                                    v-if="
                                        game.min_playtime !== null ||
                                        game.max_playtime !== null
                                    "
                                >
                                    {{ game.min_playtime ?? game.max_playtime
                                    }}<template
                                        v-if="
                                            game.min_playtime !== null &&
                                            game.max_playtime !== null &&
                                            game.max_playtime !==
                                                game.min_playtime
                                        "
                                        >–{{ game.max_playtime }}</template
                                    >
                                    min
                                </template>
                                <template v-else>—</template>
                            </p>
                        </div>

                        <div
                            class="premium-pill min-w-0 rounded-xl p-2.5 sm:p-4"
                        >
                            <p
                                class="premium-metadata text-xs font-bold uppercase"
                            >
                                Complejidad
                            </p>

                            <p
                                class="premium-heading mt-1 inline-flex items-center gap-2 text-base font-black sm:text-lg"
                            >
                                <BrainCog
                                    class="size-5 shrink-0 text-pink-400 dark:text-pink-300"
                                    :stroke-width="2.2"
                                    aria-hidden="true"
                                />
                                {{
                                    game.complexity === null
                                        ? '—'
                                        : Number(
                                              game.complexity,
                                          ).toLocaleString('es-ES', {
                                              minimumFractionDigits: 2,
                                              maximumFractionDigits: 2,
                                          }) + ' / 5'
                                }}
                            </p>
                        </div>

                        <div
                            class="premium-pill min-w-0 rounded-xl p-2.5 sm:p-4"
                        >
                            <!-- En el móvil los iconos van junto a la etiqueta para que
                                 «Competitivo» quepa entero en media casilla. -->
                            <p
                                class="premium-metadata flex items-center gap-1.5 text-xs font-bold uppercase"
                            >
                                Tipo
                                <GameModeIcons
                                    :modes="game.game_modes"
                                    class="size-3.5 shrink-0 sm:hidden"
                                />
                            </p>

                            <p
                                class="premium-heading mt-1 flex min-w-0 items-center gap-1.5 text-sm font-black sm:text-lg"
                            >
                                <GameModeIcons
                                    :modes="game.game_modes"
                                    class="hidden size-4 shrink-0 sm:inline-block"
                                />
                                <span
                                    class="min-w-0 break-words hyphens-auto"
                                    >{{
                                        formatGameMode(
                                            game.game_modes,
                                            game.max_players,
                                        )
                                    }}</span
                                >
                            </p>
                        </div>
                    </div>

                    <!-- IDEAL -->

                    <div
                        class="premium-divider mt-5 border-t pt-4 sm:mt-6 sm:pt-5"
                    >
                        <h3 class="font-bold">Número ideal de jugadores</h3>

                        <div
                            v-if="game.ideal_player_counts.length"
                            class="mt-3 flex flex-wrap gap-2"
                        >
                            <span
                                v-for="number in game.ideal_player_counts"
                                :key="number"
                                class="premium-ideal rounded-full px-3 py-1.5 text-sm font-bold sm:px-4 sm:py-2"
                            >
                                Ideal a {{ number }}
                            </span>
                        </div>

                        <p
                            v-else
                            class="mt-3 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            No se han indicado jugadores ideales.
                        </p>
                    </div>

                    <div
                        v-if="game.bgg_url || game.youtube_url"
                        class="premium-divider mt-5 flex flex-wrap gap-4 border-t pt-4 sm:mt-6 sm:pt-5"
                    >
                        <a
                            v-if="game.bgg_url"
                            :href="game.bgg_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                        >
                            BoardGameGeek
                            <ChainIcon
                                class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                                aria-hidden="true"
                            />
                        </a>

                        <a
                            v-if="game.youtube_url"
                            :href="game.youtube_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                        >
                            Tutorial YouTube
                            <ChainIcon
                                class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                                aria-hidden="true"
                            />
                        </a>
                    </div>
                </div>
            </div>

            <!-- DESCRIPCIÓN DEL JUEGO -->

            <section
                v-if="game.full_description || game.short_description"
                class="premium-panel mt-6 rounded-3xl p-4 sm:mt-10 sm:p-8"
            >
                <div class="mb-3 flex items-center gap-3 sm:mb-5">
                    <span class="text-2xl"
                        ><LibraryBig
                            class="inline-block size-6 shrink-0 align-[-0.15em] text-violet-600 dark:text-violet-300"
                            :stroke-width="2"
                            aria-hidden="true"
                    /></span>

                    <h2
                        class="text-xl font-black text-zinc-900 dark:text-zinc-100"
                    >
                        Sobre el juego
                    </h2>
                </div>

                <p
                    class="max-w-4xl text-base leading-7 whitespace-pre-line text-zinc-600 sm:leading-8 dark:text-zinc-300"
                >
                    {{ game.full_description || game.short_description }}
                </p>
            </section>

            <!-- INFORMACIÓN ADICIONAL -->

            <section v-if="game.additional_information" class="mt-10">
                <h2 class="text-xl font-bold">Información adicional</h2>

                <div class="premium-panel mt-4 rounded-2xl p-4 sm:p-6">
                    <p
                        class="leading-7 whitespace-pre-line text-zinc-600 dark:text-zinc-300"
                    >
                        {{ game.additional_information }}
                    </p>
                </div>
            </section>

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
                            v-if="editingExpansionId !== expansion.id"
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

                                <div class="mt-auto flex gap-4 pt-2">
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
                    class="mt-6"
                    :game-id="game.id"
                    :bgg-id="game.bgg_id"
                />

                <div class="mt-6">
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
                    v-if="manualExpansionOpen"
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

            <!-- ================================================== -->
            <!-- HISTORIAL                                         -->
            <!-- ================================================== -->

            <section class="mt-8 sm:mt-12">
                <div class="mb-6">
                    <p
                        class="font-semibold text-violet-700 dark:text-violet-300"
                    >
                        MI HISTORIAL
                    </p>

                    <h2 class="mt-1 text-2xl font-bold">
                        <PlayingCardsFanIcon
                            class="mr-1 inline-block size-6 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                            aria-hidden="true"
                        />
                        Partidas jugadas
                    </h2>

                    <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                        Consulta las partidas registradas de este juego.
                    </p>
                </div>

                <!-- SIN PARTIDAS -->

                <div
                    v-if="history.total_plays === 0"
                    class="premium-panel rounded-2xl border-dashed p-5 text-center sm:p-8"
                >
                    <p class="text-lg font-semibold">
                        Todavía no has registrado ninguna partida.
                    </p>
                </div>

                <template v-else>
                    <!-- RESUMEN -->

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="premium-panel rounded-2xl p-4 sm:p-6">
                            <p
                                class="text-sm font-semibold text-zinc-500 dark:text-zinc-400"
                            >
                                Partidas registradas
                            </p>

                            <p class="premium-heading mt-3 text-4xl font-black">
                                {{ history.total_plays }}
                            </p>
                        </div>

                        <div class="premium-panel rounded-2xl p-4 sm:p-6">
                            <p
                                class="text-sm font-semibold text-zinc-500 dark:text-zinc-400"
                            >
                                Última partida
                            </p>

                            <p class="mt-3 text-xl font-bold">
                                {{ formatDate(history.last_played_at) }}
                            </p>
                        </div>
                    </div>

                    <!-- PARTIDAS -->

                    <div class="mt-8">
                        <h3
                            ref="historyHeading"
                            tabindex="-1"
                            class="scroll-mt-4 text-xl font-bold"
                        >
                            Historial de partidas
                        </h3>

                        <div class="mt-4 space-y-4">
                            <article
                                v-for="play in history.plays"
                                :key="play.id"
                                class="premium-panel rounded-2xl p-4 sm:p-6"
                            >
                                <div
                                    class="flex flex-wrap items-start justify-between gap-3"
                                >
                                    <div>
                                        <h4 class="text-lg font-bold">
                                            <CalendarHeart
                                                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-lime-700 dark:text-highlight-ink"
                                                :stroke-width="2.2"
                                                aria-hidden="true"
                                            />
                                            {{ formatDate(play.played_at) }}
                                        </h4>

                                        <div class="mt-3 flex flex-wrap gap-2">
                                            <span
                                                v-if="play.expansion"
                                                class="rounded-full bg-brand/10 px-3 py-1 text-sm font-bold text-brand-ink dark:bg-highlight/10 dark:text-highlight-ink"
                                            >
                                                <BuildingComplexPlus
                                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                                    :stroke-width="2"
                                                    aria-hidden="true"
                                                />
                                                {{
                                                    shortExpansionName(
                                                        game.name,
                                                        play.expansion.name,
                                                    )
                                                }}
                                            </span>

                                            <span
                                                v-else
                                                class="rounded-full bg-zinc-100 px-3 py-1 text-sm text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400"
                                            >
                                                Sin expansión
                                            </span>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2">
                                        <span
                                            class="rounded-full bg-zinc-100 px-3 py-1 text-xs font-bold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                                        >
                                            {{ play.players.length }}
                                            {{
                                                play.players.length === 1
                                                    ? 'jugador'
                                                    : 'jugadores'
                                            }}
                                        </span>

                                        <Link
                                            :href="`/plays/${play.id}/edit?back=${encodeURIComponent(page.url)}`"
                                            class="rounded-lg border border-zinc-300 px-3 py-1.5 text-xs font-bold transition hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-900"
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

                                <!-- PARTICIPANTES -->

                                <div class="mt-5">
                                    <p
                                        class="text-sm font-semibold text-zinc-500 dark:text-zinc-400"
                                    >
                                        Participantes
                                    </p>

                                    <div class="mt-3 flex flex-wrap gap-2">
                                        <span
                                            v-for="player in play.players"
                                            :key="player.id"
                                            class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-sm font-medium dark:border-zinc-700"
                                            :class="
                                                playerNameColor(player.name)
                                            "
                                        >
                                            <MeepleIcon
                                                class="h-4 w-4 shrink-0"
                                            />
                                            {{ player.name }}
                                            <Trophy
                                                v-if="player.is_winner"
                                                class="ml-1 h-4 w-4 shrink-0 text-amber-500"
                                                role="img"
                                                aria-label="Ganador de la partida"
                                            />
                                        </span>
                                    </div>
                                </div>

                                <PlayTeamResultBadge
                                    v-if="play.team_result"
                                    :result="play.team_result"
                                    class="mt-3"
                                />

                                <!-- NOTAS -->

                                <div
                                    v-if="play.notes"
                                    class="mt-5 rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900"
                                >
                                    <p
                                        class="inline-flex items-center gap-2 text-sm font-bold"
                                    >
                                        <NotebookPen
                                            class="h-4 w-4 shrink-0 text-brand-ink dark:text-highlight-ink"
                                            aria-hidden="true"
                                        />
                                        Notas
                                    </p>

                                    <p
                                        class="mt-2 text-sm leading-6 wrap-anywhere whitespace-pre-line text-zinc-600 dark:text-zinc-300"
                                    >
                                        {{ play.notes }}
                                    </p>
                                </div>
                            </article>
                        </div>
                        <nav
                            v-if="history.last_page > 1"
                            aria-label="Páginas del historial"
                            class="mt-4 flex flex-wrap items-center gap-3"
                        >
                            <Link
                                v-if="history.current_page > 1"
                                :href="
                                    gameHistoryPageUrl(history.current_page - 1)
                                "
                                :only="['history']"
                                preserve-scroll
                                preserve-state
                                :on-success="focusGameHistory"
                                class="inline-flex min-h-11 items-center rounded-xl border px-4 font-semibold text-brand-ink hover:underline dark:border-zinc-700 dark:text-highlight-ink"
                                >Anterior</Link
                            >
                            <span
                                class="text-sm text-zinc-600 dark:text-zinc-300"
                            >
                                Página {{ history.current_page }} de
                                {{ history.last_page }}
                            </span>
                            <Link
                                v-if="history.current_page < history.last_page"
                                :href="
                                    gameHistoryPageUrl(history.current_page + 1)
                                "
                                :only="['history']"
                                preserve-scroll
                                preserve-state
                                :on-success="focusGameHistory"
                                class="inline-flex min-h-11 items-center rounded-xl border px-4 font-semibold text-brand-ink hover:underline dark:border-zinc-700 dark:text-highlight-ink"
                                >Siguiente</Link
                            >
                        </nav>
                    </div>
                </template>
            </section>
            <ScrollToTopProgress
                :position-context="gamePositionContext"
                compact-on-mobile
            />
        </div>
        <Dialog v-model:open="deleteExpansionDialogOpen">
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
