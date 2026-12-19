<script setup lang="ts">
import { backLink } from '@/lib/back-link';
import PollDeadlineControl from '@/components/PollDeadlineControl.vue';
import { getPollBackPath } from '@/lib/poll-return';
import { pollResultShareText } from '@/lib/poll-result-share';
import {
    drawFinalists,
    getSecondPreferenceTieBreak,
    pollScoringExplanation,
} from '@/lib/poll-tiebreak';
import { CalendarHeart } from '@lucide/vue';

import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';

import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import PollRedoPanel from '@/components/polls/PollRedoPanel.vue';
import PollRegisteredPlays from '@/components/polls/PollRegisteredPlays.vue';
import PollResultRow from '@/components/polls/PollResultRow.vue';
import PollWinnerBanner from '@/components/polls/PollWinnerBanner.vue';
import PollResultShare from '@/components/polls/PollResultShare.vue';
import PollVoteLinks from '@/components/polls/PollVoteLinks.vue';
import PollVoteProgress from '@/components/polls/PollVoteProgress.vue';
import PollCloseDialog from '@/components/polls/PollCloseDialog.vue';
import PollDrawDialog from '@/components/polls/PollDrawDialog.vue';
import PollSessionGames from '@/components/polls/PollSessionGames.vue';
import PollHeaderFacts from '@/components/polls/PollHeaderFacts.vue';
import PollVotingModeForm from '@/components/polls/PollVotingModeForm.vue';
import PollParticipants from '@/components/polls/PollParticipants.vue';
import PollAttendanceDifferences from '@/components/polls/PollAttendanceDifferences.vue';
import PollDraftPanel from '@/components/polls/PollDraftPanel.vue';
import PollCandidates from '@/components/polls/PollCandidates.vue';
import type {
    PollParticipant,
    PollAvailableGame,
    PollCandidate,
    PollExpansion,
    PollRegisteredPlay,
    PollResult,
    PollTieBreakLink,
    PollTieBreakOutcome,
} from '@/types/poll';

/*
|--------------------------------------------------------------------------
| Tipos
|--------------------------------------------------------------------------
*/

interface Collection {
    id: number;
    name: string;
}

interface RegisteredPlayDetails extends PollRegisteredPlay {
    id: number;
    played_at: string;
    game: {
        id: number;
        name: string;
        image_url: string | null;
    };
    expansion: {
        id: number;
        name: string;
    } | null;
    was_candidate: boolean;
    was_winner: boolean;
}

interface Poll {
    id: number;
    name: string;
    token: string;

    status: 'draft' | 'open' | 'closed';
    voting_deadline: string | null;
    voting_deadline_label: string | null;
    voting_deadline_passed: boolean;

    has_clear_winner: boolean;
    can_create_tie_break: boolean;
    can_draw_tie_break: boolean;
    tie_break_outcome: PollTieBreakOutcome | null;
    tie_break_poll: PollTieBreakLink | null;
    original_poll: {
        id: number;
        name: string;
    } | null;
    single_choice: boolean;
    ranking_slots: number | null;
    scoring_version: number;

    session_position: 1 | 2 | null;
    planned_second_game: boolean;
    can_add_second_game: boolean;
    meetup_id: number | null;
    game_suggestions: Record<number, string[]>;
    prepare_second_meetup_game_url: string | null;
    addable_meetup_guests: { id: number; display_name: string }[];
    meetup_guest_addition_error: string | null;
    opening_candidate_error: string | null;
    opening_meetup_error: string | null;
    opening_incompatible_candidate_ids: number[];
    addition_incompatible_candidate_ids: number[];
    meetup_attendance: {
        confirmed_not_in_poll: string[];
        poll_not_confirmed: string[];
    } | null;
    linked_poll: {
        id: number;
        name: string;
        status: 'draft' | 'open' | 'closed';
    } | null;
    redo?: { block_reason: string | null; requires_word: boolean } | null;

    participants_count: number;
    voted_participants_count: number;
    required_votes: number;
    candidate_count: number;
    required_vote_count: number;

    participants: PollParticipant[];
    candidates: PollCandidate[];
    collections: Collection[];
    plays: PollRegisteredPlay[];
    registered_play: RegisteredPlayDetails | null;
}

const props = defineProps<{
    poll: Poll;
    results: PollResult[];
    availableGames: PollAvailableGame[];
    canAddCandidates: boolean;
    canRemoveCandidates: boolean;
    canRemoveParticipants: boolean;
    canChangeVotingMode: boolean;
    sharedResultsUrl: string | null;
}>();

const page = usePage();
const pollQuery = computed(
    () => new URLSearchParams(page.url.split('?')[1]?.split('#')[0]),
);
const fromHistory = computed(() => pollQuery.value.get('from') === 'history');
const fromMeetup = computed(
    () =>
        props.poll.meetup_id !== null &&
        pollQuery.value.get('from') === 'meetup',
);
const meetupPreparationUrl = computed(
    () =>
        `/meetups/${props.poll.meetup_id}?focus=preparar-juegos#preparar-juegos`,
);

const backToPolls = computed(() => {
    const back = pollQuery.value.get('back');

    return getPollBackPath(back) ?? '/polls';
});

const pollBackLink = computed(() =>
    backLink(
        fromMeetup.value
            ? meetupPreparationUrl.value
            : fromHistory.value
              ? '/plays'
              : backToPolls.value,
    ),
);

const withPollReturn = (path: string) => {
    const params = new URLSearchParams();

    if (fromMeetup.value) params.set('from', 'meetup');
    if (backToPolls.value !== '/polls') params.set('back', backToPolls.value);

    return params.size
        ? `${path}${path.includes('?') ? '&' : '?'}${params}`
        : path;
};

const pollNavigationUrl = (id: number): string =>
    withPollReturn(`/polls/${id}${fromHistory.value ? '?from=history' : ''}`);

const refreshingVotes = ref(false);

const refreshVotes = () => {
    if (refreshingVotes.value) return;
    refreshingVotes.value = true;

    router.reload({
        onFinish: () => {
            refreshingVotes.value = false;
        },
    });
};

const attendanceRefreshResult = ref<'updated' | 'failed' | null>(null);

const refreshAttendance = () => {
    if (refreshingVotes.value || addingCandidateId.value !== null) return;

    attendanceRefreshResult.value = null;
    refreshingVotes.value = true;

    router.reload({
        onSuccess: () => {
            attendanceRefreshResult.value = 'updated';
        },
        onNetworkError: () => {
            attendanceRefreshResult.value = 'failed';
            return false;
        },
        onFinish: () => {
            refreshingVotes.value = false;
        },
    });
};

const secondPreferenceTieBreak = computed(() =>
    getSecondPreferenceTieBreak(props.results, props.poll.scoring_version),
);

const finalists = computed(() =>
    drawFinalists(props.results, props.poll.tie_break_outcome?.draw_game_ids),
);

const finalTieBreakWinner = computed(
    () => props.poll.tie_break_outcome?.winner ?? null,
);

// Cerrada con empate y sin ganador todavía (ni desempate ni sorteo).
const unresolvedTie = computed(
    () =>
        props.poll.status === 'closed' &&
        !props.poll.has_clear_winner &&
        !finalTieBreakWinner.value,
);

const resultLink = computed(() =>
    props.sharedResultsUrl && typeof window !== 'undefined'
        ? new URL(props.sharedResultsUrl, window.location.origin).href
        : null,
);

const resultText = computed(() =>
    pollResultShareText(props.poll, props.results, resultLink.value),
);

const openSuggestedCandidates =
    props.canAddCandidates &&
    fromMeetup.value &&
    props.poll.status === 'draft' &&
    pollQuery.value.get('propuestas') === '1';
const addCandidateOpen = ref(openSuggestedCandidates);
const addingCandidateId = ref<number | null>(null);
const candidatesSection = ref<InstanceType<typeof PollCandidates> | null>(null);
const reviewCandidates = (review: 'opening' | 'addition' | null) =>
    candidatesSection.value?.reviewCandidates(review);
const findAlternative = (group: 'current' | 'expanded') =>
    candidatesSection.value?.findAlternative(group);

const pollError = computed(() => {
    const errors = page.props.errors as Record<string, string>;
    return errors.poll ?? errors.play ?? errors.ranking_slots ?? null;
});

const resultExpansion = (candidateId: number): PollExpansion | null => {
    return (
        props.poll.candidates.find((candidate) => candidate.id === candidateId)
            ?.expansion ?? null
    );
};

const pendingParticipants = computed(() => {
    return props.poll.participants.filter(
        (participant) => !participant.has_voted,
    );
});

const missingPlayers = computed(() =>
    Math.max(0, 2 - props.poll.participants.length),
);
const missingCandidate = computed(() => props.poll.candidates.length === 0);
const canOpenPoll = computed(
    () =>
        missingPlayers.value === 0 &&
        !missingCandidate.value &&
        !props.poll.opening_candidate_error &&
        !props.poll.opening_meetup_error &&
        !props.poll.voting_deadline_passed,
);

/*
|--------------------------------------------------------------------------
| Abrir votación
|--------------------------------------------------------------------------
*/

const openingPoll = ref(false);
const voteLinks = ref<InstanceType<typeof PollVoteLinks> | null>(null);
const pollErrorAlert = ref<HTMLElement | null>(null);
const attendanceDifferences = ref<InstanceType<
    typeof PollAttendanceDifferences
> | null>(null);
const participantsSection = ref<InstanceType<typeof PollParticipants> | null>(
    null,
);

const addingGuest = ref(false);

const addConfirmedGuest = (invitationId: number) => {
    if (addingGuest.value) return;

    addingGuest.value = true;
    router.post(
        withPollReturn(
            `/polls/${props.poll.id}/confirmed-guests/${invitationId}`,
        ),
        {},
        {
            preserveScroll: true,
            onError: () => nextTick(() => pollErrorAlert.value?.focus()),
            onFinish: () => {
                addingGuest.value = false;
            },
        },
    );
};

const openPoll = () => {
    if (openingPoll.value || !canOpenPoll.value) {
        return;
    }

    router.patch(
        withPollReturn(`/polls/${props.poll.id}/open`),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                openingPoll.value = true;
            },
            onSuccess: () => nextTick(() => voteLinks.value?.focusHeading()),
            onError: () => nextTick(() => pollErrorAlert.value?.focus()),
            onFinish: () => {
                openingPoll.value = false;
            },
        },
    );
};

/*
|--------------------------------------------------------------------------
| Cerrar votación
|--------------------------------------------------------------------------
*/

const creatingTieBreak = ref(false);

const createTieBreak = () => {
    if (creatingTieBreak.value || !props.poll.can_create_tie_break) return;

    router.post(
        withPollReturn(`/polls/${props.poll.id}/tie-break`),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                creatingTieBreak.value = true;
            },
            onFinish: () => {
                creatingTieBreak.value = false;
            },
        },
    );
};

const drawDialogOpen = ref(false);

const canClosePoll = computed(
    () =>
        props.poll.status === 'open' && props.poll.voted_participants_count > 0,
);

const closePollDialogOpen = ref(false);
const closingPoll = ref(false);
const closePollButton = ref<HTMLButtonElement | null>(null);
const resultsHeading = ref<HTMLElement | null>(null);

watch(
    () => props.poll.status,
    (status) => {
        if (status !== 'open') closePollDialogOpen.value = false;
    },
);

const closePoll = () => {
    if (closingPoll.value || !canClosePoll.value) {
        return;
    }

    closePollDialogOpen.value = true;
    refreshVotes();
};

/*
|--------------------------------------------------------------------------
| Estado
|--------------------------------------------------------------------------
*/

const pollDisplayName = computed(() =>
    props.poll.linked_poll && props.poll.session_position
        ? props.poll.name.replace(/\s*·\s*Juego\s*[12]$/u, '')
        : props.poll.name,
);

const statusLabel = (status: Poll['status']): string => {
    if (status === 'draft') {
        return 'Borrador';
    }

    if (status === 'open') {
        return 'Abierta';
    }

    return 'Cerrada';
};
</script>

<template>
    <Head :title="poll.name" />

    <div
        class="clover-premium polls-premium @container/poll mx-auto w-full max-w-6xl px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
    >
        <!-- VOLVER -->

        <div class="flex flex-wrap items-center gap-x-5">
            <Link
                data-back-link
                :href="pollBackLink.href"
                class="-my-3 inline-block py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                ← {{ pollBackLink.label }}
            </Link>
            <Link
                v-if="poll.meetup_id && !fromMeetup"
                data-back-link
                :href="meetupPreparationUrl"
                class="-my-3 inline-flex items-center gap-1.5 py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                <CalendarHeart class="size-4" aria-hidden="true" />
                Ver la quedada
            </Link>
        </div>

        <!-- ================================================== -->

        <div v-if="poll.meetup_id && poll.status === 'draft'" class="mt-3">
            <div class="flex flex-wrap gap-2">
                <button
                    v-if="poll.status === 'draft'"
                    type="button"
                    :disabled="refreshingVotes || addingCandidateId !== null"
                    class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold disabled:opacity-50"
                    @click="refreshAttendance"
                >
                    {{
                        refreshingVotes
                            ? 'Actualizando…'
                            : 'Actualizar asistencia y propuestas'
                    }}
                </button>
            </div>
            <p
                v-if="attendanceRefreshResult === 'updated'"
                role="status"
                class="mt-2 text-sm text-emerald-700 dark:text-emerald-300"
            >
                Asistencia y propuestas actualizadas.
            </p>
            <p
                v-else-if="attendanceRefreshResult === 'failed'"
                role="alert"
                class="mt-2 text-sm text-red-700 dark:text-red-300"
            >
                No se han podido actualizar la asistencia y las propuestas.
                Vuelve a intentarlo.
            </p>
        </div>

        <div v-if="poll.original_poll" class="mt-3">
            <Link
                data-back-link
                :href="pollNavigationUrl(poll.original_poll.id)"
                class="inline-flex min-h-11 items-center text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                ← Volver a la votación original:
                {{ poll.original_poll.name }}
            </Link>
        </div>

        <!-- CABECERA                                           -->
        <!-- ================================================== -->

        <div
            class="mt-5 grid items-start gap-5 @min-[50rem]/poll:grid-cols-[minmax(0,1fr)_24rem]"
        >
            <div class="min-w-0">
                <h1
                    class="premium-heading text-2xl font-black tracking-tight wrap-anywhere sm:text-3xl"
                >
                    {{ pollDisplayName }}
                </h1>

                <PollSessionGames
                    :status="poll.status"
                    :session-position="poll.session_position"
                    :linked-poll="poll.linked_poll"
                    :linked-poll-url="
                        poll.linked_poll
                            ? pollNavigationUrl(poll.linked_poll.id)
                            : null
                    "
                    :can-add-second-game="poll.can_add_second_game"
                    :planned-second-game="poll.planned_second_game"
                    :prepare-second-game-url="
                        poll.prepare_second_meetup_game_url
                    "
                    :add-second-game-url="
                        withPollReturn(
                            `/polls/create?parent_poll_id=${poll.id}`,
                        )
                    "
                />

                <PollHeaderFacts
                    :status="poll.status"
                    :status-label="statusLabel(poll.status)"
                    :show-status="!(poll.linked_poll && poll.session_position)"
                    :participants-count="poll.participants.length"
                    :candidates-count="poll.candidates.length"
                    :required-vote-count="poll.required_vote_count"
                    :collections="poll.collections"
                >
                    <PollVotingModeForm
                        v-if="canChangeVotingMode"
                        :poll-id="poll.id"
                        :update-url="
                            withPollReturn(`/polls/${poll.id}/voting-mode`)
                        "
                        :required-vote-count="poll.required_vote_count"
                        :candidates-count="poll.candidates.length"
                    />
                </PollHeaderFacts>
            </div>

            <!-- ================================================== -->
            <!-- ACCIONES PRINCIPALES                               -->
            <!-- ================================================== -->

            <div class="min-w-0">
                <PollAttendanceDifferences
                    v-if="
                        poll.meetup_id &&
                        poll.meetup_attendance &&
                        (poll.meetup_attendance.confirmed_not_in_poll.length ||
                            poll.meetup_attendance.poll_not_confirmed.length)
                    "
                    ref="attendanceDifferences"
                    :meetup-id="poll.meetup_id"
                    :attendance="poll.meetup_attendance"
                    :addable-guests="poll.addable_meetup_guests"
                    :addition-error="poll.meetup_guest_addition_error"
                    :adding-guest="addingGuest"
                    :can-add-candidates="canAddCandidates"
                    :can-remove-candidates="canRemoveCandidates"
                    :can-remove-participants="canRemoveParticipants"
                    @add-guest="addConfirmedGuest"
                    @find-alternative="findAlternative('expanded')"
                    @review-candidates="reviewCandidates('addition')"
                    @manage-participants="participantsSection?.openManagement()"
                />

                <!-- BORRADOR -->

                <PollDraftPanel
                    v-if="poll.status === 'draft'"
                    :poll-id="poll.id"
                    :deadline="poll.voting_deadline"
                    :deadline-label="poll.voting_deadline_label"
                    :deadline-passed="poll.voting_deadline_passed"
                    :can-open="canOpenPoll"
                    :opening="openingPoll"
                    :missing-players="missingPlayers"
                    :missing-candidate="missingCandidate"
                    :has-addable-guests="poll.addable_meetup_guests.length > 0"
                    :meetup-id="poll.meetup_id"
                    :meetup-error="poll.opening_meetup_error"
                    :candidate-error="poll.opening_candidate_error"
                    :can-add-candidates="canAddCandidates"
                    :participants-count="poll.participants_count"
                    @open="openPoll"
                    @review-confirmed="attendanceDifferences?.open()"
                    @find-alternative="findAlternative('current')"
                    @review-candidates="reviewCandidates('opening')"
                />

                <!-- ABIERTA -->

                <div
                    v-if="poll.status === 'open'"
                    class="rounded-2xl border-2 border-highlight bg-white p-5 dark:bg-zinc-950"
                >
                    <PollVoteProgress
                        :voted="poll.voted_participants_count"
                        :total="poll.participants_count"
                        :refreshing="refreshingVotes"
                        @refresh="refreshVotes"
                    />

                    <!-- ENLACES INDIVIDUALES -->

                    <PollVoteLinks
                        ref="voteLinks"
                        :participants="poll.participants"
                        :poll-token="poll.token"
                        :poll-name="poll.name"
                    />

                    <!-- PLAZO -->
                    <PollDeadlineControl
                        :poll-id="poll.id"
                        :deadline="poll.voting_deadline"
                        :deadline-label="poll.voting_deadline_label"
                        :deadline-passed="poll.voting_deadline_passed"
                    />

                    <!-- CERRAR -->

                    <button
                        ref="closePollButton"
                        type="button"
                        :disabled="!canClosePoll || closingPoll"
                        class="mt-4 w-full rounded-xl border border-red-200 px-5 py-3 font-bold text-red-600 transition enabled:hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-red-900 dark:enabled:hover:bg-red-950/30"
                        @click="closePoll"
                    >
                        Cerrar votación
                    </button>
                    <div
                        v-if="!canClosePoll"
                        class="mt-2 text-sm text-zinc-600 dark:text-zinc-400"
                    >
                        <p>
                            Podrás cerrarla cuando haya al menos un voto
                            completo.
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div
            v-if="pollError"
            ref="pollErrorAlert"
            role="alert"
            tabindex="-1"
            class="mt-5 rounded-2xl border border-red-200 bg-red-50 p-4 text-red-700 dark:border-red-900 dark:bg-red-950/20 dark:text-red-300"
        >
            <p class="font-bold">No se ha podido realizar la acción</p>

            <p class="mt-1 text-sm">
                {{ pollError }}
            </p>
        </div>

        <!-- Con la votación cerrada, lo primero es el resultado. -->
        <!-- ================================================== -->
        <!-- RESULTADOS                                         -->
        <!-- ================================================== -->

        <section v-if="poll.status === 'closed'" class="mt-8 sm:mt-10">
            <div class="mb-6">
                <p class="font-semibold text-brand-ink">RESULTADOS</p>

                <h2
                    class="mt-1 text-2xl font-bold text-zinc-900 dark:text-zinc-100"
                    ref="resultsHeading"
                    tabindex="-1"
                >
                    Clasificación final
                </h2>

                <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                    {{ pollScoringExplanation(poll) }}
                </p>
            </div>

            <!-- Con un empate sin resolver, primero el aviso y sus botones:
                 compartir un empate antes de resolverlo no sirve de mucho. -->
            <div class="flex flex-col">
                <PollResultShare
                    v-if="results.length"
                    class="mb-5"
                    :class="{ 'order-last': unresolvedTie }"
                    :text="resultText"
                    :link="resultLink"
                    :shareable="poll.status === 'closed'"
                    :secondary="unresolvedTie"
                />

                <PollWinnerBanner
                    v-if="results.length && poll.status === 'closed'"
                    :results="results"
                    :has-clear-winner="poll.has_clear_winner"
                    :second-preference-tie-break="secondPreferenceTieBreak"
                    :final-tie-break-winner="finalTieBreakWinner"
                    :finalists="finalists"
                    :single-vote="
                        poll.single_choice || poll.ranking_slots === 1
                    "
                    :tie-break-outcome="poll.tie_break_outcome"
                    :tie-break-url="
                        poll.tie_break_poll
                            ? pollNavigationUrl(poll.tie_break_poll.id)
                            : null
                    "
                    :tie-break-status="
                        poll.tie_break_poll
                            ? statusLabel(poll.tie_break_poll.status)
                            : null
                    "
                    :can-create-tie-break="poll.can_create_tie_break"
                    :can-draw-tie-break="poll.can_draw_tie_break"
                    :creating-tie-break="creatingTieBreak"
                    @create-tie-break="createTieBreak"
                    @draw="drawDialogOpen = true"
                />
            </div>

            <div v-if="results.length" class="space-y-4">
                <PollResultRow
                    v-for="result in results"
                    :key="result.candidate_id"
                    :result="result"
                    :expansion="resultExpansion(result.candidate_id)"
                    :game-url="`/games/${result.game.id}?poll_return=${encodeURIComponent(page.url)}`"
                    :show-preferences="!poll.single_choice"
                    :show-third-votes="poll.required_vote_count === 3"
                    :counts-votes="
                        poll.single_choice || poll.ranking_slots === 1
                    "
                />
            </div>

            <p
                v-else
                class="mt-5 rounded-2xl border border-dashed border-zinc-300 p-6 text-center text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
            >
                No hay votos registrados.
            </p>

            <!-- PARTIDAS REALMENTE JUGADAS -->

            <PollRegisteredPlays
                v-if="poll.plays.length"
                :plays="poll.plays"
                :return-url="page.url"
                :from-meetup="fromMeetup"
                :edit-back="fromHistory ? '/plays' : backToPolls"
            />

            <!-- TODAVÍA NO REGISTRADA -->

            <div v-else-if="poll.original_poll" class="mt-8">
                <Link
                    :href="pollNavigationUrl(poll.original_poll.id)"
                    class="inline-flex min-h-11 items-center rounded-xl bg-brand px-5 py-2.5 font-bold text-white hover:bg-brand-hover"
                >
                    Volver a la votación original para registrar la partida
                </Link>
            </div>

            <div v-else class="mt-8">
                <Link
                    :href="withPollReturn(`/polls/${poll.id}/register-play`)"
                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand px-5 py-2.5 font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    <PlayingCardsFanIcon
                        class="size-5 shrink-0 text-highlight-ink"
                        aria-hidden="true"
                    />
                    Registrar partida
                </Link>
            </div>
        </section>

        <!-- ================================================== -->
        <!-- PARTICIPANTES                                      -->
        <!-- ================================================== -->

        <PollParticipants
            v-if="poll.status !== 'open'"
            ref="participantsSection"
            :participants="poll.participants"
            :can-remove="canRemoveParticipants"
            :remove-url-for="
                (participantId: number) =>
                    withPollReturn(
                        `/polls/${poll.id}/participants/${participantId}`,
                    )
            "
            @error="nextTick(() => pollErrorAlert?.focus())"
        />

        <!-- ================================================== -->
        <!-- CANDIDATOS                                         -->
        <!-- ================================================== -->

        <PollCandidates
            ref="candidatesSection"
            v-model:search-open="addCandidateOpen"
            v-model:adding-candidate-id="addingCandidateId"
            :status="poll.status"
            :candidates="poll.candidates"
            :game-suggestions="poll.game_suggestions"
            :participants-count="poll.participants_count"
            :available-games="availableGames"
            :can-add="canAddCandidates"
            :can-remove="canRemoveCandidates"
            :opening-incompatible-ids="poll.opening_incompatible_candidate_ids"
            :addition-incompatible-ids="
                poll.addition_incompatible_candidate_ids
            "
            :last-candidate-blocked="
                Boolean(
                    poll.meetup_guest_addition_error ||
                    poll.opening_candidate_error,
                )
            "
            :start-with-suggestions="openSuggestedCandidates"
            :busy="refreshingVotes"
            :add-url="withPollReturn(`/polls/${poll.id}/candidates`)"
            :remove-url-for="
                (candidateId: number) =>
                    withPollReturn(
                        `/polls/${poll.id}/candidates/${candidateId}`,
                    )
            "
        />

        <PollRedoPanel v-if="poll.redo" :poll-id="poll.id" :redo="poll.redo" />

        <ScrollToTopProgress
            :remember-position="false"
            :hide-on-mobile="addCandidateOpen"
            compact-on-mobile
        />
    </div>
    <PollCloseDialog
        v-model:open="closePollDialogOpen"
        v-model:closing="closingPoll"
        :close-url="withPollReturn(`/polls/${poll.id}/close`)"
        :can-close="canClosePoll"
        :refreshing="refreshingVotes"
        :pending-count="pendingParticipants.length"
        :return-focus-to="() => resultsHeading ?? closePollButton"
    />

    <PollDrawDialog
        v-model:open="drawDialogOpen"
        :draw-url="withPollReturn(`/polls/${poll.id}/tie-break/draw`)"
        :can-draw="poll.can_draw_tie_break"
        :finalists="finalists"
    />
</template>
