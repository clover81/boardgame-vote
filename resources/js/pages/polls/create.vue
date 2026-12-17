<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLabel } from '@/lib/back-link';
import { playerNameColor } from '@/lib/player-colors';
import { getPollBackPath } from '@/lib/poll-return';
import { gameSearchTerms } from '@/lib/search-text';
import { matchesPollGameFilters } from '@/lib/poll-game-filters';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import {
    BuildingComplexPlus,
    CalendarHeart,
    UsersRound,
    HourglassCog,
    BrainCog,
    Plus,
} from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';

interface Player {
    id: number;
    name: string;
}

interface Expansion {
    id: number;
    name: string;
}

interface Collection {
    id: number;
    name: string;

    is_default: boolean;

    games_count: number;
}

interface Game {
    id: number;
    name: string;
    image_url: string | null;

    min_players: number;
    max_players: number;

    min_playtime: number | null;
    max_playtime: number | null;

    complexity: string | number | null;
    game_mode: string | null;
    game_modes: string[];

    collection_ids: number[];

    ideal_player_counts: number[];

    total_plays: number;
    last_played_at: string | null;

    expansions: Expansion[];
}

interface GroupRecommendation {
    game_id: number;
    rank: number;
    group_plays: number;
    familiar_players: number;
    selected_players: number;
    total_plays: number;
    last_group_played_at: string | null;
    last_selected_played_at: string | null;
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

const suggestedRankingSlots = computed(() => {
    const candidates = form.candidate_ids.length;
    const participants = form.player_ids.length;

    if (candidates <= 2) return 1;
    if (
        (candidates >= 5 && participants >= 5) ||
        (candidates >= 6 && participants >= 4)
    )
        return 3;
    return 2;
});

const maximumRankingSlots = computed(() =>
    Math.max(1, Math.min(3, form.candidate_ids.length - 1)),
);

const effectiveRankingSlots = computed(
    () => form.ranking_slots ?? suggestedRankingSlots.value,
);

const rankingDescription = computed(() => {
    switch (effectiveRankingSlots.value) {
        case 1:
            return 'Una preferencia: 1 punto.';
        case 2:
            return 'Dos preferencias: 2 y 1 puntos.';
        default:
            return 'Tres preferencias: 3, 2 y 1 puntos.';
    }
});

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
const pollReadinessIssues = computed(() => {
    const issues: Array<{
        key: string;
        href: string;
        message: string;
    }> = [];

    if (!form.name.trim()) {
        issues.push({
            key: 'name',
            href: '#poll-name',
            message: 'Escribe el nombre de la votación.',
        });
    }

    if (form.collection_ids.length === 0) {
        issues.push({
            key: 'collections',
            href: '#poll-collections',
            message: 'Selecciona al menos una colección.',
        });
    }

    if (form.player_ids.length < 2) {
        issues.push({
            key: 'players',
            href: '#poll-players',
            message: 'Selecciona al menos 2 jugadores.',
        });
    }

    if (
        form.collection_ids.length > 0 &&
        form.player_ids.length >= 2 &&
        form.candidate_ids.length === 0
    ) {
        issues.push({
            key: 'candidates',
            href: '#poll-candidates',
            message: 'Añade al menos un juego candidato.',
        });
    }

    if (
        form.collection_ids.length > 0 &&
        form.player_ids.length >= 2 &&
        unavailableCandidateGames.value.length > 0
    ) {
        issues.push({
            key: 'incompatible',
            href: '#poll-candidates',
            message:
                'Revisa los juegos candidatos que ya no son compatibles con los jugadores o colecciones seleccionados.',
        });
    }

    return issues;
});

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

const groupRecommendations = ref<GroupRecommendation[]>([]);
const recommendationsLoading = ref(false);
const recommendationsError = ref('');

const recommendationByGame = computed(() => {
    return new Map(
        groupRecommendations.value.map((recommendation) => [
            recommendation.game_id,
            recommendation,
        ]),
    );
});

const hasGroupHistory = computed(() =>
    groupRecommendations.value.some(
        (recommendation) => recommendation.familiar_players > 0,
    ),
);

const groupRecommendationText = (gameId: number): string => {
    const recommendation = recommendationByGame.value.get(gameId);

    if (!recommendation) {
        return '';
    }

    if (recommendation.familiar_players === 0) {
        return 'Sin partidas registradas con estos jugadores.';
    }

    if (recommendation.group_plays === 0) {
        const players = recommendation.familiar_players;
        const groupSize = recommendation.selected_players;

        return players === 1
            ? `Lo ha jugado 1 de ${groupSize}. El grupo aún no lo ha jugado junto.`
            : `Lo han jugado ${players} de ${groupSize}. El grupo aún no lo ha jugado junto.`;
    }

    return `Este grupo lo ha jugado ${recommendation.group_plays} ${recommendation.group_plays === 1 ? 'vez' : 'veces'}.`;
};

const gameSort = ref<
    | 'name'
    | 'group_history'
    | 'never_first'
    | 'longest_unplayed'
    | 'most_played'
    | 'least_played'
>('name');

let recommendationRequest: AbortController | null = null;

const cancelGroupRecommendationRequest = () => {
    recommendationRequest?.abort();
    recommendationRequest = null;
};

const loadGroupRecommendations = async () => {
    cancelGroupRecommendationRequest();

    if (form.player_ids.length < 2 || form.collection_ids.length === 0) {
        groupRecommendations.value = [];
        recommendationsLoading.value = false;
        recommendationsError.value = '';
        return;
    }

    const request = new AbortController();
    recommendationRequest = request;

    recommendationsLoading.value = true;
    recommendationsError.value = '';

    const params = new URLSearchParams();

    for (const playerId of form.player_ids) {
        params.append('player_ids[]', String(playerId));
    }

    for (const collectionId of form.collection_ids) {
        params.append('collection_ids[]', String(collectionId));
    }

    try {
        const response = await fetch(
            `/polls/recommendations?${params.toString()}`,
            {
                signal: request.signal,
                headers: {
                    Accept: 'application/json',
                },
            },
        );

        const data = await response.json();

        if (request.signal.aborted) {
            return;
        }

        if (!response.ok) {
            recommendationsError.value =
                data?.message ?? 'No se ha podido calcular la recomendación.';
            groupRecommendations.value = [];
            return;
        }

        groupRecommendations.value = data.recommendations ?? [];
    } catch {
        if (request.signal.aborted) {
            return;
        }

        recommendationsError.value =
            'No se ha podido calcular la recomendación del grupo.';
        groupRecommendations.value = [];
    } finally {
        if (recommendationRequest === request) {
            recommendationRequest = null;
            recommendationsLoading.value = false;
        }
    }
};

let recommendationTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    [() => [...form.player_ids], () => [...form.collection_ids], gameSort],
    () => {
        if (recommendationTimer !== null) {
            clearTimeout(recommendationTimer);
            recommendationTimer = null;
        }

        cancelGroupRecommendationRequest();
        recommendationsLoading.value = false;
        groupRecommendations.value = [];
        recommendationsError.value = '';

        if (gameSort.value !== 'group_history') {
            return;
        }

        recommendationTimer = setTimeout(() => {
            recommendationTimer = null;
            void loadGroupRecommendations();
        }, 250);
    },
    { deep: true },
);

onUnmounted(() => {
    if (recommendationTimer !== null) {
        clearTimeout(recommendationTimer);
    }

    cancelGroupRecommendationRequest();
});

const playerCount = computed(() => {
    return form.player_ids.length;
});

/*
|--------------------------------------------------------------------------
| Juegos disponibles según las colecciones
|--------------------------------------------------------------------------
|
| Si un juego aparece en dos colecciones,
| props.games solo contiene una instancia,
| por lo que no se duplica.
|
*/

const availableGames = computed(() => {
    if (form.collection_ids.length === 0) {
        return [];
    }

    return props.games.filter((game) =>
        game.collection_ids.some((collectionId) =>
            form.collection_ids.includes(collectionId),
        ),
    );
});

/*
|--------------------------------------------------------------------------
| Juegos ideales
|--------------------------------------------------------------------------
*/

const idealGames = computed(() => {
    if (playerCount.value === 0) {
        return [];
    }

    return availableGames.value.filter(
        (game) =>
            game.ideal_player_counts.includes(playerCount.value) &&
            playerCount.value >= game.min_players &&
            playerCount.value <= game.max_players,
    );
});

/*
|--------------------------------------------------------------------------
| Otros compatibles
|--------------------------------------------------------------------------
*/

const otherGames = computed(() => {
    if (playerCount.value === 0) {
        return [];
    }

    return availableGames.value.filter((game) => {
        const isIdeal = game.ideal_player_counts.includes(playerCount.value);

        const supports =
            playerCount.value >= game.min_players &&
            playerCount.value <= game.max_players;

        return !isIdeal && supports;
    });
});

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

const sortGames = (games: Game[]): Game[] => {
    const result = [...games];

    if (gameSort.value === 'group_history') {
        return result.sort((a, b) => {
            const aRecommendation = recommendationByGame.value.get(a.id);
            const bRecommendation = recommendationByGame.value.get(b.id);

            // Los juegos sin recomendación quedan al final.
            const aRank = aRecommendation?.rank ?? 999999;
            const bRank = bRecommendation?.rank ?? 999999;

            if (aRank !== bRank) {
                return aRank - bRank;
            }

            return a.name.localeCompare(b.name, 'es');
        });
    }

    if (gameSort.value === 'name') {
        return result.sort((a, b) => a.name.localeCompare(b.name, 'es'));
    }

    if (gameSort.value === 'never_first') {
        return result.sort((a, b) => {
            if (a.total_plays === 0 && b.total_plays !== 0) {
                return -1;
            }

            if (a.total_plays !== 0 && b.total_plays === 0) {
                return 1;
            }

            return a.name.localeCompare(b.name, 'es');
        });
    }

    if (gameSort.value === 'longest_unplayed') {
        return result.sort((a, b) => {
            if (!a.last_played_at && !b.last_played_at) {
                return a.name.localeCompare(b.name, 'es');
            }

            if (!a.last_played_at) {
                return -1;
            }

            if (!b.last_played_at) {
                return 1;
            }

            return (
                new Date(a.last_played_at).getTime() -
                new Date(b.last_played_at).getTime()
            );
        });
    }

    if (gameSort.value === 'most_played') {
        return result.sort((a, b) => {
            if (b.total_plays !== a.total_plays) {
                return b.total_plays - a.total_plays;
            }

            return a.name.localeCompare(b.name, 'es');
        });
    }

    return result.sort((a, b) => {
        if (a.total_plays !== b.total_plays) {
            return a.total_plays - b.total_plays;
        }

        return a.name.localeCompare(b.name, 'es');
    });
};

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

const addProposedGames = () => {
    form.candidate_ids = [
        ...form.candidate_ids,
        ...pendingProposedGames.value.map((game) => game.id),
    ];
};

/*
|--------------------------------------------------------------------------
| Buscador de juegos
|--------------------------------------------------------------------------
*/

const gameSearch = ref('');
const gameSearchInput = ref<HTMLInputElement | null>(null);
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
    gameSearchInput.value?.focus();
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

const preventSearchSubmit = (event: KeyboardEvent) => {
    if (!event.isComposing) {
        event.preventDefault();
    }
};

const clearGameFilters = async () => {
    gameSearch.value = '';
    suggestedOnly.value = false;
    gameDifficultyFilter.value = 'all';
    gameDurationFilter.value = 'all';
    gameModeFilter.value = 'all';

    await nextTick();
    gameFiltersHeading.value?.focus();
};

const revealCandidateOptions = async (event: Event) => {
    const input = event.currentTarget;

    if (!(input instanceof HTMLInputElement) || !input.checked) return;
    if (!window.matchMedia('(max-width: 639px)').matches) return;

    await nextTick();

    if (!input.isConnected || !input.checked) return;

    const card = input.closest('article');
    const options = card?.querySelector('[data-candidate-options]');

    if (!options) return;

    const rect = options.getBoundingClientRect();
    const availableBottom = window.innerHeight - 20;

    // Acompañar la expansión sin saltar al final de la tarjeta.
    const distance = Math.min(
        120,
        Math.max(0, Math.ceil(rect.bottom - availableBottom)),
    );

    if (distance < 8) return;

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    window.scrollBy({
        top: distance,
        behavior: reducedMotion ? 'instant' : 'smooth',
    });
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

const formatDate = (date: string | null): string => {
    if (!date) {
        return '';
    }

    return new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(`${date}T12:00:00`));
};

const saveError = ref<HTMLDivElement | null>(null);
const saveConnectionError = ref('');

const handleSaveConnectionError = () => {
    saveConnectionError.value =
        'Comprueba tu conexión y vuelve a intentarlo. Conservaremos tus selecciones.';

    void nextTick(() => {
        saveError.value?.scrollIntoView({ block: 'center' });
        saveError.value?.focus({ preventScroll: true });
    });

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
                saveError.value?.scrollIntoView({ block: 'center' });
                saveError.value?.focus({ preventScroll: true });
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

            <div class="mt-4">
                <h1
                    class="premium-heading text-2xl font-black tracking-tight sm:text-3xl"
                >
                    {{
                        parentPoll
                            ? 'Segundo juego de la sesión'
                            : 'Nueva votación'
                    }}
                </h1>

                <p class="mt-2 text-zinc-500 dark:text-zinc-400">
                    {{
                        parentPoll
                            ? 'Puedes cambiar jugadores, colecciones y juegos. Los votos y resultados serán independientes.'
                            : 'Elige si vais a jugar uno o dos juegos y prepara los participantes y candidatos.'
                    }}
                </p>

                <div
                    v-if="meetupSource"
                    class="premium-panel mt-4 rounded-xl p-3 sm:p-4"
                >
                    <p
                        class="premium-heading flex items-center gap-2 font-black"
                    >
                        <CalendarHeart
                            class="size-5 shrink-0"
                            aria-hidden="true"
                        />
                        Desde tu partida
                    </p>
                    <p
                        class="premium-metadata mt-2 text-sm font-semibold wrap-anywhere"
                    >
                        {{ meetupSource.name }} ·
                        {{
                            meetupSource.slot === 1
                                ? 'Primera partida'
                                : 'Segunda partida'
                        }}
                    </p>
                    <p class="mt-2 text-sm leading-6">
                        Hemos preseleccionado
                        {{ meetupSource.player_ids.length }}
                        jugadores que han confirmado su asistencia. Puedes
                        ajustar la selección antes de crear la votación.
                    </p>
                    <p
                        v-if="meetupSource.player_ids.length < 2"
                        class="mt-2 text-sm font-semibold text-amber-700 dark:text-amber-300"
                    >
                        Necesitas al menos dos jugadores para crear la votación.
                    </p>
                </div>

                <p
                    v-if="
                        initialCandidate &&
                        form.candidate_ids.includes(initialCandidate.id)
                    "
                    class="mt-3 text-sm font-semibold wrap-anywhere text-violet-800 dark:text-violet-200"
                >
                    Candidato seleccionado: {{ initialCandidate.name }}
                </p>
            </div>

            <!-- Resumen persistente de la preparación de la votación. -->
            <nav
                aria-label="Progreso de creación de la votación"
                class="sticky top-2 z-30 mt-4 min-w-0 rounded-2xl border border-zinc-200 bg-white/95 p-2 shadow-md backdrop-blur sm:mt-6 sm:p-3 dark:border-zinc-700 dark:bg-zinc-950/95"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-1 text-xs font-bold sm:flex-nowrap sm:gap-2 sm:text-sm"
                >
                    <div
                        class="flex shrink-0 items-center gap-0.5 whitespace-nowrap sm:min-w-0 sm:flex-1 sm:gap-2"
                    >
                        <a
                            href="#poll-collections"
                            class="shrink-0 rounded-full px-1.5 py-3 transition hover:opacity-80 sm:px-3"
                            :class="
                                form.collection_ids.length
                                    ? 'bg-violet-100 text-brand-ink dark:bg-violet-950 dark:text-violet-200'
                                    : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300'
                            "
                        >
                            <span class="sm:hidden"
                                >{{ form.collection_ids.length ? '✓' : '1' }}
                                Colec. · {{ form.collection_ids.length }}</span
                            >
                            <span class="hidden sm:inline"
                                >{{ form.collection_ids.length ? '✓' : '1' }}
                                Colecciones ·
                                {{ form.collection_ids.length }}</span
                            >
                        </a>
                        <a
                            href="#poll-players"
                            class="shrink-0 rounded-full px-1.5 py-3 transition hover:opacity-80 sm:px-3"
                            :class="
                                playerCount >= 2
                                    ? 'bg-violet-100 text-brand-ink dark:bg-violet-950 dark:text-violet-200'
                                    : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300'
                            "
                        >
                            <span class="sm:hidden"
                                >{{ playerCount >= 2 ? '✓' : '2' }} Jug. ·
                                {{ playerCount }}</span
                            >
                            <span class="hidden sm:inline"
                                >{{ playerCount >= 2 ? '✓' : '2' }} Jugadores ·
                                {{ playerCount }}</span
                            >
                        </a>
                        <a
                            :href="
                                playerCount >= 2
                                    ? '#poll-candidates'
                                    : '#poll-players'
                            "
                            class="shrink-0 rounded-full px-1.5 py-3 transition hover:opacity-80 sm:px-3"
                            :class="
                                form.candidate_ids.length
                                    ? 'bg-violet-100 text-brand-ink dark:bg-violet-950 dark:text-violet-200'
                                    : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300'
                            "
                        >
                            {{ form.candidate_ids.length ? '✓' : '3' }} Juegos ·
                            {{ form.candidate_ids.length }}
                        </a>
                    </div>
                    <a
                        href="#poll-review"
                        class="shrink-0 rounded-lg bg-violet-100 px-2 py-3 whitespace-nowrap text-brand-ink hover:bg-violet-200 dark:bg-zinc-800 dark:text-highlight-ink dark:hover:bg-zinc-700"
                    >
                        Revisar ↓
                    </a>
                </div>
            </nav>

            <form
                class="mt-5 w-full min-w-0 space-y-6 sm:space-y-8"
                @submit.prevent="submit"
            >
                <!-- ================================================== -->
                <!-- NOMBRE                                             -->
                <!-- ================================================== -->

                <section
                    :inert="form.processing"
                    class="premium-panel box-border w-full min-w-0 scroll-mt-24 rounded-2xl p-4 sm:p-6"
                >
                    <div
                        v-if="parentPoll"
                        class="mb-5 rounded-xl border border-violet-200 bg-violet-50 p-4 dark:border-violet-900 dark:bg-violet-950/20"
                    >
                        <p
                            class="font-bold text-brand-ink dark:text-highlight-ink"
                        >
                            Juego 2 de 2
                        </p>
                        <p
                            class="mt-1 text-sm text-zinc-600 dark:text-zinc-300"
                        >
                            La primera votación, «{{ parentPoll.name }}», ya
                            está creada como borrador.
                            {{
                                meetupSource
                                    ? 'Los jugadores se han seleccionado según la asistencia a la segunda partida. Puedes modificarlos.'
                                    : 'Hemos preseleccionado sus jugadores y colecciones; puedes modificarlos para este segundo juego.'
                            }}
                        </p>
                        <p
                            class="mt-2 text-sm text-zinc-600 dark:text-zinc-300"
                        >
                            Los candidatos se eligen de nuevo y no se comparten
                            los votos.
                        </p>
                    </div>

                    <fieldset v-else-if="!meetupSource" class="mb-5">
                        <legend
                            class="font-bold text-zinc-900 dark:text-zinc-100"
                        >
                            ¿Cuántos juegos vais a jugar?
                        </legend>
                        <div class="mt-3 grid grid-cols-2 gap-2 sm:gap-3">
                            <label
                                class="flex min-h-14 min-w-0 cursor-pointer items-center justify-center gap-2 rounded-xl border px-2 py-3 transition-colors focus-within:ring-2 focus-within:ring-violet-400 sm:min-h-16 sm:gap-3 sm:p-4"
                                :class="
                                    !form.create_second_game
                                        ? 'border-brand bg-violet-50 dark:bg-violet-950/30'
                                        : 'border-zinc-300 dark:border-zinc-700'
                                "
                            >
                                <input
                                    v-model="form.create_second_game"
                                    type="radio"
                                    :value="false"
                                    class="size-5 accent-brand"
                                />
                                <span class="font-bold">1 juego</span>
                            </label>
                            <label
                                class="flex min-h-14 min-w-0 cursor-pointer items-center justify-center gap-2 rounded-xl border px-2 py-3 transition-colors focus-within:ring-2 focus-within:ring-violet-400 sm:min-h-16 sm:gap-3 sm:p-4"
                                :class="
                                    form.create_second_game
                                        ? 'border-brand bg-violet-50 dark:bg-violet-950/30'
                                        : 'border-zinc-300 dark:border-zinc-700'
                                "
                            >
                                <input
                                    v-model="form.create_second_game"
                                    type="radio"
                                    :value="true"
                                    class="size-5 accent-brand"
                                />
                                <span class="font-bold">2 juegos</span>
                            </label>
                        </div>
                        <p
                            class="mt-3 text-sm text-zinc-600 dark:text-zinc-400"
                        >
                            {{
                                form.create_second_game
                                    ? 'Primero prepararás el juego 1. Después elegirás participantes y candidatos para el juego 2.'
                                    : 'Crearás una única votación.'
                            }}
                        </p>
                    </fieldset>

                    <label for="poll-name" class="mb-2 block font-semibold">
                        Nombre de la votación
                    </label>

                    <input
                        id="poll-name"
                        v-model="form.name"
                        type="text"
                        class="premium-control min-h-11 w-full rounded-xl px-3 py-3"
                        placeholder="Votación del domingo"
                    />

                    <InputError :message="form.errors.name" />

                    <div
                        class="mt-5 rounded-xl border border-violet-200 p-4 dark:border-violet-900"
                    >
                        <label for="poll-ranking-slots" class="block font-bold">
                            Sistema de puntuación
                        </label>

                        <p
                            class="mt-1 text-sm text-zinc-600 dark:text-zinc-400"
                        >
                            Se recomienda automáticamente según el número de
                            participantes y juegos candidatos.
                        </p>

                        <select
                            id="poll-ranking-slots"
                            v-model="form.ranking_slots"
                            class="premium-control mt-3 min-h-11 w-full rounded-xl px-3 py-3"
                        >
                            <option :value="null">
                                Automático (recomendado)
                            </option>
                            <option :value="1">
                                Una preferencia · 1 punto
                            </option>
                            <option
                                :value="2"
                                :disabled="maximumRankingSlots < 2"
                            >
                                Dos preferencias · 2 y 1 puntos
                            </option>
                            <option
                                :value="3"
                                :disabled="maximumRankingSlots < 3"
                            >
                                Tres preferencias · 3, 2 y 1 puntos
                            </option>
                        </select>

                        <p
                            class="mt-3 text-sm font-semibold text-brand-ink dark:text-highlight-ink"
                            role="status"
                        >
                            {{
                                form.ranking_slots === null
                                    ? 'Sistema recomendado: '
                                    : 'Sistema personalizado: '
                            }}
                            {{ rankingDescription }}
                        </p>

                        <p
                            class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
                        >
                            {{ form.player_ids.length }} participantes ·
                            {{ form.candidate_ids.length }} juegos candidatos.
                            La recomendación se actualiza mientras los
                            seleccionas.
                        </p>

                        <InputError :message="form.errors.ranking_slots" />
                    </div>
                </section>

                <!-- ================================================== -->
                <!-- COLECCIONES                                        -->
                <!-- ================================================== -->

                <section
                    :inert="form.processing"
                    id="poll-collections"
                    class="premium-panel box-border w-full min-w-0 scroll-mt-24 rounded-2xl p-4 sm:p-6"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="premium-primary flex size-9 shrink-0 items-center justify-center rounded-full font-black"
                        >
                            1
                        </div>

                        <div>
                            <p
                                class="font-bold text-zinc-900 dark:text-zinc-100"
                            >
                                Elige las colecciones
                            </p>

                            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                                Usaremos los juegos de todas las colecciones
                                seleccionadas.
                            </p>
                        </div>
                    </div>

                    <div class="mt-4 grid gap-2.5 sm:grid-cols-2 sm:gap-3">
                        <label
                            v-for="collection in collections"
                            :key="collection.id"
                            class="cursor-pointer"
                        >
                            <input
                                v-model="form.collection_ids"
                                type="checkbox"
                                :value="collection.id"
                                class="peer sr-only"
                            />

                            <div
                                class="rounded-xl border border-zinc-200 bg-white p-3 transition peer-checked:border-brand peer-checked:bg-violet-50 peer-focus-visible:ring-2 peer-focus-visible:ring-violet-500 sm:p-4 dark:border-zinc-800 dark:bg-zinc-900 dark:peer-checked:bg-violet-950/30"
                            >
                                <div
                                    class="flex items-center justify-between gap-3"
                                >
                                    <span
                                        class="font-bold text-zinc-900 dark:text-zinc-100"
                                    >
                                        {{ collection.name }}
                                    </span>

                                    <span
                                        v-if="collection.is_default"
                                        class="rounded-full bg-highlight px-2 py-1 text-xs font-bold text-black"
                                    >
                                        Principal
                                    </span>
                                </div>

                                <p
                                    class="mt-2 text-sm text-zinc-500 dark:text-zinc-400"
                                >
                                    <PlayingCardsFanIcon
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                        aria-hidden="true"
                                    />
                                    {{ collection.games_count }}
                                    {{
                                        collection.games_count === 1
                                            ? 'juego'
                                            : 'juegos'
                                    }}
                                    <span
                                        v-if="
                                            form.collection_ids.includes(
                                                collection.id,
                                            )
                                        "
                                        class="ml-1 inline-flex items-center rounded-full bg-highlight px-2 py-0.5 text-xs font-bold text-black"
                                    >
                                        ✓ Seleccionada
                                    </span>
                                </p>
                            </div>
                        </label>
                    </div>

                    <InputError :message="form.errors.collection_ids" />

                    <!-- RESUMEN -->

                    <div
                        v-if="form.collection_ids.length"
                        class="mt-5 rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900"
                    >
                        <p
                            class="text-sm font-semibold text-zinc-700 dark:text-zinc-300"
                        >
                            <PlayingCardsFanIcon
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                aria-hidden="true"
                            />
                            {{ availableGames.length }}

                            {{
                                availableGames.length === 1
                                    ? 'juego disponible'
                                    : 'juegos disponibles'
                            }}

                            entre las colecciones seleccionadas.
                        </p>
                    </div>

                    <div
                        v-else
                        class="mt-5 rounded-xl bg-orange-100 p-4 text-sm font-semibold text-orange-800 dark:bg-orange-950/30 dark:text-orange-300"
                    >
                        Selecciona al menos una colección.
                    </div>
                </section>

                <!-- ================================================== -->
                <!-- JUGADORES                                          -->
                <!-- ================================================== -->

                <section
                    :inert="form.processing"
                    id="poll-players"
                    class="premium-panel box-border w-full min-w-0 scroll-mt-24 rounded-2xl p-4 sm:p-6"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="premium-primary flex size-9 shrink-0 items-center justify-center rounded-full font-black"
                        >
                            2
                        </div>

                        <div>
                            <p
                                class="font-bold text-zinc-900 dark:text-zinc-100"
                            >
                                ¿Quién juega?
                            </p>

                            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                                El número de participantes determinará qué
                                juegos son ideales.
                            </p>
                        </div>
                    </div>

                    <!-- Tarjetas de tamaño fijo: seleccionar solo cambia colores y marca -->
                    <div
                        class="mt-4 grid w-full grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4"
                    >
                        <button
                            v-for="player in players"
                            :key="player.id"
                            type="button"
                            @click="togglePlayer(player.id)"
                            :aria-pressed="isPlayerSelected(player.id)"
                            class="relative box-border flex h-full min-h-14 w-full min-w-0 items-center gap-1.5 rounded-xl border-2 px-2 py-2 text-left transition-colors duration-150 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-highlight sm:h-16"
                            :class="
                                isPlayerSelected(player.id)
                                    ? 'border-brand bg-brand/15 dark:bg-brand/20'
                                    : 'border-zinc-200 bg-zinc-50 hover:border-zinc-400 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-600'
                            "
                        >
                            <span
                                class="min-w-0 flex-1 text-sm leading-snug font-bold text-zinc-900 sm:text-base dark:text-white"
                            >
                                <span
                                    :class="[
                                        'flex min-w-0 items-center gap-1.5',
                                        playerNameColor(player.name),
                                    ]"
                                    ><MeepleIcon
                                        class="h-3.5 w-3.5 shrink-0"
                                    /><span
                                        class="min-w-0 break-words hyphens-auto"
                                        >{{ player.name }}</span
                                    ></span
                                >
                            </span>

                            <!-- El check va en la esquina para no quitar ancho al nombre -->
                            <span
                                aria-hidden="true"
                                class="absolute -top-1.5 -right-1.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-highlight text-xs font-black text-black transition-opacity duration-150 sm:size-6"
                                :class="
                                    isPlayerSelected(player.id)
                                        ? 'opacity-100'
                                        : 'opacity-0'
                                "
                            >
                                ✓
                            </span>
                        </button>
                    </div>

                    <div
                        v-if="playerCount"
                        class="mt-5 inline-flex rounded-full bg-highlight px-4 py-2 font-bold text-black"
                    >
                        <UsersRound
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-black"
                            :stroke-width="2.2"
                            role="img"
                            aria-label="Jugadores"
                        />
                        {{ playerCount }}

                        {{ playerCount === 1 ? 'jugador' : 'jugadores' }}
                    </div>

                    <InputError :message="form.errors.player_ids" />
                </section>

                <div
                    :inert="form.processing"
                    v-if="unavailableCandidateGames.length"
                    role="status"
                    class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-amber-950 sm:p-5 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100"
                >
                    <p class="font-bold">
                        Hay {{ unavailableCandidateGames.length }}
                        {{
                            unavailableCandidateGames.length === 1
                                ? 'juego seleccionado que necesita revisión'
                                : 'juegos seleccionados que necesitan revisión'
                        }}.
                    </p>

                    <p class="mt-2 text-sm leading-6">
                        No hemos eliminado ninguno. Sus notas y expansiones
                        siguen guardadas en este formulario. Puedes ajustar
                        jugadores o colecciones para recuperarlos, o quitarlos
                        manualmente.
                    </p>

                    <ul class="mt-3 space-y-2">
                        <li
                            v-for="game in unavailableCandidateGames"
                            :key="game.id"
                            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-white/80 p-3 dark:border-amber-900 dark:bg-zinc-900"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-bold break-words">
                                    {{ game.name }}
                                </p>

                                <p class="mt-1 text-xs">
                                    {{
                                        playerCount < 2
                                            ? 'Selecciona al menos dos jugadores.'
                                            : !game.collection_ids.some((id) =>
                                                    form.collection_ids.includes(
                                                        id,
                                                    ),
                                                )
                                              ? 'Fuera de las colecciones seleccionadas.'
                                              : 'No compatible con el número actual de jugadores.'
                                    }}
                                </p>
                            </div>

                            <button
                                type="button"
                                class="min-h-11 shrink-0 rounded-xl border border-amber-400 px-4 py-2 text-sm font-bold hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 dark:hover:bg-amber-900/40"
                                @click="removeCandidate(game.id, $event)"
                            >
                                Quitar
                            </button>
                        </li>
                    </ul>

                    <p class="mt-3 text-sm font-semibold">
                        Resuelve estas incompatibilidades antes de crear la
                        votación.
                    </p>
                </div>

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

                    <!-- BUSCADOR DE JUEGOS -->
                    <div class="mt-5">
                        <label for="game-search" class="text-sm font-bold">
                            Buscar juego
                        </label>

                        <div class="relative mt-2">
                            <input
                                id="game-search"
                                ref="gameSearchInput"
                                v-model="gameSearch"
                                @keydown.enter="preventSearchSubmit"
                                type="search"
                                placeholder="Buscar por nombre: castillo blanco..."
                                class="premium-control min-h-11 w-full rounded-xl px-3 py-3"
                            />
                        </div>

                        <div
                            v-if="meetupSource"
                            class="mt-2 flex flex-wrap items-center gap-x-4"
                        >
                            <label
                                v-if="proposedGames.length"
                                class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm font-bold"
                            >
                                <input
                                    v-model="suggestedOnly"
                                    type="checkbox"
                                    class="size-4 accent-brand"
                                />
                                Solo juegos sugeridos
                            </label>
                            <button
                                v-if="pendingProposedGames.length"
                                type="button"
                                :disabled="form.processing"
                                class="premium-secondary inline-flex min-h-11 items-center gap-1.5 rounded-xl px-3 text-sm font-bold disabled:opacity-50"
                                @click="addProposedGames"
                            >
                                <Plus
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{
                                    pendingProposedGames.length === 1
                                        ? 'Añadir el sugerido'
                                        : `Añadir los ${pendingProposedGames.length} sugeridos`
                                }}
                            </button>
                            <button
                                type="button"
                                :disabled="
                                    refreshingProposals || form.processing
                                "
                                class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold disabled:opacity-50"
                                @click="refreshProposals"
                            >
                                {{
                                    refreshingProposals
                                        ? 'Actualizando…'
                                        : 'Actualizar propuestas'
                                }}
                            </button>
                        </div>
                        <p
                            v-if="proposalsRefreshMessage"
                            role="status"
                            class="premium-metadata mt-2 text-sm"
                        >
                            {{ proposalsRefreshMessage }}
                        </p>
                        <button
                            v-if="
                                proposalCollectionIds.length >
                                form.collection_ids.length
                            "
                            type="button"
                            class="premium-outline mt-2 min-h-11 rounded-xl px-3 text-sm font-bold"
                            @click="includeProposalCollections"
                        >
                            Incluir colecciones de los juegos sugeridos
                        </button>

                        <p
                            v-if="hasActiveGameFilters"
                            class="mt-2 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            {{
                                visibleIdealGames.length +
                                visibleOtherGames.length
                            }}
                            juegos encontrados
                        </p>
                    </div>

                    <!-- FILTROS DE JUEGOS -->
                    <button
                        type="button"
                        :aria-expanded="showAdvancedFilters"
                        aria-controls="poll-advanced-filters"
                        class="mt-3 flex w-full items-center justify-between rounded-xl border border-zinc-200 bg-zinc-50 px-4 py-3 text-left text-sm font-bold text-brand-ink sm:hidden dark:border-zinc-700 dark:bg-zinc-900 dark:text-highlight-ink"
                        @click="showAdvancedFilters = !showAdvancedFilters"
                    >
                        <span
                            >Filtros y orden
                            <span v-if="advancedFilterCount"
                                >({{ advancedFilterCount }} activos)</span
                            ></span
                        >
                        <span aria-hidden="true">{{
                            showAdvancedFilters ? '−' : '+'
                        }}</span>
                    </button>
                    <div
                        id="poll-advanced-filters"
                        :class="
                            showAdvancedFilters ? 'block' : 'hidden sm:block'
                        "
                    >
                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="text-sm font-bold">
                                    Dificultad
                                </label>

                                <select
                                    v-model="gameDifficultyFilter"
                                    class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-3"
                                >
                                    <option value="all">
                                        Todas las dificultades
                                    </option>
                                    <option value="easy">
                                        Ligero (hasta 2)
                                    </option>
                                    <option value="medium">
                                        Medio (más de 2 hasta 3)
                                    </option>
                                    <option value="hard">
                                        Experto (más de 3)
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label class="text-sm font-bold">
                                    Duración máxima
                                </label>

                                <select
                                    v-model="gameDurationFilter"
                                    class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-3"
                                >
                                    <option value="all">
                                        Cualquier duración
                                    </option>
                                    <option value="30">Hasta 30 minutos</option>
                                    <option value="60">Hasta 60 minutos</option>
                                    <option value="90">Hasta 90 minutos</option>
                                    <option value="120">
                                        Hasta 120 minutos
                                    </option>
                                    <option value="180">
                                        Hasta 180 minutos
                                    </option>
                                </select>
                            </div>
                        </div>

                        <!-- FILTRO DE MODALIDAD -->
                        <div class="mt-4">
                            <label class="text-sm font-bold">
                                Modalidad de juego
                            </label>

                            <select
                                v-model="gameModeFilter"
                                class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-3"
                            >
                                <option value="all">
                                    Todas las modalidades
                                </option>

                                <option value="competitive">Competitivo</option>

                                <option value="cooperative">Cooperativo</option>

                                <option value="semi_cooperative">
                                    Semicooperativo
                                </option>

                                <option value="unknown">Sin clasificar</option>
                            </select>
                        </div>

                        <button
                            v-if="hasActiveGameFilters"
                            type="button"
                            class="mt-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
                            @click="clearGameFilters"
                        >
                            Limpiar filtros
                        </button>

                        <!-- ORDEN -->

                        <div class="mt-5 max-w-sm">
                            <label class="text-sm font-bold">
                                Ordenar juegos por
                            </label>

                            <select
                                v-model="gameSort"
                                class="premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-3"
                            >
                                <option value="name">Nombre</option>

                                <option value="group_history">
                                    ✨ Sugerencia del grupo
                                </option>

                                <option value="never_first">
                                    Nunca jugados primero
                                </option>

                                <option value="longest_unplayed">
                                    Hace más tiempo que no salen
                                </option>

                                <option value="most_played">Más jugados</option>

                                <option value="least_played">
                                    Menos jugados
                                </option>
                            </select>
                        </div>
                    </div>

                    <p
                        v-if="
                            gameSort === 'group_history' &&
                            recommendationsLoading
                        "
                        role="status"
                        class="mt-3 flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300"
                    >
                        <span
                            class="h-4 w-4 animate-spin rounded-full border-2 border-brand border-t-transparent"
                            aria-hidden="true"
                        ></span>
                        Calculando sugerencias para el grupo...
                    </p>
                    <div
                        v-else-if="
                            gameSort === 'group_history' && recommendationsError
                        "
                        class="mt-3 flex flex-wrap items-center gap-2 text-sm text-orange-700 dark:text-orange-300"
                    >
                        <span>{{ recommendationsError }}</span>
                        <button
                            type="button"
                            class="font-bold underline"
                            @click="loadGroupRecommendations"
                        >
                            Reintentar
                        </button>
                    </div>
                    <p
                        v-else-if="
                            gameSort === 'group_history' &&
                            groupRecommendations.length &&
                            !hasGroupHistory
                        "
                        role="status"
                        class="mt-3 text-sm text-zinc-600 dark:text-zinc-300"
                    >
                        No hay partidas registradas con estos jugadores y los
                        juegos compatibles. La sugerencia prioriza los títulos
                        menos jugados de tu colección.
                    </p>

                    <div
                        v-if="playerCount >= 2"
                        class="mt-6 flex flex-wrap items-center justify-between gap-3"
                    >
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">
                            <span
                                class="font-black text-brand-ink dark:text-highlight-ink"
                            >
                                {{ form.candidate_ids.length }}
                            </span>

                            juegos seleccionados
                        </p>

                        <div class="flex gap-2">
                            <button
                                v-if="form.candidate_ids.length"
                                type="button"
                                class="text-sm font-semibold text-zinc-500 hover:text-red-500 dark:text-zinc-400"
                                @click="clearCandidates"
                            >
                                Limpiar
                            </button>
                        </div>
                    </div>

                    <!-- ============================================== -->

                    <!-- CANDIDATOS SELECCIONADOS -->
                    <div
                        v-if="selectedCandidateGames.length"
                        class="mt-5 rounded-2xl border border-violet-200 bg-violet-50 p-4 dark:border-violet-900 dark:bg-violet-950/20"
                    >
                        <p
                            class="text-sm font-bold text-violet-900 dark:text-violet-200"
                        >
                            Juegos seleccionados ({{
                                selectedCandidateGames.length
                            }})
                        </p>

                        <p
                            class="mt-1 text-xs text-violet-700 dark:text-violet-300"
                        >
                            Pulsa la × para quitar un juego de la votación.
                        </p>

                        <div class="mt-3 flex flex-wrap gap-2">
                            <button
                                v-for="game in selectedCandidateGames"
                                :key="game.id"
                                type="button"
                                :aria-label="`Quitar ${game.name} de los candidatos`"
                                class="inline-flex max-w-full items-center gap-2 rounded-full border border-violet-200 bg-white px-3 py-2 text-xs font-bold text-violet-800 transition hover:border-red-300 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-600 dark:border-violet-800 dark:bg-zinc-900 dark:text-violet-200"
                                @click="removeCandidate(game.id, $event)"
                            >
                                <span class="max-w-[220px] truncate">
                                    {{ game.name }}
                                </span>
                                <span aria-hidden="true">×</span>
                            </button>
                        </div>
                    </div>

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
                    <div
                        v-if="visibleIdealGames.length"
                        class="mt-7 flex flex-wrap items-baseline justify-between gap-2"
                    >
                        <h2
                            class="text-lg font-black text-zinc-900 dark:text-zinc-100"
                        >
                            Ideales para {{ playerCount }} jugadores
                        </h2>
                        <span
                            class="text-sm font-semibold text-zinc-500 dark:text-zinc-400"
                            >{{ visibleIdealGames.length }} juegos</span
                        >
                    </div>

                    <div
                        v-if="visibleIdealGames.length"
                        class="mt-6 grid gap-4 sm:grid-cols-2"
                    >
                        <article
                            v-for="game in displayedIdealGames"
                            :key="game.id"
                            class="group relative flex min-w-0 items-start self-start overflow-hidden rounded-2xl border-2 shadow-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-violet-500/30 hover:border-violet-400 hover:shadow-lg hover:shadow-violet-500/10 motion-safe:hover:-translate-y-0.5 dark:hover:border-violet-400"
                            :class="
                                form.candidate_ids.includes(game.id)
                                    ? 'border-brand bg-violet-50/60 shadow-lg ring-2 shadow-violet-500/15 ring-brand/40 dark:border-violet-400 dark:bg-violet-950/20 dark:ring-violet-400/30'
                                    : 'border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900'
                            "
                        >
                            <!-- PORTADA -->

                            <div
                                v-if="
                                    game.image_url &&
                                    !brokenCoverIds.includes(game.id)
                                "
                                class="flex h-28 w-20 shrink-0 items-center justify-center overflow-hidden bg-zinc-100 p-2 sm:h-40 sm:w-28 dark:bg-zinc-800"
                            >
                                <img
                                    :src="game.image_url"
                                    :alt="game.name"
                                    loading="lazy"
                                    class="h-full w-full object-contain transition-transform duration-300 motion-safe:group-hover:scale-105"
                                    @error="markCoverAsBroken(game.id)"
                                />
                            </div>

                            <div
                                v-else
                                class="flex h-28 w-20 shrink-0 items-center justify-center bg-zinc-100 px-2 text-center text-xs text-zinc-400 sm:h-40 sm:w-28 dark:bg-zinc-800 dark:text-zinc-500"
                            >
                                Sin portada
                            </div>

                            <div class="min-w-0 flex-1 p-3 sm:p-4">
                                <!-- SELECCIÓN -->

                                <label
                                    class="flex cursor-pointer items-center gap-3"
                                >
                                    <input
                                        v-model="form.candidate_ids"
                                        type="checkbox"
                                        :value="game.id"
                                        @change="revealCandidateOptions"
                                        class="h-5 w-5 accent-brand"
                                    />

                                    <span
                                        class="min-w-0 text-base leading-snug font-bold break-words sm:text-lg"
                                    >
                                        {{ game.name }}
                                    </span>
                                </label>

                                <p
                                    v-if="gameSuggestions[game.id]?.length"
                                    class="mt-2 flex items-start gap-2 rounded-lg bg-violet-50 px-2.5 py-1.5 text-xs font-semibold wrap-anywhere text-violet-900 dark:bg-violet-950/40 dark:text-violet-200"
                                >
                                    <span
                                        class="shrink-0 rounded-full bg-violet-600 px-1.5 py-0.5 text-[11px] leading-none font-black text-white tabular-nums dark:bg-violet-300 dark:text-violet-950"
                                        :aria-label="`${gameSuggestions[game.id].length} ${gameSuggestions[game.id].length === 1 ? 'propuesta' : 'propuestas'}`"
                                        >{{
                                            gameSuggestions[game.id].length
                                        }}</span
                                    >
                                    <span>
                                        Propuesto por
                                        {{
                                            gameSuggestions[game.id].join(', ')
                                        }}
                                    </span>
                                </p>

                                <p
                                    v-if="
                                        gameSort === 'group_history' &&
                                        hasGroupHistory &&
                                        recommendationByGame.has(game.id)
                                    "
                                    class="mt-2 text-xs leading-relaxed text-zinc-600 dark:text-zinc-300"
                                >
                                    {{ groupRecommendationText(game.id) }}
                                </p>

                                <span
                                    v-if="form.candidate_ids.includes(game.id)"
                                    class="mt-2 inline-flex items-center gap-1 rounded-full bg-brand px-2.5 py-1 text-xs font-bold text-white shadow-sm shadow-violet-500/30 dark:bg-violet-400 dark:text-zinc-950"
                                >
                                    <span aria-hidden="true">✓</span>
                                    Seleccionado
                                </span>

                                <!-- DATOS -->

                                <div
                                    class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-500 dark:text-zinc-400"
                                >
                                    <span>
                                        <UsersRound
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                                            :stroke-width="2.2"
                                            role="img"
                                            aria-label="Jugadores"
                                        />
                                        {{ game.min_players }}–{{
                                            game.max_players
                                        }}
                                    </span>

                                    <span v-if="game.min_playtime">
                                        <HourglassCog
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#1D4ED8] dark:text-highlight-ink"
                                            :stroke-width="2.2"
                                            role="img"
                                            aria-label="Duración"
                                        />
                                        {{ game.min_playtime }}

                                        <template
                                            v-if="
                                                game.max_playtime &&
                                                game.max_playtime !==
                                                    game.min_playtime
                                            "
                                        >
                                            –{{ game.max_playtime }}
                                        </template>

                                        min
                                    </span>

                                    <span v-if="game.complexity !== null">
                                        <BrainCog
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#BE185D] dark:text-[#F9A8D4]"
                                            :stroke-width="2.2"
                                            role="img"
                                            aria-label="Complejidad"
                                        />
                                        {{ game.complexity }}/5
                                    </span>
                                </div>

                                <!-- HISTORIAL -->

                                <div
                                    class="mt-3 rounded-lg bg-zinc-50 px-3 py-2 dark:bg-zinc-800"
                                >
                                    <p
                                        v-if="game.total_plays === 0"
                                        class="text-sm font-semibold text-zinc-500 dark:text-zinc-400"
                                    >
                                        <PlayingCardsFanIcon
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                            aria-hidden="true"
                                        />
                                        Nunca jugado
                                    </p>

                                    <div v-else class="space-y-1 text-sm">
                                        <p
                                            class="font-bold text-brand-ink dark:text-highlight-ink"
                                        >
                                            <PlayingCardsFanIcon
                                                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                                aria-hidden="true"
                                            />
                                            {{ game.total_plays }}
                                            {{
                                                game.total_plays === 1
                                                    ? 'partida'
                                                    : 'partidas'
                                            }}
                                        </p>

                                        <p
                                            v-if="game.last_played_at"
                                            class="text-zinc-500 dark:text-zinc-400"
                                        >
                                            <CalendarHeart
                                                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-lime-700 dark:text-highlight-ink"
                                                :stroke-width="2.2"
                                                aria-hidden="true"
                                            />
                                            Última:
                                            {{
                                                formatDate(game.last_played_at)
                                            }}
                                        </p>
                                    </div>
                                </div>

                                <!-- ================================== -->
                                <!-- INFORMACIÓN DEL CANDIDATO          -->
                                <!-- ================================== -->

                                <div
                                    v-if="form.candidate_ids.includes(game.id)"
                                    data-candidate-options
                                    class="mt-5 space-y-4 border-t border-zinc-200 pt-4 dark:border-zinc-700"
                                >
                                    <!-- EXPANSIÓN -->

                                    <div v-if="game.expansions.length">
                                        <label class="text-sm font-semibold">
                                            <BuildingComplexPlus
                                                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                                :stroke-width="2"
                                                aria-hidden="true"
                                            />
                                            Expansión prevista
                                            <span
                                                class="font-normal text-zinc-500 dark:text-zinc-400"
                                            >
                                                (opcional)
                                            </span>
                                        </label>

                                        <select
                                            v-model="
                                                form.candidate_expansion_ids[
                                                    game.id
                                                ]
                                            "
                                            class="mt-2 w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                        >
                                            <option :value="null">
                                                No especificar
                                            </option>

                                            <option
                                                v-for="expansion in game.expansions"
                                                :key="expansion.id"
                                                :value="expansion.id"
                                            >
                                                {{ expansion.name }}
                                            </option>
                                        </select>

                                        <p
                                            class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
                                        >
                                            Se mostrará como información en la
                                            votación. Al registrar la partida
                                            podrás cambiarla.
                                        </p>

                                        <p
                                            v-if="
                                                form.errors[
                                                    `candidate_expansion_ids.${game.id}`
                                                ]
                                            "
                                            class="mt-2 text-sm text-red-700 dark:text-red-400"
                                        >
                                            {{
                                                form.errors[
                                                    `candidate_expansion_ids.${game.id}`
                                                ]
                                            }}
                                        </p>
                                    </div>

                                    <!-- La nota es opcional: no ocupar espacio hasta que se necesite.
                                         Al cerrar, v-model conserva su contenido en el formulario. -->
                                    <details
                                        class="group rounded-xl border border-zinc-200 bg-zinc-50/70 dark:border-zinc-700 dark:bg-zinc-800/40"
                                    >
                                        <summary
                                            class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 px-3 py-2 text-sm font-semibold text-zinc-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 [&::-webkit-details-marker]:hidden"
                                        >
                                            <span
                                                >Información para esta partida
                                                <span
                                                    class="font-normal text-zinc-500 dark:text-zinc-400"
                                                    >(opcional)</span
                                                ></span
                                            >
                                            <span
                                                class="flex shrink-0 items-center gap-2"
                                            >
                                                <span
                                                    v-if="
                                                        form.candidate_notes[
                                                            game.id
                                                        ]?.trim()
                                                    "
                                                    class="rounded-full bg-violet-100 px-2 py-0.5 text-xs font-semibold text-violet-800 dark:bg-violet-900/60 dark:text-violet-200"
                                                    >Nota añadida</span
                                                >
                                                <span
                                                    aria-hidden="true"
                                                    class="transition-transform group-open:rotate-180"
                                                    >⌄</span
                                                >
                                            </span>
                                        </summary>
                                        <div class="px-3 pb-3">
                                            <textarea
                                                v-model="
                                                    form.candidate_notes[
                                                        game.id
                                                    ]
                                                "
                                                :aria-label="`Información opcional para ${game.name}`"
                                                rows="2"
                                                class="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                                placeholder="Ej: Podemos jugar el escenario avanzado..."
                                            ></textarea>
                                        </div>
                                    </details>
                                </div>
                            </div>
                        </article>
                    </div>

                    <div
                        v-if="
                            visibleIdealGames.length >
                            displayedIdealGames.length
                        "
                        class="mt-4 text-center"
                    >
                        <button
                            type="button"
                            class="min-h-11 rounded-xl border border-violet-400/50 px-5 py-2.5 text-sm font-bold text-brand-ink transition hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-highlight-ink dark:hover:bg-violet-950/30"
                            @click="idealVisibleLimit += GAMES_PER_BATCH"
                        >
                            Mostrar más juegos (quedan
                            {{
                                visibleIdealGames.length -
                                displayedIdealGames.length
                            }})
                        </button>
                    </div>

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

                    <div
                        v-if="visibleOtherGames.length"
                        class="mt-8 border-t border-zinc-200 pt-6 dark:border-zinc-800"
                    >
                        <button
                            v-if="idealGames.length && !hasActiveGameFilters"
                            type="button"
                            :aria-expanded="showOtherGames"
                            class="font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                            @click="showOtherGames = !showOtherGames"
                        >
                            {{
                                showOtherGames
                                    ? '− Ocultar otros juegos'
                                    : `+ Ver otros juegos compatibles (${visibleOtherGames.length})`
                            }}
                        </button>

                        <h2
                            v-else
                            class="text-lg font-black text-zinc-900 dark:text-zinc-100"
                        >
                            Juegos compatibles ({{ visibleOtherGames.length }})
                        </h2>
                        <p
                            class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            Juegos que admiten
                            {{ playerCount }}
                            jugadores.
                        </p>

                        <div
                            v-if="displayOtherGames"
                            class="mt-5 grid gap-4 sm:grid-cols-2"
                        >
                            <article
                                v-for="game in displayedOtherGames"
                                :key="game.id"
                                class="group relative self-start rounded-2xl border-2 p-4 shadow-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-violet-500/30 hover:border-violet-400 hover:shadow-lg hover:shadow-violet-500/10 motion-safe:hover:-translate-y-0.5 dark:hover:border-violet-400"
                                :class="
                                    form.candidate_ids.includes(game.id)
                                        ? 'border-brand bg-violet-50/60 shadow-lg ring-2 shadow-violet-500/15 ring-brand/40 dark:border-violet-400 dark:bg-violet-950/20 dark:ring-violet-400/30'
                                        : 'border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900'
                                "
                            >
                                <label
                                    class="flex cursor-pointer items-start gap-3"
                                >
                                    <input
                                        v-model="form.candidate_ids"
                                        type="checkbox"
                                        :value="game.id"
                                        @change="revealCandidateOptions"
                                        class="mt-1 h-5 w-5 shrink-0 accent-brand"
                                    />

                                    <div
                                        class="flex h-20 w-14 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800"
                                    >
                                        <img
                                            v-if="
                                                game.image_url &&
                                                !brokenCoverIds.includes(
                                                    game.id,
                                                )
                                            "
                                            :src="game.image_url"
                                            :alt="`Portada de ${game.name}`"
                                            loading="lazy"
                                            class="h-full w-full object-contain transition-transform duration-300 motion-safe:group-hover:scale-105"
                                            @error="markCoverAsBroken(game.id)"
                                        />
                                        <span
                                            v-else
                                            aria-hidden="true"
                                            class="text-lg"
                                            ><PlayingCardsFanIcon
                                                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                                aria-hidden="true"
                                        /></span>
                                    </div>

                                    <div class="min-w-0 flex-1">
                                        <p class="font-bold">
                                            {{ game.name }}
                                        </p>
                                        <span
                                            v-if="
                                                form.candidate_ids.includes(
                                                    game.id,
                                                )
                                            "
                                            class="mt-2 inline-flex items-center gap-1 rounded-full bg-brand px-2.5 py-1 text-xs font-bold text-white shadow-sm shadow-violet-500/30 dark:bg-violet-400 dark:text-zinc-950"
                                        >
                                            <span aria-hidden="true">✓</span>
                                            Seleccionado
                                        </span>

                                        <div
                                            class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm text-zinc-500 dark:text-zinc-400"
                                        >
                                            <span>
                                                <UsersRound
                                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                                                    :stroke-width="2.2"
                                                    role="img"
                                                    aria-label="Jugadores"
                                                />
                                                {{ game.min_players }}–{{
                                                    game.max_players
                                                }}
                                            </span>

                                            <span v-if="game.min_playtime">
                                                <HourglassCog
                                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#1D4ED8] dark:text-highlight-ink"
                                                    :stroke-width="2.2"
                                                    role="img"
                                                    aria-label="Duración"
                                                />
                                                {{ game.min_playtime }}

                                                <template
                                                    v-if="
                                                        game.max_playtime &&
                                                        game.max_playtime !==
                                                            game.min_playtime
                                                    "
                                                >
                                                    –{{ game.max_playtime }}
                                                </template>

                                                min
                                            </span>
                                        </div>

                                        <div
                                            class="mt-3 rounded-lg bg-zinc-50 px-3 py-2 dark:bg-zinc-800"
                                        >
                                            <p
                                                v-if="game.total_plays === 0"
                                                class="text-sm font-semibold text-zinc-500 dark:text-zinc-400"
                                            >
                                                <PlayingCardsFanIcon
                                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                                    aria-hidden="true"
                                                />
                                                Nunca jugado
                                            </p>

                                            <div
                                                v-else
                                                class="space-y-1 text-sm"
                                            >
                                                <p
                                                    class="font-bold text-brand-ink dark:text-highlight-ink"
                                                >
                                                    <PlayingCardsFanIcon
                                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                                        aria-hidden="true"
                                                    />
                                                    {{ game.total_plays }}
                                                    {{
                                                        game.total_plays === 1
                                                            ? 'partida'
                                                            : 'partidas'
                                                    }}
                                                </p>

                                                <p
                                                    v-if="game.last_played_at"
                                                    class="text-zinc-500 dark:text-zinc-400"
                                                >
                                                    <CalendarHeart
                                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-lime-700 dark:text-highlight-ink"
                                                        :stroke-width="2.2"
                                                        aria-hidden="true"
                                                    />
                                                    Última:
                                                    {{
                                                        formatDate(
                                                            game.last_played_at,
                                                        )
                                                    }}
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </label>

                                <p
                                    v-if="gameSuggestions[game.id]?.length"
                                    class="mt-2 flex items-start gap-2 rounded-lg bg-violet-50 px-2.5 py-1.5 text-xs font-semibold wrap-anywhere text-violet-900 dark:bg-violet-950/40 dark:text-violet-200"
                                >
                                    <span
                                        class="shrink-0 rounded-full bg-violet-600 px-1.5 py-0.5 text-[11px] leading-none font-black text-white tabular-nums dark:bg-violet-300 dark:text-violet-950"
                                        :aria-label="`${gameSuggestions[game.id].length} ${gameSuggestions[game.id].length === 1 ? 'propuesta' : 'propuestas'}`"
                                        >{{
                                            gameSuggestions[game.id].length
                                        }}</span
                                    >
                                    <span>
                                        Propuesto por
                                        {{
                                            gameSuggestions[game.id].join(', ')
                                        }}
                                    </span>
                                </p>

                                <p
                                    v-if="
                                        gameSort === 'group_history' &&
                                        hasGroupHistory &&
                                        recommendationByGame.has(game.id)
                                    "
                                    class="mt-2 text-xs leading-relaxed text-zinc-600 dark:text-zinc-300"
                                >
                                    {{ groupRecommendationText(game.id) }}
                                </p>

                                <!-- DATOS DEL CANDIDATO -->

                                <div
                                    v-if="form.candidate_ids.includes(game.id)"
                                    data-candidate-options
                                    class="mt-5 space-y-4 border-t border-zinc-200 pt-4 dark:border-zinc-700"
                                >
                                    <div v-if="game.expansions.length">
                                        <label class="text-sm font-semibold">
                                            <BuildingComplexPlus
                                                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                                :stroke-width="2"
                                                aria-hidden="true"
                                            />
                                            Expansión prevista
                                            <span
                                                class="font-normal text-zinc-500 dark:text-zinc-400"
                                            >
                                                (opcional)
                                            </span>
                                        </label>

                                        <select
                                            v-model="
                                                form.candidate_expansion_ids[
                                                    game.id
                                                ]
                                            "
                                            class="mt-2 w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                        >
                                            <option :value="null">
                                                No especificar
                                            </option>

                                            <option
                                                v-for="expansion in game.expansions"
                                                :key="expansion.id"
                                                :value="expansion.id"
                                            >
                                                {{ expansion.name }}
                                            </option>
                                        </select>
                                    </div>

                                    <!-- La nota es opcional: no ocupar espacio hasta que se necesite.
                                         Al cerrar, v-model conserva su contenido en el formulario. -->
                                    <details
                                        class="group rounded-xl border border-zinc-200 bg-zinc-50/70 dark:border-zinc-700 dark:bg-zinc-800/40"
                                    >
                                        <summary
                                            class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 px-3 py-2 text-sm font-semibold text-zinc-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 [&::-webkit-details-marker]:hidden"
                                        >
                                            <span
                                                >Información para esta partida
                                                <span
                                                    class="font-normal text-zinc-500 dark:text-zinc-400"
                                                    >(opcional)</span
                                                ></span
                                            >
                                            <span
                                                class="flex shrink-0 items-center gap-2"
                                            >
                                                <span
                                                    v-if="
                                                        form.candidate_notes[
                                                            game.id
                                                        ]?.trim()
                                                    "
                                                    class="rounded-full bg-violet-100 px-2 py-0.5 text-xs font-semibold text-violet-800 dark:bg-violet-900/60 dark:text-violet-200"
                                                    >Nota añadida</span
                                                >
                                                <span
                                                    aria-hidden="true"
                                                    class="transition-transform group-open:rotate-180"
                                                    >⌄</span
                                                >
                                            </span>
                                        </summary>
                                        <div class="px-3 pb-3">
                                            <textarea
                                                v-model="
                                                    form.candidate_notes[
                                                        game.id
                                                    ]
                                                "
                                                :aria-label="`Información opcional para ${game.name}`"
                                                rows="2"
                                                class="w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                                placeholder="Información opcional..."
                                            ></textarea>
                                        </div>
                                    </details>
                                </div>
                            </article>
                        </div>
                        <div
                            v-if="
                                displayOtherGames &&
                                visibleOtherGames.length >
                                    displayedOtherGames.length
                            "
                            class="mt-4 text-center"
                        >
                            <button
                                type="button"
                                class="min-h-11 rounded-xl border border-violet-400/50 px-5 py-2.5 text-sm font-bold text-brand-ink transition hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-highlight-ink dark:hover:bg-violet-950/30"
                                @click="otherVisibleLimit += GAMES_PER_BATCH"
                            >
                                Mostrar más compatibles (quedan
                                {{
                                    visibleOtherGames.length -
                                    displayedOtherGames.length
                                }})
                            </button>
                        </div>
                    </div>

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

                <section
                    :inert="form.processing"
                    id="poll-review"
                    class="premium-panel box-border w-full min-w-0 scroll-mt-24 rounded-2xl p-4 sm:p-6"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="premium-primary flex size-9 shrink-0 items-center justify-center rounded-full font-black"
                        >
                            4
                        </div>

                        <div>
                            <p
                                class="font-bold text-zinc-900 dark:text-zinc-100"
                            >
                                Revisar y crear
                            </p>

                            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                                Comprueba rápidamente la sesión antes de
                                crearla.
                            </p>
                        </div>
                    </div>

                    <!-- RESUMEN -->

                    <p
                        class="mt-4 text-sm font-semibold text-brand-ink dark:text-highlight-ink"
                    >
                        {{
                            parentPoll
                                ? 'Juego 2 de 2 · Votación independiente'
                                : form.create_second_game
                                  ? 'Juego 1 de 2 · Después configurarás el segundo'
                                  : 'Sesión de un juego'
                        }}
                    </p>

                    <p
                        class="mt-2 text-sm font-semibold text-zinc-700 dark:text-zinc-300"
                    >
                        Puntuación:
                        {{ rankingDescription }}
                        <span v-if="form.ranking_slots === null">
                            (automática)
                        </span>
                    </p>

                    <div class="mt-4 grid gap-3 md:grid-cols-3">
                        <!-- COLECCIONES -->

                        <div>
                            <p
                                class="premium-metadata text-xs font-bold tracking-wide uppercase"
                            >
                                Colecciones
                            </p>

                            <div class="mt-2 flex flex-wrap gap-2">
                                <span
                                    v-for="collection in selectedCollections"
                                    :key="collection.id"
                                    class="rounded-full bg-violet-100 px-3 py-1 text-sm font-bold text-brand-ink dark:bg-violet-950/40 dark:text-violet-300"
                                >
                                    {{ collection.name }}
                                </span>

                                <span
                                    v-if="selectedCollections.length === 0"
                                    class="text-sm text-red-700 dark:text-red-400"
                                >
                                    Falta seleccionar
                                </span>
                            </div>
                        </div>

                        <!-- JUGADORES -->

                        <div>
                            <p
                                class="premium-metadata text-xs font-bold tracking-wide uppercase"
                            >
                                Jugadores
                            </p>

                            <div class="mt-2 flex flex-wrap gap-2">
                                <span
                                    v-for="player in selectedPlayers"
                                    :key="player.id"
                                    class="rounded-full bg-zinc-100 px-3 py-1 text-sm font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"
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
                                </span>

                                <span
                                    v-if="selectedPlayers.length < 2"
                                    class="text-sm text-red-700 dark:text-red-400"
                                >
                                    Mínimo 2
                                </span>
                            </div>
                        </div>

                        <!-- CANDIDATOS -->

                        <div>
                            <p
                                class="premium-metadata text-xs font-bold tracking-wide uppercase"
                            >
                                Juegos candidatos
                            </p>

                            <p
                                class="mt-2 text-3xl font-black"
                                :class="
                                    form.candidate_ids.length >= 1
                                        ? 'text-brand-ink dark:text-highlight-ink'
                                        : 'text-red-500'
                                "
                            >
                                {{ form.candidate_ids.length }}
                            </p>

                            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                                mínimo 1
                            </p>
                        </div>
                    </div>

                    <!-- JUEGOS -->

                    <div
                        v-if="selectedCandidateGames.length"
                        class="mt-6 border-t border-zinc-200 pt-5 dark:border-zinc-800"
                    >
                        <p
                            class="premium-metadata text-xs font-bold tracking-wide uppercase"
                        >
                            Se votará entre
                        </p>

                        <div class="mt-3 grid gap-2 sm:grid-cols-2">
                            <div
                                v-for="game in selectedCandidateGames"
                                :key="game.id"
                                class="flex items-center gap-3 rounded-xl bg-zinc-50 p-3 dark:bg-zinc-900"
                            >
                                <div
                                    class="flex h-12 w-10 shrink-0 items-center justify-center overflow-hidden rounded-md bg-zinc-200 dark:bg-zinc-800"
                                >
                                    <img
                                        v-if="
                                            game.image_url &&
                                            !brokenCoverIds.includes(game.id)
                                        "
                                        :src="game.image_url"
                                        :alt="game.name"
                                        loading="lazy"
                                        class="h-full w-full object-contain p-0.5"
                                        @error="markCoverAsBroken(game.id)"
                                    />
                                    <span v-else aria-hidden="true"
                                        ><PlayingCardsFanIcon
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                            aria-hidden="true"
                                    /></span>
                                </div>

                                <div class="min-w-0">
                                    <p
                                        class="truncate font-bold text-zinc-900 dark:text-zinc-100"
                                    >
                                        {{ game.name }}
                                    </p>

                                    <p
                                        v-if="selectedExpansionName(game)"
                                        class="truncate text-xs font-semibold text-brand-ink dark:text-violet-300"
                                    >
                                        <BuildingComplexPlus
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                            :stroke-width="2"
                                            aria-hidden="true"
                                        />
                                        {{ selectedExpansionName(game) }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- MENSAJE -->

                    <div
                        class="mt-6 rounded-xl p-4"
                        :class="
                            canCreatePoll
                                ? 'bg-green-50 text-green-700 dark:bg-green-950/20 dark:text-green-300'
                                : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-900 dark:text-zinc-300'
                        "
                    >
                        <p class="font-semibold">
                            <template v-if="canCreatePoll">
                                ✓ Todo preparado para crear la votación.
                            </template>

                            <template v-else>
                                Revisa estos puntos para continuar:
                            </template>
                        </p>

                        <ul
                            v-if="!canCreatePoll"
                            class="mt-3 space-y-2 text-sm"
                        >
                            <li
                                v-for="issue in pollReadinessIssues"
                                :key="issue.key"
                            >
                                <a
                                    :href="issue.href"
                                    class="font-medium underline underline-offset-4 hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:hover:text-highlight-ink"
                                >
                                    {{ issue.message }}
                                </a>
                            </li>
                        </ul>
                    </div>
                </section>

                <!-- CREAR -->

                <div
                    v-if="form.hasErrors || saveConnectionError"
                    ref="saveError"
                    tabindex="-1"
                >
                    <AlertError
                        :title="
                            saveConnectionError
                                ? 'No se ha podido confirmar el guardado'
                                : 'No se ha podido crear la votación'
                        "
                        :errors="[
                            ...Object.values(form.errors),
                            ...(saveConnectionError
                                ? [saveConnectionError]
                                : []),
                        ]"
                    />
                </div>

                <button
                    type="submit"
                    :disabled="
                        form.processing || refreshingProposals || !canCreatePoll
                    "
                    class="premium-primary min-h-12 w-full rounded-2xl px-6 py-4 text-lg font-black disabled:cursor-not-allowed disabled:opacity-40"
                >
                    {{
                        form.processing
                            ? 'Creando votación...'
                            : parentPoll
                              ? 'Crear segundo juego'
                              : form.create_second_game
                                ? 'Continuar al segundo juego'
                                : 'Crear votación'
                    }}
                </button>

                <p class="text-center text-sm text-zinc-500 dark:text-zinc-400">
                    {{
                        parentPoll
                            ? 'La segunda votación se guardará como borrador, con un enlace de voto propio.'
                            : form.create_second_game
                              ? 'Se guardará el primer juego como borrador y podrás configurar el segundo.'
                              : 'Se creará como borrador antes de compartirla con el grupo.'
                    }}
                </p>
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
