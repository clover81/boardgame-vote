<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Sun, Moon, Utensils, Clock, MessageSquare, Copy, Share2, LockKeyholeOpen, Pencil, CopyPlus, Dices, CalendarPlus } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import MeetupHero from '@/components/MeetupHero.vue';
import MeetupGuestEditor from '@/components/MeetupGuestEditor.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import MeetupDeleteDialog from '@/components/MeetupDeleteDialog.vue';
import { playerNameColor, playerMeepleColor } from '@/lib/player-colors';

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
    available_for_poll: boolean;
    personal_url: string | null;
}

const props = defineProps<{
    meetup: {
        id: number;
        name: string;
        starts_on: string;
        first_game_time: string | null;
        has_second_game: boolean;
        second_game_time: string | null;
        has_dinner: boolean;
        dinner_time: string | null;
        description: string | null;
        status: string;
        notify_by_email: boolean;
        mail_notifications_available: boolean;
        response_deadline: string | null;
        accepting_responses: boolean;
        can_edit: boolean;
    };
    invitations: Invitation[];
    meetupPolls: {
        id: number;
        name: string;
        status: string;
        meetup_slot: number;
    }[];
    recoveryLink: {
        invitation_id: number;
        url: string;
    } | null;
}>();

const activities = computed(() => [
    { key: 'first_game' as Activity, label: 'Primera partida', icon: Sun, visible: true },
    { key: 'second_game' as Activity, label: 'Segunda partida', icon: Moon, visible: props.meetup.has_second_game },
    { key: 'dinner' as Activity, label: 'Cena', icon: Utensils, visible: props.meetup.has_dinner },
].filter(activity => activity.visible));

const pending = computed(() =>
    props.invitations.filter(invitation => !invitation.responded_at).length
);

const count = (activity: Activity, answer: Answer) =>
    props.invitations.filter(invitation => invitation[activity] === answer).length;

const comments = computed(() =>
    props.invitations.filter(invitation => invitation.comment?.trim())
);

const dateLabel = computed(() => new Intl.DateTimeFormat('es-ES', {
    dateStyle: 'full',
}).format(new Date(props.meetup.starts_on + 'T12:00:00')));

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
const copied = ref<Record<number, string>>({});
const closeConfirmation = ref(false);
const cancelConfirmation = ref(false);
const refreshing = ref(false);

const refreshAttendance = () => {
    if (refreshing.value) return;

    refreshing.value = true;

    router.reload({
        only: ['meetup', 'invitations', 'meetupPolls', 'recoveryLink'],
        onFinish: () => {
            refreshing.value = false;
        },
    });
};

const whatsappUrl = (guest: Invitation) => {
    if (!guest.personal_url) return '';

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

    const date = formattedDate.charAt(0).toUpperCase()
        + formattedDate.slice(1);

    const shortTime = (time: string | null) =>
        time ? time.slice(0, 5) : 'Por concretar';

    const schedule = [
        `\u2600\uFE0F 1.\u00AA partida: ${shortTime(meetup.first_game_time)}`,
    ];

    if (meetup.has_second_game) {
        schedule.push(
            `\u{1F319} 2.\u00AA partida: ${shortTime(meetup.second_game_time)}`
        );
    }

    if (meetup.has_dinner) {
        schedule.push(
            `\u{1F374} Cena: ${shortTime(meetup.dinner_time)}`
        );
    }

    const message = [
        `¡Hola, ${guest.display_name}!`,
        `*${meetup.name}*`,
        date,
        '',
        ...schedule,
        '',
        guest.responded_at ? 'Consulta o actualiza tu asistencia aquí:' : 'Confirma tu asistencia aquí:',
        guest.personal_url,
    ].join('\n');

    return 'https://wa.me/?text=' + encodeURIComponent(message);
};

const copyInvitation = async (guest: Invitation) => {
    if (!guest.personal_url) return;
    try {
        await navigator.clipboard.writeText(guest.personal_url);
        copied.value[guest.id] = 'Enlace copiado.';
    } catch {
        copied.value[guest.id] = 'Abre «Mostrar enlace personal» y cópialo.';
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

const pollActivities = computed(() => [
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
].filter(activity => activity.visible));

const pollFor = (slot: number) =>
    props.meetupPolls.find(poll => poll.meetup_slot === slot);

const confirmedGuests = (activity: Activity) =>
    props.invitations.filter(guest =>
        guest.responded_at && guest[activity] === 'yes'
    );


const availableConfirmedCount = (activity: Activity) =>
    confirmedGuests(activity).filter(guest => guest.available_for_poll).length;

</script>

<template>
    <Head :title="meetup.name" />

    <AppLayout>
        <div class="clover-premium meetup-premium mx-auto box-border w-full min-w-0 max-w-7xl px-4 pt-4 pb-24 sm:px-6 sm:pt-6">
            <Link href="/meetups" class="premium-metadata text-sm font-bold hover:underline">
                ← Volver a partidas organizadas
            </Link>

            <MeetupHero class="mt-4" :title="meetup.name" :subtitle="dateLabel">
                <span class="meetup-status mt-3 inline-flex rounded-full px-3 py-1 text-xs font-bold" :data-status="meetup.status">
                    {{ { draft: 'Borrador', open: 'Abierta', closed: 'Cerrada', cancelled: 'Cancelada' }[meetup.status] ?? meetup.status }}
                </span>
            </MeetupHero>

            <section class="premium-panel mt-3 rounded-2xl p-4 sm:p-6" aria-label="Detalles de la partida">
                <div class="space-y-2 text-sm">
                    <p class="flex items-center gap-2">
                        <Sun class="size-5 text-amber-500" aria-hidden="true" />
                        Primera partida · {{ timeLabel(meetup.first_game_time) }}
                    </p>
                    <p v-if="meetup.has_second_game" class="flex items-center gap-2">
                        <Moon class="size-5 text-violet-500" aria-hidden="true" />
                        Segunda partida · {{ timeLabel(meetup.second_game_time) }}
                    </p>
                    <p v-if="meetup.has_dinner" class="flex items-center gap-2">
                        <Utensils class="size-5 text-emerald-600" aria-hidden="true" />
                        Cena · {{ timeLabel(meetup.dinner_time) }}
                    </p>
                </div>

                <p v-if="meetup.description" class="premium-metadata mt-4 wrap-anywhere whitespace-pre-line text-sm leading-6">
                    {{ meetup.description }}
                </p>

                <p v-if="meetup.response_deadline" class="premium-metadata mt-3 text-xs">
                    Confirmar antes del {{ meetup.response_deadline }}
                </p>

                <p class="premium-metadata mt-3 text-xs" role="status">
                    {{ meetup.status === 'cancelled'
                        ? 'Avisos por correo suspendidos: partida cancelada.'
                        : !meetup.notify_by_email
                            ? 'Avisos por correo desactivados para esta partida.'
                            : !meetup.mail_notifications_available
                                ? 'Avisos por correo solicitados, pero el envío no está habilitado en el servidor.'
                                : 'Avisos por correo habilitados.' }}
                </p>
            </section>


            <div class="mt-3 grid gap-2" :class="meetup.can_edit ? 'grid-cols-2' : 'grid-cols-1'">
                <Link
                    v-if="meetup.can_edit"
                    :href="`/meetups/${meetup.id}/edit`"
                    class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 py-2.5 text-sm font-bold"
                >
                    <Pencil class="size-4 shrink-0" aria-hidden="true" />
                    Editar partida
                </Link>

                <Link
                    :href="`/meetups/${meetup.id}/duplicate`"
                    class="premium-secondary flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 py-2.5 text-sm font-bold"
                >
                    <CopyPlus class="size-4 shrink-0" aria-hidden="true" />
                    Duplicar
                </Link>
            </div>


            <a
                v-if="meetup.can_edit"
                :href="`/meetups/${meetup.id}/calendar`"
                class="premium-outline mt-2 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-sm font-bold"
            >
                <CalendarPlus class="size-5 shrink-0" aria-hidden="true" />
                Añadir al calendario
            </a>

            <section class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="Resumen de asistencia">
                <div
                    v-for="activity in activities"
                    :key="activity.key"
                    class="premium-card rounded-2xl p-3 sm:p-4"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="premium-heading text-3xl font-black tabular-nums">
                            {{ count(activity.key, 'yes') }}
                        </span>
                        <component :is="activity.icon" class="premium-metadata size-5" aria-hidden="true" />
                    </div>
                    <p class="premium-heading mt-1 text-sm font-bold">
                        {{ activity.label }}
                    </p>
                    <p class="premium-metadata mt-1 text-xs">
                        Confirmados · {{ count(activity.key, 'maybe') }} quizás · {{ count(activity.key, 'no') }} no
                    </p>
                </div>

                <div class="premium-card rounded-2xl p-3 sm:p-4">
                    <div class="flex items-center justify-between">
                        <span class="premium-heading text-3xl font-black">{{ pending }}</span>
                        <Clock class="premium-metadata size-5" aria-hidden="true" />
                    </div>
                    <p class="premium-heading mt-1 text-sm font-bold">Sin responder</p>
                    <p class="premium-metadata mt-1 text-xs">{{ invitations.length - pending }} de {{ invitations.length }} han respondido</p>
                </div>
            </section>

            <section class="premium-panel mt-4 rounded-2xl p-4 sm:p-6">
                <h2 class="premium-heading text-lg font-black">Invitaciones personales</h2>

                <template v-if="meetup.status === 'draft'">
                    <p class="premium-metadata mt-2 text-sm">
                        Abre la partida cuando estés listo para recibir confirmaciones.
                    </p>
                    <button
                        type="button"
                        :disabled="statusForm.processing"
                        class="premium-primary mt-4 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl px-4 py-3 font-bold disabled:opacity-50"
                        @click="changeStatus('open')"
                    >
                        <LockKeyholeOpen class="size-5" aria-hidden="true" />
                        Abrir partida
                    </button>
                </template>

                <template v-else-if="meetup.status !== 'cancelled'">
                    <p
                        class="mt-3 inline-flex rounded-full px-3 py-1 text-xs font-bold"
                        :class="meetup.accepting_responses
                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                            : 'premium-pill'"
                    >
                        {{ meetup.accepting_responses ? 'Recibiendo confirmaciones' : 'No admite nuevas respuestas' }}
                    </p>

                    <p class="premium-metadata mt-3 text-sm leading-6">
                        Envía a cada invitado su enlace desde la sección de asistencia.
                        Cada enlace permite responder únicamente por su destinatario.
                    </p>

                    <button
                        v-if="meetup.status === 'open' && !closeConfirmation"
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
                        <p class="text-sm font-semibold text-red-800 dark:text-red-200">
                            Los invitados ya no podrán modificar sus respuestas. ¿Continuar?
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
                    v-if="meetup.status === 'closed'"
                    type="button"
                    :disabled="statusForm.processing"
                    class="premium-primary mt-3 min-h-11 w-full rounded-xl px-3 font-bold disabled:opacity-50"
                    @click="changeStatus('open')"
                >
                    Reabrir confirmaciones
                </button>

                <details
                    v-if="meetup.status !== 'cancelled'"
                    class="premium-divider mt-4 border-t pt-2"
                >
                    <summary class="premium-metadata min-h-11 cursor-pointer py-3 text-sm font-semibold">
                        Otras opciones
                    </summary>

                    <button
                        v-if="!cancelConfirmation"
                        type="button"
                        class="min-h-11 w-full rounded-xl border border-red-300 px-3 text-sm font-bold text-red-700 dark:border-red-900 dark:text-red-300"
                        @click="cancelConfirmation = true"
                    >
                        Cancelar partida
                    </button>

                    <div
                        v-else
                        class="rounded-xl border border-red-200 bg-red-50 p-3 dark:border-red-900 dark:bg-red-950/30"
                    >
                        <p class="text-sm font-semibold text-red-800 dark:text-red-200">
                            La reunión quedará cancelada y no admitirá nuevas respuestas.
                            Se conservará su historial. Si ya hay votaciones asociadas,
                            deberás gestionarlas por separado.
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
                </details>

                <div class="premium-divider mt-4 border-t pt-4">
                    <MeetupDeleteDialog :meetup-id="meetup.id" :meetup-name="meetup.name" />
                </div>

                <p v-if="statusForm.errors.status" role="alert" class="mt-3 text-sm text-red-700 dark:text-red-300">
                    {{ statusForm.errors.status }}
                </p>
            </section>

            <section class="premium-panel mt-5 rounded-2xl p-4 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="premium-heading text-lg font-black">Asistencia</h2>

                    <button
                        type="button"
                        :disabled="refreshing"
                        class="premium-outline min-h-11 rounded-xl px-3 text-xs font-bold disabled:opacity-50"
                        @click="refreshAttendance"
                    >
                        {{ refreshing ? 'Actualizando...' : 'Actualizar asistencia' }}
                    </button>
                </div>

                <div class="mt-4 grid items-start gap-3 lg:grid-cols-2">
                    <article
                        v-for="guest in invitations"
                        :key="guest.id"
                        class="premium-card min-w-0 rounded-xl p-3"
                    >
                        <p :class="['flex min-w-0 items-center gap-2 font-bold wrap-anywhere', playerNameColor(guest.display_name, guest.color)]">
                            <MeepleIcon
                                :class="['size-5 shrink-0', playerMeepleColor(guest.display_name, guest.color)]"
                                aria-hidden="true"
                            />
                            <span class="min-w-0 flex-1 wrap-anywhere">{{ guest.display_name }}</span>
                        </p>

                        <div class="mt-3 grid gap-2" :class="activities.length === 3 ? 'grid-cols-3' : activities.length === 2 ? 'grid-cols-2' : 'grid-cols-1'">
                            <div
                                v-for="activity in activities"
                                :key="activity.key"
                                class="premium-pill min-w-0 rounded-lg p-2 text-center"
                            >
                                <p class="premium-metadata wrap-anywhere text-xs">{{ activity.label }}</p>
                                <p
                                    class="mt-1 text-xs font-bold"
                                    :class="{
                                        'text-emerald-700 dark:text-emerald-300': guest[activity.key] === 'yes',
                                        'text-red-700 dark:text-red-300': guest[activity.key] === 'no',
                                        'text-amber-700 dark:text-amber-300': guest[activity.key] === 'maybe',
                                        'premium-metadata': guest[activity.key] === null,
                                    }"
                                >
                                    {{ answerLabel(guest[activity.key]) }}
                                </p>
                            </div>
                        </div>

                        <div v-if="guest.personal_url" class="mt-3 space-y-2">
                            <div class="grid grid-cols-2 gap-2">
                                <a
                                    :href="whatsappUrl(guest)"
                                    target="_blank" rel="noopener noreferrer"
                                    class="flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-2 text-center text-xs font-bold text-white"
                                >
                                    <Share2 class="size-4 shrink-0" aria-hidden="true" />
                                    {{ guest.responded_at ? 'Reenviar' : 'WhatsApp' }}
                                </a>
                                <button
                                    type="button"
                                    class="premium-outline flex min-h-11 items-center justify-center gap-1.5 rounded-xl px-2 text-xs font-bold"
                                    @click="copyInvitation(guest)"
                                >
                                    <Copy class="size-4 shrink-0" aria-hidden="true" />
                                    Copiar enlace
                                </button>
                            </div>
                            <details>
                                <summary class="premium-metadata cursor-pointer py-2 text-xs font-semibold">Mostrar enlace personal</summary>
                                <input :value="guest.personal_url" readonly
                                    :aria-label="`Enlace personal de ${guest.display_name}`"
                                    class="premium-control w-full min-w-0 rounded-lg px-2 py-2 text-xs"
                                    @focus="($event.target as HTMLInputElement).select()" />
                            </details>
                            <p v-if="copied[guest.id]" role="status" class="premium-metadata text-xs">{{ copied[guest.id] }}</p>
                        </div>

                        <MeetupGuestEditor
                            :meetup-id="meetup.id"
                            :guest="guest"
                            :has-second-game="meetup.has_second_game"
                            :has-dinner="meetup.has_dinner"
                            :status="meetup.status"
                            :recovery-url="null"
                        />
                    </article>
                </div>
            </section>


            <section class="premium-panel mt-5 rounded-2xl p-4 sm:p-6">
                <h2 class="premium-heading flex items-center gap-2 text-lg font-black">
                    <Dices class="size-5" aria-hidden="true" />
                    Preparar los juegos
                </h2>

                <p class="premium-metadata mt-2 text-sm">
                    Crea las votaciones con los jugadores que han confirmado
                    su asistencia a cada partida.
                </p>

                <div class="mt-4 grid gap-3 md:grid-cols-2">
                    <article
                        v-for="activity in pollActivities"
                        :key="activity.slot"
                        class="premium-card flex min-w-0 flex-col gap-3 rounded-2xl p-4"
                    >
                        <div class="flex items-center gap-3">
                            <div class="premium-pill flex size-11 shrink-0 items-center justify-center rounded-xl">
                                <component
                                    :is="activity.icon"
                                    class="size-6"
                                    aria-hidden="true"
                                />
                            </div>

                            <div class="min-w-0 flex-1">
                                <h3 class="premium-heading font-black">
                                    {{ activity.label }}
                                </h3>
                                <p class="premium-metadata text-xs">
                                    {{ timeLabel(activity.time) }}
                                </p>
                            </div>

                            <div class="premium-ideal shrink-0 rounded-xl px-3 py-2 text-center">
                                <p class="text-xl font-black tabular-nums">
                                    {{ confirmedGuests(activity.key).length }}
                                </p>
                                <p class="text-[10px] font-bold">
                                    Confirmados
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <span
                                v-for="guest in confirmedGuests(activity.key)"
                                :key="guest.id"
                                class="premium-pill inline-flex min-w-0 max-w-full flex-wrap items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold"
                            >
                                <MeepleIcon
                                    :class="['size-4 shrink-0', playerMeepleColor(guest.display_name, guest.color)]"
                                    aria-hidden="true"
                                />
                                <span :class="['min-w-0 wrap-anywhere', playerNameColor(guest.display_name, guest.color)]">{{ guest.display_name }}</span>
                                <span
                                    v-if="!guest.available_for_poll"
                                    class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                                >
                                    No disponible
                                </span>
                            </span>
                        </div>

                        <p
                            v-if="!confirmedGuests(activity.key).length"
                            class="premium-metadata text-sm"
                        >
                            Todavía no hay asistentes confirmados.
                        </p>

                        <p
                            v-if="confirmedGuests(activity.key).length !== availableConfirmedCount(activity.key)"
                            class="premium-metadata text-xs leading-5"
                        >
                            {{ availableConfirmedCount(activity.key) }} confirmados disponibles para votar.
                            Los jugadores eliminados o inactivos no se preseleccionan.
                        </p>

                        <p
                            v-if="!pollFor(activity.slot) && meetup.can_edit && availableConfirmedCount(activity.key) < 2"
                            class="text-xs leading-5 text-amber-800 dark:text-amber-200"
                        >
                            Necesitas al menos dos jugadores. Puedes completar la selección manualmente.
                        </p>

                        <template v-if="pollFor(activity.slot)">
                            <p class="premium-metadata wrap-anywhere text-xs">
                                {{ pollFor(activity.slot)?.name }}
                            </p>

                            <Link
                                :href="`/polls/${pollFor(activity.slot)?.id}`"
                                class="premium-outline mt-auto flex min-h-12 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold"
                            >
                                Ver votación →
                            </Link>
                        </template>

                        <Link
                            v-else-if="meetup.can_edit"
                            :href="`/polls/create?meetup_id=${meetup.id}&meetup_slot=${activity.slot}`"
                            class="premium-primary mt-auto flex min-h-12 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold"
                        >
                            <Dices class="size-5 shrink-0" aria-hidden="true" />
                            {{ activity.slot === 1 ? 'Preparar primera votación' : 'Preparar segunda votación' }}
                        </Link>

                        <p v-else class="premium-metadata text-sm">
                            No se pueden preparar nuevas votaciones para esta partida.
                        </p>
                    </article>
                </div>

                <p class="premium-metadata mt-3 text-xs leading-5">
                    Las votaciones ya creadas mantienen sus propios participantes.
                    Los cambios posteriores de asistencia no las modifican automáticamente.
                </p>
            </section>

            <section class="premium-panel mt-5 rounded-2xl p-4 sm:p-6">
                <h2 class="premium-heading flex items-center gap-2 text-lg font-black">
                    <MessageSquare class="size-5" aria-hidden="true" />
                    Comentarios privados
                </h2>

                <p v-if="!comments.length" class="premium-metadata mt-3 text-sm">
                    Todavía no hay comentarios.
                </p>

                <div v-else class="mt-3 space-y-3">
                    <article v-for="guest in comments" :key="guest.id" class="premium-pill rounded-xl p-3">
                        <p :class="['font-bold', playerNameColor(guest.display_name, guest.color)]">
                            {{ guest.display_name }}
                        </p>
                        <p class="mt-1 whitespace-pre-line wrap-anywhere text-sm leading-6">
                            {{ guest.comment }}
                        </p>
                    </article>
                </div>
            </section>
        </div>

        <ScrollToTopProgress :remember-position="false" compact-on-mobile />
    </AppLayout>
</template>
