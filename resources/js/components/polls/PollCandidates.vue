<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import { Plus } from '@lucide/vue';

import PollCandidateCard from '@/components/polls/PollCandidateCard.vue';
import PollCandidateSearch from '@/components/polls/PollCandidateSearch.vue';
import type { PollAvailableGame, PollCandidate } from '@/types/poll';

const props = defineProps<{
    status: 'draft' | 'open' | 'closed';
    candidates: PollCandidate[];
    /** Quién propuso cada juego en la sesión, por id de juego. */
    gameSuggestions: Record<number, string[]>;
    participantsCount: number;
    availableGames: PollAvailableGame[];
    canAdd: boolean;
    canRemove: boolean;
    openingIncompatibleIds: number[];
    additionIncompatibleIds: number[];
    /** Hay un juego incompatible: no se puede quitar el último candidato. */
    lastCandidateBlocked: boolean;
    startWithSuggestions: boolean;
    /** Hay una recarga en curso: no se añaden juegos mientras tanto. */
    busy: boolean;
    addUrl: string;
    removeUrlFor: (candidateId: number) => string;
}>();

/** El buscador abierto oculta en el móvil el botón de volver arriba. */
const searchOpen = defineModel<boolean>('searchOpen', { required: true });
const addingCandidateId = defineModel<number | null>('addingCandidateId', {
    required: true,
});

const page = usePage();

const addCandidateButton = ref<HTMLButtonElement | null>(null);
const candidatesHeading = ref<HTMLHeadingElement | null>(null);
const candidateReview = ref<'opening' | 'addition' | null>(null);

const candidateReviewIds = computed(() => {
    if (candidateReview.value === 'opening')
        return props.openingIncompatibleIds;
    if (candidateReview.value === 'addition')
        return props.additionIncompatibleIds;

    return [];
});
const visibleCandidates = computed(() =>
    candidateReviewIds.value.length
        ? props.candidates.filter((candidate) =>
              candidateReviewIds.value.includes(candidate.id),
          )
        : props.candidates,
);

watch(candidateReviewIds, (ids) => {
    if (ids.length === 0) candidateReview.value = null;
});

const reviewCandidates = async (review: 'opening' | 'addition' | null) => {
    if (review !== null) searchOpen.value = false;

    candidateReview.value = review;
    await nextTick();
    candidatesHeading.value?.scrollIntoView({ block: 'start' });
    candidatesHeading.value?.focus({ preventScroll: true });
};
const candidateSearch = ref<InstanceType<typeof PollCandidateSearch> | null>(
    null,
);

const toggleCandidateSearch = () => {
    candidateSearch.value?.setContext(null);
    searchOpen.value = !searchOpen.value;
};

const findAlternative = async (group: 'current' | 'expanded') => {
    candidateSearch.value?.reset(group);
    searchOpen.value = true;
    await nextTick();
    candidateSearch.value?.focus();
};
const candidateError = computed(() => {
    const errors = page.props.errors as Record<string, string>;
    return errors.game_id ?? null;
});

const candidateErrorAlert = ref<HTMLParagraphElement | null>(null);

const addCandidate = (gameId: number) => {
    if (!props.canAdd || addingCandidateId.value !== null || props.busy) return;

    router.post(
        props.addUrl,
        { game_id: gameId },
        {
            preserveScroll: true,
            onStart: () => {
                addingCandidateId.value = gameId;
            },
            onSuccess: async () => {
                if (candidateSearch.value?.isSuggestedOnly() && props.canAdd) {
                    await nextTick();
                    candidateSearch.value.focus();
                    return;
                }

                candidateSearch.value?.reset();
                searchOpen.value = false;

                await nextTick();
                (addCandidateButton.value ?? candidatesHeading.value)?.focus();
            },
            onError: async () => {
                if (!props.canAdd) searchOpen.value = false;

                await nextTick();
                candidateErrorAlert.value?.focus();
            },
            onFinish: () => {
                addingCandidateId.value = null;
            },
        },
    );
};

const removingCandidate = ref(false);
const removeDraftCandidate = (candidateId: number) => {
    if (!props.canRemove || removingCandidate.value) return;

    removingCandidate.value = true;
    router.delete(props.removeUrlFor(candidateId), {
        preserveScroll: true,
        onSuccess: () => nextTick(() => candidatesHeading.value?.focus()),
        onError: () => nextTick(() => candidateErrorAlert.value?.focus()),
        onFinish: () => {
            removingCandidate.value = false;
        },
    });
};

const candidateIncompatibility = (
    candidateId: number,
): 'opening' | 'addition' | null =>
    props.openingIncompatibleIds.includes(candidateId)
        ? 'opening'
        : props.additionIncompatibleIds.includes(candidateId)
          ? 'addition'
          : null;

defineExpose({ reviewCandidates, findAlternative });
</script>

<template>
    <section class="mt-10">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2
                id="candidatos"
                ref="candidatesHeading"
                tabindex="-1"
                class="premium-heading scroll-mt-20 text-xl font-bold"
            >
                {{
                    candidateReview
                        ? 'Juegos incompatibles'
                        : 'Juegos candidatos'
                }}
            </h2>
            <div class="flex flex-wrap gap-2">
                <button
                    v-if="candidateReview"
                    type="button"
                    class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                    @click="reviewCandidates(null)"
                >
                    Ver todos los juegos
                </button>
                <button
                    v-if="canAdd"
                    ref="addCandidateButton"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-brand px-4 py-2 text-sm font-bold text-brand-ink transition hover:bg-violet-50 dark:border-highlight dark:text-highlight-ink dark:hover:bg-zinc-900"
                    :aria-expanded="searchOpen"
                    @click="toggleCandidateSearch"
                >
                    <Plus
                        v-if="!searchOpen"
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{ searchOpen ? 'Cerrar' : 'Añadir juego' }}
                </button>
            </div>
        </div>

        <p
            v-if="canAdd && lastCandidateBlocked && candidates.length === 1"
            class="premium-metadata mt-2 text-sm"
        >
            Añade otro juego antes de quitar el último candidato.
        </p>
        <p
            v-if="candidateError"
            ref="candidateErrorAlert"
            tabindex="-1"
            class="mt-2 text-sm font-semibold text-red-600 dark:text-red-300"
            role="alert"
        >
            {{ candidateError }}
        </p>

        <PollCandidateSearch
            ref="candidateSearch"
            :open="canAdd && searchOpen"
            :available-games="availableGames"
            :game-suggestions="gameSuggestions"
            :participants-count="participantsCount"
            :start-with-suggestions="startWithSuggestions"
            :adding-candidate-id="addingCandidateId"
            :busy="busy"
            @add="addCandidate"
        />
        <p
            v-if="status === 'open' && !canAdd"
            class="mt-2 text-sm text-zinc-500 dark:text-zinc-400"
        >
            Ya hay votos recibidos. Para respetar las elecciones, no se pueden
            añadir más candidatos.
        </p>

        <div
            v-if="candidates.length"
            class="mt-4 grid gap-3 @min-[32rem]/poll:mt-5 @min-[32rem]/poll:grid-cols-2 @min-[32rem]/poll:gap-5 @min-[50rem]/poll:grid-cols-3"
        >
            <PollCandidateCard
                v-for="candidate in visibleCandidates"
                :key="candidate.id"
                :candidate="candidate"
                :edit-url="`/games/${candidate.game.id}/edit?poll_return=${encodeURIComponent(page.url)}`"
                :suggested-by="gameSuggestions[candidate.game.id] ?? []"
                :incompatibility="candidateIncompatibility(candidate.id)"
                :can-remove="canRemove"
                :removing="removingCandidate"
                @remove="removeDraftCandidate(candidate.id)"
            />
        </div>
    </section>
</template>
