import { computed, onUnmounted, ref, watch } from 'vue';
import type { Ref } from 'vue';
import { pollGroupRecommendationText } from '@/lib/poll-game-sort';
import type {
    PollCreateGameSort,
    PollCreateGroupRecommendation,
} from '@/types/poll-create';

// Sugerencia del grupo al crear una votación: se pide al servidor solo al
// ordenar por ella, con una pausa breve para no lanzar una petición por cada
// jugador o colección que se marca.
export function usePollGroupRecommendations(options: {
    playerIds: () => number[];
    collectionIds: () => number[];
    sort: Ref<PollCreateGameSort>;
}) {
    const groupRecommendations = ref<PollCreateGroupRecommendation[]>([]);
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

    const recommendationFor = (gameId: number): string | null =>
        options.sort.value === 'group_history' &&
        hasGroupHistory.value &&
        recommendationByGame.value.has(gameId)
            ? pollGroupRecommendationText(
                  recommendationByGame.value.get(gameId),
              )
            : null;

    let recommendationRequest: AbortController | null = null;

    const cancelGroupRecommendationRequest = () => {
        recommendationRequest?.abort();
        recommendationRequest = null;
    };

    const loadGroupRecommendations = async () => {
        cancelGroupRecommendationRequest();

        const playerIds = options.playerIds();
        const collectionIds = options.collectionIds();

        if (playerIds.length < 2 || collectionIds.length === 0) {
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

        for (const playerId of playerIds) {
            params.append('player_ids[]', String(playerId));
        }

        for (const collectionId of collectionIds) {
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
                    data?.message ??
                    'No se ha podido calcular la recomendación.';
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
        [
            () => [...options.playerIds()],
            () => [...options.collectionIds()],
            options.sort,
        ],
        () => {
            if (recommendationTimer !== null) {
                clearTimeout(recommendationTimer);
                recommendationTimer = null;
            }

            cancelGroupRecommendationRequest();
            recommendationsLoading.value = false;
            groupRecommendations.value = [];
            recommendationsError.value = '';

            if (options.sort.value !== 'group_history') {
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

    return {
        groupRecommendations,
        recommendationsLoading,
        recommendationsError,
        recommendationByGame,
        hasGroupHistory,
        recommendationFor,
        loadGroupRecommendations,
    };
}
