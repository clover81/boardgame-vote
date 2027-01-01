<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    CalendarHeart,
    CalendarPlus,
    Gamepad2,
    History,
    Vote,
} from '@lucide/vue';
import { computed } from 'vue';
import AccountPushCard from '@/components/AccountPushCard.vue';
import DashboardFriendIdle from '@/components/dashboard/DashboardFriendIdle.vue';
import DashboardGreeting from '@/components/dashboard/DashboardGreeting.vue';
import DashboardNextMeetup from '@/components/dashboard/DashboardNextMeetup.vue';
import DashboardRecentPlays from '@/components/dashboard/DashboardRecentPlays.vue';
import DashboardShortcuts from '@/components/dashboard/DashboardShortcuts.vue';
import DashboardTasks from '@/components/dashboard/DashboardTasks.vue';
import DashboardUpcomingMeetups from '@/components/dashboard/DashboardUpcomingMeetups.vue';
import DashboardWishlist from '@/components/dashboard/DashboardWishlist.vue';
import InvitedMeetups from '@/components/InvitedMeetups.vue';
import AvailabilityPollCards from '@/components/availability/AvailabilityPollCards.vue';
import type {
    InvitedPoll,
    OrganizingPoll,
} from '@/components/availability/AvailabilityPollCards.vue';
import EmailVerificationCard from '@/components/EmailVerificationCard.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { longDashboardDate } from '@/lib/dashboard';
import type {
    DashboardFriendCatalog,
    DashboardFriendHome as FriendHome,
    DashboardMeetupSummary as MeetupSummary,
    DashboardNextMeetup as NextMeetup,
    DashboardOpenPoll as OpenPoll,
    DashboardPendingPlay as PendingPlay,
    DashboardRecentPlay as RecentPlay,
    DashboardSummary as Summary,
} from '@/types/dashboard';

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
        ownCatalog?: DashboardFriendCatalog | null;
        availability?: {
            organizing: OrganizingPoll[];
            invited: InvitedPoll[];
            more?: number;
            all_url?: string;
        };
    }>(),
    {
        today: () => new Date().toISOString().slice(0, 10),
        nextMeetup: null,
        upcomingMeetups: () => [],
        emailVerification: null,
        friend: null,
        ownCatalog: null,
        availability: () => ({ organizing: [], invited: [] }),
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

// Quien organiza entra sobre todo a ver su próxima sesión o a crearla: va
// antes que «Me apetece jugar». El amigo que solo es invitado ya tiene sus
// sesiones arriba, y la invitación a organizar queda por debajo de su lista.
const wishlistFirst = computed(() => isGuestOnly.value && !props.nextMeetup);

// Mismo acceso para el organizador y para sus amigos, sin crear enlaces públicos.
const wishlistCatalog = computed(
    () => props.friend?.catalog ?? props.ownCatalog,
);

const groupPlays = computed(
    () => !props.recentPlays.length && !!props.friend?.group_plays.length,
);

const shownPlays = computed(() =>
    groupPlays.value ? (props.friend?.group_plays ?? []) : props.recentPlays,
);

const groupLinks = [
    { label: 'Historial del grupo', href: '/group', icon: History },
    {
        label: 'Sesiones del grupo',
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
// que está al día y cómo acabó la última sesión a la que fue.
const friendIdle = computed(
    () =>
        isGuestOnly.value &&
        !props.friend?.meetups.length &&
        !props.availability.invited.length,
);

const page = usePage();

const firstName = computed(
    () => page.props.auth?.user?.name?.trim().split(/\s+/)[0] ?? '',
);

const todayLabel = computed(() => longDashboardDate(props.today));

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
    // «Mi colección» ya está en la barra inferior y en el menú lateral.
    { label: 'Estadísticas', href: '/statistics', icon: BarChart3 },
];
</script>

<template>
    <Head title="Inicio" />

    <div
        class="mx-auto w-full max-w-5xl space-y-8 px-4 pt-6 pb-24 sm:px-6 sm:pt-8"
    >
        <!-- SALUDO -->
        <DashboardGreeting
            :today-label="todayLabel"
            :first-name="firstName"
            :can-organize="!isGuestOnly"
        />

        <EmailVerificationCard
            v-if="emailVerification"
            :email="emailVerification.email"
        />

        <!-- Un solo aviso a la vez: primero confirmar el correo. -->
        <AccountPushCard v-if="!emailVerification" />

        <!-- BUSCANDO FECHA (consultas de disponibilidad pendientes) -->
        <AvailabilityPollCards
            :organizing="availability.organizing"
            :invited="availability.invited"
            :more="availability.more ?? 0"
            :all-url="availability.all_url ?? null"
            heading-id="dashboard-availability-heading"
        />

        <!-- TUS SESIONES (como invitado) -->
        <InvitedMeetups
            v-if="friend"
            :meetups="friend.meetups"
            title="Tus próximas sesiones"
            heading-id="friend-meetups-heading"
        />

        <!-- AL DÍA (amigo sin invitaciones a la vista) -->
        <DashboardFriendIdle
            v-if="friendIdle"
            :last-meetup="friend?.last_meetup"
        />

        <DashboardWishlist
            v-if="wishlistCatalog && wishlistFirst"
            :catalog="wishlistCatalog"
            :sharing="friend?.wishlist_sharing"
        />

        <!-- PRÓXIMA SESIÓN -->
        <section
            v-if="nextMeetup || !isGuestOnly"
            class="space-y-5"
            aria-labelledby="next-meetup-heading"
        >
            <DashboardNextMeetup
                v-if="nextMeetup"
                :meetup="nextMeetup"
                :today="today"
            />

            <p
                v-else-if="friend"
                class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-2xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground"
            >
                <span id="next-meetup-heading"
                    >¿Quieres organizar tú una sesión de juegos?</span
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
                    No hay ninguna sesión a la vista
                </h2>
                <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                    Elige fecha e invita al grupo. Cada uno recibirá su enlace
                    para confirmar, proponer juegos y votar.
                </p>
                <Link
                    href="/meetups/create"
                    class="clover-primary mt-5 inline-flex h-11 items-center gap-2 rounded-xl bg-brand px-5 text-sm font-bold text-white transition hover:bg-brand-hover"
                >
                    <CalendarPlus class="size-4 text-highlight" />
                    Organizar sesión
                </Link>
            </article>

            <!-- Las siguientes sesiones forman parte del mismo bloque, también
                 en móvil: nunca quedan detrás del historial de partidas. -->
            <DashboardUpcomingMeetups
                v-if="upcomingMeetups.length"
                :meetups="upcomingMeetups"
            />
        </section>

        <!-- Quien organiza ve antes sus próximas sesiones; la lista va después. -->
        <DashboardWishlist
            v-if="wishlistCatalog && !wishlistFirst"
            :catalog="wishlistCatalog"
            :sharing="friend?.wishlist_sharing"
        />

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-5">
            <!-- El amigo sin partidas que ver no deja un hueco vacío. -->
            <div
                v-if="!isGuestOnly || shownPlays.length"
                class="space-y-8 lg:col-span-3"
            >
                <!-- EN MARCHA (tareas de organizador) -->
                <DashboardTasks
                    v-if="!isGuestOnly"
                    :summary="summary"
                    :open-polls="openPolls"
                    :pending-plays="pendingPlays"
                />

                <!-- ÚLTIMAS PARTIDAS (las suyas o, si no tiene, las del grupo).
                     Sin ninguna, no ocupa sitio: «Registrar partida» sigue
                     en Atajos y en la barra inferior. -->
                <DashboardRecentPlays
                    v-if="shownPlays.length"
                    :plays="shownPlays"
                    :group-plays="groupPlays"
                />
            </div>

            <aside class="space-y-8 lg:col-span-2">
                <!-- ATAJOS -->
                <DashboardShortcuts
                    v-if="shownQuickLinks.length"
                    :links="shownQuickLinks"
                />
            </aside>
        </div>

        <!-- Al amigo que no organiza se le ofrece, discreto, al final. -->
        <p
            v-if="isGuestOnly"
            class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-2xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground"
        >
            <span>¿Quieres organizar tú una sesión de juegos?</span>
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
</template>
