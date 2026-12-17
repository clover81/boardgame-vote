<script setup lang="ts">
import { backLink, fromDashboard } from '@/lib/back-link';
import { computed, onMounted, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Sun,
    Moon,
    Utensils,
    Clock,
    MessageSquare,
    Copy,
    ExternalLink,
    Share2,
    LockKeyholeOpen,
    Pencil,
    CopyPlus,
    Dices,
    CalendarPlus,
    UserPlus,
    RefreshCw,
    Download,
    BellRing,
    Mail,
    UsersRound,
    CalendarHeart,
} from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PhotoHero from '@/components/PhotoHero.vue';
import GuestAccountInvite from '@/components/GuestAccountInvite.vue';
import MeetupGuestEditor from '@/components/MeetupGuestEditor.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import MeetupDeleteDialog from '@/components/MeetupDeleteDialog.vue';
import MeetupJourneyOrganizer from '@/components/MeetupJourneyOrganizer.vue';
import type { MeetupJourney } from '@/types/meetup-journey';
import { playerNameColor, playerMeepleColor } from '@/lib/player-colors';
import { meetupDisplayStatus, meetupStatusLabels } from '@/lib/meetup-status';

type Answer = 'yes' | 'no' | 'maybe' | null;
type Activity = 'first_game' | 'second_game' | 'dinner';

interface Invitation {
    id: number;
    display_name: string;
    color: string | null;
    first_game: Answer;
    second_game: Answer;
    dinner: Answer;
    comment: string | null;
    responded_at: string | null;
    response_version: string;
    available_for_poll: boolean;
    personal_url: string | null;
    share_url: string | null;
    whatsapp_phone: string | null;
    email_alerts: boolean;
    push_alerts: boolean;
    player_id: number | null;
    account_status: 'self' | 'linked' | 'pending' | 'none' | null;
    can_invite_account: boolean;
}

const props = defineProps<{
    meetup: {
        id: number;
        name: string;
        starts_on: string;
        first_game_time: string | null;
        has_second_game: boolean;
        has_passed?: boolean;
        has_manual_plays?: boolean;
        manual_plays?: { id: number; game: string }[];
        second_game_time: string | null;
        has_dinner: boolean;
        dinner_time: string | null;
        description: string | null;
        status: string;
        notify_by_email: boolean;
        response_push_available?: boolean;
        mail_notifications_available: boolean;
        response_deadline: string | null;
        attendance_reminder_sent: boolean;
        guest_notifications_available: boolean;
        accepting_responses: boolean;
        attendance_updated: boolean;
        opening_issue: 'past' | 'expired' | 'no_guests' | null;
        can_edit: boolean;
        can_change_voting_mode: boolean;
        skip_voting: boolean;
        google_calendar_url: string | null;
    };
    journey: MeetupJourney | null;
    invitations: Invitation[];
    gameProposals: Record<
        number,
        { id: number; name: string; proposers: string[] }[]
    >;
    meetupPolls: {
        id: number;
        name: string;
        status: string;
        meetup_slot: number;
        has_registered_play: boolean;
        is_tied: boolean;
        participants_count: number;
        voted_count?: number | null;
        confirmed_not_in_poll: string[];
        poll_not_confirmed: string[];
    }[];
    recoveryLink: {
        invitation_id: number;
        url: string;
    } | null;
    accountInvite: {
        invitation_id: number;
        url: string;
        email: string;
    } | null;
}>();

const activities = computed(() =>
    [
        {
            key: 'first_game' as Activity,
            label: 'Primera partida',
            shortLabel: '1.ª partida',
            icon: Sun,
            visible: true,
        },
        {
            key: 'second_game' as Activity,
            label: 'Segunda partida',
            shortLabel: '2.ª partida',
            icon: Moon,
            visible: props.meetup.has_second_game,
        },
        {
            key: 'dinner' as Activity,
            label: 'Cena',
            shortLabel: 'Cena',
            icon: Utensils,
            visible: props.meetup.has_dinner,
        },
    ].filter((activity) => activity.visible),
);

const pending = computed(
    () =>
        props.invitations.filter((invitation) => !invitation.responded_at)
            .length,
);

const count = (activity: Activity, answer: Answer) =>
    props.invitations.filter((invitation) => invitation[activity] === answer)
        .length;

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

const timeLabel = (time: string | null) =>
    time ? time.slice(0, 5) + ' h' : 'Hora por concretar';

const answerLabel = (answer: Answer): string => {
    if (answer === null) return 'Pendiente';

    return {
        yes: 'Sí',
        no: 'No',
        maybe: 'Quizás',
    }[answer];
};

const statusForm = useForm({ status: '' });
const copied = ref<Record<number, { url: string; success: boolean }>>({});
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

const whatsappUrl = (guest: Invitation) => {
    if (!guest.share_url) return '';

    const meetup = props.meetup;

    const currentYear = new Intl.DateTimeFormat('es-ES', {
        year: 'numeric',
        timeZone: 'Europe/Madrid',
    }).format(new Date());

    const formattedDate = new Intl.DateTimeFormat('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        ...(meetup.starts_on.slice(0, 4) !== currentYear
            ? { year: 'numeric' as const }
            : {}),
        timeZone: 'UTC',
    }).format(new Date(meetup.starts_on + 'T12:00:00Z'));

    const date = formattedDate.charAt(0).toUpperCase() + formattedDate.slice(1);

    const shortTime = (time: string | null) =>
        time ? time.slice(0, 5) : 'Por concretar';

    const schedule = [
        `\u2600\uFE0F 1.\u00AA partida: ${shortTime(meetup.first_game_time)}`,
    ];

    if (meetup.has_second_game) {
        schedule.push(
            `\u{1F319} 2.\u00AA partida: ${shortTime(meetup.second_game_time)}`,
        );
    }

    if (meetup.has_dinner) {
        schedule.push(`\u{1F374} Cena: ${shortTime(meetup.dinner_time)}`);
    }

    const phase = guestPhase.value;
    const phaseLines: Record<Exclude<typeof phase, 'attendance'>, string> = {
        voting: `🗳️ ¡Ya puedes votar a qué jugamos en *${meetup.name}*!`,
        result: `🏆 ¡Ya tenemos juego para *${meetup.name}*! Mira el resultado:`,
        play: `🎲 Ya está registrada la partida de *${meetup.name}*. ¡Mira quién ganó!`,
    };

    const message =
        phase === 'attendance'
            ? [
                  `¡Hola, ${guest.display_name}!`,
                  `*${meetup.name}*`,
                  date,
                  '',
                  ...schedule,
                  '',
                  guest.responded_at
                      ? 'Consulta o actualiza tu asistencia aquí:'
                      : 'Confirma tu asistencia aquí:',
                  guest.share_url,
                  '',
                  'Guárdalo: con este mismo enlace votarás y verás el resultado.',
              ].join('\n')
            : [
                  `¡Hola, ${guest.display_name}!`,
                  phaseLines[phase],
                  guest.share_url,
              ].join('\n');

    // Con teléfono guardado se abre directamente su chat; sin él, WhatsApp
    // deja elegir el contacto.
    const chat = guest.whatsapp_phone ? guest.whatsapp_phone : '';

    return `https://wa.me/${chat}?text=${encodeURIComponent(message)}`;
};

const guestsWithEmail = computed(
    () =>
        props.invitations.filter(
            (guest) => guest.email_alerts || guest.push_alerts,
        ).length,
);

// Fase que toca avisar a cada invitado: la actual del recorrido.
const guestPhase = computed(() => props.journey?.current ?? 'attendance');

const shareLabel = (guest: Invitation) => {
    if (guestPhase.value !== 'attendance') return 'Avisar';

    return guest.responded_at ? 'Reenviar' : 'WhatsApp';
};

const shareAriaLabel = (guest: Invitation) => {
    const target = guest.whatsapp_phone
        ? `al chat de ${guest.display_name}`
        : `a ${guest.display_name}`;

    if (guestPhase.value !== 'attendance') {
        return `Avisar por WhatsApp ${target} de la fase actual`;
    }

    return `${guest.responded_at ? 'Reenviar' : 'Enviar'} invitación por WhatsApp ${target}`;
};

const copyInvitation = async (guest: Invitation) => {
    const url = guest.share_url;
    if (!url) return;
    try {
        await navigator.clipboard.writeText(url);
        copied.value[guest.id] = { url, success: true };
    } catch {
        copied.value[guest.id] = { url, success: false };
    }
};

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
            key: 'first_game' as Activity,
            label: 'Primera partida',
            icon: Sun,
            time: props.meetup.first_game_time,
            visible: true,
        },
        {
            slot: 2,
            key: 'second_game' as Activity,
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

const pollStatusLabel: Record<string, string> = {
    draft: 'Borrador',
    open: 'Abierta',
    closed: 'Cerrada',
};

const confirmedGuests = (activity: Activity) =>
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

            <section
                class="premium-panel mt-3 rounded-2xl p-4 sm:p-6"
                aria-label="Detalles de la quedada"
            >
                <div class="space-y-2 text-sm">
                    <p class="flex items-center gap-2">
                        <Sun class="size-5 text-amber-500" aria-hidden="true" />
                        Primera partida ·
                        {{ timeLabel(meetup.first_game_time) }}
                    </p>
                    <p
                        v-if="meetup.has_second_game"
                        class="flex items-center gap-2"
                    >
                        <Moon
                            class="size-5 text-violet-500"
                            aria-hidden="true"
                        />
                        Segunda partida ·
                        {{ timeLabel(meetup.second_game_time) }}
                    </p>
                    <p v-if="meetup.has_dinner" class="flex items-center gap-2">
                        <Utensils
                            class="size-5 text-emerald-600"
                            aria-hidden="true"
                        />
                        Cena · {{ timeLabel(meetup.dinner_time) }}
                    </p>
                </div>

                <p
                    v-if="meetup.description"
                    class="premium-metadata mt-4 text-sm leading-6 wrap-anywhere whitespace-pre-line"
                >
                    {{ meetup.description }}
                </p>

                <p
                    v-if="meetup.response_deadline"
                    class="premium-metadata mt-3 text-xs"
                >
                    Plazo de confirmación · {{ meetup.response_deadline }}
                    <template
                        v-if="
                            meetup.status === 'open' &&
                            meetup.guest_notifications_available &&
                            guestsWithEmail > 0
                        "
                    >
                        <br />
                        {{
                            meetup.attendance_reminder_sent
                                ? 'Recordatorio enviado a quien no había respondido.'
                                : `4 h antes se recordará por correo a quien no haya respondido.`
                        }}
                    </template>
                </p>

                <p class="premium-metadata mt-3 text-xs" role="status">
                    {{
                        meetup.status === 'cancelled'
                            ? 'Avisos de respuestas suspendidos: quedada cancelada.'
                            : !meetup.notify_by_email
                              ? 'Avisos de respuestas desactivados para esta quedada.'
                              : meetup.response_push_available
                                ? 'Te avisaremos en el móvil cuando respondan.'
                                : !meetup.mail_notifications_available
                                  ? 'Avisos por correo solicitados, pero el envío no está habilitado en el servidor.'
                                  : 'Te avisaremos por correo cuando respondan.'
                    }}
                </p>
            </section>

            <div v-if="meetup.can_edit" class="mt-3 grid">
                <Link
                    :href="`/meetups/${meetup.id}/edit`"
                    class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 py-2.5 text-sm font-bold"
                >
                    <Pencil class="size-4 shrink-0" aria-hidden="true" />
                    Editar quedada
                </Link>
            </div>

            <div
                v-if="meetup.google_calendar_url"
                class="mt-2 grid grid-cols-2 gap-2"
            >
                <a
                    :href="meetup.google_calendar_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 py-2.5 text-center text-sm leading-tight font-bold"
                >
                    <CalendarPlus class="size-5 shrink-0" aria-hidden="true" />
                    <span class="sm:hidden">Google Calendar</span
                    ><span class="max-sm:hidden">Añadir a Google Calendar</span>
                </a>
                <a
                    :href="`/meetups/${meetup.id}/calendar`"
                    class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 py-2.5 text-center text-sm leading-tight font-bold"
                >
                    <Download class="size-5 shrink-0" aria-hidden="true" />
                    <span class="sm:hidden">Otros calendarios</span
                    ><span class="max-sm:hidden"
                        >Descargar para otros calendarios</span
                    >
                </a>
            </div>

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
                <section
                    class="mt-3 grid gap-2 sm:gap-3"
                    :class="
                        activities.length === 2
                            ? 'grid-cols-3'
                            : activities.length === 3
                              ? 'grid-cols-2 lg:grid-cols-4'
                              : 'grid-cols-2'
                    "
                    aria-label="Resumen de asistencia"
                >
                    <div
                        v-for="activity in activities"
                        :key="activity.key"
                        class="premium-card min-w-0 rounded-2xl p-2.5 max-[359px]:p-2 sm:p-4"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="premium-heading text-3xl font-black tabular-nums"
                            >
                                {{ count(activity.key, 'yes') }}
                            </span>
                            <component
                                :is="activity.icon"
                                class="premium-metadata size-5"
                                aria-hidden="true"
                            />
                        </div>
                        <p
                            class="premium-heading mt-1 text-xs leading-tight font-bold break-words sm:text-sm"
                            :title="`${activity.label}: confirmados`"
                        >
                            <span class="sm:hidden">{{
                                activity.shortLabel
                            }}</span>
                            <span class="hidden sm:inline">{{
                                activity.label
                            }}</span>
                            <span class="sr-only"> confirmados</span>
                        </p>
                        <div
                            class="premium-metadata mt-1 flex flex-wrap gap-x-2 gap-y-0.5 text-xs tabular-nums"
                        >
                            <span class="whitespace-nowrap"
                                >{{ count(activity.key, 'maybe') }} quizás</span
                            >
                            <span class="whitespace-nowrap"
                                >{{ count(activity.key, 'no') }} no</span
                            >
                        </div>
                    </div>

                    <div
                        class="premium-card min-w-0 rounded-2xl p-2.5 max-[359px]:p-2 sm:p-4"
                    >
                        <div class="flex items-center justify-between">
                            <span class="premium-heading text-3xl font-black">{{
                                pending
                            }}</span>
                            <Clock
                                class="premium-metadata size-5"
                                aria-hidden="true"
                            />
                        </div>
                        <p
                            class="premium-heading mt-1 text-xs leading-tight font-bold break-words sm:text-sm"
                        >
                            <span class="sm:hidden">Pendientes</span>
                            <span class="hidden sm:inline">Sin responder</span>
                        </p>
                        <p class="premium-metadata mt-1 text-xs tabular-nums">
                            {{ invitations.length - pending }}/{{
                                invitations.length
                            }}
                            respondidos
                        </p>
                    </div>
                </section>

                <div
                    v-if="
                        meetup.status !== 'cancelled' ||
                        statusForm.errors.status
                    "
                    class="premium-divider mt-4 border-t pt-3"
                >
                    <h3 class="premium-heading text-sm font-black">
                        Confirmaciones
                    </h3>
                    <template v-if="meetup.status === 'draft'">
                        <p
                            v-if="!meetup.opening_issue"
                            class="premium-metadata mt-2 text-sm"
                        >
                            Abre las confirmaciones para generar los enlaces
                            personales de asistencia.
                        </p>
                        <button
                            v-if="!meetup.opening_issue"
                            type="button"
                            :disabled="statusForm.processing"
                            class="premium-primary mt-4 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl px-4 py-3 font-bold disabled:opacity-50"
                            @click="changeStatus('open')"
                        >
                            <LockKeyholeOpen
                                class="size-5"
                                aria-hidden="true"
                            />
                            Abrir confirmaciones
                        </button>
                    </template>

                    <template v-else-if="meetup.status !== 'cancelled'">
                        <p
                            class="mt-2 inline-flex rounded-full px-3 py-1 text-xs font-bold"
                            :class="
                                meetup.accepting_responses
                                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                                    : 'premium-pill'
                            "
                        >
                            {{
                                meetup.accepting_responses
                                    ? 'Recibiendo confirmaciones'
                                    : 'No admite nuevas respuestas'
                            }}
                        </p>

                        <p
                            v-if="meetup.accepting_responses"
                            class="premium-metadata mt-3 text-sm leading-6"
                        >
                            Envía a cada invitado su enlace desde la lista de
                            asistencia. Cada enlace permite responder únicamente
                            por su destinatario.
                        </p>
                        <p
                            v-if="
                                displayStatus === 'expired' && meetup.can_edit
                            "
                            class="premium-metadata mt-2 text-sm leading-6"
                        >
                            <Link
                                :href="`/meetups/${meetup.id}/edit#confirmaciones`"
                                class="font-bold underline underline-offset-2"
                            >
                                Ampliar el plazo
                            </Link>
                            para volver a recibir confirmaciones con los mismos
                            enlaces.
                        </p>

                        <button
                            v-if="
                                meetup.status === 'open' && !closeConfirmation
                            "
                            type="button"
                            class="mt-4 min-h-11 w-full rounded-xl border border-red-300 px-3 font-bold text-red-700 dark:border-red-900 dark:text-red-300"
                            @click="closeConfirmation = true"
                        >
                            Cerrar confirmaciones
                        </button>

                        <div
                            v-if="meetup.status === 'open' && closeConfirmation"
                            class="mt-4 rounded-xl border border-red-200 bg-red-50 p-3 dark:border-red-900 dark:bg-red-950/30"
                        >
                            <p
                                class="text-sm font-semibold text-red-800 dark:text-red-200"
                            >
                                Los invitados ya no podrán modificar sus
                                respuestas. ¿Continuar?
                            </p>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    :disabled="statusForm.processing"
                                    class="premium-outline min-h-11 rounded-xl font-bold"
                                    @click="closeConfirmation = false"
                                >
                                    Cancelar
                                </button>
                                <button
                                    type="button"
                                    :disabled="statusForm.processing"
                                    class="min-h-11 rounded-xl bg-red-700 px-2 font-bold text-white disabled:opacity-50"
                                    @click="changeStatus('close')"
                                >
                                    Cerrar
                                </button>
                            </div>
                        </div>
                    </template>

                    <button
                        v-if="
                            meetup.status === 'closed' && !meetup.opening_issue
                        "
                        type="button"
                        :disabled="statusForm.processing"
                        class="mt-3 min-h-11 w-full rounded-xl px-3 font-bold disabled:opacity-50"
                        :class="
                            hasMeetupPoll
                                ? 'premium-outline text-sm'
                                : 'premium-primary'
                        "
                        @click="changeStatus('open')"
                    >
                        Reabrir confirmaciones
                    </button>

                    <p
                        v-if="meetup.opening_issue === 'past'"
                        class="premium-metadata mt-3 text-sm"
                    >
                        Ya ha pasado la fecha de esta quedada.
                    </p>
                    <p
                        v-else-if="
                            meetup.opening_issue === 'expired' &&
                            meetup.can_edit
                        "
                        class="premium-metadata mt-3 text-sm"
                    >
                        El plazo ha vencido.
                        <Link
                            :href="`/meetups/${meetup.id}/edit#confirmaciones`"
                            class="font-bold underline underline-offset-2"
                        >
                            Ampliar el plazo
                        </Link>
                        antes de abrir las confirmaciones.
                    </p>
                    <p
                        v-else-if="
                            meetup.opening_issue === 'no_guests' &&
                            meetup.can_edit
                        "
                        class="premium-metadata mt-3 text-sm"
                    >
                        <Link
                            :href="`/meetups/${meetup.id}/edit#invitados`"
                            class="font-bold underline underline-offset-2"
                        >
                            Añadir invitados
                        </Link>
                        antes de abrir las confirmaciones.
                    </p>

                    <p
                        v-if="statusForm.errors.status"
                        role="alert"
                        class="mt-3 text-sm text-red-700 dark:text-red-300"
                    >
                        {{ statusForm.errors.status }}
                    </p>
                </div>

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
                        @click="showAttendance = true"
                    >
                        Ver asistencia
                    </button>
                </div>

                <div
                    v-show="showAttendance"
                    id="attendance-list"
                    class="mt-3 grid items-start gap-2 sm:gap-3 lg:grid-cols-2"
                >
                    <article
                        v-for="guest in invitations"
                        :key="guest.id"
                        class="premium-card min-w-0 rounded-xl p-2.5 sm:p-3"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2"
                        >
                            <!-- flex-auto: si el nombre y las respuestas no caben, las respuestas bajan de línea en vez de partir el nombre. -->
                            <p
                                :class="[
                                    'flex min-w-0 flex-auto items-center gap-1.5 text-sm font-bold sm:text-base',
                                    playerNameColor(
                                        guest.display_name,
                                        guest.color,
                                    ),
                                ]"
                            >
                                <MeepleIcon
                                    :class="[
                                        'size-5 shrink-0',
                                        playerMeepleColor(
                                            guest.display_name,
                                            guest.color,
                                        ),
                                    ]"
                                    aria-hidden="true"
                                />
                                <span class="min-w-0 wrap-anywhere">{{
                                    guest.display_name
                                }}</span>
                                <span
                                    v-if="guest.account_status === 'self'"
                                    class="shrink-0 rounded-full bg-brand px-2 py-0.5 text-[11px] font-black text-white"
                                    >Tú</span
                                >
                                <span
                                    v-if="guest.push_alerts"
                                    class="inline-flex shrink-0 text-zinc-500 dark:text-zinc-400"
                                    title="Recibe los avisos en el móvil"
                                >
                                    <BellRing
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    <span class="sr-only"
                                        >(recibe los avisos en el móvil)</span
                                    >
                                </span>
                                <span
                                    v-else-if="guest.email_alerts"
                                    class="inline-flex shrink-0 text-zinc-500 dark:text-zinc-400"
                                    title="Recibe los avisos por correo"
                                >
                                    <Mail class="size-4" aria-hidden="true" />
                                    <span class="sr-only"
                                        >(recibe los avisos por correo)</span
                                    >
                                </span>
                            </p>

                            <span
                                v-if="!guest.responded_at"
                                class="premium-pill premium-metadata rounded-full px-2.5 py-1 text-xs font-semibold"
                            >
                                Sin responder
                            </span>
                            <ul
                                v-else
                                class="flex flex-wrap items-center gap-1.5"
                                :aria-label="`Respuestas de ${guest.display_name}`"
                            >
                                <li
                                    v-for="activity in activities"
                                    :key="activity.key"
                                    :title="`${activity.label}: ${answerLabel(guest[activity.key])}`"
                                    class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-xs font-bold"
                                    :class="{
                                        'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300':
                                            guest[activity.key] === 'yes',
                                        'bg-red-50 text-red-800 dark:bg-red-500/15 dark:text-red-300':
                                            guest[activity.key] === 'no',
                                        'bg-amber-50 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300':
                                            guest[activity.key] === 'maybe',
                                        'premium-pill premium-metadata':
                                            guest[activity.key] === null,
                                    }"
                                >
                                    <component
                                        :is="activity.icon"
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span class="sr-only"
                                        >{{ activity.label }}:</span
                                    >
                                    {{ answerLabel(guest[activity.key]) }}
                                </li>
                            </ul>
                        </div>

                        <MeetupGuestEditor
                            :meetup-id="meetup.id"
                            :guest="guest"
                            :has-second-game="meetup.has_second_game"
                            :has-dinner="meetup.has_dinner"
                            :status="meetup.status"
                            :has-personal-link="!!guest.personal_url"
                            :recovery-url="null"
                        >
                            <template
                                v-if="
                                    guest.share_url &&
                                    (meetup.accepting_responses ||
                                        guestPhase !== 'attendance')
                                "
                                #share
                            >
                                <!-- Tú participas como uno más: abres tu enlace en vez de enviarlo. -->
                                <a
                                    v-if="guest.account_status === 'self'"
                                    :href="guest.share_url"
                                    class="flex min-h-11 min-w-24 flex-1 items-center justify-center gap-1.5 rounded-xl px-2 text-center text-xs font-bold max-[359px]:min-w-0 max-[359px]:px-1.5"
                                    :class="
                                        guest.responded_at
                                            ? 'premium-outline'
                                            : 'bg-brand text-white hover:bg-brand-hover'
                                    "
                                >
                                    <ExternalLink
                                        class="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {{
                                        guest.responded_at
                                            ? 'Abrir mi enlace'
                                            : 'Responder'
                                    }}
                                </a>
                                <template v-else>
                                    <a
                                        :href="whatsappUrl(guest)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        :aria-label="shareAriaLabel(guest)"
                                        class="flex min-h-11 min-w-24 flex-1 items-center justify-center gap-1.5 rounded-xl px-2 text-center text-xs font-bold max-[359px]:min-w-0 max-[359px]:px-1.5"
                                        :class="
                                            guest.responded_at
                                                ? 'border border-emerald-700/30 text-emerald-800 hover:bg-emerald-50 dark:border-emerald-400/30 dark:text-emerald-300 dark:hover:bg-emerald-500/10'
                                                : 'bg-emerald-700 text-white hover:bg-emerald-800'
                                        "
                                    >
                                        <Share2
                                            class="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        {{ shareLabel(guest) }}
                                    </a>
                                    <button
                                        type="button"
                                        class="premium-outline flex size-11 shrink-0 items-center justify-center rounded-xl max-[359px]:size-10"
                                        :aria-label="`Copiar enlace de ${guest.display_name}`"
                                        title="Copiar enlace personal"
                                        @click="copyInvitation(guest)"
                                    >
                                        <Copy
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </template>
                            </template>
                            <template v-if="guest.personal_url" #link>
                                <label class="block text-xs font-semibold">
                                    Mostrar enlace personal
                                    <input
                                        :value="guest.personal_url"
                                        readonly
                                        :aria-label="`Enlace personal de ${guest.display_name}`"
                                        class="premium-control mt-1 min-h-11 w-full min-w-0 rounded-lg px-2 text-xs"
                                        @focus="
                                            (
                                                $event.target as HTMLInputElement
                                            ).select()
                                        "
                                    />
                                </label>
                            </template>
                            <template #feedback>
                                <div
                                    v-if="
                                        meetup.accepting_responses &&
                                        guest.share_url &&
                                        copied[guest.id]?.url ===
                                            guest.share_url
                                    "
                                    class="min-w-0"
                                >
                                    <p
                                        role="status"
                                        class="premium-metadata text-xs"
                                    >
                                        {{
                                            copied[guest.id].success
                                                ? 'Enlace copiado. Compártelo solo con este invitado.'
                                                : 'No se ha podido copiar automáticamente. Selecciona el enlace.'
                                        }}
                                    </p>
                                    <input
                                        v-if="!copied[guest.id].success"
                                        :value="guest.share_url"
                                        readonly
                                        :aria-label="`Copiar manualmente el enlace de ${guest.display_name}`"
                                        class="premium-control mt-1 min-h-11 w-full min-w-0 rounded-lg px-2 text-xs"
                                        @focus="
                                            (
                                                $event.target as HTMLInputElement
                                            ).select()
                                        "
                                    />
                                </div>
                            </template>
                        </MeetupGuestEditor>

                        <GuestAccountInvite
                            :meetup-id="meetup.id"
                            :guest="guest"
                            :invite="
                                accountInvite?.invitation_id === guest.id
                                    ? accountInvite
                                    : null
                            "
                        />
                    </article>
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
                    <article
                        v-for="activity in pollCards"
                        :key="activity.slot"
                        class="premium-card flex min-w-0 flex-col gap-2 rounded-xl p-3 sm:p-4"
                    >
                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                            <div
                                class="premium-pill flex size-9 shrink-0 items-center justify-center rounded-lg"
                            >
                                <component
                                    :is="activity.icon"
                                    class="size-5"
                                    aria-hidden="true"
                                />
                            </div>
                            <div class="min-w-0 flex-1">
                                <h3
                                    class="premium-heading text-sm font-black sm:text-base"
                                >
                                    {{ activity.label }}
                                </h3>
                                <p class="premium-metadata text-xs">
                                    {{ timeLabel(activity.time) }}
                                </p>
                            </div>
                            <span
                                class="rounded-full px-2 py-1 text-xs font-bold tabular-nums"
                                :class="
                                    activity.confirmed.length
                                        ? 'premium-ideal'
                                        : 'premium-pill'
                                "
                            >
                                {{ activity.confirmed.length }}
                                {{
                                    activity.confirmed.length === 1
                                        ? 'confirmado'
                                        : 'confirmados'
                                }}
                            </span>
                        </div>

                        <div
                            v-if="activity.confirmed.length"
                            class="flex flex-wrap gap-1.5"
                        >
                            <span
                                v-for="guest in activity.confirmed"
                                :key="guest.id"
                                class="premium-pill inline-flex max-w-full min-w-0 flex-wrap items-center gap-1 rounded-full px-2 py-1 text-xs font-bold"
                            >
                                <MeepleIcon
                                    :class="[
                                        'size-4 shrink-0',
                                        playerMeepleColor(
                                            guest.display_name,
                                            guest.color,
                                        ),
                                    ]"
                                    aria-hidden="true"
                                />
                                <span
                                    :class="[
                                        'min-w-0 wrap-anywhere',
                                        playerNameColor(
                                            guest.display_name,
                                            guest.color,
                                        ),
                                    ]"
                                    >{{ guest.display_name }}</span
                                >
                                <span
                                    v-if="!guest.available_for_poll"
                                    class="rounded-full bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                                    >No disponible</span
                                >
                            </span>
                        </div>
                        <p v-else class="premium-metadata text-xs">
                            Sin asistentes confirmados.
                        </p>

                        <p
                            v-if="
                                activity.confirmed.length !== activity.available
                            "
                            class="premium-metadata text-xs leading-5"
                        >
                            {{ activity.available }} disponibles para votar. No
                            se preseleccionan jugadores inactivos o eliminados.
                        </p>

                        <details
                            v-if="activity.proposals.length"
                            class="premium-panel min-w-0 rounded-lg px-2.5"
                        >
                            <summary
                                class="premium-heading min-h-11 cursor-pointer py-3 text-xs font-bold sm:text-sm"
                            >
                                {{ activity.proposals.length }}
                                {{
                                    activity.proposals.length === 1
                                        ? 'juego propuesto'
                                        : 'juegos propuestos'
                                }}
                            </summary>
                            <ul class="space-y-2 pb-3">
                                <li
                                    v-for="game in activity.proposals"
                                    :key="game.id"
                                    class="premium-divider border-t pt-2"
                                >
                                    <p
                                        class="premium-heading text-sm font-bold wrap-anywhere"
                                    >
                                        {{ game.name }}
                                    </p>
                                    <p
                                        class="premium-metadata text-xs wrap-anywhere"
                                    >
                                        Propuesto por
                                        {{ game.proposers.join(', ') }}
                                    </p>
                                </li>
                            </ul>
                            <Link
                                v-if="activity.reviewProposalsUrl"
                                :href="activity.reviewProposalsUrl"
                                class="premium-outline mb-2 flex min-h-11 items-center justify-center rounded-lg px-2 text-center text-xs font-bold"
                            >
                                Revisar propuestas en la votación
                            </Link>
                        </details>
                        <p
                            v-else-if="
                                meetup.status === 'open' ||
                                meetup.status === 'closed'
                            "
                            class="premium-metadata text-xs"
                        >
                            Sin juegos propuestos.
                        </p>

                        <template v-if="activity.poll">
                            <div
                                class="premium-divider flex flex-wrap items-center justify-between gap-1.5 border-t pt-2"
                            >
                                <span
                                    class="premium-metadata min-w-0 text-xs font-semibold wrap-anywhere"
                                    >{{ activity.poll.name }}</span
                                >
                                <span
                                    class="meetup-status shrink-0 rounded-full px-2 py-1 text-xs font-bold"
                                    :data-status="activity.poll.status"
                                >
                                    {{
                                        pollStatusLabel[activity.poll.status] ??
                                        activity.poll.status
                                    }}
                                </span>
                            </div>
                            <div
                                class="flex flex-wrap items-center gap-x-2 gap-y-1"
                            >
                                <p
                                    v-if="activity.poll.voted_count != null"
                                    class="premium-metadata text-xs font-semibold"
                                >
                                    {{ activity.poll.voted_count }}&nbsp;de
                                    {{
                                        activity.poll.participants_count
                                    }}&nbsp;han votado
                                </p>
                                <p v-else class="premium-metadata text-xs">
                                    {{
                                        activity.poll.participants_count
                                    }}&nbsp;participantes en la votación
                                </p>
                                <span
                                    v-if="activity.poll.has_registered_play"
                                    class="rounded-full bg-emerald-100 px-2 py-1 text-xs font-bold text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200"
                                >
                                    Partida registrada
                                </span>
                            </div>
                            <details
                                v-if="
                                    activity.hasDifferences &&
                                    activity.poll.status !== 'closed'
                                "
                                class="rounded-lg border border-amber-200 bg-amber-50 px-2.5 dark:border-amber-900 dark:bg-amber-950/30"
                            >
                                <summary
                                    class="min-h-11 cursor-pointer py-3 text-xs font-bold text-amber-900 dark:text-amber-200"
                                >
                                    Revisar diferencias de asistencia
                                </summary>
                                <div
                                    class="space-y-2 pb-3 text-xs leading-5 text-amber-900 dark:text-amber-200"
                                >
                                    <p
                                        v-if="
                                            activity.poll.confirmed_not_in_poll
                                                .length
                                        "
                                        class="wrap-anywhere"
                                    >
                                        <strong
                                            >Confirmados disponibles que no
                                            están en la votación:</strong
                                        >
                                        {{
                                            activity.poll.confirmed_not_in_poll.join(
                                                ', ',
                                            )
                                        }}.
                                    </p>
                                    <p
                                        v-if="
                                            activity.poll.poll_not_confirmed
                                                .length
                                        "
                                        class="wrap-anywhere"
                                    >
                                        <strong
                                            >Participantes sin confirmación
                                            disponible actual:</strong
                                        >
                                        {{
                                            activity.poll.poll_not_confirmed.join(
                                                ', ',
                                            )
                                        }}.
                                    </p>
                                    <p>
                                        Puede deberse a cambios de asistencia o
                                        a una selección manual. No se modifica
                                        la votación automáticamente.
                                    </p>
                                </div>
                            </details>
                            <div class="flex flex-wrap gap-2">
                                <Link
                                    :href="`/polls/${activity.poll.id}?from=meetup`"
                                    class="premium-outline flex min-h-11 flex-1 basis-32 items-center justify-center rounded-xl px-3 py-2 text-center text-sm font-bold"
                                >
                                    {{
                                        activity.poll.status === 'closed'
                                            ? 'Ver resultados'
                                            : 'Ver votación'
                                    }}
                                </Link>
                                <Link
                                    v-if="
                                        activity.poll.status === 'closed' &&
                                        !activity.poll.has_registered_play
                                    "
                                    :href="`/polls/${activity.poll.id}/register-play?from=meetup`"
                                    class="premium-primary flex min-h-11 flex-1 basis-32 items-center justify-center rounded-xl px-3 py-2 text-center text-sm font-bold"
                                >
                                    Registrar partida
                                </Link>
                            </div>
                        </template>
                        <template v-else-if="meetup.can_edit">
                            <p
                                v-if="activity.available < 2"
                                class="text-xs leading-5 text-amber-800 dark:text-amber-200"
                            >
                                Necesitas al menos dos jugadores. Puedes
                                añadirlos manualmente.
                            </p>
                            <Link
                                :href="`/polls/create?meetup_id=${meetup.id}&meetup_slot=${activity.slot}`"
                                class="premium-primary flex min-h-11 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold"
                            >
                                <Dices
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{
                                    activity.slot === 1
                                        ? 'Preparar primera votación'
                                        : 'Preparar segunda votación'
                                }}
                            </Link>
                        </template>
                        <p v-else class="premium-metadata text-xs">
                            No se pueden preparar nuevas votaciones para esta
                            quedada.
                        </p>
                    </article>
                </div>
                <p class="premium-metadata mt-2 text-xs leading-5">
                    Las votaciones conservan sus propios participantes.
                </p>
            </section>

            <section class="premium-panel mt-5 rounded-2xl p-4 sm:p-6">
                <h2
                    class="premium-heading flex items-center gap-2 text-lg font-black"
                >
                    <MessageSquare class="size-5" aria-hidden="true" />
                    Comentarios privados
                </h2>

                <p
                    v-if="!comments.length"
                    class="premium-metadata mt-3 text-sm"
                >
                    Todavía no hay comentarios.
                </p>

                <div v-else class="mt-3 space-y-3">
                    <article
                        v-for="guest in comments"
                        :key="guest.id"
                        class="premium-pill rounded-xl p-3"
                    >
                        <p
                            :class="[
                                'font-bold',
                                playerNameColor(
                                    guest.display_name,
                                    guest.color,
                                ),
                            ]"
                        >
                            {{ guest.display_name }}
                        </p>
                        <p
                            class="mt-1 text-sm leading-6 wrap-anywhere whitespace-pre-line"
                        >
                            {{ guest.comment }}
                        </p>
                    </article>
                </div>
            </section>

            <!-- Lo que no es del día a día, al final y junto. -->
            <section
                class="premium-panel mt-5 rounded-2xl p-4 sm:p-6"
                aria-labelledby="otras-opciones"
            >
                <h2
                    id="otras-opciones"
                    class="premium-heading text-lg font-black"
                >
                    Otras opciones
                </h2>
                <p class="premium-metadata mt-1 text-sm">
                    Crea otra quedada con los mismos datos e invitados.
                </p>
                <div class="mt-3 grid">
                    <Link
                        :href="`/meetups/${meetup.id}/duplicate`"
                        class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 py-2.5 text-sm font-bold"
                    >
                        <CopyPlus class="size-4 shrink-0" aria-hidden="true" />
                        Duplicar quedada
                    </Link>
                </div>

                <!-- Acciones destructivas plegadas para no tocarlas sin querer. -->
                <details class="premium-divider mt-4 border-t pt-2">
                    <summary
                        class="premium-metadata min-h-11 cursor-pointer py-3 text-sm font-semibold"
                    >
                        Cancelar o eliminar la quedada
                    </summary>

                    <template v-if="meetup.status !== 'cancelled'">
                        <button
                            v-if="!cancelConfirmation"
                            type="button"
                            class="min-h-11 w-full rounded-xl border border-red-300 px-3 text-sm font-bold text-red-700 dark:border-red-900 dark:text-red-300"
                            @click="cancelConfirmation = true"
                        >
                            Cancelar quedada
                        </button>

                        <div
                            v-else
                            class="rounded-xl border border-red-200 bg-red-50 p-3 dark:border-red-900 dark:bg-red-950/30"
                        >
                            <p
                                class="text-sm font-semibold text-red-800 dark:text-red-200"
                            >
                                La reunión quedará cancelada y no admitirá
                                nuevas respuestas. Se conservará su historial.
                                Si ya hay votaciones asociadas, deberás
                                gestionarlas por separado.
                            </p>

                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    :disabled="statusForm.processing"
                                    class="premium-outline min-h-11 rounded-xl text-sm font-bold"
                                    @click="cancelConfirmation = false"
                                >
                                    Volver
                                </button>

                                <button
                                    type="button"
                                    :disabled="statusForm.processing"
                                    class="min-h-11 rounded-xl bg-red-700 px-2 text-sm font-bold text-white disabled:opacity-50"
                                    @click="changeStatus('cancel')"
                                >
                                    Confirmar
                                </button>
                            </div>
                        </div>
                    </template>

                    <div class="mt-2">
                        <MeetupDeleteDialog
                            :meetup-id="meetup.id"
                            :meetup-name="meetup.name"
                        />
                    </div>
                </details>
            </section>
        </div>

        <ScrollToTopProgress :remember-position="false" compact-on-mobile />
    </AppLayout>
</template>
