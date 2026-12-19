<script setup lang="ts">
import { backLink, fromDashboard } from '@/lib/back-link';
import { computed, nextTick, onMounted, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Sun,
    Moon,
    Utensils,
    Dices,
    UserPlus,
    RefreshCw,
    UsersRound,
    CalendarHeart,
} from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PhotoHero from '@/components/PhotoHero.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import MeetupJourneyOrganizer from '@/components/MeetupJourneyOrganizer.vue';
import MeetupAttendanceSummary from '@/components/meetups/MeetupAttendanceSummary.vue';
import MeetupComments from '@/components/meetups/MeetupComments.vue';
import MeetupConfirmations from '@/components/meetups/MeetupConfirmations.vue';
import MeetupDetailsPanel from '@/components/meetups/MeetupDetailsPanel.vue';
import MeetupGuestCard from '@/components/meetups/MeetupGuestCard.vue';
import MeetupOtherOptions from '@/components/meetups/MeetupOtherOptions.vue';
import MeetupPollCard from '@/components/meetups/MeetupPollCard.vue';
import type { MeetupJourney } from '@/types/meetup-journey';
import type {
    MeetupAccountInvite,
    MeetupActivity,
    MeetupDetails,
    MeetupGameProposal,
    MeetupInvitation,
    MeetupPollSummary,
} from '@/types/meetups';
import { meetupDisplayStatus, meetupStatusLabels } from '@/lib/meetup-status';

const props = defineProps<{
    meetup: MeetupDetails;
    journey: MeetupJourney | null;
    invitations: MeetupInvitation[];
    gameProposals: Record<number, MeetupGameProposal[]>;
    meetupPolls: MeetupPollSummary[];
    recoveryLink: {
        invitation_id: number;
        url: string;
    } | null;
    accountInvite: MeetupAccountInvite | null;
}>();

const activities = computed(() =>
    [
        {
            key: 'first_game' as MeetupActivity,
            label: 'Primera partida',
            shortLabel: '1.ª partida',
            icon: Sun,
            visible: true,
        },
        {
            key: 'second_game' as MeetupActivity,
            label: 'Segunda partida',
            shortLabel: '2.ª partida',
            icon: Moon,
            visible: props.meetup.has_second_game,
        },
        {
            key: 'dinner' as MeetupActivity,
            label: 'Cena',
            shortLabel: 'Cena',
            icon: Utensils,
            visible: props.meetup.has_dinner,
        },
    ].filter((activity) => activity.visible),
);

const comments = computed(() =>
    props.invitations.filter((invitation) => invitation.comment?.trim()),
);

const dateLabel = computed(() => {
    const date = new Intl.DateTimeFormat('es-ES', {
        dateStyle: 'full',
        timeZone: 'UTC',
    }).format(new Date(props.meetup.starts_on + 'T12:00:00Z'));
    return date.charAt(0).toLocaleUpperCase('es-ES') + date.slice(1);
});

const statusForm = useForm({ status: '' });
const closeConfirmation = ref(false);
const cancelConfirmation = ref(false);
const refreshing = ref(false);
const refreshError = ref('');
const attendanceHeading = ref<HTMLHeadingElement | null>(null);

// Con una votación ya en marcha, reabrir confirmaciones deja de ser lo
// principal: el botón pasa a secundario.
const hasMeetupPoll = computed(() =>
    props.meetupPolls.some((poll) => ['open', 'closed'].includes(poll.status)),
);

// Con la asistencia cerrada, la lista de invitados se pliega en un resumen.
const attendanceClosed = computed(
    () =>
        props.journey?.steps.find((step) => step.key === 'attendance')
            ?.status === 'done' && props.meetup.status !== 'cancelled',
);
const showAttendance = ref(
    !attendanceClosed.value || props.meetup.attendance_updated,
);
const attendanceSummary = computed(() => {
    const responded = props.invitations.filter(
        (guest) => guest.responded_at,
    ).length;
    const coming = props.invitations.filter(
        (guest) => guest.responded_at && guest.first_game === 'yes',
    ).length;

    return `${responded}/${props.invitations.length} han respondido · ${coming} ${coming === 1 ? 'viene' : 'vienen'}`;
});
const preparationHeading = ref<HTMLHeadingElement | null>(null);

// «Ver asistencia» desaparece al desplegar: el foco pasa al encabezado de la
// sección para no perder la posición.
const expandAttendance = async () => {
    showAttendance.value = true;
    await nextTick();
    attendanceHeading.value?.focus({ preventScroll: true });
};

onMounted(() => {
    const focus = new URLSearchParams(window.location.search).get('focus');

    if (window.location.hash === '#asistencia') {
        showAttendance.value = true;
        attendanceHeading.value?.focus({ preventScroll: true });
    } else if (
        window.location.hash === '#preparar-juegos' ||
        focus === 'preparar-juegos'
    ) {
        preparationHeading.value?.focus({ preventScroll: true });
        if (focus === 'preparar-juegos' && !window.location.hash) {
            requestAnimationFrame(() =>
                preparationHeading.value?.scrollIntoView(),
            );
        }
    }
});

const refreshedAttendance = ref(false);

const refreshAttendance = () => {
    if (refreshing.value) return;

    refreshing.value = true;
    refreshError.value = '';
    refreshedAttendance.value = false;

    router.reload({
        only: [
            'meetup',
            'invitations',
            'meetupPolls',
            'recoveryLink',
            'gameProposals',
            'journey',
        ],
        onSuccess: () => {
            refreshedAttendance.value = true;
        },
        onNetworkError: () => {
            refreshError.value =
                'No se ha podido actualizar la asistencia. Revisa tu conexión y vuelve a intentarlo.';
            return false;
        },
        onFinish: () => {
            refreshing.value = false;
        },
    });
};

// Fase que toca avisar a cada invitado: la actual del recorrido.
const guestPhase = computed(() => props.journey?.current ?? 'attendance');

const changeStatus = (action: 'open' | 'close' | 'cancel') => {
    if (statusForm.processing) return;

    statusForm.patch(`/meetups/${props.meetup.id}/${action}`, {
        preserveScroll: true,
        onSuccess: () => {
            closeConfirmation.value = false;
            cancelConfirmation.value = false;
        },
    });
};

const pollActivities = computed(() =>
    [
        {
            slot: 1,
            key: 'first_game' as MeetupActivity,
            label: 'Primera partida',
            icon: Sun,
            time: props.meetup.first_game_time,
            visible: true,
        },
        {
            slot: 2,
            key: 'second_game' as MeetupActivity,
            label: 'Segunda partida',
            icon: Moon,
            time: props.meetup.second_game_time,
            visible: props.meetup.has_second_game,
        },
    ].filter((activity) => activity.visible),
);

const pollCards = computed(() =>
    pollActivities.value.map((activity) => {
        const poll = props.meetupPolls.find(
            (item) => item.meetup_slot === activity.slot,
        );
        const confirmed = confirmedGuests(activity.key);
        const proposals = props.gameProposals[activity.slot] ?? [];
        const available = confirmed.filter(
            (guest) => guest.available_for_poll,
        ).length;
        const reviewProposalsUrl = poll
            ? poll.status === 'draft'
                ? `/polls/${poll.id}?from=meetup&propuestas=1#candidatos`
                : null
            : props.meetup.can_edit
              ? `/polls/create?meetup_id=${props.meetup.id}&meetup_slot=${activity.slot}&propuestas=1${available >= 2 ? '#poll-candidates' : '#poll-players'}`
              : null;
        return {
            ...activity,
            poll,
            proposals,
            reviewProposalsUrl,
            confirmed,
            available,
            hasDifferences:
                !!poll &&
                (poll.confirmed_not_in_poll.length > 0 ||
                    poll.poll_not_confirmed.length > 0),
        };
    }),
);

const displayStatus = computed(() =>
    meetupDisplayStatus(props.meetup.status, props.meetup.accepting_responses),
);

const confirmedGuests = (activity: MeetupActivity) =>
    props.invitations.filter(
        (guest) => guest.responded_at && guest[activity] === 'yes',
    );

const currentPage = usePage();
const meetupBackLink = computed(() =>
    backLink(fromDashboard(currentPage.url) ? '/dashboard' : '/meetups'),
);
</script>

<template>
    <Head :title="meetup.name" />

    <AppLayout>
        <div
            class="clover-premium meetup-premium mx-auto box-border w-full max-w-7xl min-w-0 px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
        >
            <Link
                data-back-link
                :href="meetupBackLink.href"
                class="premium-metadata -my-3 inline-block py-3 text-sm font-bold hover:underline"
            >
                ← {{ meetupBackLink.label }}
            </Link>

            <PhotoHero
                class="mt-3"
                :title="meetup.name"
                :subtitle="dateLabel"
                kicker="Quedadas · Clover"
                :icon="CalendarHeart"
            >
                <span
                    class="meetup-status mt-3 inline-flex rounded-full px-3 py-1 text-xs font-bold"
                    :data-status="
                        journey?.phase_label &&
                        journey.phase_label !== 'Partida registrada'
                            ? 'open'
                            : displayStatus
                    "
                >
                    {{
                        journey?.phase_label ??
                        meetupStatusLabels[displayStatus] ??
                        displayStatus
                    }}
                </span>
            </PhotoHero>

            <MeetupJourneyOrganizer
                v-if="journey"
                :journey="journey"
                :meetup="meetup"
                :polls="meetupPolls"
            />

            <MeetupDetailsPanel :meetup="meetup" :invitations="invitations" />

            <section
                class="premium-panel mt-5 rounded-2xl p-4 sm:p-6"
                aria-labelledby="asistencia"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2
                        id="asistencia"
                        ref="attendanceHeading"
                        tabindex="-1"
                        class="premium-heading scroll-mt-20 text-lg font-black"
                    >
                        Asistencia
                    </h2>

                    <div v-if="showAttendance" class="flex flex-wrap gap-2">
                        <Link
                            v-if="meetup.status === 'open' && meetup.can_edit"
                            :href="`/meetups/${meetup.id}/edit#invitados`"
                            class="premium-secondary inline-flex min-h-11 items-center gap-1.5 rounded-xl px-3 text-xs font-bold"
                        >
                            <UserPlus
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            Añadir invitados
                        </Link>
                        <button
                            type="button"
                            :disabled="refreshing"
                            class="premium-outline min-h-11 rounded-xl px-3 text-xs font-bold disabled:opacity-50"
                            @click="refreshAttendance"
                        >
                            {{
                                refreshing
                                    ? 'Actualizando...'
                                    : 'Actualizar asistencia'
                            }}
                        </button>
                    </div>
                </div>

                <!-- Todo lo de la asistencia junto (proximidad): los números,
                     las confirmaciones y la lista de invitados. -->
                <MeetupAttendanceSummary
                    :activities="activities"
                    :invitations="invitations"
                />

                <MeetupConfirmations
                    v-model:close-confirmation="closeConfirmation"
                    :meetup="meetup"
                    :display-status="displayStatus"
                    :has-meetup-poll="hasMeetupPoll"
                    :processing="statusForm.processing"
                    :error="statusForm.errors.status"
                    @change="changeStatus"
                />

                <p
                    v-if="meetup.attendance_updated"
                    role="status"
                    class="mt-3 rounded-lg bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200"
                >
                    Lista de invitados guardada.
                </p>
                <p
                    v-if="refreshError"
                    role="alert"
                    class="mt-2 text-xs leading-5 text-red-700 dark:text-red-300"
                >
                    {{ refreshError }}
                </p>

                <div
                    v-if="!showAttendance"
                    class="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1"
                >
                    <p
                        class="premium-metadata flex items-center gap-1.5 text-sm"
                    >
                        <UsersRound
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        {{ attendanceSummary }}
                    </p>
                    <button
                        type="button"
                        class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                        aria-controls="attendance-list"
                        :aria-expanded="showAttendance"
                        @click="expandAttendance"
                    >
                        Ver asistencia
                    </button>
                </div>

                <div
                    v-show="showAttendance"
                    id="attendance-list"
                    class="mt-3 grid items-start gap-2 sm:gap-3 lg:grid-cols-2"
                >
                    <MeetupGuestCard
                        v-for="guest in invitations"
                        :key="guest.id"
                        :meetup="meetup"
                        :guest="guest"
                        :activities="activities"
                        :guest-phase="guestPhase"
                        :account-invite="accountInvite"
                    />
                </div>
            </section>

            <section
                class="premium-panel mt-4 rounded-2xl p-3 sm:p-6"
                aria-labelledby="preparar-juegos"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1"
                >
                    <h2
                        id="preparar-juegos"
                        ref="preparationHeading"
                        tabindex="-1"
                        class="premium-heading flex scroll-mt-20 items-center gap-2 text-lg font-black"
                    >
                        <Dices class="size-5 shrink-0" aria-hidden="true" />
                        Preparar los juegos
                    </h2>
                    <button
                        v-if="
                            meetup.status === 'open' ||
                            meetup.status === 'closed'
                        "
                        type="button"
                        class="premium-outline inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2.5 text-xs font-bold disabled:opacity-60"
                        :disabled="refreshing"
                        @click="refreshAttendance"
                    >
                        <RefreshCw class="size-4 shrink-0" aria-hidden="true" />
                        {{
                            refreshing
                                ? 'Actualizando…'
                                : 'Actualizar propuestas'
                        }}
                    </button>
                </div>
                <p
                    v-if="refreshedAttendance"
                    role="status"
                    class="premium-metadata mt-1 text-xs"
                >
                    Asistencia y propuestas actualizadas.
                </p>
                <p
                    v-if="refreshError"
                    class="mt-1 text-xs text-red-700 dark:text-red-300"
                >
                    {{ refreshError }}
                </p>
                <p class="premium-metadata mt-1 text-xs leading-5 sm:text-sm">
                    Prepara cada votación con los asistentes confirmados.
                </p>

                <div
                    class="mt-3 grid items-start gap-2 sm:gap-3 md:grid-cols-2"
                >
                    <MeetupPollCard
                        v-for="activity in pollCards"
                        :key="activity.slot"
                        :activity="activity"
                        :meetup="meetup"
                    />
                </div>
                <p class="premium-metadata mt-2 text-xs leading-5">
                    Las votaciones conservan sus propios participantes.
                </p>
            </section>

            <MeetupComments :comments="comments" />

            <!-- Lo que no es del día a día, al final y junto. -->
            <MeetupOtherOptions
                v-model:cancel-confirmation="cancelConfirmation"
                :meetup="meetup"
                :processing="statusForm.processing"
                @cancel="changeStatus('cancel')"
            />
        </div>

        <ScrollToTopProgress :remember-position="false" compact-on-mobile />
    </AppLayout>
</template>
