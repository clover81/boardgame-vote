<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

import { Head, router, useForm } from '@inertiajs/vue3';

import AlertError from '@/components/AlertError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import VoteProgressDock from '@/components/VoteProgressDock.vue';
import AccountHomeLink from '@/components/AccountHomeLink.vue';
import VoteCandidateCard from '@/components/vote/VoteCandidateCard.vue';
import VoteConfirmPanel from '@/components/vote/VoteConfirmPanel.vue';
import VoteHeroHeader from '@/components/vote/VoteHeroHeader.vue';
import VoteParticipantPanel from '@/components/vote/VoteParticipantPanel.vue';
import VoteSavedPanel from '@/components/vote/VoteSavedPanel.vue';
import VoteSessionGames from '@/components/vote/VoteSessionGames.vue';
import MeetupJourney from '@/components/MeetupJourney.vue';
import type { MeetupJourney as Journey } from '@/types/meetup-journey';
import VoteCandidateToolbar from '@/components/vote/VoteCandidateToolbar.vue';
import VoteResultsSection from '@/components/vote/VoteResultsSection.vue';
import {
    filterVoteCandidates,
    myChoiceLabel as choiceLabelFor,
    preferencePointsLabel as pointsLabelFor,
    savedCandidate,
    sessionWinnerCandidateId as winnerCandidateFor,
    sortSessionCandidates,
    storedVote as storedVoteFor,
    voteButtonLabel as buttonLabelFor,
    voteOptionLabel as optionLabelFor,
    type VoteCandidateSort,
} from '@/lib/vote-page';

/*
|--------------------------------------------------------------------------
| Tipos
|--------------------------------------------------------------------------
*/

import type {
    VoteLinkedSession as LinkedSession,
    VotePoll as Poll,
    VoteResult as Result,
} from '@/types/vote';

const props = defineProps<{
    poll: Poll;
    results: Result[];
    linkedSession: LinkedSession | null;
    currentParticipantId: number | null;
    voteToken: string | null;
    /** Recorrido de la quedada cuando se vota desde su enlace personal. */
    journey?: Journey | null;
    /** Dirección de voto propia del enlace de la quedada. */
    voteUrl?: string | null;
}>();

const colorForParticipant = (id: number): string | null =>
    props.poll.participants.find((participant) => participant.id === id)
        ?.color ?? null;

/*
|--------------------------------------------------------------------------
| Participante
|--------------------------------------------------------------------------
*/

const selectedParticipantId = ref(props.currentParticipantId);

const selectedParticipant = computed(() =>
    props.poll.participants.find(
        (participant) => participant.id === selectedParticipantId.value,
    ),
);

const voteSaved = ref(false);
const voteConnectionError = ref('');
const pageVoteError = ref<HTMLElement | null>(null);
const savedVotePanel = ref<InstanceType<typeof VoteSavedPanel> | null>(null);
const voteEditor = ref<InstanceType<typeof VoteParticipantPanel> | null>(null);
const confirmationCard = ref<InstanceType<typeof VoteConfirmPanel> | null>(
    null,
);
const confirmationPanel = computed(() => confirmationCard.value?.root ?? null);
const voteError = computed(() => confirmationCard.value?.errorBox ?? null);

const candidateSearch = ref('');
const candidateSort = ref<VoteCandidateSort>('name');
const lastSelectedCandidateId = ref<number | null>(null);

const goToConfirmation = () => {
    const panel = confirmationPanel.value;
    if (!panel) return;

    panel.focus({ preventScroll: true });
    panel.scrollIntoView({
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ? 'auto'
            : 'smooth',
        block: 'center',
    });
};

const focusVoteRegion = async (
    focusTarget: () => HTMLElement | null,
    scrollTarget: () => HTMLElement | null,
) => {
    await nextTick();

    focusTarget()?.focus({ preventScroll: true });

    scrollTarget()?.scrollIntoView({
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ? 'auto'
            : 'smooth',
        block: 'start',
    });
};

const editVote = async () => {
    if (checkingResults.value) return;

    resultStatus.value = 'idle';
    candidateSearch.value = '';
    lastSelectedCandidateId.value = null;
    voteSaved.value = false;
    await focusVoteRegion(
        () => voteEditor.value?.root ?? null,
        () => voteEditor.value?.root ?? null,
    );
};

const visibleCandidates = computed(() =>
    filterVoteCandidates(
        props.poll.candidates,
        candidateSearch.value,
        candidateSort.value,
    ),
);

const brokenCoverIds = ref<number[]>([]);
const markCoverAsBroken = (candidateId: number) => {
    if (!brokenCoverIds.value.includes(candidateId)) {
        brokenCoverIds.value.push(candidateId);
    }
};

const voteOptionLabel = (candidateId: number | null): string | null =>
    optionLabelFor(props.poll.candidates, candidateId);

const selectedFirstLabel = computed(() =>
    voteOptionLabel(form.first_candidate_id),
);
const selectedSecondLabel = computed(() =>
    voteOptionLabel(form.second_candidate_id),
);
const selectedThirdLabel = computed(() =>
    voteOptionLabel(form.third_candidate_id),
);

const hasPreviousVote = computed(() => {
    return (
        requiredVoteCount.value > 0 &&
        (selectedParticipant.value?.votes.length ?? 0) >=
            requiredVoteCount.value
    );
});

/*
|--------------------------------------------------------------------------
| Formulario
|--------------------------------------------------------------------------
*/

const storedVote = (): Record<number, number> =>
    storedVoteFor(selectedParticipant.value?.votes ?? []);

const reloadVote = () => window.location.reload();

const form = useForm({
    original_vote: storedVote(),
    participant_id: null as number | null,

    first_candidate_id: null as number | null,

    second_candidate_id: null as number | null,

    third_candidate_id: null as number | null,
});

const requiredVoteCount = computed(() => props.poll.required_vote_count);
const needsSecondChoice = computed(() => requiredVoteCount.value >= 2);
const needsThirdChoice = computed(() => requiredVoteCount.value === 3);

const closedBeforeConfirmation = computed(
    () => props.poll.status === 'closed' && form.hasErrors,
);

const preferencePointsLabel = (position: 1 | 2 | 3): string =>
    pointsLabelFor(props.poll, position);

watch(requiredVoteCount, (count) => {
    if (count < 2) form.second_candidate_id = null;
    if (count < 3) form.third_candidate_id = null;
});

const selectedIds = computed(() => [
    form.first_candidate_id,
    ...(needsSecondChoice.value ? [form.second_candidate_id] : []),
    ...(needsThirdChoice.value ? [form.third_candidate_id] : []),
]);

const selectedVoteCount = computed(
    () => selectedIds.value.filter((id) => id !== null).length,
);

const canSubmit = computed(
    () =>
        form.participant_id !== null &&
        selectedIds.value.length === requiredVoteCount.value &&
        selectedIds.value.every((id) => id !== null) &&
        new Set(selectedIds.value).size === selectedIds.value.length,
);

const showSearchConfirmation = computed(
    () =>
        canSubmit.value &&
        candidateSearch.value.trim() !== '' &&
        !visibleCandidates.value.some(
            (candidate) => candidate.id === lastSelectedCandidateId.value,
        ),
);

const voteButtonLabel = computed(() =>
    buttonLabelFor({
        processing: form.processing,
        canSubmit: canSubmit.value,
        needsSecondChoice: needsSecondChoice.value,
        needsThirdChoice: needsThirdChoice.value,
        first: form.first_candidate_id,
        second: form.second_candidate_id,
        third: form.third_candidate_id,
    }),
);

/*
|--------------------------------------------------------------------------
| Progreso flotante del voto
|--------------------------------------------------------------------------
| En listas largas el botón de confirmar queda al final. Mientras no se vea,
| un aviso fijo abajo recuerda cuántas opciones faltan y lleva a confirmar.
*/

const confirmationInView = ref(false);
let confirmationObserver: IntersectionObserver | null = null;

watch(confirmationPanel, (panel) => {
    confirmationObserver?.disconnect();
    confirmationObserver = null;
    confirmationInView.value = false;

    if (!panel || typeof IntersectionObserver === 'undefined') return;

    confirmationObserver = new IntersectionObserver(([entry]) => {
        confirmationInView.value = entry?.isIntersecting ?? false;
    });
    confirmationObserver.observe(panel);
});

onBeforeUnmount(() => confirmationObserver?.disconnect());

const showVoteDock = computed(
    () =>
        confirmationPanel.value !== null &&
        !confirmationInView.value &&
        selectedVoteCount.value > 0 &&
        !form.processing,
);

const voteDockHint = computed(() =>
    canSubmit.value ? '¡Listo!' : voteButtonLabel.value,
);

/*
|--------------------------------------------------------------------------
| Recuperar voto anterior
|--------------------------------------------------------------------------
*/

watch(
    selectedParticipantId,
    () => {
        voteSaved.value = false;

        form.original_vote = storedVote();
        form.participant_id = selectedParticipantId.value;

        form.first_candidate_id = null;

        form.second_candidate_id = null;

        form.third_candidate_id = null;

        const participant = selectedParticipant.value;

        if (!participant) {
            return;
        }

        for (const vote of participant.votes) {
            if (vote.position === 1) {
                form.first_candidate_id = vote.candidate_id;
            }

            if (vote.position === 2) {
                form.second_candidate_id = vote.candidate_id;
            }

            if (vote.position === 3) {
                form.third_candidate_id = vote.candidate_id;
            }
        }

        // Al recargar, la confirmación depende de los votos guardados,
        // no de un estado temporal del navegador.
        voteSaved.value = Array.from(
            { length: requiredVoteCount.value },
            (_, index) => index + 1,
        ).every((position) =>
            participant.votes.some((vote) => vote.position === position),
        );

        /*
         * Si solo existe un candidato,
         * lo seleccionamos directamente.
         */
        if (!form.first_candidate_id && props.poll.candidates.length === 1) {
            form.first_candidate_id = props.poll.candidates[0].id;
        }
    },
    { immediate: true },
);

/*
|--------------------------------------------------------------------------
| Primera opción
|--------------------------------------------------------------------------
*/

const preferenceFields = [
    'first_candidate_id',
    'second_candidate_id',
    'third_candidate_id',
] as const;

const selectPreference = (position: 1 | 2 | 3, candidateId: number) => {
    if (form.processing) return;

    const field = preferenceFields[position - 1];

    if (form[field] === candidateId) {
        // Desmarcar una preferencia no borra las demás.
        form[field] = null;
    } else {
        const previousField = preferenceFields.find(
            (otherField) => form[otherField] === candidateId,
        );
        if (previousField !== undefined) {
            form[previousField] = form[field];
        }

        form[field] = candidateId;
    }

    lastSelectedCandidateId.value = candidateId;
};

const selectFirst = (id: number) => selectPreference(1, id);
const selectSecond = (id: number) => selectPreference(2, id);
const selectThird = (id: number) => selectPreference(3, id);

/*
|--------------------------------------------------------------------------
| Enviar
|--------------------------------------------------------------------------
*/

const restoreSavedVote = () => {
    form.original_vote = storedVote();
    const savedVotes = selectedParticipant.value?.votes ?? [];

    form.first_candidate_id = savedCandidate(savedVotes, 1);
    form.second_candidate_id = savedCandidate(savedVotes, 2);
    form.third_candidate_id = savedCandidate(savedVotes, 3);
    form.clearErrors();
    voteConnectionError.value = '';
    voteSaved.value = true;
};

const cancelVoteEdit = async () => {
    restoreSavedVote();
    await focusVoteRegion(
        () => savedVotePanel.value?.heading ?? null,
        () => savedVotePanel.value?.panel ?? null,
    );
};

const checkingResults = ref(false);
const resultStatus = ref<'idle' | 'open' | 'error'>('idle');
const resultsSection = ref<InstanceType<typeof VoteResultsSection> | null>(
    null,
);
const resultsHeading = computed(() => resultsSection.value?.heading ?? null);

const refreshVoteStatus = () => {
    if (props.poll.status === 'draft') {
        window.location.reload();
        return;
    }

    if (
        props.poll.status !== 'open' ||
        !voteSaved.value ||
        checkingResults.value
    ) {
        return;
    }

    checkingResults.value = true;
    resultStatus.value = 'idle';

    router.reload({
        only: ['poll', 'results', 'linkedSession', 'journey'],

        onSuccess: async () => {
            await nextTick();

            if (props.poll.status === 'closed') {
                resultsHeading.value?.focus({ preventScroll: true });
                resultsHeading.value?.scrollIntoView({
                    behavior: 'instant',
                    block: 'start',
                });
                return;
            }

            restoreSavedVote();
            resultStatus.value = 'open';
        },

        onError: () => {
            resultStatus.value = 'error';
        },

        onNetworkError: () => {
            resultStatus.value = 'error';
            return false;
        },

        onHttpException: () => {
            resultStatus.value = 'error';
            return false;
        },

        onCancel: () => {
            resultStatus.value = 'error';
        },

        onFinish: () => {
            checkingResults.value = false;
        },
    });
};

const submit = () => {
    if (!props.voteToken || form.processing || !canSubmit.value) {
        return;
    }

    voteConnectionError.value = '';

    form.transform((data) => ({
        ...data,
        single_choice: props.poll.single_choice,
        ranking_slots: requiredVoteCount.value,
    })).post(props.voteUrl ?? `/vote/${props.poll.token}/${props.voteToken}`, {
        preserveScroll: true,
        onError: async () => {
            await nextTick();
            const error = voteError.value ?? pageVoteError.value;
            error?.focus();
        },

        onNetworkError: () => {
            voteConnectionError.value =
                'No hemos podido confirmar el guardado. Comprueba tu conexión y vuelve a intentarlo.';
            void nextTick(() => voteError.value?.focus());
            return false;
        },

        onSuccess: async () => {
            await nextTick();
            form.original_vote = storedVote();
            voteSaved.value = true;
            await focusVoteRegion(
                () => savedVotePanel.value?.heading ?? null,
                () => savedVotePanel.value?.panel ?? null,
            );
        },
    });
};

const sessionWinnerCandidateId = computed(() =>
    winnerCandidateFor(props.poll, props.results),
);

// Los juegos siguen accesibles después de votar y al cerrar la sesión.
const sessionCandidates = computed(() =>
    sortSessionCandidates(
        props.poll,
        props.results,
        sessionWinnerCandidateId.value,
    ),
);

const sessionResult = (candidateId: number): Result | undefined =>
    props.results.find((result) => result.candidate_id === candidateId);

const myChoiceLabel = (candidateId: number): string | null =>
    choiceLabelFor(
        selectedParticipant.value?.votes ?? [],
        candidateId,
        needsSecondChoice.value,
    );
</script>

<template>
    <Head :title="poll.name" />

    <main class="clover-vote-premium min-h-screen text-zinc-900">
        <!-- ===================================================== -->
        <!-- CABECERA                                              -->
        <!-- ===================================================== -->

        <!-- CABECERA FOTOGRÁFICA CLOVER -->
        <div class="mx-auto max-w-5xl px-4 pt-4 sm:pt-6">
            <AccountHomeLink :url="journey?.account_home_url" />

            <VoteHeroHeader
                :poll="poll"
                :in-meetup="!!journey"
                :guest-name="journey?.guest_name"
                :vote-saved="voteSaved"
                :needs-second-choice="needsSecondChoice"
                :needs-third-choice="needsThirdChoice"
            />

            <!-- El aviso de notificaciones va debajo de lo principal: de
                 «¡Voto guardado!» al votar y del ganador en el resultado. -->
            <MeetupJourney
                v-if="journey"
                :journey="journey"
                :hide-push="poll.status !== 'draft'"
                class="mt-3"
            />
        </div>

        <div class="mx-auto max-w-5xl px-4 pt-6 pb-24 sm:pt-8">
            <div
                v-if="form.hasErrors && (poll.status !== 'open' || voteSaved)"
                ref="pageVoteError"
                tabindex="-1"
                class="mb-6"
                :class="{ 'mx-auto max-w-3xl': closedBeforeConfirmation }"
            >
                <AlertError
                    :title="
                        closedBeforeConfirmation
                            ? 'La votación se ha cerrado'
                            : 'No hemos podido guardar tu voto'
                    "
                    :errors="
                        closedBeforeConfirmation
                            ? [
                                  hasPreviousVote
                                      ? 'Se mantiene el voto que ya habías confirmado.'
                                      : 'Tu voto no llegó a guardarse.',
                              ]
                            : Object.values(form.errors)
                    "
                />
            </div>

            <!-- ================================================= -->
            <!-- RESULTADOS                                        -->
            <!-- ================================================= -->

            <button
                v-if="poll.status === 'draft'"
                type="button"
                class="vote-premium-primary inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-4 py-2.5 text-sm font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:w-auto"
                @click="refreshVoteStatus"
            >
                Actualizar estado
            </button>

            <VoteResultsSection
                v-if="poll.status === 'closed'"
                ref="resultsSection"
                :poll="poll"
                :results="results"
                :current-participant-id="currentParticipantId"
                :winner-candidate-id="sessionWinnerCandidateId"
                :broken-cover-ids="brokenCoverIds"
                :push="journey?.push"
                @cover-error="markCoverAsBroken"
            />

            <VoteSavedPanel
                v-if="
                    poll.status === 'open' && voteSaved && selectedParticipant
                "
                ref="savedVotePanel"
                :participant-name="selectedParticipant.display_name"
                :needs-second-choice="needsSecondChoice"
                :needs-third-choice="needsThirdChoice"
                :first-label="selectedFirstLabel"
                :second-label="selectedSecondLabel"
                :third-label="selectedThirdLabel"
                :points-label="preferencePointsLabel"
                :push="journey?.push"
                :in-meetup="!!journey"
                :checking-results="checkingResults"
                :result-status="resultStatus"
                @refresh="refreshVoteStatus"
                @edit="editVote"
            />

            <!-- ================================================= -->
            <!-- CONSULTAR JUEGOS DESPUÉS DE VOTAR O CERRAR        -->
            <!-- ================================================= -->

            <VoteSessionGames
                v-if="poll.status === 'closed' || voteSaved"
                :poll-closed="poll.status === 'closed'"
                :candidates="sessionCandidates"
                :winner-candidate-id="sessionWinnerCandidateId"
                :linked-session="linkedSession"
                :broken-cover-ids="brokenCoverIds"
                :result-for="sessionResult"
                :choice-label="myChoiceLabel"
                @cover-error="markCoverAsBroken"
            />

            <!-- ================================================= -->
            <!-- VOTACIÓN                                          -->
            <!-- ================================================= -->

            <template v-if="poll.status === 'open' && !voteSaved">
                <!-- PARTICIPANTE -->

                <!-- Los participantes son comunes a todos los candidatos.
                     Su historial individual sigue en el desplegable de cada juego. -->
                <VoteParticipantPanel
                    ref="voteEditor"
                    :participants="poll.participants"
                    :participant="selectedParticipant"
                    :current-participant-id="currentParticipantId"
                    :has-previous-vote="hasPreviousVote"
                    :needs-second-choice="needsSecondChoice"
                />

                <!-- JUEGOS -->

                <VoteCandidateToolbar
                    v-model:search="candidateSearch"
                    v-model:sort="candidateSort"
                    :candidate-count="poll.candidates.length"
                    :visible-count="visibleCandidates.length"
                    :show-search-confirmation="showSearchConfirmation"
                    @go-to-confirmation="goToConfirmation"
                />

                <div class="grid items-stretch gap-4 lg:grid-cols-2">
                    <VoteCandidateCard
                        v-for="candidate in visibleCandidates"
                        :key="candidate.id"
                        :candidate="candidate"
                        :is-first="form.first_candidate_id === candidate.id"
                        :is-second="form.second_candidate_id === candidate.id"
                        :is-third="form.third_candidate_id === candidate.id"
                        :needs-second-choice="needsSecondChoice"
                        :needs-third-choice="needsThirdChoice"
                        :processing="form.processing"
                        :cover-broken="brokenCoverIds.includes(candidate.id)"
                        :show-confirm-shortcut="
                            poll.candidates.length >= 4 &&
                            canSubmit &&
                            lastSelectedCandidateId === candidate.id
                        "
                        :points-label="preferencePointsLabel"
                        :participant-color="colorForParticipant"
                        @cover-error="markCoverAsBroken(candidate.id)"
                        @select-first="selectFirst(candidate.id)"
                        @select-second="selectSecond(candidate.id)"
                        @select-third="selectThird(candidate.id)"
                        @go-to-confirmation="goToConfirmation"
                    />
                </div>

                <!-- CONFIRMAR -->

                <VoteConfirmPanel
                    ref="confirmationCard"
                    :needs-second-choice="needsSecondChoice"
                    :needs-third-choice="needsThirdChoice"
                    :first-label="selectedFirstLabel"
                    :second-label="selectedSecondLabel"
                    :third-label="selectedThirdLabel"
                    :points-label="preferencePointsLabel"
                    :has-errors="form.hasErrors"
                    :errors="form.errors"
                    :connection-error="voteConnectionError"
                    :processing="form.processing"
                    :can-submit="canSubmit"
                    :button-label="voteButtonLabel"
                    :selected-count="selectedVoteCount"
                    :required-count="requiredVoteCount"
                    :has-previous-vote="hasPreviousVote"
                    @submit="submit"
                    @reload="reloadVote"
                    @cancel="cancelVoteEdit"
                />
            </template>
        </div>
        <ScrollToTopProgress
            :remember-position="false"
            :hide-near-bottom="poll.status === 'open' && !voteSaved"
            :hide-on-mobile="showVoteDock"
            compact-on-mobile
        />
        <VoteProgressDock
            :visible="showVoteDock"
            :selected="selectedVoteCount"
            :required="requiredVoteCount"
            :complete="canSubmit"
            :hint="voteDockHint"
            @review="goToConfirmation"
        />
    </main>
</template>
