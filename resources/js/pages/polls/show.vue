<script setup lang="ts">
import { slotSuffixPattern } from '@/lib/session-slots';
import { CalendarHeart, RefreshCw, Vote } from '@lucide/vue';
import PhotoHero from '@/components/PhotoHero.vue';
import { usePollShowReturn } from '@/composables/usePollShowReturn';
import { pollStatusLabel as statusLabel } from '@/lib/poll-list';

import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';

import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import PollRedoPanel from '@/components/polls/PollRedoPanel.vue';
import PollOpenPanel from '@/components/polls/PollOpenPanel.vue';
import { useAutoRefresh } from '@/composables/useAutoRefresh';
import PollResultsSection from '@/components/polls/PollResultsSection.vue';
import PollCloseDialog from '@/components/polls/PollCloseDialog.vue';
import PollSessionGames from '@/components/polls/PollSessionGames.vue';
import PollHeaderFacts from '@/components/polls/PollHeaderFacts.vue';
import PollVotingModeForm from '@/components/polls/PollVotingModeForm.vue';
import PollParticipants from '@/components/polls/PollParticipants.vue';
import PollAttendanceDifferences from '@/components/polls/PollAttendanceDifferences.vue';
import PollDraftPanel from '@/components/polls/PollDraftPanel.vue';
import PollCandidates from '@/components/polls/PollCandidates.vue';
import type { PollAvailableGame, PollResult, PollShow } from '@/types/poll';

const props = defineProps<{
    poll: PollShow;
    results: PollResult[];
    availableGames: PollAvailableGame[];
    canAddCandidates: boolean;
    canRemoveCandidates: boolean;
    canRemoveParticipants: boolean;
    canChangeVotingMode: boolean;
    sharedResultsUrl: string | null;
}>();

const page = usePage();
const {
    pollQuery,
    fromMeetup,
    meetupPreparationUrl,
    pollBackLink,
    withPollReturn,
    pollNavigationUrl,
} = usePollShowReturn(() => props.poll.meetup_id);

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
const openPanel = ref<InstanceType<typeof PollOpenPanel> | null>(null);
const pollErrorAlert = ref<HTMLElement | null>(null);
const attendanceDifferences = ref<InstanceType<
    typeof PollAttendanceDifferences
> | null>(null);
const participantsSection = ref<InstanceType<typeof PollParticipants> | null>(
    null,
);

const addingGuest = ref(false);
const removingParticipant = ref(false);

const removeLeavingParticipant = (participantId: number) => {
    if (removingParticipant.value) return;

    removingParticipant.value = true;
    router.delete(
        withPollReturn(`/polls/${props.poll.id}/participants/${participantId}`),
        {
            preserveScroll: true,
            onError: () => nextTick(() => pollErrorAlert.value?.focus()),
            onFinish: () => {
                removingParticipant.value = false;
            },
        },
    );
};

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
            onSuccess: () => nextTick(() => openPanel.value?.focusVoteLinks()),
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

const canClosePoll = computed(
    () =>
        props.poll.status === 'open' && props.poll.voted_participants_count > 0,
);

const closePollDialogOpen = ref(false);
const closingPoll = ref(false);
const resultsSection = ref<InstanceType<typeof PollResultsSection> | null>(
    null,
);

watch(
    () => props.poll.status,
    (status) => {
        if (status !== 'open') closePollDialogOpen.value = false;
    },
);

// Mientras está abierta, los votos llegan solos (nunca con el cierre a medias).
const votesRefresh = useAutoRefresh({
    enabled: () => props.poll.status === 'open',
    busy: () =>
        refreshingVotes.value ||
        closePollDialogOpen.value ||
        closingPoll.value ||
        addingCandidateId.value !== null,
});
const {
    refreshing: autoRefreshingVotes,
    failed: votesRefreshFailed,
    lastUpdated: votesUpdated,
    now: votesNow,
} = votesRefresh;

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

// Con un ganador claro, la cabecera ya lo dice; si no, el estado.
const heroCaption = computed(() => {
    const winner =
        props.poll.tie_break_outcome?.winner?.game_name ??
        (props.poll.status === 'closed' && props.poll.has_clear_winner
            ? props.results[0]?.game.name
            : null);

    return winner ? `Ganó ${winner}` : statusLabel(props.poll.status);
});

const pollDisplayName = computed(() =>
    props.poll.linked_poll && props.poll.session_position
        ? props.poll.name.replace(slotSuffixPattern, '')
        : props.poll.name,
);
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
                Ver la sesión
            </Link>
        </div>

        <!-- ================================================== -->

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
                <PhotoHero
                    :title="pollDisplayName"
                    kicker="Votación"
                    :caption="heroCaption"
                    :icon="Vote"
                />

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

                <div v-if="poll.meetup_accepts_responses" class="mt-2">
                    <button
                        type="button"
                        :disabled="
                            refreshingVotes || addingCandidateId !== null
                        "
                        class="-my-1 inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-brand-ink hover:underline disabled:opacity-50 dark:text-highlight-ink"
                        @click="refreshAttendance"
                    >
                        <RefreshCw
                            class="size-4 shrink-0"
                            :class="{ 'animate-spin': refreshingVotes }"
                            aria-hidden="true"
                        />
                        {{
                            refreshingVotes
                                ? 'Actualizando…'
                                : 'Actualizar asistencia y propuestas'
                        }}
                    </button>
                    <p
                        v-if="attendanceRefreshResult === 'updated'"
                        role="status"
                        class="text-sm text-emerald-700 dark:text-emerald-300"
                    >
                        Asistencia y propuestas actualizadas.
                    </p>
                    <p
                        v-else-if="attendanceRefreshResult === 'failed'"
                        role="alert"
                        class="text-sm text-red-700 dark:text-red-300"
                    >
                        No se han podido actualizar la asistencia y las
                        propuestas. Vuelve a intentarlo.
                    </p>
                </div>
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
                    :leaving-participants="poll.leaving_meetup_participants"
                    :open="poll.status === 'open'"
                    :addition-error="poll.meetup_guest_addition_error"
                    :addition-warning="poll.meetup_guest_addition_warning"
                    :adding-guest="addingGuest"
                    :removing-participant="removingParticipant"
                    :can-add-candidates="canAddCandidates"
                    :can-remove-candidates="canRemoveCandidates"
                    :can-remove-participants="canRemoveParticipants"
                    @add-guest="addConfirmedGuest"
                    @remove-participant="removeLeavingParticipant"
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

                <PollOpenPanel
                    v-if="poll.status === 'open'"
                    ref="openPanel"
                    :poll="poll"
                    :refreshing="refreshingVotes || autoRefreshingVotes"
                    :refresh-failed="votesRefreshFailed"
                    :last-updated="votesUpdated"
                    :now="votesNow"
                    :can-close="canClosePoll"
                    :closing="closingPoll"
                    @refresh="refreshVotes"
                    @close="closePoll"
                />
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

        <PollResultsSection
            v-if="poll.status === 'closed'"
            ref="resultsSection"
            :poll="poll"
            :results="results"
            :shared-results-url="sharedResultsUrl"
        />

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
        :return-focus-to="
            () => resultsSection?.heading ?? openPanel?.closeButton ?? null
        "
    />
</template>
