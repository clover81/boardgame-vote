<script setup lang="ts">
import { usePollGroupRecommendations } from '@/composables/usePollGroupRecommendations';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLabel } from '@/lib/back-link';
import { getPollBackPath } from '@/lib/poll-return';
import { gameSearchTerms } from '@/lib/search-text';
import { matchesPollGameFilters } from '@/lib/poll-game-filters';
import { sortPollCreateGames } from '@/lib/poll-game-sort';
import {
    gamesInCollections,
    idealGamesFor,
    maximumRankingSlots as maximumRankingSlotsFor,
    otherCompatibleGamesFor,
    pollReadinessIssues as readinessIssuesFor,
    rankingDescription as rankingDescriptionFor,
    suggestedRankingSlots as suggestedRankingSlotsFor,
} from '@/lib/poll-create-rules';

import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PollCreateGameFilters from '@/components/polls/PollCreateGameFilters.vue';
import PollCreateGameSearch from '@/components/polls/PollCreateGameSearch.vue';
import PollCreateBasics from '@/components/polls/PollCreateBasics.vue';
import PollCreateCollections from '@/components/polls/PollCreateCollections.vue';
import PollCreatePlayers from '@/components/polls/PollCreatePlayers.vue';
import PollCreateProgressNav from '@/components/polls/PollCreateProgressNav.vue';
import PollCreateUnavailableNotice from '@/components/polls/PollCreateUnavailableNotice.vue';
import PollCreateReview from '@/components/polls/PollCreateReview.vue';
import PollCreateHeader from '@/components/polls/PollCreateHeader.vue';
import PollCreateIdealGames from '@/components/polls/PollCreateIdealGames.vue';
import PollCreateOtherGames from '@/components/polls/PollCreateOtherGames.vue';
import PollCreateSelectedGames from '@/components/polls/PollCreateSelectedGames.vue';
import PollCreateSubmit from '@/components/polls/PollCreateSubmit.vue';
import type {
    PollCreateGame as Game,
    PollCreateGameSort,
} from '@/types/poll-create';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';

interface Player {
    id: number;
    name: string;
}

interface Collection {
    id: number;
    name: string;

    is_default: boolean;

    games_count: number;
}

const page = usePage();
const returnUrl = computed(
    () =>
        getPollBackPath(
            new URLSearchParams(page.url.split('?')[1]).get('back'),
        ) ?? '/polls',
);

const pollBackQuery = computed(() =>
    returnUrl.value === '/polls'
        ? ''
        : `?back=${encodeURIComponent(returnUrl.value)}`,
);

const props = defineProps<{
    players: Player[];

    collections: Collection[];

    games: Game[];

    submissionKey: string;

    initialCandidateId: number | null;
    initialCollectionId: number | null;

    meetupSource?: {
        id: number;
        slot: number;
        name: string;
        poll_name: string;
        game_suggestions: Record<number, string[]>;
        player_ids: number[];
    } | null;

    parentPoll?: {
        id: number;
        name: string;
        player_ids: number[];
        collection_ids: number[];
    } | null;
}>();

// Si una portada externa falla, mostramos la alternativa en todas sus apariciones.
const brokenCoverIds = ref<number[]>([]);

const markCoverAsBroken = (gameId: number) => {
    if (!brokenCoverIds.value.includes(gameId)) {
        brokenCoverIds.value.push(gameId);
    }
};

const initialCandidate = computed(() =>
    props.games.find((game) => game.id === props.initialCandidateId),
);

const gameSuggestions = computed(
    () => props.meetupSource?.game_suggestions ?? {},
);
const proposedGames = computed(() =>
    props.games.filter((game) => gameSuggestions.value[game.id]?.length),
);
const reviewingSuggestions = computed(
    () =>
        proposedGames.value.length > 0 &&
        new URLSearchParams(page.url.split('?')[1]?.split('#')[0]).get(
            'propuestas',
        ) === '1',
);
const suggestedOnly = ref(reviewingSuggestions.value);

const defaultCollectionIds = computed(() => {
    const ids = props.parentPoll
        ? props.parentPoll.collection_ids.filter((id) =>
              props.collections.some((collection) => collection.id === id),
          )
        : props.initialCollectionId !== null
          ? [props.initialCollectionId]
          : props.collections
                .filter((collection) => collection.is_default)
                .map((collection) => collection.id);

    const gamesToInclude = reviewingSuggestions.value
        ? [...proposedGames.value]
        : [];
    if (!props.parentPoll && initialCandidate.value) {
        gamesToInclude.unshift(initialCandidate.value);
    }

    return collectionIdsIncludingGames(ids, gamesToInclude);
});

const collectionIdsIncludingGames = (currentIds: number[], games: Game[]) => {
    const ids = [...currentIds];

    for (const game of games) {
        if (game.collection_ids.some((id) => ids.includes(id))) continue;

        const collection = props.collections.find((item) =>
            game.collection_ids.includes(item.id),
        );
        if (collection) ids.push(collection.id);
    }

    return ids;
};

const defaultPlayerIds = computed(() => {
    const ids =
        props.meetupSource?.player_ids ?? props.parentPoll?.player_ids ?? [];

    return ids.filter((id) => props.players.some((player) => player.id === id));
});

const defaultPollName = computed(
    () =>
        props.meetupSource?.poll_name ??
        (props.parentPoll
            ? `${props.parentPoll.name.slice(0, 230)} · Juego 2`
            : 'Partida'),
);

const defaultCandidateIds = computed(() =>
    initialCandidate.value ? [initialCandidate.value.id] : [],
);

const form = useForm({
    name: defaultPollName.value,
    meetup_id: props.meetupSource?.id ?? null,
    meetup_slot: props.meetupSource?.slot ?? null,
    ranking_slots: null as number | null,
    submission_key: props.submissionKey,
    create_second_game: false,
    parent_poll_id: props.parentPoll?.id ?? null,

    collection_ids: [...defaultCollectionIds.value],

    player_ids: [...defaultPlayerIds.value],

    candidate_ids: [...defaultCandidateIds.value],

    candidate_notes: {} as Record<string, string>,

    /*
     * Juego -> expansión prevista.
     *
     * Ejemplo:
     *
     * {
     *     4: 7
     * }
     *
     * juego 4 -> expansión 7
     */
    candidate_expansion_ids: {} as Record<string, number | null>,
});

// Si Inertia reutiliza el componente al cambiar de juego,
// reconstruir las selecciones propias de esa votación.
watch(
    [
        () => props.parentPoll?.id,
        () => props.initialCandidateId,
        () => props.initialCollectionId,
        () => props.meetupSource?.id,
        () => props.meetupSource?.slot,
    ],
    () => {
        const parent = props.parentPoll;

        form.name = defaultPollName.value;
        form.meetup_id = props.meetupSource?.id ?? null;
        form.meetup_slot = props.meetupSource?.slot ?? null;

        form.parent_poll_id = parent?.id ?? null;
        form.create_second_game = false;
        form.ranking_slots = null;
        form.submission_key = props.submissionKey;

        suggestedOnly.value = reviewingSuggestions.value;
        form.collection_ids = [...defaultCollectionIds.value];
        form.player_ids = [...defaultPlayerIds.value];
        form.candidate_ids = [...defaultCandidateIds.value];
        form.candidate_notes = {};
        form.candidate_expansion_ids = {};
        form.clearErrors();
    },
);

// Mostrar "No especificar" cuando todavía no se ha elegido expansión.
watch(
    () => [...form.candidate_ids],
    (candidateIds) => {
        for (const id of candidateIds) {
            const game = props.games.find((game) => game.id === id);

            if (
                game?.expansions.length &&
                form.candidate_expansion_ids[id] === undefined
            ) {
                form.candidate_expansion_ids[id] = null;
            }
        }
    },
    { immediate: true },
);
// Las expansiones iniciales forman parte de los valores de partida.
form.defaults();

const togglePlayer = (playerId: number) => {
    const ids = form.player_ids.map(Number);

    if (ids.includes(playerId)) {
        form.player_ids = ids.filter((id) => id !== playerId);
    } else {
        form.player_ids = [...ids, playerId];
    }
};

// La selección de jugadores se consulta siempre desde el formulario.
const isPlayerSelected = (playerId: number): boolean =>
    form.player_ids.includes(playerId);

const selectedPlayers = computed(() => {
    return props.players.filter((player) => isPlayerSelected(player.id));
});

const selectedCollections = computed(() => {
    return props.collections.filter((collection) =>
        form.collection_ids.includes(collection.id),
    );
});

const selectedCandidateGames = computed(() => {
    return props.games.filter((game) => form.candidate_ids.includes(game.id));
});

const suggestedRankingSlots = computed(() =>
    suggestedRankingSlotsFor(form.candidate_ids.length, form.player_ids.length),
);

const maximumRankingSlots = computed(() =>
    maximumRankingSlotsFor(form.candidate_ids.length),
);

const effectiveRankingSlots = computed(
    () => form.ranking_slots ?? suggestedRankingSlots.value,
);

const rankingDescription = computed(() =>
    rankingDescriptionFor(effectiveRankingSlots.value),
);

watch(
    () => form.candidate_ids.length,
    () => {
        if (
            form.ranking_slots !== null &&
            form.ranking_slots > maximumRankingSlots.value
        ) {
            form.ranking_slots = null;
        }
    },
);

const canCreatePoll = computed(() => {
    return (
        form.name.trim().length > 0 &&
        form.collection_ids.length >= 1 &&
        form.player_ids.length >= 2 &&
        form.candidate_ids.length >= 1 &&
        unavailableCandidateGames.value.length === 0
    );
});

// Explicar qué impide crear la votación.
const pollReadinessIssues = computed(() =>
    readinessIssuesFor({
        name: form.name,
        collectionCount: form.collection_ids.length,
        playerCount: form.player_ids.length,
        candidateCount: form.candidate_ids.length,
        unavailableCount: unavailableCandidateGames.value.length,
    }),
);

const selectedExpansionName = (game: Game): string | null => {
    const expansionId = form.candidate_expansion_ids?.[game.id];

    if (!expansionId) {
        return null;
    }

    return (
        game.expansions?.find((expansion) => expansion.id === expansionId)
            ?.name ?? null
    );
};

const showOtherGames = ref(false);

const gameSort = ref<PollCreateGameSort>('name');

const {
    groupRecommendations,
    recommendationsLoading,
    recommendationsError,
    recommendationByGame,
    hasGroupHistory,
    recommendationFor,
    loadGroupRecommendations,
} = usePollGroupRecommendations({
    playerIds: () => form.player_ids,
    collectionIds: () => form.collection_ids,
    sort: gameSort,
});

const playerCount = computed(() => {
    return form.player_ids.length;
});

// Juegos de las colecciones elegidas: ideales y otros compatibles.
const availableGames = computed(() =>
    gamesInCollections(props.games, form.collection_ids),
);

const idealGames = computed(() =>
    idealGamesFor(availableGames.value, playerCount.value),
);

const otherGames = computed(() =>
    otherCompatibleGamesFor(availableGames.value, playerCount.value),
);

// Los candidatos elegidos se conservan al modificar jugadores
// o colecciones, aunque temporalmente no sean compatibles.
const unavailableCandidateGames = computed(() => {
    const availableIds = new Set(
        [...idealGames.value, ...otherGames.value].map((game) => game.id),
    );

    return selectedCandidateGames.value.filter(
        (game) => !availableIds.has(game.id),
    );
});

/*
|--------------------------------------------------------------------------
| Ordenar
|--------------------------------------------------------------------------
*/

const sortGames = (games: Game[]): Game[] =>
    sortPollCreateGames(games, gameSort.value, recommendationByGame.value);

// Al revisar las sugerencias, primero los juegos que más invitados proponen.
const proposalCount = (game: Game): number =>
    gameSuggestions.value[game.id]?.length ?? 0;

const sortForReview = (games: Game[]): Game[] => {
    const sorted = sortGames(games);

    if (!suggestedOnly.value) return sorted;

    return sorted
        .map((game, index) => ({ game, index }))
        .sort(
            (a, b) =>
                proposalCount(b.game) - proposalCount(a.game) ||
                a.index - b.index,
        )
        .map(({ game }) => game);
};

const sortedIdealGames = computed(() => sortForReview(idealGames.value));

const sortedOtherGames = computed(() => sortForReview(otherGames.value));

// Sugerencias compatibles con los jugadores elegidos que aún no son candidatas.
const pendingProposedGames = computed(() =>
    [...idealGames.value, ...otherGames.value].filter(
        (game) =>
            proposalCount(game) > 0 && !form.candidate_ids.includes(game.id),
    ),
);

const addProposedGames = async () => {
    form.candidate_ids = [
        ...form.candidate_ids,
        ...pendingProposedGames.value.map((game) => game.id),
    ];

    // El botón desaparece al no quedar sugeridos: el foco va al paso 3.
    await nextTick();
    gameFiltersHeading.value?.focus();
};

/*
|--------------------------------------------------------------------------
| Buscador de juegos
|--------------------------------------------------------------------------
*/

const gameSearch = ref('');
const gameSearchBox = ref<InstanceType<typeof PollCreateGameSearch> | null>(
    null,
);
const refreshingProposals = ref(false);
const proposalsRefreshMessage = ref('');
const proposalCollectionIds = computed(() =>
    collectionIdsIncludingGames(form.collection_ids, proposedGames.value),
);

const refreshProposals = () => {
    if (refreshingProposals.value || form.processing) return;

    refreshingProposals.value = true;
    proposalsRefreshMessage.value = '';
    router.reload({
        only: ['meetupSource', 'collections', 'games'],
        onSuccess: () => {
            if (!proposedGames.value.length) suggestedOnly.value = false;

            proposalsRefreshMessage.value = proposedGames.value.length
                ? 'Propuestas actualizadas.'
                : 'No hay juegos propuestos para este turno.';
        },
        onNetworkError: () => {
            proposalsRefreshMessage.value =
                'No se han podido actualizar las propuestas. Vuelve a intentarlo.';
            return false;
        },
        onFinish: () => {
            refreshingProposals.value = false;
        },
    });
};

const includeProposalCollections = async () => {
    form.collection_ids = proposalCollectionIds.value;
    suggestedOnly.value = true;
    await nextTick();
    gameSearchBox.value?.input?.focus();
};

const searchTerms = computed(() => gameSearchTerms(gameSearch.value));
/*
|--------------------------------------------------------------------------
| Filtros de dificultad y duración
|--------------------------------------------------------------------------
*/

const showAdvancedFilters = ref(false);

const gameDifficultyFilter = ref('all');
const gameDurationFilter = ref('all');
const gameModeFilter = ref('all');

const gameFiltersHeading = ref<HTMLElement | null>(null);

const clearGameFilters = async () => {
    gameSearch.value = '';
    suggestedOnly.value = false;
    gameDifficultyFilter.value = 'all';
    gameDurationFilter.value = 'all';
    gameModeFilter.value = 'all';

    await nextTick();
    gameFiltersHeading.value?.focus();
};

const setCandidateExpansion = (gameId: number, expansionId: number | null) => {
    form.candidate_expansion_ids[gameId] = expansionId;
};

const setCandidateNote = (gameId: number, note: string) => {
    form.candidate_notes[gameId] = note;
};

const removeCandidate = async (gameId: number, event: MouseEvent) => {
    const button = event.currentTarget as HTMLButtonElement;
    const adjacent = button.nextElementSibling ?? button.previousElementSibling;

    form.candidate_ids = form.candidate_ids.filter((id) => id !== gameId);
    await nextTick();

    if (adjacent instanceof HTMLButtonElement && adjacent.isConnected) {
        adjacent.focus();
        return;
    }

    gameFiltersHeading.value?.focus();
};

const clearCandidates = async () => {
    form.candidate_ids = [];
    await nextTick();
    gameFiltersHeading.value?.focus();
};

const hasActiveGameFilters = computed(
    () =>
        gameSearch.value.trim().length > 0 ||
        suggestedOnly.value ||
        gameDifficultyFilter.value !== 'all' ||
        gameDurationFilter.value !== 'all' ||
        gameModeFilter.value !== 'all',
);

const advancedFilterCount = computed(
    () =>
        Number(gameDifficultyFilter.value !== 'all') +
        Number(gameDurationFilter.value !== 'all') +
        Number(gameModeFilter.value !== 'all') +
        Number(gameSort.value !== 'name'),
);

const matchesGameFilters = (game: Game): boolean =>
    (!suggestedOnly.value || Boolean(gameSuggestions.value[game.id]?.length)) &&
    matchesPollGameFilters(game, {
        terms: searchTerms.value,
        difficulty: gameDifficultyFilter.value,
        duration: gameDurationFilter.value,
        mode: gameModeFilter.value,
    });

const visibleIdealGames = computed(() =>
    sortedIdealGames.value.filter(matchesGameFilters),
);

const visibleOtherGames = computed(() =>
    sortedOtherGames.value.filter(matchesGameFilters),
);

const hasCompatibleGames = computed(
    () => idealGames.value.length > 0 || otherGames.value.length > 0,
);

const displayOtherGames = computed(
    () =>
        idealGames.value.length === 0 ||
        hasActiveGameFilters.value ||
        showOtherGames.value,
);

/*
| Mostrar una lista manejable en móvil y escritorio.
| Los candidatos ya marcados siguen visibles sin alterar su orden original.
*/
const GAMES_PER_BATCH = 24;
const idealVisibleLimit = ref(GAMES_PER_BATCH);
const otherVisibleLimit = ref(GAMES_PER_BATCH);

const limitGamesPreservingSelected = (games: Game[], limit: number): Game[] =>
    games.filter(
        (game, index) => index < limit || form.candidate_ids.includes(game.id),
    );

const displayedIdealGames = computed(() =>
    limitGamesPreservingSelected(
        visibleIdealGames.value,
        idealVisibleLimit.value,
    ),
);

const displayedOtherGames = computed(() =>
    limitGamesPreservingSelected(
        visibleOtherGames.value,
        otherVisibleLimit.value,
    ),
);

watch(
    [
        gameSearch,
        suggestedOnly,
        gameDifficultyFilter,
        gameDurationFilter,
        gameModeFilter,
        gameSort,
        playerCount,
        () => [...form.collection_ids],
    ],
    () => {
        idealVisibleLimit.value = GAMES_PER_BATCH;
        otherVisibleLimit.value = GAMES_PER_BATCH;
    },
    { deep: true },
);

/*
|--------------------------------------------------------------------------
| Cambio de jugadores y colecciones
|--------------------------------------------------------------------------
*/

watch([playerCount, () => [...form.collection_ids]], () => {
    // Actualizamos la presentación, pero no eliminamos candidatos.
    // Las notas y expansiones permanecen hasta que el usuario
    // quite manualmente el juego.
    showOtherGames.value = false;
});

/*
|--------------------------------------------------------------------------
| Si quitamos un candidato limpiamos su información
|--------------------------------------------------------------------------
*/

watch(
    () => [...form.candidate_ids],
    (candidateIds) => {
        const selected = new Set(candidateIds);

        for (const gameId of Object.keys(form.candidate_notes)) {
            const id = Number(gameId);

            if (!selected.has(id)) {
                delete form.candidate_notes[id];
            }
        }

        for (const gameId of Object.keys(form.candidate_expansion_ids)) {
            const id = Number(gameId);

            if (!selected.has(id)) {
                delete form.candidate_expansion_ids[id];
            }
        }
    },
);

/*
|--------------------------------------------------------------------------
| Fecha
|--------------------------------------------------------------------------
*/

const submitPanel = ref<InstanceType<typeof PollCreateSubmit> | null>(null);
const saveConnectionError = ref('');

const handleSaveConnectionError = () => {
    saveConnectionError.value =
        'Comprueba tu conexión y vuelve a intentarlo. Conservaremos tus selecciones.';

    void nextTick(() => submitPanel.value?.focusError());

    return false;
};

const submit = () => {
    if (form.processing || refreshingProposals.value || !canCreatePoll.value) {
        return;
    }

    // El primer y segundo juego utilizan el mismo componente Vue.
    // Tras guardar correctamente, reconstruimos el formulario con
    // el parentPoll de la nueva página. Si hay errores, conservamos
    // las selecciones realizadas.
    if (props.parentPoll) {
        form.parent_poll_id = props.parentPoll.id;
        form.create_second_game = false;
    }

    saveConnectionError.value = '';

    form.transform((data) => ({
        ...data,
        parent_poll_id: props.parentPoll?.id ?? null,
        meetup_id: props.meetupSource?.id ?? null,
        meetup_slot: props.meetupSource?.slot ?? null,
        create_second_game:
            props.parentPoll || props.meetupSource
                ? false
                : data.create_second_game,
    })).post(
        props.meetupSource
            ? '/polls?from=meetup'
            : `/polls${pollBackQuery.value}`,
        {
            preserveState: 'errors',
            preserveScroll: 'errors',
            onError: async () => {
                await nextTick();
                submitPanel.value?.focusError();
            },
            onNetworkError: handleSaveConnectionError,
        },
    );
};

useUnsavedChanges(() => form.isDirty);
</script>

<template>
    <Head :title="parentPoll ? 'Segundo juego' : 'Nueva votación'" />

    <AppLayout>
        <div
            id="poll-start"
            class="clover-premium poll-form-premium mx-auto box-border w-full max-w-7xl min-w-0 px-4 py-4 sm:px-6 sm:py-6"
        >
            <Link
                :href="
                    meetupSource
                        ? `/meetups/${meetupSource.id}#preparar-juegos`
                        : parentPoll
                          ? `/polls/${parentPoll.id}${pollBackQuery}`
                          : returnUrl
                "
                class="-my-3 inline-block py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                {{
                    parentPoll && !meetupSource
                        ? '← Volver al primer juego'
                        : `← ${backLabel(
                              meetupSource
                                  ? `/meetups/${meetupSource.id}`
                                  : returnUrl,
                          )}`
                }}
            </Link>

            <!-- CABECERA -->

            <PollCreateHeader
                :parent-poll="parentPoll ?? null"
                :meetup-source="meetupSource ?? null"
                :selected-candidate-name="
                    initialCandidate &&
                    form.candidate_ids.includes(initialCandidate.id)
                        ? initialCandidate.name
                        : null
                "
            />

            <PollCreateProgressNav
                :collection-count="form.collection_ids.length"
                :player-count="playerCount"
                :candidate-count="form.candidate_ids.length"
            />

            <form
                class="mt-5 w-full min-w-0 space-y-6 sm:space-y-8"
                @submit.prevent="submit"
            >
                <!-- ================================================== -->
                <!-- NOMBRE                                             -->
                <!-- ================================================== -->

                <PollCreateBasics
                    v-model:create-second-game="form.create_second_game"
                    v-model:name="form.name"
                    v-model:ranking-slots="form.ranking_slots"
                    :processing="form.processing"
                    :parent-poll="parentPoll ?? null"
                    :from-meetup="!!meetupSource"
                    :maximum-ranking-slots="maximumRankingSlots"
                    :ranking-description="rankingDescription"
                    :player-count="form.player_ids.length"
                    :candidate-count="form.candidate_ids.length"
                    :name-error="form.errors.name"
                    :ranking-error="form.errors.ranking_slots"
                />

                <!-- ================================================== -->
                <!-- COLECCIONES                                        -->
                <!-- ================================================== -->

                <PollCreateCollections
                    v-model:collection-ids="form.collection_ids"
                    :processing="form.processing"
                    :collections="collections"
                    :available-count="availableGames.length"
                    :error="form.errors.collection_ids"
                />

                <!-- ================================================== -->
                <!-- JUGADORES                                          -->
                <!-- ================================================== -->

                <PollCreatePlayers
                    :processing="form.processing"
                    :players="players"
                    :selected-ids="form.player_ids"
                    :error="form.errors.player_ids"
                    @toggle="togglePlayer"
                />

                <PollCreateUnavailableNotice
                    v-if="unavailableCandidateGames.length"
                    :processing="form.processing"
                    :games="unavailableCandidateGames"
                    :player-count="playerCount"
                    :selected-collection-ids="form.collection_ids"
                    @remove="removeCandidate"
                />

                <!-- ================================================== -->
                <!-- CANDIDATOS                                         -->
                <!-- ================================================== -->

                <!-- Paso 3 aún bloqueado: así la numeración no salta del 2 al 4. -->
                <section
                    :inert="form.processing"
                    v-if="playerCount < 2"
                    class="premium-panel box-border w-full min-w-0 rounded-2xl p-4 opacity-70 sm:p-6"
                    aria-disabled="true"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-zinc-100 font-black text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400"
                        >
                            3
                        </div>

                        <div>
                            <p
                                class="font-bold text-zinc-900 dark:text-zinc-100"
                            >
                                Elige los juegos
                            </p>

                            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                                Selecciona al menos 2 jugadores para ver los
                                juegos que encajan.
                            </p>
                        </div>
                    </div>
                </section>

                <section
                    :inert="form.processing"
                    id="poll-candidates"
                    v-if="playerCount >= 2"
                    class="premium-panel box-border w-full min-w-0 scroll-mt-24 rounded-2xl p-4 sm:p-6"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="premium-primary flex size-9 shrink-0 items-center justify-center rounded-full font-black"
                        >
                            3
                        </div>

                        <div>
                            <p
                                ref="gameFiltersHeading"
                                tabindex="-1"
                                class="font-bold text-zinc-900 dark:text-zinc-100"
                            >
                                Elige los juegos
                            </p>

                            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                                Partimos de los ideales, pero puedes añadir
                                cualquier juego compatible.
                            </p>
                        </div>
                    </div>

                    <PollCreateGameSearch
                        ref="gameSearchBox"
                        v-model:search="gameSearch"
                        v-model:suggested-only="suggestedOnly"
                        :has-meetup="!!meetupSource"
                        :proposed-count="proposedGames.length"
                        :pending-proposed-count="pendingProposedGames.length"
                        :processing="form.processing"
                        :refreshing-proposals="refreshingProposals"
                        :refresh-message="proposalsRefreshMessage"
                        :can-include-collections="
                            proposalCollectionIds.length >
                            form.collection_ids.length
                        "
                        :has-active-filters="hasActiveGameFilters"
                        :found-count="
                            visibleIdealGames.length + visibleOtherGames.length
                        "
                        @add-proposed="addProposedGames"
                        @refresh-proposals="refreshProposals"
                        @include-collections="includeProposalCollections"
                    />

                    <PollCreateGameFilters
                        v-model:open="showAdvancedFilters"
                        v-model:difficulty="gameDifficultyFilter"
                        v-model:duration="gameDurationFilter"
                        v-model:mode="gameModeFilter"
                        v-model:sort="gameSort"
                        :active-count="advancedFilterCount"
                        :has-active-filters="hasActiveGameFilters"
                        :loading-recommendations="recommendationsLoading"
                        :recommendations-error="recommendationsError"
                        :no-group-history="
                            groupRecommendations.length > 0 && !hasGroupHistory
                        "
                        @clear="clearGameFilters"
                        @retry="loadGroupRecommendations"
                    />

                    <PollCreateSelectedGames
                        :games="selectedCandidateGames"
                        :count="form.candidate_ids.length"
                        @clear="clearCandidates"
                        @remove="removeCandidate"
                    />

                    <div
                        v-if="
                            hasCompatibleGames &&
                            hasActiveGameFilters &&
                            !visibleIdealGames.length &&
                            !visibleOtherGames.length
                        "
                        class="mt-6 rounded-xl border border-dashed border-zinc-300 bg-zinc-50 p-5 text-center dark:border-zinc-700 dark:bg-zinc-900"
                    >
                        <p class="font-bold text-zinc-800 dark:text-zinc-100">
                            No hay juegos que coincidan con los filtros.
                        </p>
                        <button
                            type="button"
                            class="mt-2 text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                            @click="clearGameFilters"
                        >
                            Limpiar filtros
                        </button>
                    </div>

                    <!-- IDEALES                                        -->
                    <!-- ============================================== -->
                    <PollCreateIdealGames
                        v-model:candidate-ids="form.candidate_ids"
                        :games="visibleIdealGames"
                        :displayed-games="displayedIdealGames"
                        :errors="form.errors"
                        :player-count="playerCount"
                        :broken-cover-ids="brokenCoverIds"
                        :game-suggestions="gameSuggestions"
                        :recommendation-for="recommendationFor"
                        :expansion-ids="form.candidate_expansion_ids"
                        :notes="form.candidate_notes"
                        @cover-error="markCoverAsBroken"
                        @expansion="setCandidateExpansion"
                        @note="setCandidateNote"
                        @more="idealVisibleLimit += GAMES_PER_BATCH"
                    />

                    <div
                        v-if="!hasCompatibleGames"
                        class="mt-6 rounded-xl border border-dashed border-zinc-300 bg-zinc-50 p-5 dark:border-zinc-700 dark:bg-zinc-900"
                    >
                        <p class="font-bold text-zinc-800 dark:text-zinc-100">
                            {{
                                !form.collection_ids.length
                                    ? 'Selecciona una colección para ver sus juegos.'
                                    : `No hay juegos para ${playerCount} jugadores en las colecciones seleccionadas.`
                            }}
                        </p>
                        <p
                            v-if="form.collection_ids.length"
                            class="mt-2 text-sm text-zinc-600 dark:text-zinc-300"
                        >
                            Cambia los participantes o selecciona otra
                            colección.
                        </p>
                    </div>

                    <!-- ============================================== -->
                    <!-- OTROS                                          -->
                    <!-- ============================================== -->

                    <PollCreateOtherGames
                        v-model:candidate-ids="form.candidate_ids"
                        v-model:show-other-games="showOtherGames"
                        :games="visibleOtherGames"
                        :displayed-games="displayedOtherGames"
                        :can-collapse="
                            idealGames.length > 0 && !hasActiveGameFilters
                        "
                        :display="displayOtherGames"
                        :player-count="playerCount"
                        :broken-cover-ids="brokenCoverIds"
                        :game-suggestions="gameSuggestions"
                        :recommendation-for="recommendationFor"
                        :expansion-ids="form.candidate_expansion_ids"
                        :notes="form.candidate_notes"
                        @cover-error="markCoverAsBroken"
                        @expansion="setCandidateExpansion"
                        @note="setCandidateNote"
                        @more="otherVisibleLimit += GAMES_PER_BATCH"
                    />

                    <InputError :message="form.errors.candidate_ids" />
                </section>

                <!-- MÍNIMO -->

                <p
                    v-if="playerCount >= 2 && form.candidate_ids.length < 1"
                    class="rounded-xl bg-orange-100 p-4 text-sm font-semibold text-orange-800 dark:bg-orange-950/40 dark:text-orange-300"
                >
                    Selecciona al menos 1 juego candidato para crear la
                    votación.
                </p>

                <!-- ================================================== -->
                <!-- 4. REVISAR                                         -->
                <!-- ================================================== -->

                <PollCreateReview
                    :processing="form.processing"
                    :is-second-game="!!parentPoll"
                    :create-second-game="form.create_second_game"
                    :ranking-description="rankingDescription"
                    :automatic-ranking="form.ranking_slots === null"
                    :collections="selectedCollections"
                    :players="selectedPlayers"
                    :candidate-count="form.candidate_ids.length"
                    :games="selectedCandidateGames"
                    :broken-cover-ids="brokenCoverIds"
                    :expansion-name="selectedExpansionName"
                    :can-create="canCreatePoll"
                    :issues="pollReadinessIssues"
                    @cover-error="markCoverAsBroken"
                />

                <!-- CREAR -->

                <PollCreateSubmit
                    ref="submitPanel"
                    :processing="form.processing"
                    :refreshing="refreshingProposals"
                    :can-create="canCreatePoll"
                    :is-second-game="!!parentPoll"
                    :create-second-game="form.create_second_game"
                    :has-errors="form.hasErrors"
                    :errors="Object.values(form.errors)"
                    :connection-error="saveConnectionError"
                />
            </form>

            <!-- Mismo indicador circular del catálogo, sin restaurar la posición
                 anterior al iniciar una votación nueva. -->
            <ScrollToTopProgress
                :remember-position="false"
                compact-on-mobile
                hide-near-bottom
                :hide-near-bottom-distance="96"
            />
        </div>
    </AppLayout>
</template>

<!-- Mantiene estable el espacio de la barra de desplazamiento cuando
     aparecen los juegos al seleccionar al segundo participante. -->
<style>
html {
    scrollbar-gutter: stable;
}
</style>
