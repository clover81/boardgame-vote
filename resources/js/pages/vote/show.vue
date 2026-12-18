<script setup lang="ts">
import {
    drawFinalists,
    getSecondPreferenceTieBreak,
} from '@/lib/poll-tiebreak';
import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import { Medal } from '@lucide/vue';

import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

import { Head, router, useForm } from '@inertiajs/vue3';

import AlertError from '@/components/AlertError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import VoteCelebration from '@/components/VoteCelebration.vue';
import VoteProgressDock from '@/components/VoteProgressDock.vue';
import AccountHomeLink from '@/components/AccountHomeLink.vue';
import { pushDescription } from '@/lib/push-copy';
import PushOptIn from '@/components/PushOptIn.vue';
import VoteCandidateCard from '@/components/vote/VoteCandidateCard.vue';
import VoteHeroHeader from '@/components/vote/VoteHeroHeader.vue';
import VoteParticipantPanel from '@/components/vote/VoteParticipantPanel.vue';
import VoteSavedPanel from '@/components/vote/VoteSavedPanel.vue';
import VoteSessionGames from '@/components/vote/VoteSessionGames.vue';
import MeetupJourney from '@/components/MeetupJourney.vue';
import type { MeetupJourney as Journey } from '@/types/meetup-journey';
import { normalizeSearchText } from '@/lib/search-text';
import VoteWinnerCard from '@/components/vote/VoteWinnerCard.vue';
import VoteTieNotice from '@/components/vote/VoteTieNotice.vue';
import VoteResultRow from '@/components/vote/VoteResultRow.vue';

/*
|--------------------------------------------------------------------------
| Tipos
|--------------------------------------------------------------------------
*/

import type {
    VoteCandidate as Candidate,
    VoteCandidateHistory as CandidateHistory,
    VoteCandidateHistoryParticipant as CandidateHistoryParticipant,
    VoteExpansion as Expansion,
    VoteLinkedSession as LinkedSession,
    VoteParticipant as Participant,
    VotePoll as Poll,
    VoteRecord as Vote,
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

const resultExpansion = (candidateId: number): Expansion | null => {
    return (
        props.poll.candidates.find((candidate) => candidate.id === candidateId)
            ?.expansion ?? null
    );
};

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
const voteError = ref<HTMLElement | null>(null);
const pageVoteError = ref<HTMLElement | null>(null);
const savedVotePanel = ref<InstanceType<typeof VoteSavedPanel> | null>(null);
const voteEditor = ref<InstanceType<typeof VoteParticipantPanel> | null>(null);
const confirmationPanel = ref<HTMLElement | null>(null);

const candidateSearch = ref('');
const candidateSort = ref<'name' | 'name_desc'>('name');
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

const candidateSearchInput = ref<HTMLInputElement | null>(null);

const clearCandidateSearch = (event: MouseEvent) => {
    candidateSearch.value = '';

    if (event.detail === 0) candidateSearchInput.value?.focus();
};

const visibleCandidates = computed(() => {
    const terms = normalizeSearchText(candidateSearch.value)
        .split(' ')
        .filter(Boolean);

    return props.poll.candidates
        .filter(({ game }) => {
            const name = normalizeSearchText(game.name);
            return terms.every((term) => name.includes(term));
        })
        .sort((a, b) => {
            const comparison = a.game.name.localeCompare(b.game.name, 'es', {
                sensitivity: 'base',
            });

            return (
                (candidateSort.value === 'name_desc'
                    ? -comparison
                    : comparison) || a.id - b.id
            );
        });
});

const brokenCoverIds = ref<number[]>([]);
const markCoverAsBroken = (candidateId: number) => {
    if (!brokenCoverIds.value.includes(candidateId)) {
        brokenCoverIds.value.push(candidateId);
    }
};

const voteOptionLabel = (candidateId: number | null): string | null => {
    const candidate = props.poll.candidates.find(
        (option) => option.id === candidateId,
    );
    if (!candidate) return null;

    return candidate.expansion
        ? `${candidate.game.name} + ${candidate.expansion.name}`
        : candidate.game.name;
};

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
    Object.fromEntries(
        (selectedParticipant.value?.votes ?? []).map((vote) => [
            vote.position,
            vote.candidate_id,
        ]),
    );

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

const preferencePointsLabel = (position: 1 | 2 | 3): string => {
    const points =
        props.poll.ranking_slots !== null
            ? Math.max(0, props.poll.ranking_slots - position + 1)
            : props.poll.single_choice
              ? 1
              : position === 1
                ? 2
                : position === 2
                  ? 1
                  : 0;

    return `${points} ${points === 1 ? 'punto' : 'puntos'}`;
};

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

const voteButtonLabel = computed(() => {
    if (form.processing) return 'Guardando...';
    if (canSubmit.value) {
        return needsSecondChoice.value ? 'Confirmar votos' : 'Confirmar voto';
    }
    if (form.first_candidate_id === null) {
        return needsSecondChoice.value
            ? 'Elige tu 1.ª opción'
            : 'Elige un juego';
    }
    if (needsSecondChoice.value && form.second_candidate_id === null) {
        return 'Elige tu 2.ª opción';
    }
    if (needsThirdChoice.value && form.third_candidate_id === null) {
        return 'Elige tu 3.ª opción';
    }
    return 'Revisa tus elecciones';
});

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

    form.first_candidate_id =
        savedVotes.find((vote) => vote.position === 1)?.candidate_id ?? null;
    form.second_candidate_id =
        savedVotes.find((vote) => vote.position === 2)?.candidate_id ?? null;
    form.third_candidate_id =
        savedVotes.find((vote) => vote.position === 3)?.candidate_id ?? null;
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
const resultsHeading = ref<HTMLElement | null>(null);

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

const hasRecordedVotes = computed(() =>
    props.results.some((result) => result.points > 0),
);

const finalists = computed(() =>
    drawFinalists(props.results, props.poll.tie_break_outcome?.draw_game_ids),
);

const finalTieBreakWinner = computed(
    () => props.poll.tie_break_outcome?.winner ?? null,
);

const winningResult = computed(() =>
    props.results.find((result) => result.is_winner),
);
const featuredWinnerName = computed(
    () =>
        winningResult.value?.game.name ?? finalTieBreakWinner.value?.game_name,
);

const sessionWinnerCandidateId = computed(() => {
    if (props.poll.status !== 'closed') return null;
    if (winningResult.value) return winningResult.value.candidate_id;

    const winningGameId = finalTieBreakWinner.value?.game_id;
    const tieBreakCandidate = props.poll.candidates.find(
        (candidate) => candidate.game.id === winningGameId,
    );

    return tieBreakCandidate?.id ?? null;
});

// Los juegos siguen accesibles después de votar y al cerrar la sesión.
const sessionCandidates = computed(() => {
    const ranks = new Map(
        props.results.map((result) => [result.candidate_id, result.rank]),
    );

    return [...props.poll.candidates].sort((a, b) => {
        if (props.poll.status === 'closed') {
            const winner = sessionWinnerCandidateId.value;
            const winnerOrder =
                Number(b.id === winner) - Number(a.id === winner);
            if (winnerOrder !== 0) return winnerOrder;

            const aRank = ranks.get(a.id) ?? Number.MAX_SAFE_INTEGER;
            const bRank = ranks.get(b.id) ?? Number.MAX_SAFE_INTEGER;
            if (aRank !== bRank) return aRank - bRank;
        }

        return a.game.name.localeCompare(b.game.name, 'es', {
            sensitivity: 'base',
        });
    });
});

const sessionResult = (candidateId: number): Result | undefined =>
    props.results.find((result) => result.candidate_id === candidateId);

const secondPreferenceTieBreak = computed(() =>
    getSecondPreferenceTieBreak(props.results, props.poll.scoring_version),
);

const winningCandidate = computed(() =>
    props.poll.candidates.find(
        (candidate) => candidate.id === sessionWinnerCandidateId.value,
    ),
);
const winningGame = computed(() => winningCandidate.value?.game);

const resultUnit = (points: number): string =>
    props.poll.single_choice || props.poll.ranking_slots === 1
        ? points === 1
            ? 'voto'
            : 'votos'
        : points === 1
          ? 'punto'
          : 'puntos';

const myChoiceLabel = (candidateId: number): string | null => {
    const position = selectedParticipant.value?.votes.find(
        (vote) => vote.candidate_id === candidateId,
    )?.position;

    if (position === 1) {
        return needsSecondChoice.value ? 'Tu primera opción' : '✓ Tu voto';
    }
    if (position === 2) return 'Tu segunda opción';
    if (position === 3) return 'Tu tercera opción';

    return null;
};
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

            <section v-if="poll.status === 'closed'" class="mx-auto max-w-3xl">
                <h2
                    ref="resultsHeading"
                    tabindex="-1"
                    class="scroll-mt-6 text-2xl font-bold sm:text-3xl"
                >
                    Resultado de la votación
                </h2>
                <VoteCelebration
                    v-if="featuredWinnerName"
                    :key="poll.id + ':' + currentParticipantId"
                    :poll-id="poll.id"
                    :participant-id="currentParticipantId"
                />

                <a
                    v-if="!featuredWinnerName"
                    href="#session-games"
                    class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-xl border border-violet-200 bg-white px-4 py-2.5 text-sm font-bold text-brand-ink shadow-sm hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    <YoutubeLogoIcon
                        class="size-5 shrink-0"
                        aria-hidden="true"
                    />
                    Ver juegos y tutoriales
                </a>

                <div v-if="hasRecordedVotes" class="mt-2 text-sm text-zinc-600">
                    <ul
                        v-if="needsSecondChoice"
                        aria-label="Puntuación por preferencia"
                        class="flex flex-wrap gap-2"
                    >
                        <li class="rounded-lg bg-zinc-100 px-2.5 py-1">
                            1.ª opción ·
                            <span class="font-semibold whitespace-nowrap">{{
                                preferencePointsLabel(1)
                            }}</span>
                        </li>
                        <li class="rounded-lg bg-zinc-100 px-2.5 py-1">
                            2.ª opción ·
                            <span class="font-semibold whitespace-nowrap">{{
                                preferencePointsLabel(2)
                            }}</span>
                        </li>
                        <li
                            v-if="needsThirdChoice"
                            class="rounded-lg bg-zinc-100 px-2.5 py-1"
                        >
                            3.ª opción ·
                            <span class="font-semibold whitespace-nowrap">{{
                                preferencePointsLabel(3)
                            }}</span>
                        </li>
                    </ul>
                    <p v-else>
                        <template
                            v-if="
                                poll.single_choice || poll.ranking_slots === 1
                            "
                            >Un voto por persona.</template
                        >
                        <template v-else>
                            Cada voto vale
                            <span class="font-semibold whitespace-nowrap">{{
                                preferencePointsLabel(1)
                            }}</span
                            >.
                        </template>
                    </p>
                </div>

                <div
                    v-if="hasRecordedVotes || featuredWinnerName"
                    class="mt-5 mb-5"
                >
                    <VoteWinnerCard
                        v-if="featuredWinnerName"
                        :winner-name="featuredWinnerName"
                        :candidate="winningCandidate"
                        :result="winningResult"
                        :final-tie-break-winner="finalTieBreakWinner"
                        :second-preference-tie-break="secondPreferenceTieBreak"
                        :cover-broken="
                            !!winningCandidate &&
                            brokenCoverIds.includes(winningCandidate.id)
                        "
                        :result-unit="resultUnit"
                        @cover-error="
                            winningCandidate &&
                            markCoverAsBroken(winningCandidate.id)
                        "
                    />

                    <VoteTieNotice
                        v-else
                        :results="results"
                        :finalists="finalists"
                        :single-vote="
                            poll.single_choice || poll.ranking_slots === 1
                        "
                        :tie-break-outcome="poll.tie_break_outcome"
                    />
                </div>

                <PushOptIn
                    v-if="journey?.push"
                    :public-key="journey.push.public_key"
                    :url="journey.push.url"
                    :description="pushDescription('result')"
                />

                <details
                    v-if="hasRecordedVotes"
                    :open="results.length <= 4"
                    class="group/classification mt-7"
                >
                    <summary
                        class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-white px-4 py-3 font-bold text-brand-ink shadow-sm hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand [&::-webkit-details-marker]:hidden"
                    >
                        <span class="inline-flex min-w-0 items-center gap-2">
                            <Medal
                                class="size-5 shrink-0"
                                :stroke-width="2"
                                aria-hidden="true"
                            />
                            <span v-if="finalTieBreakWinner && !winningResult"
                                >Clasificación original</span
                            >
                            <span v-else
                                >Clasificación<span class="hidden sm:inline">
                                    completa</span
                                ></span
                            >
                            <span
                                class="shrink-0 rounded-md bg-violet-50 px-1.5 text-xs"
                            >
                                {{ results.length
                                }}<span class="sr-only">
                                    {{
                                        results.length === 1
                                            ? 'juego'
                                            : 'juegos'
                                    }}</span
                                >
                            </span>
                        </span>
                        <span
                            aria-hidden="true"
                            class="shrink-0 text-xl transition-transform group-open/classification:rotate-180"
                            >⌄</span
                        >
                    </summary>
                    <div class="mt-4 space-y-4">
                        <VoteResultRow
                            v-for="result in results"
                            :key="result.candidate_id"
                            :result="result"
                            :expansion="resultExpansion(result.candidate_id)"
                            :cover-broken="
                                brokenCoverIds.includes(result.candidate_id)
                            "
                            :needs-second-choice="needsSecondChoice"
                            :needs-third-choice="needsThirdChoice"
                            :unit="resultUnit(result.points)"
                            @cover-error="
                                markCoverAsBroken(result.candidate_id)
                            "
                        />
                    </div>
                </details>

                <div
                    v-else
                    class="mt-7 rounded-2xl border border-dashed p-6 text-center text-zinc-500"
                >
                    No hay votos registrados.
                </div>
            </section>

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

                <div
                    v-if="poll.candidates.length >= 8"
                    class="vote-premium-panel mb-4 rounded-xl border bg-white p-3 sm:p-4"
                >
                    <label for="vote-candidate-search" class="text-sm font-bold"
                        >Buscar juego</label
                    >
                    <input
                        id="vote-candidate-search"
                        ref="candidateSearchInput"
                        v-model="candidateSearch"
                        type="search"
                        class="mt-2 w-full rounded-xl border border-zinc-300 px-3 py-2.5 focus-visible:outline-2 focus-visible:outline-brand"
                        placeholder="Nombre del juego…"
                    />
                    <p role="status" class="mt-2 text-sm text-zinc-600">
                        {{
                            !visibleCandidates.length
                                ? 'No hay juegos que coincidan con la búsqueda'
                                : visibleCandidates.length === 1
                                  ? '1 juego encontrado'
                                  : `${visibleCandidates.length} juegos encontrados`
                        }}
                    </p>
                    <button
                        v-if="!visibleCandidates.length"
                        type="button"
                        class="mt-2 min-h-11 rounded-lg px-2 text-sm font-bold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-brand"
                        @click="clearCandidateSearch"
                    >
                        Mostrar todos los juegos
                    </button>
                    <button
                        v-if="showSearchConfirmation"
                        type="button"
                        aria-controls="vote-confirmation"
                        class="mt-2 inline-flex min-h-11 items-center gap-2 rounded-xl border border-violet-200 bg-violet-50 px-3 py-2 text-sm font-bold text-brand-ink hover:bg-violet-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        @click="goToConfirmation"
                    >
                        Ver resumen y confirmar
                        <span aria-hidden="true">↓</span>
                    </button>
                </div>

                <div
                    v-if="poll.candidates.length > 1"
                    class="mb-4 flex items-center justify-end gap-2"
                >
                    <label
                        for="vote-candidate-sort"
                        class="text-sm font-semibold text-zinc-700"
                    >
                        Ordenar:
                    </label>
                    <select
                        id="vote-candidate-sort"
                        v-model="candidateSort"
                        class="min-h-11 rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm font-semibold text-zinc-900 focus-visible:outline-2 focus-visible:outline-brand"
                    >
                        <option value="name">Nombre (A–Z)</option>
                        <option value="name_desc">Nombre (Z–A)</option>
                    </select>
                </div>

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

                <div
                    id="vote-confirmation"
                    ref="confirmationPanel"
                    tabindex="-1"
                    role="region"
                    aria-label="Resumen y confirmación del voto"
                    class="mx-auto mt-6 max-w-3xl rounded-2xl border border-zinc-200 bg-white p-3 shadow-sm sm:p-4"
                >
                    <div
                        class="mb-3 grid min-w-0 gap-2 text-xs sm:text-sm"
                        :class="
                            needsThirdChoice
                                ? 'sm:grid-cols-3'
                                : needsSecondChoice
                                  ? 'sm:grid-cols-2'
                                  : 'grid-cols-1'
                        "
                    >
                        <p
                            class="min-w-0 rounded-xl bg-lime-100 px-3 py-2.5 font-medium wrap-anywhere"
                            :title="selectedFirstLabel ?? ''"
                        >
                            <template v-if="selectedFirstLabel">
                                {{
                                    needsSecondChoice
                                        ? 'Primera opción'
                                        : 'Mi voto'
                                }}
                                ({{ preferencePointsLabel(1) }}):
                                {{ selectedFirstLabel }}
                            </template>
                            <template v-else>
                                {{
                                    needsSecondChoice
                                        ? 'Elige primera opción'
                                        : 'Elige un juego'
                                }}
                            </template>
                        </p>
                        <p
                            v-if="needsSecondChoice"
                            class="min-w-0 rounded-xl bg-orange-100 px-3 py-2.5 font-medium wrap-anywhere"
                            :title="selectedSecondLabel ?? ''"
                        >
                            <template v-if="selectedSecondLabel">
                                Segunda opción ({{ preferencePointsLabel(2) }}):
                                {{ selectedSecondLabel }}
                            </template>
                            <template v-else> Elige segunda opción </template>
                        </p>
                        <p
                            v-if="needsThirdChoice"
                            class="min-w-0 rounded-xl bg-sky-100 px-3 py-2.5 font-medium wrap-anywhere"
                            :title="selectedThirdLabel ?? ''"
                        >
                            <template v-if="selectedThirdLabel">
                                Tercera opción ({{ preferencePointsLabel(3) }}):
                                {{ selectedThirdLabel }}
                            </template>
                            <template v-else> Elige tercera opción </template>
                        </p>
                    </div>

                    <div
                        v-if="form.hasErrors || voteConnectionError"
                        ref="voteError"
                        tabindex="-1"
                        class="mb-3"
                    >
                        <AlertError
                            title="No hemos podido guardar tu voto"
                            :errors="
                                voteConnectionError
                                    ? [voteConnectionError]
                                    : Object.values(form.errors)
                            "
                        />
                        <button
                            v-if="form.errors.original_vote"
                            type="button"
                            class="mt-2 min-h-11 font-bold text-brand-ink"
                            @click="reloadVote"
                        >
                            Descartar mi edición y ver el voto actual
                        </button>
                    </div>

                    <p role="status" class="sr-only">
                        {{ form.processing ? 'Guardando el voto…' : '' }}
                    </p>

                    <button
                        type="button"
                        :disabled="!canSubmit || form.processing"
                        class="vote-premium-primary w-full rounded-xl bg-brand px-4 py-3 text-base font-black text-white transition-[background-color,box-shadow,transform] duration-200 hover:bg-brand-hover hover:shadow-lg hover:shadow-violet-500/20 focus-visible:ring-4 focus-visible:ring-brand/40 focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-zinc-100 disabled:text-zinc-700 disabled:shadow-none disabled:hover:bg-zinc-100 motion-safe:active:scale-[0.99] sm:py-3.5"
                        @click="submit"
                    >
                        <span class="sm:hidden">
                            {{ voteButtonLabel }}
                            <span
                                v-if="!form.processing"
                                class="ml-1 opacity-75"
                            >
                                ({{ selectedVoteCount }}/{{
                                    requiredVoteCount
                                }})
                            </span>
                        </span>
                        <span class="hidden sm:inline">
                            {{
                                form.processing
                                    ? 'Guardando...'
                                    : voteButtonLabel === 'Confirmar votos'
                                      ? 'Confirmar mis votos'
                                      : voteButtonLabel === 'Confirmar voto'
                                        ? 'Confirmar mi voto'
                                        : voteButtonLabel
                            }}
                        </span>
                    </button>
                    <button
                        v-if="hasPreviousVote"
                        type="button"
                        :disabled="form.processing"
                        class="mt-2 w-full rounded-xl px-4 py-2 text-sm font-semibold text-brand-ink hover:underline disabled:opacity-50"
                        @click="cancelVoteEdit"
                    >
                        Cancelar cambios
                    </button>
                </div>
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
