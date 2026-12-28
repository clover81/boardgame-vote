<script setup lang="ts">
import { usePollCreateForm } from '@/composables/usePollCreateForm';
import { usePollCreateGameList } from '@/composables/usePollCreateGameList';
import { usePollGroupRecommendations } from '@/composables/usePollGroupRecommendations';
import { usePollWishlistMatches } from '@/composables/usePollWishlistMatches';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLabel } from '@/lib/back-link';
import { getPollBackPath } from '@/lib/poll-return';
import {
    collectionIdsIncludingGames,
    maximumRankingSlots as maximumRankingSlotsFor,
    pollReadinessIssues as readinessIssuesFor,
    rankingDescription as rankingDescriptionFor,
    suggestedRankingSlots as suggestedRankingSlotsFor,
} from '@/lib/poll-create-rules';

import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import PollCreateGameFilters from '@/components/polls/PollCreateGameFilters.vue';
import PollCreateGameSearch from '@/components/polls/PollCreateGameSearch.vue';
import PollCreateBasics from '@/components/polls/PollCreateBasics.vue';
import PollCreateCollections from '@/components/polls/PollCreateCollections.vue';
import PollCreatePlayers from '@/components/polls/PollCreatePlayers.vue';
import PollCreateProgressNav from '@/components/polls/PollCreateProgressNav.vue';
import PollCreateUnavailableNotice from '@/components/polls/PollCreateUnavailableNotice.vue';
import PollCreateReview from '@/components/polls/PollCreateReview.vue';
import PollCreateHeader from '@/components/polls/PollCreateHeader.vue';
import PollCreateLockedGames from '@/components/polls/PollCreateLockedGames.vue';
import PollCreateNoGames from '@/components/polls/PollCreateNoGames.vue';
import PollCreateIdealGames from '@/components/polls/PollCreateIdealGames.vue';
import PollCreateOtherGames from '@/components/polls/PollCreateOtherGames.vue';
import PollCreateSelectedGames from '@/components/polls/PollCreateSelectedGames.vue';
import PollCreateSubmit from '@/components/polls/PollCreateSubmit.vue';
import PollCreateWishlistHint from '@/components/polls/PollCreateWishlistHint.vue';
import type {
    PollCreateGame as Game,
    PollCreateGameSort,
    PollCreateProps,
} from '@/types/poll-create';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';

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

const props = defineProps<PollCreateProps>();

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

const { form, togglePlayer, isPlayerSelected } = usePollCreateForm(props, {
    initialCandidate,
    proposedGames,
    reviewingSuggestions,
    onReset: () => {
        suggestedOnly.value = reviewingSuggestions.value;
    },
});

// Las expansiones iniciales forman parte de los valores de partida.
form.defaults();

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

// Coincidencias de «Me apetece jugar» entre los participantes elegidos
// (cada votación, y por tanto cada partida de la sesión, con los suyos).
const {
    settled: wishlistSettled,
    sharedLists: wishlistSharedLists,
    ownList: wishlistOwnList,
    interestByGame: wishlistByGame,
    wishlistFor,
} = usePollWishlistMatches({
    playerIds: () => form.player_ids,
    collectionIds: () => form.collection_ids,
});

const playerCount = computed(() => {
    return form.player_ids.length;
});

const {
    availableGames,
    idealGames,
    otherGames,
    proposalCount,
    search: gameSearch,
    difficulty: gameDifficultyFilter,
    duration: gameDurationFilter,
    mode: gameModeFilter,
    hasActiveFilters: hasActiveGameFilters,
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
} = usePollCreateGameList({
    games: () => props.games,
    collectionIds: () => form.collection_ids,
    candidateIds: () => form.candidate_ids,
    playerCount,
    gameSuggestions,
    suggestedOnly,
    sort: gameSort,
    recommendationByGame,
    wishlistByGame,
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

// Coincidencias entre los juegos compatibles con estos participantes: el
// contador y el orden por interesados solo cuentan estos.
const wishlistIdealCount = computed(
    () =>
        idealGames.value.filter((game) => wishlistByGame.value.has(game.id))
            .length,
);
const wishlistOtherCount = computed(
    () =>
        otherGames.value.filter((game) => wishlistByGame.value.has(game.id))
            .length,
);
const wishlistGameCount = computed(
    () => wishlistIdealCount.value + wishlistOtherCount.value,
);

// Ya con la respuesta de los participantes actuales, sin coincidencias
// compatibles el orden por interesados no tiene sentido: vuelve a nombre.
// Mientras se calcula, se respeta el orden elegido.
watch([wishlistSettled, wishlistGameCount], ([settled, count]) => {
    if (settled && count === 0 && gameSort.value === 'wishlist') {
        gameSort.value = 'name';
    }
});

// Al ordenar por interesados, si hay coincidencias en «Otros juegos
// compatibles», ese apartado se despliega para que se vean (sigue aparte
// de los ideales): al elegir el orden y al llegar las coincidencias de
// otros participantes o colecciones, que vuelven a plegarlo.
watch(
    [gameSort, wishlistOtherCount, wishlistSettled],
    ([sort, others, settled], [previousSort, previousOthers, wasSettled]) => {
        if (
            sort === 'wishlist' &&
            others > 0 &&
            settled &&
            (previousSort !== 'wishlist' || !previousOthers || !wasSettled)
        ) {
            showOtherGames.value = true;
        }
    },
);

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

const gameSearchBox = ref<InstanceType<typeof PollCreateGameSearch> | null>(
    null,
);
const refreshingProposals = ref(false);
const proposalsRefreshMessage = ref('');
const proposalCollectionIds = computed(() =>
    collectionIdsIncludingGames(
        form.collection_ids,
        proposedGames.value,
        props.collections,
    ),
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

const showAdvancedFilters = ref(false);

const gameFiltersHeading = ref<HTMLElement | null>(null);

const clearGameFilters = async () => {
    resetFilters();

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
    <Head :title="parentPoll ? 'Segunda partida' : 'Nueva votación'" />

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
                    ? '← Volver a la primera partida'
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
                :has-games="props.games.length > 0"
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

            <PollCreateLockedGames
                v-if="playerCount < 2"
                :processing="form.processing"
            />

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
                    :wishlist-available="wishlistGameCount > 0"
                    @clear="clearGameFilters"
                    @retry="loadGroupRecommendations"
                />

                <PollCreateWishlistHint
                    v-if="
                        wishlistGameCount > 0 ||
                        (!wishlistSettled && gameSort === 'wishlist')
                    "
                    v-model:sort="gameSort"
                    :games="wishlistGameCount"
                    :shared-lists="wishlistSharedLists"
                    :own-list="wishlistOwnList"
                    :updating="!wishlistSettled"
                />

                <PollCreateSelectedGames
                    :games="selectedCandidateGames"
                    :count="form.candidate_ids.length"
                    @clear="clearCandidates"
                    @remove="removeCandidate"
                />

                <PollCreateNoGames
                    v-if="
                        hasCompatibleGames &&
                        hasActiveGameFilters &&
                        !visibleIdealGames.length &&
                        !visibleOtherGames.length
                    "
                    reason="filters"
                    :player-count="playerCount"
                    @clear="clearGameFilters"
                />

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
                    :wishlist-for="wishlistFor"
                    :expansion-ids="form.candidate_expansion_ids"
                    :notes="form.candidate_notes"
                    @cover-error="markCoverAsBroken"
                    @expansion="setCandidateExpansion"
                    @note="setCandidateNote"
                    @more="showMoreIdealGames"
                />

                <PollCreateNoGames
                    v-if="!hasCompatibleGames"
                    :reason="
                        form.collection_ids.length
                            ? 'no-compatible'
                            : 'no-collection'
                    "
                    :player-count="playerCount"
                />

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
                    :wishlist-for="wishlistFor"
                    :expansion-ids="form.candidate_expansion_ids"
                    :notes="form.candidate_notes"
                    @cover-error="markCoverAsBroken"
                    @expansion="setCandidateExpansion"
                    @note="setCandidateNote"
                    @more="showMoreOtherGames"
                />

                <InputError :message="form.errors.candidate_ids" />
            </section>

            <!-- MÍNIMO -->

            <p
                v-if="playerCount >= 2 && form.candidate_ids.length < 1"
                class="rounded-xl bg-orange-100 p-4 text-sm font-semibold text-orange-800 dark:bg-orange-950/40 dark:text-orange-300"
            >
                Selecciona al menos 1 juego candidato para crear la votación.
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
</template>

<!-- Mantiene estable el espacio de la barra de desplazamiento cuando
     aparecen los juegos al seleccionar al segundo participante. -->
<style>
html {
    scrollbar-gutter: stable;
}
</style>
