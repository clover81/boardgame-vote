<script setup lang="ts">
import {
    backLink,
    isDocumentEntry,
    meetupLinkOrigin,
    resolveMeetupBack,
    withMeetupOrigin,
} from '@/lib/back-link';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Sun,
    Moon,
    Utensils,
    Dices,
    UserPlus,
    UsersRound,
    CalendarHeart,
} from '@lucide/vue';
import AutoRefreshStatus from '@/components/AutoRefreshStatus.vue';
import PhotoHero from '@/components/PhotoHero.vue';
import { useAutoRefresh } from '@/composables/useAutoRefresh';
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
import {
    meetupDisplayStatus,
    meetupStatusLabels,
    meetupStatusStyle,
} from '@/lib/meetup-status';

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
    fromAvailability?: number | null;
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

// La asistencia y las propuestas se actualizan solas mientras la sesión
// sigue abierta; el botón pequeño queda para pedirlo a mano.
const autoRefresh = useAutoRefresh({
    only: () => [
        'meetup',
        'invitations',
        'meetupPolls',
        'recoveryLink',
        'gameProposals',
        'journey',
    ],
    enabled: () =>
        props.meetup.status === 'open' || props.meetup.status === 'closed',
    busy: () =>
        statusForm.processing ||
        closeConfirmation.value ||
        cancelConfirmation.value,
});
const { refreshing, failed, lastUpdated, now } = autoRefresh;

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

// «Volver» lleva a donde se abrió la sesión. Al regresar a ella desde
// dentro (tras editarla, votar o registrar la partida) la dirección no
// trae el origen: se recupera y se vuelve a poner en la dirección, para
// que recargar o ir atrás y adelante lo conserven.
const currentPage = usePage();
const meetupBack = resolveMeetupBack({
    meetupId: props.meetup.id,
    userId: currentPage.props.auth.user?.id,
    pageUrl: currentPage.url,
    documentEntry: isDocumentEntry(),
});
const meetupBackLink = backLink(meetupBack.path);

const carryOrigin = (url: string) =>
    router.replace({
        url: withMeetupOrigin(url, meetupBack.path),
        preserveScroll: true,
        preserveState: true,
        preserveFlash: true,
    });

onMounted(() => {
    if (meetupBack.carryInUrl) carryOrigin(currentPage.url);
});

// Una acción de la propia ficha (abrir o cerrar confirmaciones…) puede
// redirigir a esta misma página sin el origen: se vuelve a poner, para que
// recargar no lo pierda. Solo en esta sesión, no en la pantalla a la que
// se va (durante el fundido conviven las dos).
watch(
    () => currentPage.url,
    (url) => {
        if (
            meetupBack.path !== '/meetups' &&
            url.split(/[?#]/)[0] === `/meetups/${props.meetup.id}` &&
            meetupLinkOrigin(url).kind === 'none'
        ) {
            carryOrigin(url);
        }
    },
);
</script>

<template>
    <Head :title="meetup.name" />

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
            kicker="Organizar"
            :icon="CalendarHeart"
        >
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <span
                    class="meetup-status inline-flex rounded-full px-3 py-1 text-xs font-bold"
                    :data-status="
                        meetupStatusStyle(
                            journey?.phase_label,
                            journey?.completed,
                            displayStatus,
                        )
                    "
                >
                    {{
                        journey?.phase_label ??
                        meetupStatusLabels[displayStatus] ??
                        displayStatus
                    }}
                </span>

                <!-- Lo que más se consulta, a un toque: lleva a «Asistencia». -->
                <a
                    v-if="invitations.length"
                    href="#asistencia"
                    class="inline-flex min-h-10 max-w-full items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-bold text-white hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                    @click="showAttendance = true"
                >
                    <UsersRound class="size-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{ attendanceSummary }}</span>
                </a>
            </div>
        </PhotoHero>

        <!-- Sesión creada desde «Buscar fecha entre todos». -->
        <p
            v-if="fromAvailability && meetup.status === 'draft'"
            class="premium-pill mt-3 rounded-2xl px-4 py-3 text-sm font-semibold"
            data-from-availability
        >
            Fecha elegida entre todos. Estar disponible no es confirmar: al
            abrir la sesión, cada invitado confirma si va.
            <Link
                :href="`/availability/${fromAvailability}`"
                class="font-bold underline underline-offset-2"
                >Ver la consulta</Link
            >
        </p>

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
            <div class="flex items-center justify-between gap-2">
                <h2
                    id="asistencia"
                    ref="attendanceHeading"
                    tabindex="-1"
                    class="premium-heading scroll-mt-20 text-lg font-black"
                >
                    Asistencia
                </h2>

                <Link
                    v-if="
                        showAttendance &&
                        meetup.status === 'open' &&
                        meetup.can_edit
                    "
                    :href="`/meetups/${meetup.id}/edit#invitados`"
                    class="premium-secondary inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-xl px-3 text-xs font-bold"
                >
                    <UserPlus class="size-4 shrink-0" aria-hidden="true" />
                    Añadir invitados
                </Link>
            </div>
            <AutoRefreshStatus
                v-if="
                    showAttendance &&
                    (meetup.status === 'open' || meetup.status === 'closed')
                "
                class="-mt-1"
                :refreshing="refreshing"
                :failed="failed"
                :last-updated="lastUpdated"
                :now="now"
                @refresh="autoRefresh.refreshNow"
            />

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

            <div
                v-if="!showAttendance"
                class="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1"
            >
                <p class="premium-metadata flex items-center gap-1.5 text-sm">
                    <UsersRound class="size-4 shrink-0" aria-hidden="true" />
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
            </div>
            <p class="premium-metadata mt-1 text-xs leading-5 sm:text-sm">
                Prepara cada votación con los asistentes confirmados.
            </p>

            <div class="mt-3 grid items-start gap-2 sm:gap-3 md:grid-cols-2">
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
</template>
