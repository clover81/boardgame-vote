<script setup lang="ts">
import { ref, computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import type { GroupView } from '@/types/group-statistics';
import {
    CalendarHeart,
    CalendarDays,
    Clock,
    Trophy,
    Vote,
    Dices,
    CircleCheck,
    CircleHelp,
    CircleX,
    Timer,
} from '@lucide/vue';

import GroupNavigation from '@/components/GroupNavigation.vue';
import GroupCatalogCover from '@/components/GroupCatalogCover.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { meetupDisplayStatus, meetupStatusLabels } from '@/lib/meetup-status';

type Answer = 'yes' | 'no' | 'maybe' | null;

interface UpcomingMeetup {
    id: number;
    name: string;
    starts_on: string;
    accepts_responses: boolean;
    has_responded: boolean;
    status?: string;
    invitations_count?: number;
    responded_count?: number;
    activities: {
        label: string;
        time: string | null;
        answer: Answer;
    }[];
}

interface ClosedPoll {
    id: number;
    name: string;
    created_on: string | null;
    is_tied: boolean;
    winner: {
        name: string;
        image_url: string | null;
        catalog_url?: string | null;
        expansion: string | null;
    } | null;
}

const props = defineProps<{
    playerName: string;
    groupView: GroupView;
    upcoming: UpcomingMeetup[];
    polls: ClosedPoll[];
}>();

const ownerOverview = computed(
    () =>
        props.groupView.is_owner && props.groupView.preview_player_id === null,
);
const brokenImages = ref<number[]>([]);

const markBroken = (id: number) => {
    if (!brokenImages.value.includes(id)) {
        brokenImages.value.push(id);
    }
};

const formatter = new Intl.DateTimeFormat('es-ES', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

const formatDate = (date: string | null, capitalize = true) => {
    if (!date) return '';
    const formatted = formatter.format(new Date(date + 'T12:00:00Z'));
    return capitalize
        ? formatted.replace(/^./u, (letter) =>
              letter.toLocaleUpperCase('es-ES'),
          )
        : formatted;
};

const responseProgress = (meetup: UpcomingMeetup) => {
    const total = meetup.invitations_count ?? 0;
    return total > 0
        ? Math.min(
              100,
              Math.max(
                  0,
                  Math.round(((meetup.responded_count ?? 0) / total) * 100),
              ),
          )
        : 0;
};

const answerDetails = (answer: Answer) => {
    switch (answer) {
        case 'yes':
            return {
                label: 'Confirmada',
                icon: CircleCheck,
                color: 'text-emerald-700 dark:text-emerald-300',
            };

        case 'no':
            return {
                label: 'No asisto',
                icon: CircleX,
                color: 'text-red-700 dark:text-red-300',
            };

        case 'maybe':
            return {
                label: 'Por decidir',
                icon: CircleHelp,
                color: 'text-amber-700 dark:text-amber-300',
            };

        default:
            return {
                label: 'Sin responder',
                icon: Timer,
                color: 'text-muted-foreground',
            };
    }
};
</script>

<template>
    <Head title="Próximas partidas · Nuestro grupo" />

    <div
        class="clover-premium mx-auto box-border w-full max-w-7xl min-w-0 px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
    >
        <header
            class="relative isolate overflow-hidden rounded-2xl p-4 text-white sm:p-7"
            style="background: var(--premium-start)"
        >
            <img
                src="/images/catalog-shelf-comic.webp"
                alt=""
                aria-hidden="true"
                class="pointer-events-none absolute inset-y-0 right-0 -z-10 h-full w-[55%] object-cover object-[center_40%]"
            />

            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-10"
                style="
                    background: linear-gradient(
                        90deg,
                        var(--premium-start) 30%,
                        transparent 100%
                    );
                "
            />

            <p
                class="flex items-center gap-2 text-xs font-bold"
                style="color: var(--premium-ideal-start)"
            >
                <CalendarHeart class="size-4" aria-hidden="true" />
                Nuestro grupo · Clover
            </p>

            <h1 class="mt-1.5 text-2xl font-black tracking-tight sm:text-4xl">
                Próximas partidas
            </h1>

            <p class="mt-1.5 text-sm leading-5 sm:leading-6">
                {{
                    ownerOverview
                        ? 'Tus partidas organizadas y los juegos que hemos elegido.'
                        : 'Las invitaciones y los juegos que hemos elegido.'
                }}
            </p>
        </header>

        <div class="mt-4">
            <GroupNavigation active="activity" :group-view="groupView" />
        </div>

        <div class="mt-5 grid min-w-0 items-start gap-4 lg:grid-cols-2">
            <section class="premium-panel min-w-0 rounded-2xl p-3 sm:p-6">
                <h2
                    class="premium-heading flex items-center gap-2 text-xl font-black"
                >
                    <CalendarHeart class="size-5 shrink-0" />
                    {{
                        ownerOverview
                            ? 'Próximas partidas organizadas'
                            : groupView.is_owner
                              ? `Próximas partidas de ${playerName}`
                              : 'Mis próximas partidas'
                    }}
                </h2>

                <p class="premium-metadata mt-2 text-sm leading-5">
                    {{
                        ownerOverview
                            ? 'Todas las partidas organizadas desde hoy.'
                            : 'Las próximas diez partidas con invitación.'
                    }}
                </p>

                <div
                    v-if="upcoming.length"
                    class="mt-3 space-y-2.5 sm:mt-4 sm:space-y-3"
                >
                    <article
                        v-for="meetup in upcoming"
                        :key="meetup.id"
                        class="premium-card min-w-0 rounded-xl p-3 sm:p-4"
                    >
                        <div class="flex min-w-0 items-start gap-3">
                            <div
                                class="premium-pill flex min-w-14 shrink-0 flex-col items-center rounded-xl p-2"
                            >
                                <p
                                    class="premium-heading text-2xl font-black tabular-nums"
                                >
                                    {{ meetup.starts_on.slice(8, 10) }}
                                </p>

                                <CalendarDays class="size-4" />
                            </div>

                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold wrap-anywhere">
                                    {{ meetup.name }}
                                </h3>

                                <p class="premium-metadata mt-1 text-xs">
                                    {{ formatDate(meetup.starts_on) }}
                                </p>

                                <p
                                    class="premium-metadata mt-2 text-xs font-semibold"
                                >
                                    {{
                                        ownerOverview
                                            ? meetupStatusLabels[
                                                  meetupDisplayStatus(
                                                      meetup.status ?? '',
                                                      meetup.accepts_responses,
                                                  )
                                              ]
                                            : meetup.accepts_responses
                                              ? 'Confirmación abierta'
                                              : 'Confirmación cerrada'
                                    }}
                                </p>
                            </div>
                        </div>

                        <div
                            class="premium-divider mt-2 space-y-2 border-t pt-2 sm:mt-3 sm:pt-3"
                        >
                            <div
                                v-for="activity in meetup.activities"
                                :key="activity.label"
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <div
                                    class="flex min-w-0 flex-1 flex-wrap items-baseline justify-between gap-x-2 gap-y-1"
                                >
                                    <p class="text-sm font-bold">
                                        {{ activity.label }}
                                    </p>

                                    <p
                                        class="premium-metadata flex shrink-0 items-center gap-1 text-xs"
                                    >
                                        <Clock class="size-3.5 shrink-0" />

                                        {{ activity.time ?? 'Por concretar' }}
                                    </p>
                                </div>

                                <span
                                    v-if="!ownerOverview"
                                    :class="
                                        answerDetails(activity.answer).color
                                    "
                                    class="inline-flex items-center gap-1 text-xs font-bold"
                                >
                                    <component
                                        :is="
                                            answerDetails(activity.answer).icon
                                        "
                                        class="size-4 shrink-0"
                                        aria-hidden="true"
                                    />

                                    {{ answerDetails(activity.answer).label }}
                                </span>
                            </div>
                        </div>

                        <div v-if="ownerOverview" class="mt-3 space-y-2">
                            <div
                                class="premium-pill h-1.5 overflow-hidden rounded-full"
                                role="progressbar"
                                :aria-label="`Respuestas de ${meetup.name}`"
                                :aria-valuenow="responseProgress(meetup)"
                                aria-valuemin="0"
                                aria-valuemax="100"
                            >
                                <div
                                    class="h-full rounded-full"
                                    style="background: var(--premium-start)"
                                    :style="{
                                        width: `${responseProgress(meetup)}%`,
                                    }"
                                />
                            </div>
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <span
                                    class="premium-metadata text-xs font-semibold"
                                >
                                    {{ meetup.responded_count }} de
                                    {{ meetup.invitations_count }} respuestas
                                </span>
                                <Link
                                    :href="`/meetups/${meetup.id}`"
                                    class="premium-outline inline-flex min-h-10 items-center rounded-xl px-3 text-xs font-bold"
                                >
                                    Ver organización
                                </Link>
                            </div>
                        </div>
                        <a
                            v-else-if="!groupView.is_owner"
                            :href="`/group/activity/${meetup.id}/invitation`"
                            :class="
                                meetup.accepts_responses
                                    ? 'premium-primary'
                                    : 'premium-outline'
                            "
                            class="mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-3 py-2 text-sm font-bold"
                            referrerpolicy="no-referrer"
                        >
                            <CalendarHeart
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{
                                meetup.accepts_responses
                                    ? meetup.has_responded
                                        ? 'Modificar asistencia'
                                        : 'Confirmar asistencia'
                                    : 'Consultar invitación'
                            }}
                        </a>
                        <p
                            v-else
                            class="premium-metadata mt-3 text-xs leading-5"
                        >
                            Vista previa de solo lectura.
                        </p>
                    </article>
                </div>

                <div
                    v-else
                    class="premium-metadata mt-6 p-4 text-center text-sm"
                >
                    <CalendarHeart class="mx-auto mb-3 size-10" />

                    {{
                        ownerOverview
                            ? 'No tienes próximas partidas organizadas.'
                            : 'No hay próximas partidas pendientes.'
                    }}
                </div>
            </section>

            <section class="premium-panel min-w-0 rounded-2xl p-3 sm:p-6">
                <h2
                    class="premium-heading flex items-center gap-2 text-xl font-black"
                >
                    <Vote class="size-5 shrink-0" />
                    Últimas votaciones
                </h2>

                <p class="premium-metadata mt-2 text-sm leading-5">
                    {{
                        ownerOverview
                            ? 'Resultados de tus últimas diez votaciones cerradas.'
                            : 'Resultados de las últimas diez votaciones cerradas con participación.'
                    }}
                </p>

                <div
                    v-if="polls.length"
                    class="mt-3 space-y-2.5 sm:mt-4 sm:space-y-3"
                >
                    <article
                        v-for="poll in polls"
                        :key="poll.id"
                        class="premium-card min-w-0 rounded-xl p-3 sm:p-4"
                    >
                        <p
                            class="premium-metadata text-xs font-semibold wrap-anywhere"
                        >
                            {{ poll.name }}
                        </p>

                        <p
                            v-if="poll.created_on"
                            class="premium-metadata mt-1 text-xs"
                        >
                            Creada el {{ formatDate(poll.created_on, false) }}
                        </p>

                        <div
                            v-if="poll.winner"
                            class="mt-3 flex min-w-0 items-center gap-3"
                        >
                            <GroupCatalogCover
                                :href="poll.winner.catalog_url"
                                :name="poll.winner.name"
                                class="flex h-20 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-800"
                            >
                                <img
                                    v-if="
                                        poll.winner.image_url &&
                                        !brokenImages.includes(poll.id)
                                    "
                                    :src="poll.winner.image_url"
                                    alt=""
                                    loading="lazy"
                                    class="h-full w-full object-contain"
                                    @error="markBroken(poll.id)"
                                />

                                <Dices
                                    v-else
                                    class="premium-heading size-7"
                                    aria-hidden="true"
                                />
                            </GroupCatalogCover>

                            <div class="min-w-0 flex-1">
                                <p
                                    class="flex items-center gap-1.5 text-xs font-bold text-emerald-700 dark:text-emerald-300"
                                >
                                    <Trophy class="size-4 shrink-0" />
                                    Juego ganador
                                </p>

                                <h3
                                    class="premium-heading mt-1 text-lg font-black wrap-anywhere"
                                >
                                    {{ poll.winner.name }}
                                </h3>

                                <p
                                    v-if="poll.winner.expansion"
                                    class="premium-metadata mt-1 text-xs wrap-anywhere"
                                >
                                    + {{ poll.winner.expansion }}
                                </p>
                            </div>
                        </div>

                        <div
                            v-else
                            class="premium-metadata mt-3 rounded-lg border border-border p-3 text-sm"
                        >
                            {{
                                poll.is_tied
                                    ? 'Empate pendiente de resolver'
                                    : 'Sin ganador registrado'
                            }}
                        </div>
                    </article>
                </div>

                <div
                    v-else
                    class="premium-metadata mt-6 p-4 text-center text-sm"
                >
                    <Vote class="mx-auto mb-3 size-10" />

                    Todavía no hay votaciones cerradas en esta vista.
                </div>
            </section>
        </div>

        <p class="premium-metadata mt-6 text-center text-xs leading-5">
            {{
                ownerOverview
                    ? 'Actividad de tu propio grupo.'
                    : `Actividad compartida · ${playerName}. Solo se muestran sus invitaciones y votaciones.`
            }}
        </p>
    </div>

    <ScrollToTopProgress :remember-position="false" compact-on-mobile />
</template>
