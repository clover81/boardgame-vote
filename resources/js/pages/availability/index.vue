<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    CalendarCheck,
    CalendarSearch,
    CalendarX,
    ChevronRight,
    History,
} from '@lucide/vue';
import AvailabilityPollCards from '@/components/availability/AvailabilityPollCards.vue';
import type {
    InvitedPoll,
    OrganizingPoll,
} from '@/components/availability/AvailabilityPollCards.vue';
import PhotoHero from '@/components/PhotoHero.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';

interface HistoryPoll {
    id: number;
    name: string;
    organizer: string | null;
    days: string;
    status: 'converted' | 'cancelled' | 'closed';
    url: string;
}

/*
 * Todas las consultas de «Buscar fecha entre todos»: Inicio y Sesiones solo
 * muestran unas pocas pendientes; aquí están todas y su historial.
 */
defineProps<{
    organizing: OrganizingPoll[];
    invited: InvitedPoll[];
    history: HistoryPoll[];
}>();

const statusLabel: Record<HistoryPoll['status'], string> = {
    converted: 'Convertida en sesión',
    cancelled: 'Cancelada',
    closed: 'Terminada',
};

const statusIcon = {
    converted: CalendarCheck,
    cancelled: CalendarX,
    closed: History,
} as const;
</script>

<template>
    <Head title="Consultas de fecha" />

    <div
        class="clover-premium meetup-premium availability mx-auto box-border w-full max-w-3xl min-w-0 px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
    >
        <Link
            data-back-link
            href="/meetups"
            class="premium-metadata -my-3 inline-block py-3 text-sm font-bold hover:underline"
            >← Sesiones</Link
        >

        <PhotoHero
            class="mt-3"
            title="Consultas de fecha"
            subtitle="Las que buscan fecha ahora y las anteriores."
            kicker="Buscar fecha entre todos"
            :icon="CalendarSearch"
        />

        <Link
            href="/availability/create"
            class="premium-outline mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-5 py-2 font-bold sm:w-auto"
            data-availability-create
        >
            <CalendarSearch class="size-5 shrink-0" aria-hidden="true" />
            Nueva consulta
        </Link>

        <AvailabilityPollCards
            class="mt-6"
            :organizing="organizing"
            :invited="invited"
            heading-id="availability-pending-heading"
        />

        <p
            v-if="!organizing.length && !invited.length"
            class="premium-metadata mt-6 text-sm"
            data-availability-none-pending
        >
            Ahora mismo no hay ninguna consulta buscando fecha.
        </p>

        <section
            v-if="history.length"
            class="mt-8 space-y-2"
            aria-labelledby="availability-history-heading"
            data-availability-history
        >
            <h2
                id="availability-history-heading"
                class="premium-heading flex items-center gap-2 text-lg font-black"
            >
                <History class="size-5" aria-hidden="true" />Anteriores
            </h2>
            <ul class="space-y-2">
                <li v-for="poll in history" :key="`h-${poll.id}`">
                    <Link
                        :href="poll.url"
                        class="availability-card flex min-h-14 items-center gap-3 rounded-2xl p-3"
                        :data-history-poll="poll.id"
                        :data-status="poll.status"
                    >
                        <component
                            :is="statusIcon[poll.status]"
                            class="premium-metadata size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <span
                                class="premium-heading block font-black wrap-anywhere"
                                >{{ poll.name }}</span
                            >
                            <span
                                class="premium-metadata block text-sm font-semibold"
                                >{{ statusLabel[poll.status] }} ·
                                {{ poll.organizer ? `${poll.organizer} · ` : ''
                                }}{{ poll.days }}</span
                            >
                        </span>
                        <ChevronRight
                            class="premium-metadata size-5 shrink-0"
                            aria-hidden="true"
                        />
                    </Link>
                </li>
            </ul>
        </section>
    </div>

    <ScrollToTopProgress />
</template>
