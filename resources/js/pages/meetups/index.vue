<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { CalendarPlus, UsersRound, Utensils } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import MeetupHero from '@/components/MeetupHero.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import MeetupDeleteDialog from '@/components/MeetupDeleteDialog.vue';
import { meetupDisplayStatus, meetupStatusLabels } from '@/lib/meetup-status';

interface Meetup {
    id: number;
    name: string;
    starts_on: string;
    status: string;
    accepting_responses: boolean;
    has_second_game: boolean;
    has_dinner: boolean;
    invitations_count: number;
    responded_count: number;
}

const props = defineProps<{ meetups: Meetup[]; today: string }>();

const page = usePage();

type MeetupFilter = 'all' | 'upcoming' | 'history';
const filter = ref<MeetupFilter>('all');
const filterKey = `meetups-filter:${page.props.auth.user?.id}`;

onMounted(() => {
    try {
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
    [...props.meetups]
        .filter(
            (meetup) =>
                filter.value === 'all' ||
                (filter.value === 'upcoming'
                    ? isUpcoming(meetup)
                    : !isUpcoming(meetup)),
        )
        .sort((a, b) => {
            const aUpcoming = isUpcoming(a);
            const bUpcoming = isUpcoming(b);
            if (aUpcoming !== bUpcoming) return aUpcoming ? -1 : 1;
            return (
                (aUpcoming
                    ? a.starts_on.localeCompare(b.starts_on)
                    : b.starts_on.localeCompare(a.starts_on)) || b.id - a.id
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

const datePart = (date: string, part: 'day' | 'month') =>
    new Intl.DateTimeFormat('es-ES', {
        [part]: part === 'month' ? 'short' : '2-digit',
        timeZone: 'UTC',
    }).format(new Date(date + 'T12:00:00Z'));

const fullDate = (date: string) => {
    const formatted = new Intl.DateTimeFormat('es-ES', {
        dateStyle: 'full',
        timeZone: 'UTC',
    }).format(new Date(date + 'T12:00:00Z'));
    return formatted.charAt(0).toUpperCase() + formatted.slice(1);
};

const progress = (meetup: Meetup) =>
    meetup.invitations_count
        ? Math.min(
              100,
              (meetup.responded_count / meetup.invitations_count) * 100,
          )
        : 0;
</script>

<template>
    <Head title="Partidas organizadas" />

    <AppLayout>
        <div
            class="clover-premium meetup-premium mx-auto box-border w-full max-w-7xl min-w-0 px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
        >
            <MeetupHero
                title="Partidas organizadas"
                subtitle="Organiza tu próxima sesión de juegos."
                compact
            />

            <div class="mt-3 flex justify-end">
                <Link
                    href="/meetups/create"
                    class="premium-primary inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-5 py-3 font-bold sm:w-auto"
                >
                    <CalendarPlus class="size-5 shrink-0" aria-hidden="true" />
                    Organizar partida
                </Link>
            </div>

            <div
                v-if="meetups.length"
                role="group"
                aria-label="Filtrar partidas organizadas"
                class="premium-panel mt-3 grid grid-cols-3 gap-1.5 rounded-2xl p-1.5 sm:gap-2 sm:p-2"
            >
                <button
                    v-for="item in filters"
                    :key="item.id"
                    type="button"
                    :aria-pressed="filter === item.id"
                    :class="
                        filter === item.id
                            ? 'premium-primary'
                            : 'premium-outline'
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
                <article
                    v-for="meetup in visibleMeetups"
                    :key="meetup.id"
                    class="premium-card flex min-w-0 flex-col gap-2.5 rounded-2xl p-3 sm:p-4"
                >
                    <div class="flex items-start gap-3">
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

                        <div class="min-w-0 flex-1">
                            <h2
                                class="premium-heading text-lg font-black wrap-anywhere"
                            >
                                {{ meetup.name }}
                            </h2>
                            <p class="premium-metadata mt-1 text-xs">
                                {{ fullDate(meetup.starts_on) }}
                            </p>
                            <p class="premium-metadata mt-1 text-sm">
                                {{
                                    meetup.has_second_game
                                        ? '2 partidas'
                                        : '1 partida'
                                }}
                                <span v-if="meetup.has_dinner"> · Cena</span>
                            </p>
                            <span
                                class="meetup-status mt-2 inline-flex rounded-full px-3 py-1 text-xs font-bold"
                                :data-status="meetup.displayStatus"
                            >
                                {{
                                    meetupStatusLabels[meetup.displayStatus] ??
                                    meetup.displayStatus
                                }}
                            </span>
                            <span
                                v-if="meetup.starts_on < today"
                                class="premium-metadata ml-2 text-xs"
                            >
                                Pasada
                            </span>
                        </div>
                    </div>

                    <div
                        class="premium-metadata flex items-center justify-between gap-2 text-xs"
                    >
                        <span class="flex min-w-0 items-center gap-1.5">
                            <UsersRound
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{ meetup.responded_count }} de
                            {{ meetup.invitations_count }} respuestas
                        </span>
                        <span class="shrink-0 font-bold tabular-nums"
                            >{{ Math.round(progress(meetup)) }} %</span
                        >
                    </div>

                    <div
                        class="premium-pill h-2 overflow-hidden rounded-full"
                        role="progressbar"
                        :aria-label="`Respuestas de ${meetup.name}`"
                        :aria-valuenow="Math.round(progress(meetup))"
                        aria-valuemin="0"
                        aria-valuemax="100"
                    >
                        <div
                            class="meetup-progress h-full rounded-full"
                            :style="{ width: progress(meetup) + '%' }"
                        />
                    </div>

                    <div class="mt-auto flex min-w-0 items-center gap-2 pt-1">
                        <Link
                            :href="`/meetups/${meetup.id}`"
                            class="premium-outline inline-flex min-h-11 min-w-0 flex-1 items-center justify-center rounded-xl px-3 py-2 text-sm font-bold"
                        >
                            Ver partida →
                        </Link>
                        <MeetupDeleteDialog
                            :meetup-id="meetup.id"
                            :meetup-name="meetup.name"
                            compact
                        />
                    </div>
                </article>
            </div>

            <section
                v-else-if="meetups.length"
                class="premium-panel mt-4 rounded-2xl p-5 text-center"
            >
                <p class="premium-heading font-bold">
                    {{
                        filter === 'upcoming'
                            ? 'No tienes próximas partidas'
                            : 'Todavía no hay partidas en el historial'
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

            <section
                v-else
                class="premium-panel mt-6 rounded-2xl p-6 text-center"
            >
                <Utensils
                    class="premium-metadata mx-auto size-9"
                    aria-hidden="true"
                />
                <h2 class="premium-heading mt-3 text-lg font-bold">
                    Tu próxima partida empieza aquí
                </h2>
                <p class="premium-metadata mt-2 text-sm">
                    Invita a tus amigos y reúne sus confirmaciones en un mismo
                    lugar.
                </p>
            </section>
        </div>

        <ScrollToTopProgress
            :position-context="`${filterKey}:${filter}`"
            compact-on-mobile
        />
    </AppLayout>
</template>
