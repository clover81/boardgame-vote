<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BarChart3,
    CalendarClock,
    CalendarHeart,
    CalendarPlus,
    Check,
    ChevronRight,
    Clock,
    Crown,
    Gamepad2,
    CircleX,
    Trophy,
    History,
    House,
    Lock,
    PartyPopper,
    Redo2,
    UsersRound,
    Scale,
    Vote,
} from '@lucide/vue';
import { computed } from 'vue';
import AccountPushCard from '@/components/AccountPushCard.vue';
import InvitedMeetups from '@/components/InvitedMeetups.vue';
import type { InvitedMeetup } from '@/components/InvitedMeetups.vue';
import EmailVerificationCard from '@/components/EmailVerificationCard.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { meetupNextStep, playResultText } from '@/lib/meetup-next-step';
import type { NextStepPoll, PlaySummary } from '@/lib/meetup-next-step';
import { meetupStatusLabels } from '@/lib/meetup-status';
import { shortExpansionName } from '@/lib/expansion-name';
import { avatarSwatchFor, swatchTextFor } from '@/lib/player-colors';
import type { MeetupJourney, JourneyStep } from '@/types/meetup-journey';

interface Summary {
    open_polls_count: number;
    pending_plays_count: number;
}

interface OpenPoll {
    id: number;
    name: string;
    slot_label?: string | null;
    participants_count: number;
    candidates_count: number;
}

interface FriendHome {
    meetups: InvitedMeetup[];
    group_access: boolean;
    group_plays: RecentPlay[];
    organizes: boolean;
    last_meetup?: LastMeetup | null;
}

interface LastMeetup {
    id: number;
    name: string;
    starts_on: string;
    url: string;
    games: PlaySummary[];
}

interface PendingPlay {
    id: number;
    name: string;
    slot_label?: string | null;
    is_tied?: boolean;
}

interface RecentPlay {
    id: number;
    played_at: string;
    team_result: 'won' | 'lost' | null;
    game: { id: number; name: string; image_url: string | null };
    expansion: { id: number; name: string } | null;
    players: {
        id: number;
        name: string;
        color: string | null;
        is_winner: boolean;
    }[];
}

interface MeetupSummary {
    id: number;
    name: string;
    starts_on: string;
    first_game_time: string | null;
    status: string;
    invitations_count: number;
    responded_count: number;
    attending_count: number;
    phase_label?: string | null;
}

interface NextMeetup extends MeetupSummary {
    has_second_game: boolean;
    skip_voting: boolean;
    has_passed: boolean;
    can_edit: boolean;
    can_change_voting_mode: boolean;
    polls: NextStepPoll[];
    journey: MeetupJourney | null;
    vote_progress?: { slot: number; voted: number; total: number }[];
}

const props = withDefaults(
    defineProps<{
        summary: Summary;
        openPolls: OpenPoll[];
        pendingPlays: PendingPlay[];
        recentPlays: RecentPlay[];
        today?: string;
        nextMeetup?: NextMeetup | null;
        upcomingMeetups?: MeetupSummary[];
        emailVerification?: { email: string } | null;
        friend?: FriendHome | null;
    }>(),
    {
        today: () => new Date().toISOString().slice(0, 10),
        nextMeetup: null,
        upcomingMeetups: () => [],
        emailVerification: null,
        friend: null,
    },
);

/*
|--------------------------------------------------------------------------
| Amigo con cuenta
|--------------------------------------------------------------------------
| Sus invitaciones van primero; si no organiza, no se le enseñan las
| herramientas de organizador sino las del grupo.
*/

const isGuestOnly = computed(() => !!props.friend && !props.friend.organizes);

const groupPlays = computed(
    () => !props.recentPlays.length && !!props.friend?.group_plays.length,
);

const shownPlays = computed(() =>
    groupPlays.value ? (props.friend?.group_plays ?? []) : props.recentPlays,
);

const groupLinks = [
    { label: 'Historial del grupo', href: '/group', icon: History },
    {
        label: 'Quedadas del grupo',
        href: '/group/activity',
        icon: CalendarHeart,
    },
    {
        label: 'Estadísticas del grupo',
        href: '/group/statistics',
        icon: BarChart3,
    },
];

const shownQuickLinks = computed(() => {
    if (!isGuestOnly.value) return quickLinks;

    return [
        ...(props.friend?.group_access ? groupLinks : []),
        { label: 'Juegos del grupo', href: '/games', icon: Gamepad2 },
        { label: 'Tus votaciones', href: '/polls', icon: Vote },
    ];
});

// Amigo sin invitaciones a la vista: en vez de un Inicio vacío, se le dice
// que está al día y cómo acabó la última quedada a la que fue.
const friendIdle = computed(
    () => isGuestOnly.value && !props.friend?.meetups.length,
);

const page = usePage();

const firstName = computed(
    () => page.props.auth?.user?.name?.trim().split(/\s+/)[0] ?? '',
);

/*
|--------------------------------------------------------------------------
| Fechas
|--------------------------------------------------------------------------
*/

const asDate = (date: string) => new Date(`${date}T12:00:00`);

const todayLabel = computed(() =>
    new Intl.DateTimeFormat('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(asDate(props.today)),
);

const longDate = (date: string) =>
    new Intl.DateTimeFormat('es-ES', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(asDate(date));

const shortDate = (date: string) =>
    new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'short',
    }).format(asDate(date));

const dayTile = (date: string) => ({
    day: asDate(date).getDate(),
    month: new Intl.DateTimeFormat('es-ES', { month: 'short' })
        .format(asDate(date))
        .replace('.', ''),
});

const daysUntil = (date: string) =>
    Math.round(
        (asDate(date).getTime() - asDate(props.today).getTime()) / 86_400_000,
    );

const whenLabel = (date: string) => {
    const days = daysUntil(date);

    if (days === -1) return 'Ayer';
    if (days < 0) return `Hace ${-days} días`;
    if (days === 0) return 'Hoy';
    if (days === 1) return 'Mañana';
    if (days < 7) return `En ${days} días`;

    return `El ${shortDate(date)}`;
};

/*
|--------------------------------------------------------------------------
| Próxima quedada
|--------------------------------------------------------------------------
*/

const nextStep = computed(() =>
    props.nextMeetup
        ? meetupNextStep(
              props.nextMeetup,
              props.nextMeetup.polls,
              props.nextMeetup.journey,
              'dashboard',
          )
        : null,
);

const currentPhase = computed(() => {
    const steps = props.nextMeetup?.journey?.steps ?? [];
    const index = steps.findIndex((step) => step.status === 'current');

    if (index === -1) return null;

    const next = steps
        .slice(index + 1)
        .find((step) => step.status !== 'skipped');

    return {
        index: index + 1,
        total: steps.length,
        label: steps[index].label,
        next: next?.label.toLowerCase() ?? null,
    };
});

// Barras de progreso de la próxima quedada: en plena votación importa
// quién ha votado en cada juego (por separado, sin sumar), y antes, quién
// ha respondido a la asistencia.
const percent = (done: number, total: number) =>
    total ? Math.round((done / total) * 100) : 0;

const progressRows = computed(() => {
    const meetup = props.nextMeetup;

    if (!meetup) return [];

    const votes = meetup.vote_progress ?? [];

    if (votes.length) {
        return votes.map((game) => ({
            key: `vote-${game.slot}`,
            voting: true,
            label: `${votes.length > 1 ? `Juego ${game.slot}: ` : ''}${game.voted}/${game.total} han votado`,
            rate: percent(game.voted, game.total),
            aria: `Votos recibidos${votes.length > 1 ? ` del juego ${game.slot}` : ''}`,
        }));
    }

    if (meetup.invitations_count === 0) return [];

    return [
        {
            key: 'attendance',
            voting: false,
            label: `${meetup.responded_count}/${meetup.invitations_count} han respondido`,
            rate: percent(meetup.responded_count, meetup.invitations_count),
            aria: 'Respuestas recibidas',
        },
    ];
});

const stepIcon = (step: JourneyStep) => {
    if (step.status === 'done') return Check;
    if (step.status === 'skipped') return Redo2;
    if (step.status === 'locked') return Lock;

    return null;
};

/*
|--------------------------------------------------------------------------
| Pendientes: lo que necesita al organizador
|--------------------------------------------------------------------------
*/

const hasTasks = computed(
    () => props.pendingPlays.length > 0 || props.openPolls.length > 0,
);

const playerAvatarClass = (color: string | null) =>
    `${avatarSwatchFor(color)} ${swatchTextFor(color)}`;

const winners = (play: RecentPlay) =>
    play.players.filter((player) => player.is_winner);

/** Inicial del nombre, o del nombre y el apellido si los hay ("MF"). */
const twoLetters = (name: string): string => {
    const words = name
        .trim()
        .split(/[\s-]+/)
        .filter(Boolean);
    const first = (words[0] ?? '?').charAt(0).toLocaleUpperCase('es');

    return words.length > 1
        ? first + words[1].charAt(0).toLocaleUpperCase('es')
        : first + (words[0] ?? '').charAt(1).toLocaleLowerCase('es');
};

/**
 * Inicial de cada jugador en los círculos. Si otro jugador de la misma
 * partida empieza por la misma letra, se usan dos para distinguirlos.
 */
const initials = (play: RecentPlay, name: string): string => {
    const first = name.trim().charAt(0).toLocaleUpperCase('es');
    const repeated = play.players.some(
        (other) =>
            other.name !== name &&
            other.name.trim().charAt(0).toLocaleUpperCase('es') === first,
    );

    return repeated ? twoLetters(name) : first;
};

const quickLinks = [
    {
        label: 'Registrar partida',
        href: '/plays/create?back=%2Fdashboard',
        icon: History,
    },
    {
        label: 'Nueva votación',
        href: '/polls/create?back=%2Fdashboard',
        icon: Vote,
    },
    { label: 'Mi colección', href: '/games', icon: Gamepad2 },
    { label: 'Estadísticas', href: '/statistics', icon: BarChart3 },
];
</script>

<template>
    <Head title="Inicio" />

    <AppLayout>
        <div
            class="mx-auto w-full max-w-5xl space-y-8 px-4 pt-6 pb-24 sm:px-6 sm:pt-8"
        >
            <!-- SALUDO -->
            <header class="flex flex-wrap items-end justify-between gap-4">
                <div class="min-w-0">
                    <!-- Misma firma que las cabeceras con foto del resto de páginas. -->
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink dark:bg-highlight/10 dark:text-highlight-ink"
                            aria-hidden="true"
                        >
                            <House class="size-5" />
                        </span>
                        <div class="min-w-0 leading-tight">
                            <p class="text-sm font-bold text-foreground">
                                Inicio · Clover
                            </p>
                            <p
                                class="text-xs font-semibold text-muted-foreground first-letter:uppercase"
                            >
                                {{ todayLabel }}
                            </p>
                        </div>
                    </div>
                    <h1
                        class="mt-4 text-3xl font-black tracking-tight text-foreground sm:text-4xl"
                    >
                        Hola{{ firstName ? `, ${firstName}` : '' }}
                    </h1>
                    <p class="mt-1 text-base text-muted-foreground">
                        ¿A qué jugamos?
                    </p>
                </div>

                <!-- Al amigo que no organiza ya se le ofrece, discreto, más abajo. -->
                <Link
                    v-if="!isGuestOnly"
                    href="/meetups/create"
                    class="clover-primary hidden h-11 items-center gap-2 rounded-xl bg-brand px-4 text-sm font-bold text-white shadow-sm transition hover:bg-brand-hover sm:inline-flex"
                >
                    <CalendarPlus class="size-4 text-highlight" />
                    Nueva quedada
                </Link>
            </header>

            <EmailVerificationCard
                v-if="emailVerification"
                :email="emailVerification.email"
            />

            <!-- Un solo aviso a la vez: primero confirmar el correo. -->
            <AccountPushCard v-if="!emailVerification" />

            <!-- TUS QUEDADAS (como invitado) -->
            <InvitedMeetups
                v-if="friend"
                :meetups="friend.meetups"
                title="Tus próximas quedadas"
                heading-id="friend-meetups-heading"
            />

            <!-- AL DÍA (amigo sin invitaciones a la vista) -->
            <section
                v-if="friendIdle"
                aria-labelledby="friend-idle-heading"
                class="space-y-3"
            >
                <div
                    class="flex items-start gap-3 rounded-2xl border border-border bg-card p-4"
                >
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"
                        aria-hidden="true"
                    >
                        <Check class="size-5" />
                    </span>
                    <div class="min-w-0">
                        <h2
                            id="friend-idle-heading"
                            class="font-black text-foreground"
                        >
                            Estás al día
                        </h2>
                        <p class="mt-0.5 text-sm text-muted-foreground">
                            Cuando te inviten a una quedada, aparecerá aquí para
                            que confirmes si vas y votes a qué jugar.
                        </p>
                    </div>
                </div>

                <Link
                    v-if="friend?.last_meetup"
                    :href="friend.last_meetup.url"
                    class="flex items-center gap-3 rounded-2xl border border-border bg-card p-3 transition hover:border-brand/40 dark:hover:border-highlight/40"
                >
                    <span
                        class="flex size-12 shrink-0 flex-col items-center justify-center rounded-xl bg-muted leading-none text-foreground"
                        aria-hidden="true"
                    >
                        <span class="text-lg font-black">{{
                            dayTile(friend.last_meetup.starts_on).day
                        }}</span>
                        <span
                            class="text-[11px] font-bold text-muted-foreground uppercase"
                            >{{
                                dayTile(friend.last_meetup.starts_on).month
                            }}</span
                        >
                    </span>
                    <span class="min-w-0 flex-1">
                        <span
                            class="block text-xs font-bold tracking-wide text-muted-foreground uppercase"
                        >
                            Tu última quedada
                        </span>
                        <span class="block truncate font-bold text-foreground">
                            {{ friend.last_meetup.name }}
                        </span>
                        <span
                            v-for="(entry, index) in friend.last_meetup.games"
                            :key="index"
                            class="mt-0.5 flex items-center gap-1 text-sm text-muted-foreground"
                        >
                            <Crown
                                v-if="
                                    entry.winners.length ||
                                    entry.team_result === 'won'
                                "
                                class="size-4 shrink-0 text-amber-500"
                                aria-hidden="true"
                            />
                            <Gamepad2
                                v-else
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span class="truncate">
                                {{ entry.game
                                }}<template v-if="playResultText(entry)">
                                    · {{ playResultText(entry) }}
                                </template>
                            </span>
                        </span>
                        <span
                            v-if="!friend.last_meetup.games.length"
                            class="mt-0.5 block text-sm text-muted-foreground"
                        >
                            Ver tu invitación
                        </span>
                    </span>
                    <ChevronRight
                        class="size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                </Link>
            </section>

            <!-- PRÓXIMA QUEDADA -->
            <section
                v-if="nextMeetup || !isGuestOnly"
                aria-labelledby="next-meetup-heading"
            >
                <article
                    v-if="nextMeetup"
                    class="dashboard-hero relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-hero-deep via-hero-mid to-brand p-5 text-white shadow-lg shadow-hero-deep/20 sm:p-7"
                >
                    <!-- Brillos que respiran despacio: dan vida sin distraer. -->
                    <div
                        class="dashboard-hero-glow pointer-events-none absolute -top-24 -right-20 size-64 rounded-full bg-highlight/20 blur-3xl"
                        aria-hidden="true"
                    ></div>
                    <div
                        class="dashboard-hero-glow dashboard-hero-glow-late pointer-events-none absolute -bottom-28 -left-16 size-56 rounded-full bg-brand/40 blur-3xl"
                        aria-hidden="true"
                    ></div>

                    <div class="relative">
                        <div
                            class="flex flex-wrap items-center gap-2 text-xs font-bold tracking-wide uppercase"
                        >
                            <span
                                class="rounded-full bg-white/15 px-2.5 py-1 text-white ring-1 ring-white/25"
                            >
                                {{ whenLabel(nextMeetup.starts_on) }}
                            </span>
                            <span class="text-white/90">{{
                                daysUntil(nextMeetup.starts_on) < 0
                                    ? 'Pendiente de cerrar'
                                    : 'Próxima quedada'
                            }}</span>
                            <span
                                v-if="nextMeetup.status === 'draft'"
                                class="rounded-full bg-white/15 px-2.5 py-1"
                            >
                                {{ meetupStatusLabels.draft }}
                            </span>
                        </div>

                        <h2
                            id="next-meetup-heading"
                            class="mt-3 text-2xl leading-tight font-black sm:text-3xl"
                        >
                            {{ nextMeetup.name }}
                        </h2>

                        <p
                            class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-white/95"
                        >
                            <span
                                class="inline-flex items-center gap-1.5 first-letter:uppercase"
                            >
                                <CalendarClock class="size-4" />
                                {{ longDate(nextMeetup.starts_on) }}
                            </span>
                            <span
                                v-if="nextMeetup.first_game_time"
                                class="inline-flex items-center gap-1.5"
                            >
                                <Clock class="size-4" />
                                {{ nextMeetup.first_game_time.slice(0, 5) }}
                            </span>
                        </p>

                        <!-- Asistencia o votos -->
                        <div v-if="progressRows.length" class="mt-4 space-y-3">
                            <div v-for="row in progressRows" :key="row.key">
                                <div
                                    class="flex items-center justify-between gap-3 text-sm"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5 font-semibold"
                                    >
                                        <component
                                            :is="row.voting ? Vote : UsersRound"
                                            class="size-4 shrink-0"
                                        />
                                        {{ row.label }}
                                    </span>
                                    <span
                                        v-if="!row.voting"
                                        class="shrink-0 rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-bold text-white ring-1 ring-white/25"
                                    >
                                        {{ nextMeetup.attending_count }}
                                        {{
                                            nextMeetup.attending_count === 1
                                                ? 'viene'
                                                : 'vienen'
                                        }}
                                    </span>
                                </div>
                                <div
                                    class="mt-2 h-2 overflow-hidden rounded-full bg-white/15"
                                    role="progressbar"
                                    :aria-valuenow="row.rate"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-label="row.aria"
                                >
                                    <div
                                        class="h-full rounded-full bg-highlight transition-[width]"
                                        :style="{ width: `${row.rate}%` }"
                                    ></div>
                                </div>
                            </div>
                        </div>

                        <!-- Fases -->
                        <ol
                            v-if="nextMeetup.journey"
                            class="mt-4 grid grid-cols-4 gap-1.5 sm:mt-6"
                            aria-label="Fases de la quedada"
                        >
                            <li
                                v-for="step in nextMeetup.journey.steps"
                                :key="step.key"
                                class="min-w-0"
                                :aria-current="
                                    step.status === 'current'
                                        ? 'step'
                                        : undefined
                                "
                            >
                                <div
                                    class="h-1.5 rounded-full"
                                    :class="{
                                        'bg-highlight':
                                            step.status === 'done' ||
                                            step.status === 'current',
                                        'bg-white/20':
                                            step.status === 'locked' ||
                                            step.status === 'skipped',
                                        'animate-pulse motion-reduce:animate-none':
                                            step.status === 'current',
                                    }"
                                ></div>
                                <p
                                    class="mt-2 hidden items-center gap-1 truncate text-xs sm:flex"
                                    :class="
                                        step.status === 'current'
                                            ? 'font-bold text-white'
                                            : 'text-white/90'
                                    "
                                >
                                    <component
                                        :is="stepIcon(step)"
                                        v-if="stepIcon(step)"
                                        class="size-3 shrink-0"
                                    />
                                    <span class="truncate">{{
                                        step.label
                                    }}</span>
                                </p>
                            </li>
                        </ol>
                        <!-- En el móvil no caben las cuatro etiquetas: solo la fase actual. -->
                        <p
                            v-if="currentPhase"
                            class="mt-2 text-xs text-white/90 sm:hidden"
                        >
                            Fase {{ currentPhase.index }} de
                            {{ currentPhase.total }}:
                            <strong class="font-bold text-white">{{
                                currentPhase.label
                            }}</strong>
                            <template v-if="currentPhase.next">
                                · después, {{ currentPhase.next }}
                            </template>
                        </p>

                        <!-- Siguiente paso -->
                        <div
                            v-if="nextStep"
                            class="mt-4 rounded-2xl bg-black/15 p-3.5 ring-1 ring-white/10 sm:mt-6 sm:p-4"
                        >
                            <p
                                class="text-xs font-bold tracking-wide text-white/90 uppercase"
                            >
                                Siguiente paso
                            </p>
                            <p class="mt-1 text-sm leading-relaxed">
                                {{ nextStep.text }}
                            </p>
                            <div
                                class="mt-3 flex flex-col gap-2 sm:mt-4 sm:flex-row sm:flex-wrap"
                            >
                                <div
                                    v-if="nextStep.links"
                                    class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap"
                                >
                                    <Link
                                        v-for="link in nextStep.links"
                                        :key="link.href"
                                        :href="link.href"
                                        class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-highlight px-3 py-2 text-center text-sm leading-tight font-black text-black transition hover:brightness-95 sm:px-4"
                                    >
                                        {{ link.label }}
                                        <ArrowRight class="size-4 shrink-0" />
                                    </Link>
                                </div>
                                <Link
                                    v-if="
                                        !nextStep.links &&
                                        nextStep.href &&
                                        nextStep.label
                                    "
                                    :href="nextStep.href"
                                    :method="nextStep.method ?? 'get'"
                                    :data="nextStep.data"
                                    :as="nextStep.method ? 'button' : 'a'"
                                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-highlight px-4 py-2 text-center text-sm leading-tight font-black text-black transition hover:brightness-95"
                                >
                                    {{ nextStep.label }}
                                    <ArrowRight class="size-4" />
                                </Link>
                                <Link
                                    :href="`/meetups/${nextMeetup.id}?from=dashboard`"
                                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-white/10 px-4 text-sm font-bold text-white ring-1 ring-white/20 transition hover:bg-white/20"
                                >
                                    Ver quedada
                                </Link>
                            </div>
                        </div>
                    </div>
                </article>

                <p
                    v-else-if="friend"
                    class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-2xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground"
                >
                    <span id="next-meetup-heading"
                        >¿Quieres organizar tú una quedada?</span
                    >
                    <Link
                        href="/meetups/create"
                        class="-my-2 inline-flex min-h-11 items-center gap-1.5 font-bold text-brand-ink dark:text-highlight-ink"
                    >
                        <CalendarPlus class="size-4" aria-hidden="true" />
                        Organizar
                    </Link>
                </p>

                <article
                    v-else
                    class="flex flex-col items-center rounded-3xl border border-dashed border-brand/30 bg-brand/5 px-6 py-10 text-center dark:border-highlight/25 dark:bg-highlight/5"
                >
                    <span
                        class="flex size-14 items-center justify-center rounded-2xl bg-brand text-highlight"
                    >
                        <CalendarHeart class="size-7" />
                    </span>
                    <h2
                        id="next-meetup-heading"
                        class="mt-4 text-xl font-black text-foreground"
                    >
                        No hay ninguna quedada a la vista
                    </h2>
                    <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                        Elige fecha e invita al grupo. Cada uno recibirá su
                        enlace para confirmar, proponer juegos y votar.
                    </p>
                    <Link
                        href="/meetups/create"
                        class="clover-primary mt-5 inline-flex h-11 items-center gap-2 rounded-xl bg-brand px-5 text-sm font-bold text-white transition hover:bg-brand-hover"
                    >
                        <CalendarPlus class="size-4 text-highlight" />
                        Organizar quedada
                    </Link>
                </article>
            </section>

            <div class="grid grid-cols-1 gap-8 lg:grid-cols-5">
                <!-- El amigo sin partidas que ver no deja un hueco vacío. -->
                <div
                    v-if="!isGuestOnly || shownPlays.length"
                    class="space-y-8 lg:col-span-3"
                >
                    <!-- EN MARCHA (tareas de organizador) -->
                    <section
                        v-if="!isGuestOnly"
                        aria-labelledby="tasks-heading"
                    >
                        <div class="flex items-baseline justify-between gap-3">
                            <h2
                                id="tasks-heading"
                                class="text-lg font-black text-foreground"
                            >
                                En marcha
                            </h2>
                            <Link
                                href="/polls"
                                class="-my-3 inline-block py-3 text-sm font-bold text-brand-ink dark:text-highlight-ink"
                            >
                                Votaciones
                            </Link>
                        </div>

                        <ul
                            v-if="hasTasks"
                            class="mt-3 divide-y divide-border overflow-hidden rounded-2xl border border-border bg-card"
                        >
                            <li
                                v-for="poll in pendingPlays"
                                :key="`p${poll.id}`"
                            >
                                <Link
                                    :href="
                                        poll.is_tied
                                            ? `/polls/${poll.id}?back=%2Fdashboard`
                                            : `/polls/${poll.id}/register-play?from=dashboard`
                                    "
                                    class="flex items-center gap-3 p-4 transition hover:bg-muted/60"
                                >
                                    <span
                                        class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-orange-100 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300"
                                    >
                                        <Scale
                                            v-if="poll.is_tied"
                                            class="size-5"
                                        />
                                        <PlayingCardsFanIcon
                                            v-else
                                            class="size-5"
                                        />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block truncate font-bold text-foreground"
                                        >
                                            {{ poll.name }}
                                        </span>
                                        <span
                                            class="block text-sm text-muted-foreground"
                                        >
                                            <template v-if="poll.slot_label"
                                                >{{ poll.slot_label }} ·
                                            </template>
                                            <template v-if="poll.is_tied"
                                                >Empate · resuélvelo</template
                                            >
                                            <template v-else
                                                >Votación cerrada · registra la
                                                partida</template
                                            >
                                        </span>
                                    </span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                    />
                                </Link>
                            </li>
                            <li v-for="poll in openPolls" :key="`o${poll.id}`">
                                <Link
                                    :href="`/polls/${poll.id}?back=%2Fdashboard`"
                                    class="flex items-center gap-3 p-4 transition hover:bg-muted/60"
                                >
                                    <span
                                        class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink dark:bg-highlight/15 dark:text-highlight-ink"
                                    >
                                        <Vote class="size-5" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block truncate font-bold text-foreground"
                                        >
                                            {{ poll.name }}
                                        </span>
                                        <span
                                            class="block text-sm text-muted-foreground"
                                        >
                                            <template v-if="poll.slot_label"
                                                >{{ poll.slot_label }} ·
                                            </template>
                                            Votación abierta ·
                                            <span class="whitespace-nowrap"
                                                >{{ poll.participants_count }}
                                                jugadores</span
                                            >
                                            ·
                                            <span class="whitespace-nowrap"
                                                >{{ poll.candidates_count }}
                                                juegos</span
                                            >
                                        </span>
                                    </span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                    />
                                </Link>
                            </li>
                        </ul>

                        <p
                            v-else
                            class="mt-3 flex items-center gap-3 rounded-2xl border border-border bg-card p-4 text-sm text-muted-foreground"
                        >
                            <PartyPopper
                                class="size-5 shrink-0 text-brand-ink dark:text-highlight-ink"
                            />
                            Todo al día: no hay votaciones abiertas ni partidas
                            por registrar.
                        </p>

                        <p
                            v-if="
                                summary.open_polls_count > openPolls.length ||
                                summary.pending_plays_count >
                                    pendingPlays.length
                            "
                            class="mt-2 text-xs text-muted-foreground"
                        >
                            Mostrando las más recientes.
                            {{ summary.open_polls_count }} abiertas y
                            {{ summary.pending_plays_count }} por registrar en
                            total.
                        </p>
                    </section>

                    <!-- ÚLTIMAS PARTIDAS (las suyas o, si no tiene, las del grupo) -->
                    <section
                        v-if="!isGuestOnly || shownPlays.length"
                        aria-labelledby="plays-heading"
                    >
                        <div class="flex items-baseline justify-between gap-3">
                            <h2
                                id="plays-heading"
                                class="text-lg font-black text-foreground"
                            >
                                {{
                                    groupPlays
                                        ? 'Últimas partidas del grupo'
                                        : 'Últimas partidas'
                                }}
                            </h2>
                            <Link
                                :href="groupPlays ? '/group' : '/plays'"
                                class="-my-3 inline-block py-3 text-sm font-bold text-brand-ink dark:text-highlight-ink"
                            >
                                Historial
                            </Link>
                        </div>

                        <ul v-if="shownPlays.length" class="mt-3 space-y-2">
                            <li
                                v-for="play in shownPlays"
                                :key="play.id"
                                class="flex gap-3 rounded-2xl border border-border bg-card p-3"
                            >
                                <div
                                    class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-muted"
                                >
                                    <img
                                        v-if="play.game.image_url"
                                        :src="play.game.image_url"
                                        :alt="play.game.name"
                                        loading="lazy"
                                        class="h-full w-full object-cover"
                                    />
                                    <PlayingCardsFanIcon
                                        v-else
                                        class="size-6 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex items-start justify-between gap-2"
                                    >
                                        <!-- Los juegos del grupo no están en su colección: sin enlace. -->
                                        <span
                                            v-if="groupPlays"
                                            class="line-clamp-2 font-bold text-foreground"
                                        >
                                            {{ play.game.name }}
                                        </span>
                                        <Link
                                            v-else
                                            :href="`/games/${play.game.id}?from=dashboard`"
                                            class="line-clamp-2 font-bold text-foreground hover:text-brand-ink dark:hover:text-highlight-ink"
                                        >
                                            {{ play.game.name }}
                                        </Link>
                                        <span
                                            class="shrink-0 text-xs text-muted-foreground"
                                        >
                                            {{ shortDate(play.played_at) }}
                                        </span>
                                    </div>
                                    <p
                                        v-if="play.expansion"
                                        class="line-clamp-2 text-xs font-semibold text-brand-ink dark:text-highlight-ink"
                                        :title="play.expansion.name"
                                    >
                                        +
                                        {{
                                            shortExpansionName(
                                                play.game.name,
                                                play.expansion.name,
                                            )
                                        }}
                                    </p>
                                    <p
                                        v-if="play.team_result"
                                        class="mt-1.5 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-bold"
                                        :class="
                                            play.team_result === 'won'
                                                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                                                : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200'
                                        "
                                    >
                                        <component
                                            :is="
                                                play.team_result === 'won'
                                                    ? Trophy
                                                    : CircleX
                                            "
                                            class="size-3.5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        {{
                                            play.team_result === 'won'
                                                ? 'Victoria del equipo'
                                                : 'Derrota del equipo'
                                        }}
                                    </p>
                                    <p
                                        v-else-if="winners(play).length"
                                        class="mt-1 flex items-center gap-1 truncate text-sm font-semibold text-foreground"
                                    >
                                        <Crown
                                            class="size-4 shrink-0 text-amber-500"
                                            aria-label="Ganó"
                                        />
                                        {{
                                            winners(play)
                                                .map((player) => player.name)
                                                .join(', ')
                                        }}
                                    </p>
                                    <div
                                        class="mt-1.5 flex flex-wrap items-center gap-1"
                                        role="img"
                                        :aria-label="
                                            play.players
                                                .map((player) => player.name)
                                                .join(', ')
                                        "
                                    >
                                        <span
                                            v-for="player in play.players.slice(
                                                0,
                                                6,
                                            )"
                                            :key="player.id"
                                            :title="player.name"
                                            class="flex size-7 items-center justify-center rounded-full text-[11px] font-black"
                                            :class="
                                                playerAvatarClass(player.color)
                                            "
                                            aria-hidden="true"
                                        >
                                            {{ initials(play, player.name) }}
                                        </span>
                                        <span
                                            v-if="play.players.length > 6"
                                            class="flex size-7 items-center justify-center rounded-full bg-muted text-[11px] font-bold text-muted-foreground"
                                            aria-hidden="true"
                                        >
                                            +{{ play.players.length - 6 }}
                                        </span>
                                    </div>
                                </div>
                            </li>
                        </ul>

                        <p
                            v-else
                            class="mt-3 rounded-2xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground"
                        >
                            Todavía no has registrado partidas.
                        </p>
                    </section>
                </div>

                <aside class="space-y-8 lg:col-span-2">
                    <!-- MÁS QUEDADAS -->
                    <section
                        v-if="upcomingMeetups.length"
                        aria-labelledby="upcoming-heading"
                    >
                        <div class="flex items-baseline justify-between gap-3">
                            <h2
                                id="upcoming-heading"
                                class="text-lg font-black text-foreground"
                            >
                                Después
                            </h2>
                            <Link
                                href="/meetups"
                                class="-my-3 inline-block py-3 text-sm font-bold text-brand-ink dark:text-highlight-ink"
                            >
                                Quedadas
                            </Link>
                        </div>
                        <ul class="mt-3 space-y-2">
                            <li
                                v-for="meetup in upcomingMeetups"
                                :key="meetup.id"
                            >
                                <Link
                                    :href="`/meetups/${meetup.id}?from=dashboard`"
                                    class="flex items-center gap-3 rounded-2xl border border-border bg-card p-3 transition hover:border-brand/40 dark:hover:border-highlight/40"
                                >
                                    <span
                                        class="flex size-12 shrink-0 flex-col items-center justify-center rounded-xl bg-brand/10 leading-none text-brand-ink dark:bg-highlight/10 dark:text-highlight-ink"
                                    >
                                        <span
                                            class="text-[10px] font-bold uppercase"
                                        >
                                            {{
                                                dayTile(meetup.starts_on).month
                                            }}
                                        </span>
                                        <span class="text-lg font-black">
                                            {{ dayTile(meetup.starts_on).day }}
                                        </span>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span
                                            class="block truncate font-bold text-foreground"
                                        >
                                            {{ meetup.name }}
                                        </span>
                                        <span
                                            class="block text-xs text-muted-foreground"
                                        >
                                            {{
                                                meetup.phase_label ??
                                                meetupStatusLabels[
                                                    meetup.status
                                                ] ??
                                                meetup.status
                                            }}
                                            · {{ meetup.responded_count }}/{{
                                                meetup.invitations_count
                                            }}
                                            respuestas
                                        </span>
                                    </span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>

                    <!-- ATAJOS -->
                    <section
                        v-if="shownQuickLinks.length"
                        aria-labelledby="shortcuts-heading"
                    >
                        <h2
                            id="shortcuts-heading"
                            class="text-lg font-black text-foreground"
                        >
                            Atajos
                        </h2>
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            <Link
                                v-for="link in shownQuickLinks"
                                :key="link.href"
                                :href="link.href"
                                class="flex flex-col gap-2 rounded-2xl border border-border bg-card p-4 text-sm font-bold text-foreground transition hover:border-brand/40 dark:hover:border-highlight/40"
                            >
                                <component
                                    :is="link.icon"
                                    class="size-5 text-brand-ink dark:text-highlight-ink"
                                />
                                {{ link.label }}
                            </Link>
                        </div>
                    </section>
                </aside>
            </div>

            <!-- Al amigo que no organiza se le ofrece, discreto, al final. -->
            <p
                v-if="isGuestOnly"
                class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-2xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground"
            >
                <span>¿Quieres organizar tú una quedada?</span>
                <Link
                    href="/meetups/create"
                    class="-my-2 inline-flex min-h-11 items-center gap-1.5 font-bold text-brand-ink dark:text-highlight-ink"
                >
                    <CalendarPlus class="size-4" aria-hidden="true" />
                    Organizar
                </Link>
            </p>
        </div>

        <ScrollToTopProgress :remember-position="false" />
    </AppLayout>
</template>
