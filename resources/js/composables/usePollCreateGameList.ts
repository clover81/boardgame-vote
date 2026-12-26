import { computed, ref, watch } from 'vue';
import type { Ref } from 'vue';
import { matchesPollGameFilters } from '@/lib/poll-game-filters';
import { sortPollCreateGames } from '@/lib/poll-game-sort';
import {
    gamesInCollections,
    idealGamesFor,
    otherCompatibleGamesFor,
} from '@/lib/poll-create-rules';
import { gameSearchTerms } from '@/lib/search-text';
import type {
    PollCreateGame as Game,
    PollCreateGameSort,
    PollCreateGroupRecommendation,
} from '@/types/poll-create';

export const GAMES_PER_BATCH = 24;

// Lista de juegos al crear una votación: juegos de las colecciones elegidas,
// separados en ideales y otros compatibles, con búsqueda, filtros, orden y
// carga por tandas. Los candidatos ya marcados nunca se ocultan por la tanda.
export function usePollCreateGameList(options: {
    games: () => Game[];
    collectionIds: () => number[];
    candidateIds: () => number[];
    playerCount: Ref<number>;
    gameSuggestions: Ref<Record<number, string[]>>;
    suggestedOnly: Ref<boolean>;
    sort: Ref<PollCreateGameSort>;
    recommendationByGame: Ref<Map<number, PollCreateGroupRecommendation>>;
    wishlistByGame?: Ref<Map<number, number>>;
}) {
    const { playerCount, gameSuggestions, suggestedOnly, sort } = options;

    const availableGames = computed(() =>
        gamesInCollections(options.games(), options.collectionIds()),
    );

    const idealGames = computed(() =>
        idealGamesFor(availableGames.value, playerCount.value),
    );

    const otherGames = computed(() =>
        otherCompatibleGamesFor(availableGames.value, playerCount.value),
    );

    // Al revisar las sugerencias, primero los juegos que más invitados proponen.
    const proposalCount = (game: Game): number =>
        gameSuggestions.value[game.id]?.length ?? 0;

    const sortForReview = (games: Game[]): Game[] => {
        const sorted = sortPollCreateGames(
            games,
            sort.value,
            options.recommendationByGame.value,
            options.wishlistByGame?.value,
        );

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

    const search = ref('');
    const difficulty = ref('all');
    const duration = ref('all');
    const mode = ref('all');

    const searchTerms = computed(() => gameSearchTerms(search.value));

    const hasActiveFilters = computed(
        () =>
            search.value.trim().length > 0 ||
            suggestedOnly.value ||
            difficulty.value !== 'all' ||
            duration.value !== 'all' ||
            mode.value !== 'all',
    );

    const advancedFilterCount = computed(
        () =>
            Number(difficulty.value !== 'all') +
            Number(duration.value !== 'all') +
            Number(mode.value !== 'all') +
            Number(sort.value !== 'name'),
    );

    const resetFilters = () => {
        search.value = '';
        suggestedOnly.value = false;
        difficulty.value = 'all';
        duration.value = 'all';
        mode.value = 'all';
    };

    const matchesFilters = (game: Game): boolean =>
        (!suggestedOnly.value || proposalCount(game) > 0) &&
        matchesPollGameFilters(game, {
            terms: searchTerms.value,
            difficulty: difficulty.value,
            duration: duration.value,
            mode: mode.value,
        });

    const visibleIdealGames = computed(() =>
        sortedIdealGames.value.filter(matchesFilters),
    );

    const visibleOtherGames = computed(() =>
        sortedOtherGames.value.filter(matchesFilters),
    );

    const hasCompatibleGames = computed(
        () => idealGames.value.length > 0 || otherGames.value.length > 0,
    );

    const showOtherGames = ref(false);

    const displayOtherGames = computed(
        () =>
            idealGames.value.length === 0 ||
            hasActiveFilters.value ||
            showOtherGames.value,
    );

    const idealVisibleLimit = ref(GAMES_PER_BATCH);
    const otherVisibleLimit = ref(GAMES_PER_BATCH);

    const limitPreservingSelected = (games: Game[], limit: number): Game[] =>
        games.filter(
            (game, index) =>
                index < limit || options.candidateIds().includes(game.id),
        );

    const displayedIdealGames = computed(() =>
        limitPreservingSelected(
            visibleIdealGames.value,
            idealVisibleLimit.value,
        ),
    );

    const displayedOtherGames = computed(() =>
        limitPreservingSelected(
            visibleOtherGames.value,
            otherVisibleLimit.value,
        ),
    );

    const showMoreIdealGames = () => {
        idealVisibleLimit.value += GAMES_PER_BATCH;
    };

    const showMoreOtherGames = () => {
        otherVisibleLimit.value += GAMES_PER_BATCH;
    };

    watch(
        [
            search,
            suggestedOnly,
            difficulty,
            duration,
            mode,
            sort,
            playerCount,
            () => [...options.collectionIds()],
        ],
        () => {
            idealVisibleLimit.value = GAMES_PER_BATCH;
            otherVisibleLimit.value = GAMES_PER_BATCH;
        },
        { deep: true },
    );

    // Al cambiar jugadores o colecciones solo se pliega la lista de otros
    // compatibles: los candidatos, sus notas y expansiones se conservan.
    watch([playerCount, () => [...options.collectionIds()]], () => {
        showOtherGames.value = false;
    });

    return {
        availableGames,
        idealGames,
        otherGames,
        proposalCount,
        search,
        difficulty,
        duration,
        mode,
        hasActiveFilters,
        advancedFilterCount,
        resetFilters,
        visibleIdealGames,
        visibleOtherGames,
        hasCompatibleGames,
        showOtherGames,
        displayOtherGames,
        displayedIdealGames,
        displayedOtherGames,
        showMoreIdealGames,
        showMoreOtherGames,
    };
}
