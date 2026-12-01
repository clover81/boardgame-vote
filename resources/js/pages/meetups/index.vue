<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { CalendarPlus, UsersRound, Utensils } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import MeetupHero from '@/components/MeetupHero.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import MeetupDeleteDialog from '@/components/MeetupDeleteDialog.vue';

interface Meetup {
    id: number;
    name: string;
    starts_on: string;
    status: string;
    has_second_game: boolean;
    has_dinner: boolean;
    invitations_count: number;
    responded_count: number;
}

defineProps<{ meetups: Meetup[]; today: string }>();

const page = usePage();

const statuses: Record<string, string> = {
    draft: 'Borrador',
    open: 'Abierta',
    closed: 'Cerrada',
    cancelled: 'Cancelada',
};

const datePart = (date: string, part: 'day' | 'month') =>
    new Intl.DateTimeFormat('es-ES', {
        [part]: part === 'month' ? 'short' : '2-digit',
    }).format(new Date(date + 'T12:00:00'));

const fullDate = (date: string) =>
    new Intl.DateTimeFormat('es-ES', { dateStyle: 'full', timeZone: 'UTC' })
        .format(new Date(date + 'T12:00:00Z'));

const progress = (meetup: Meetup) =>
    meetup.invitations_count
        ? Math.min(100, meetup.responded_count / meetup.invitations_count * 100)
        : 0;
</script>

<template>
    <Head title="Partidas organizadas" />

    <AppLayout>
        <div class="clover-premium meetup-premium mx-auto box-border w-full min-w-0 max-w-7xl px-4 py-4 sm:px-6 sm:py-6">
            <MeetupHero
                title="Partidas organizadas"
                subtitle="Organiza tu próxima sesión de juegos."
            />

            <div class="mt-3 flex justify-end">
                <Link
                    href="/meetups/create"
                    class="premium-primary inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-5 py-3 font-bold sm:w-auto"
                >
                    <CalendarPlus class="size-5 shrink-0" aria-hidden="true" />
                    Nueva partida
                </Link>
            </div>

            <div v-if="meetups.length" class="mt-5 grid gap-3 lg:grid-cols-2">
                <article
                    v-for="meetup in meetups"
                    :key="meetup.id"
                    class="premium-card flex min-w-0 flex-col gap-3 rounded-2xl p-4"
                >
                    <div class="flex items-start gap-3">
                        <div class="premium-pill flex w-16 shrink-0 flex-col items-center rounded-xl p-2">
                            <span class="text-xs font-bold uppercase">
                                {{ datePart(meetup.starts_on, 'month') }}
                            </span>
                            <span class="text-3xl font-black tabular-nums">
                                {{ datePart(meetup.starts_on, 'day') }}
                            </span>
                        </div>

                        <div class="min-w-0 flex-1">
                            <h2 class="premium-heading wrap-anywhere text-lg font-black">
                                {{ meetup.name }}
                            </h2>
                            <p class="premium-metadata mt-1 text-xs capitalize">{{ fullDate(meetup.starts_on) }}</p>
                            <p class="premium-metadata mt-1 text-sm">
                                {{ meetup.has_second_game ? '2 partidas' : '1 partida' }}
                                <span v-if="meetup.has_dinner"> · Cena</span>
                            </p>
                            <span class="meetup-status mt-2 inline-flex rounded-full px-3 py-1 text-xs font-bold" :data-status="meetup.status">
                                {{ statuses[meetup.status] ?? meetup.status }}
                            </span>
                            <span v-if="meetup.starts_on < today" class="premium-metadata ml-2 text-xs">
                                Pasada
                            </span>
                        </div>
                    </div>

                    <p class="premium-metadata flex items-center gap-2 text-sm">
                        <UsersRound class="size-4 shrink-0" aria-hidden="true" />
                        {{ meetup.responded_count }} de {{ meetup.invitations_count }} respuestas
                    </p>

                    <div class="premium-pill h-2 overflow-hidden rounded-full" role="progressbar" :aria-label="`Respuestas de ${meetup.name}`" :aria-valuenow="Math.round(progress(meetup))" aria-valuemin="0" aria-valuemax="100">
                        <div
                            class="meetup-progress h-full rounded-full"
                            :style="{ width: progress(meetup) + '%' }"
                        />
                    </div>

                    <Link
                        :href="`/meetups/${meetup.id}`"
                        class="premium-outline mt-auto inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2 font-bold"
                    >
                        Ver partida →
                    </Link>
                    <MeetupDeleteDialog :meetup-id="meetup.id" :meetup-name="meetup.name" />
                </article>
            </div>

            <section v-else class="premium-panel mt-6 rounded-2xl p-6 text-center">
                <Utensils class="premium-metadata mx-auto size-9" aria-hidden="true" />
                <h2 class="premium-heading mt-3 text-lg font-bold">
                    Tu próxima partida empieza aquí
                </h2>
                <p class="premium-metadata mt-2 text-sm">
                    Invita a tus amigos y reúne sus confirmaciones en un mismo lugar.
                </p>
            </section>
        </div>

        <ScrollToTopProgress
            :position-context="`meetups:${page.props.auth.user?.id}`"
            compact-on-mobile
        />
    </AppLayout>
</template>
