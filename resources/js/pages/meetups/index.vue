<script setup lang="ts">
import { computed, onBeforeMount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    CalendarPlus,
    CalendarSearch,
    CalendarSync,
    ChevronRight,
    UsersRound,
    CalendarHeart,
    Clock,
    Vote,
} from '@lucide/vue';
import AvailabilityPollCards from '@/components/availability/AvailabilityPollCards.vue';
import type {
    InvitedPoll,
    OrganizingPoll,
} from '@/components/availability/AvailabilityPollCards.vue';
import EmptyState from '@/components/EmptyState.vue';
import PhotoHero from '@/components/PhotoHero.vue';
import InvitedMeetups from '@/components/InvitedMeetups.vue';
import type { InvitedMeetup } from '@/components/InvitedMeetups.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import {
    meetupProgressRows,
    meetupTime,
    otherYear,
    type MeetupProgressPhase,
} from '@/lib/dashboard';
import { forgetMeetupOrigin } from '@/lib/back-link';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';
import {
    meetupDisplayStatus,
    meetupPlaysLabel,
    meetupStatusLabels,
    meetupStatusStyle,
} from '@/lib/meetup-status';

interface Meetup {
    id: number;
    name: string;
    starts_on: string;
    first_game_time: string | null;
    status: string;
    accepting_responses: boolean;
    has_second_game: boolean;
    has_dinner: boolean;
    invitations_count: number;
    responded_count: number;
    phase_label?: string | null;
    // Todos los turnos previstos tienen su partida registrada.
    completed?: boolean;
    played_count?: number;
    // Turnos previstos con su partida (una votación puede dar varias);
    // null sin votación.
    resolved_slots?: number | null;
    progress_phase: MeetupProgressPhase;
    vote_progress?: { slot: number; voted: number; total: number }[];
}

const props = withDefaults(
    defineProps<{
        meetups: Meetup[];
        today: string;
        invited?: InvitedMeetup[];
        guestOnly?: boolean;
        availability?: {
            organizing: OrganizingPoll[];
            invited: InvitedPoll[];
            more?: number;
            all_url?: string;
            any?: boolean;
        };
    }>(),
    {
        invited: () => [],
        guestOnly: false,
        availability: () => ({ organizing: [], invited: [] }),
    },
);

const page = usePage();

type MeetupFilter = 'all' | 'upcoming' | 'history';
const filter = ref<MeetupFilter>('all');
const filterKey = `meetups-filter:${page.props.auth.user?.id}`;

const cardReturnKey = `meetups-card-return:${page.props.auth.user?.id}`;
const positionContext = computed(() => `${filterKey}:${filter.value}`);
const rememberMeetup = (event: MouseEvent, id: number) => {
    forgetMeetupOrigin(page.props.auth.user?.id, id);
    rememberListCard(cardReturnKey, positionContext.value, event, id);
};
const restoreMeetup = () =>
    restoreListCard(cardReturnKey, positionContext.value, 'meetup-card-');

// «Ver todas» (desde Inicio) pide todas, sea cual sea el último filtro.
// Es una instrucción de entrada: se aplica una vez y se quita de la
// dirección, así que recargar o ir atrás y adelante respetan lo que se
// elija después. Al volver a la lista de cualquier otro modo, se recupera
// el filtro que había.
const entryQuery = new URLSearchParams(page.url.split(/[?#]/)[1] ?? '');
const asksForAll = () => entryQuery.get('ver') === 'todas';

onMounted(() => {
    if (!asksForAll()) return;

    entryQuery.delete('ver');
    router.replace({
        url: `/meetups${entryQuery.size ? `?${entryQuery}` : ''}`,
        preserveScroll: true,
        preserveState: true,
    });
});

onBeforeMount(() => {
    try {
        if (asksForAll()) {
            sessionStorage.setItem(filterKey, 'all');
            return;
        }

        const saved = sessionStorage.getItem(filterKey);
        if (saved === 'upcoming' || saved === 'history') filter.value = saved;
    } catch {
        // La lista sigue disponible con el filtro inicial.
    }
});

watch(filter, (value) => {
    try {
        sessionStorage.setItem(filterKey, value);
    } catch {
        // Se puede cambiar el filtro aunque no se pueda guardar.
    }
});

// Las canceladas permanecen en el historial, aunque su fecha sea futura.
const isUpcoming = (meetup: Meetup) =>
    meetup.starts_on >= props.today && meetup.status !== 'cancelled';

// Pasada sin más: ni completada ni pendiente de registrar (eso lo dice su
// etiqueta), ni cancelada o en borrador.
const pastAndClosed = (meetup: Meetup) =>
    meetup.starts_on < props.today &&
    ['open', 'closed'].includes(meetup.status) &&
    !meetup.phase_label;

// Las previstas antes de jugar; después, las registradas de verdad.
const playsLabel = (meetup: Meetup) =>
    meetupPlaysLabel(
        meetup.has_second_game ? 2 : 1,
        meetup.played_count ?? 0,
        meetup.resolved_slots ?? null,
        {
            past: meetup.starts_on < props.today,
            cancelled: meetup.status === 'cancelled',
        },
    );

const filters = computed(() => {
    const upcoming = props.meetups.filter(isUpcoming).length;
    return [
        { id: 'all', label: 'Todas', count: props.meetups.length },
        { id: 'upcoming', label: 'Próximas', count: upcoming },
        {
            id: 'history',
            label: 'Historial',
            count: props.meetups.length - upcoming,
        },
    ] as const;
});

const visibleMeetups = computed(() =>
    props.meetups
        .filter(
            (meetup) =>
                filter.value === 'all' ||
                (filter.value === 'upcoming'
                    ? isUpcoming(meetup)
                    : !isUpcoming(meetup)),
        )
        // Próximas de la más cercana a la más lejana; historial, de la más
        // reciente a la más antigua. El mismo día, por hora (sin hora, al
        // final), como en Inicio y en las invitaciones.
        .sort((a, b) => {
            const aUpcoming = isUpcoming(a);
            const bUpcoming = isUpcoming(b);
            if (aUpcoming !== bUpcoming) return aUpcoming ? -1 : 1;
            const order = aUpcoming ? 1 : -1;
            const aTime = meetupTime(a.first_game_time);
            const bTime = meetupTime(b.first_game_time);
            return (
                order * a.starts_on.localeCompare(b.starts_on) ||
                Number(aTime === null) - Number(bTime === null) ||
                order * (aTime ?? '').localeCompare(bTime ?? '') ||
                order * (a.id - b.id)
            );
        })
        .map((meetup) => ({
            ...meetup,
            displayStatus: meetupDisplayStatus(
                meetup.status,
                meetup.accepting_responses,
            ),
        })),
);

const dateFormatters = {
    day: new Intl.DateTimeFormat('es-ES', { day: '2-digit', timeZone: 'UTC' }),
    month: new Intl.DateTimeFormat('es-ES', {
        month: 'short',
        timeZone: 'UTC',
    }),
    weekday: new Intl.DateTimeFormat('es-ES', {
        weekday: 'long',
        timeZone: 'UTC',
    }),
    full: new Intl.DateTimeFormat('es-ES', {
        dateStyle: 'full',
        timeZone: 'UTC',
    }),
};

const datePart = (date: string, part: keyof typeof dateFormatters) => {
    const formatted = dateFormatters[part].format(
        new Date(date + 'T12:00:00Z'),
    );
    if (part === 'day' || part === 'month') return formatted;

    return formatted.charAt(0).toUpperCase() + formatted.slice(1);
};

// Respuestas o votos según la fase, igual que en Inicio.
const progressRows = (meetup: Meetup) =>
    meetupProgressRows(meetup, meetup.name);

// La fase dice más que "Abierta" o "Cerrada"; cancelada y borrador se quedan.
const statusLabel = (meetup: Meetup & { displayStatus: string }) =>
    meetup.phase_label ??
    meetupStatusLabels[meetup.displayStatus] ??
    meetup.displayStatus;
</script>

<template>
    <Head title="Sesiones" />

    <div
        class="clover-premium meetup-premium mx-auto box-border w-full max-w-7xl min-w-0 px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
    >
        <PhotoHero
            :title="guestOnly ? 'Sesiones' : 'Mis sesiones'"
            :subtitle="
                guestOnly
                    ? 'Las sesiones a las que te invitan.'
                    : 'Organiza tu próxima sesión de juegos.'
            "
            :kicker="guestOnly ? 'Grupo' : 'Organizar'"
            :icon="CalendarHeart"
        />

        <Link
            v-if="!guestOnly"
            href="/meetups/create"
            class="premium-primary mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-5 py-2 font-bold sm:min-h-12 sm:w-auto"
        >
            <CalendarPlus class="size-5 shrink-0" aria-hidden="true" />
            Nueva sesión de juegos
        </Link>

        <!-- Sin fecha todavía: se busca entre todos. -->
        <Link
            v-if="!guestOnly"
            href="/availability/create"
            class="premium-outline mt-2 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-5 py-2 font-bold sm:mt-3 sm:ml-2 sm:min-h-12 sm:w-auto"
            data-availability-create
        >
            <CalendarSearch class="size-5 shrink-0" aria-hidden="true" />
            Buscar fecha entre todos
        </Link>

        <Link
            href="/settings/calendario"
            class="mt-2 inline-flex min-h-11 items-center gap-1.5 text-sm font-bold text-brand-ink dark:text-highlight-ink"
            data-calendar-feed-link
        >
            <CalendarSync class="size-4 shrink-0" aria-hidden="true" />
            Añadir tus sesiones a tu calendario
            <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
        </Link>

        <Link
            v-if="
                availability.any &&
                availability.all_url &&
                !availability.organizing.length &&
                !availability.invited.length
            "
            :href="availability.all_url"
            class="mt-1 flex min-h-11 items-center gap-1.5 text-sm font-bold text-brand-ink dark:text-highlight-ink"
            data-availability-all
        >
            <CalendarSearch class="size-4 shrink-0" aria-hidden="true" />
            Consultas de fecha anteriores
            <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
        </Link>

        <AvailabilityPollCards
            class="mt-4"
            :organizing="availability.organizing"
            :invited="availability.invited"
            :more="availability.more ?? 0"
            :all-url="availability.all_url ?? null"
            heading-id="availability-polls-heading"
        />

        <InvitedMeetups
            class="mt-4"
            :meetups="invited"
            title="Te han invitado"
            heading-id="invited-meetups-heading"
        />

        <!-- Amigo que no organiza: sus invitaciones y, discreto, organizar. -->
        <template v-if="guestOnly">
            <p
                v-if="!invited.length && !availability.invited.length"
                class="mt-4 rounded-2xl border border-border bg-card p-4 text-center text-sm text-muted-foreground"
            >
                Cuando te inviten a una sesión de juegos, aparecerá aquí.
            </p>
            <p
                class="mt-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-2xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground"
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
        </template>

        <div
            v-if="meetups.length"
            role="group"
            aria-label="Filtrar sesiones"
            class="premium-panel mt-3 grid grid-cols-3 gap-1.5 rounded-2xl p-1.5 sm:gap-2 sm:p-2"
        >
            <button
                v-for="item in filters"
                :key="item.id"
                type="button"
                :aria-pressed="filter === item.id"
                :class="
                    filter === item.id ? 'premium-primary' : 'premium-outline'
                "
                class="flex min-h-11 min-w-0 flex-wrap items-center justify-center gap-x-1 rounded-xl px-1 py-2 text-xs leading-tight font-bold sm:text-sm"
                @click="filter = item.id"
            >
                {{ item.label }}
                <span class="tabular-nums">({{ item.count }})</span>
            </button>
        </div>

        <div
            v-if="visibleMeetups.length"
            class="mt-4 grid gap-3 lg:grid-cols-2"
        >
            <Link
                v-for="meetup in visibleMeetups"
                :key="meetup.id"
                :id="`meetup-card-${meetup.id}`"
                @click="rememberMeetup($event, meetup.id)"
                :href="`/meetups/${meetup.id}`"
                class="premium-card group flex min-w-0 flex-col gap-2.5 rounded-2xl p-3 transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:p-4"
            >
                <div class="flex flex-wrap items-start gap-3">
                    <div
                        class="premium-pill flex w-14 shrink-0 flex-col items-center rounded-xl p-2 sm:w-16"
                    >
                        <span class="text-xs font-bold uppercase">
                            {{ datePart(meetup.starts_on, 'month') }}
                        </span>
                        <span
                            class="text-2xl font-black tabular-nums sm:text-3xl"
                        >
                            {{ datePart(meetup.starts_on, 'day') }}
                        </span>
                    </div>

                    <div class="min-w-[9rem] flex-1">
                        <h2
                            class="premium-heading line-clamp-2 text-lg leading-snug font-black wrap-anywhere"
                        >
                            {{ meetup.name }}
                        </h2>
                        <p class="premium-metadata mt-0.5 text-sm">
                            <span class="sr-only"
                                >{{ datePart(meetup.starts_on, 'full') }} ·
                            </span>
                            <span aria-hidden="true"
                                >{{ datePart(meetup.starts_on, 'weekday')
                                }}<template
                                    v-if="otherYear(meetup.starts_on, today)"
                                    >,
                                    {{
                                        otherYear(meetup.starts_on, today)
                                    }}</template
                                ></span
                            >
                            <template v-if="meetupTime(meetup.first_game_time)">
                                ·
                                <!-- En línea con el texto (no inline-flex): así la
                                     hora comparte la línea base de «Sábado». -->
                                <span class="whitespace-nowrap">
                                    <Clock
                                        class="mr-1 inline-block size-3.5 shrink-0 align-[-0.15em]"
                                        aria-hidden="true"
                                    />{{ meetupTime(meetup.first_game_time) }}
                                </span>
                            </template>
                            ·
                            {{ playsLabel(meetup) }}
                            <span v-if="meetup.has_dinner"> · Cena</span>
                        </p>
                        <div
                            class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1"
                        >
                            <!-- Pasada y cerrada dicen lo mismo: solo se deja "Pasada". Completada,
                                 pendiente de registrar y cancelada, con su etiqueta. -->
                            <span
                                v-if="!pastAndClosed(meetup)"
                                class="meetup-status inline-flex rounded-full px-3 py-1 text-xs font-bold"
                                :data-status="
                                    meetupStatusStyle(
                                        meetup.phase_label,
                                        meetup.completed,
                                        meetup.displayStatus,
                                    )
                                "
                            >
                                {{ statusLabel(meetup) }}
                            </span>
                            <span
                                v-else
                                class="premium-pill inline-flex rounded-full px-3 py-1 text-xs font-bold"
                            >
                                Pasada
                            </span>
                        </div>
                    </div>

                    <ChevronRight
                        class="premium-metadata mt-1 size-5 shrink-0 transition-transform group-hover:translate-x-0.5"
                        aria-hidden="true"
                    />
                </div>

                <!-- Respuestas o votos: solo importan antes de la sesión. -->
                <template v-for="row in progressRows(meetup)" :key="row.key">
                    <div
                        class="premium-metadata flex items-center justify-between gap-2 text-xs"
                    >
                        <span class="flex min-w-0 items-center gap-1.5">
                            <component
                                :is="row.voting ? Vote : UsersRound"
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{ row.label }}
                        </span>
                        <span class="shrink-0 font-bold tabular-nums"
                            >{{ row.rate }} %</span
                        >
                    </div>

                    <div
                        class="premium-pill h-1.5 overflow-hidden rounded-full"
                        role="progressbar"
                        :aria-label="row.aria"
                        :aria-valuenow="row.rate"
                        aria-valuemin="0"
                        aria-valuemax="100"
                    >
                        <div
                            class="meetup-progress h-full rounded-full"
                            :style="{ width: row.rate + '%' }"
                        />
                    </div>
                </template>
            </Link>
        </div>

        <section
            v-else-if="meetups.length"
            class="premium-panel mt-4 rounded-2xl p-5 text-center"
        >
            <p class="premium-heading font-bold">
                {{
                    filter === 'upcoming'
                        ? 'No tienes próximas sesiones'
                        : 'Todavía no hay sesiones en el historial'
                }}
            </p>
            <button
                type="button"
                class="premium-outline mt-3 min-h-11 rounded-xl px-4 text-sm font-bold"
                @click="filter = 'all'"
            >
                Ver todas
            </button>
        </section>

        <EmptyState
            v-else-if="!guestOnly"
            class="mt-6"
            :icon="CalendarHeart"
            title="Tu próxima sesión de juegos empieza aquí"
            text="Pulsa «Nueva sesión de juegos», invita a tus amigos y reúne sus confirmaciones en un mismo lugar."
        />
    </div>

    <ScrollToTopProgress
        :position-context="positionContext"
        @position-restored="restoreMeetup"
        compact-on-mobile
    />
</template>
