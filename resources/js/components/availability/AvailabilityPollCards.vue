<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarSearch, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';

export interface OrganizingPoll {
    id: number;
    name: string;
    status: 'open' | 'closed';
    days: string;
    closes: string | null;
    responded: number;
    total: number;
    self_pending: boolean;
    url: string;
}

export interface InvitedPoll {
    id: number;
    name: string;
    organizer: string | null;
    days: string;
    closes: string | null;
    pending: boolean;
    url: string;
}

/*
 * Consultas de «Buscar fecha entre todos» en Inicio y Sesiones. Borde
 * discontinuo y sello propio: aún no son sesiones con fecha.
 */
const props = withDefaults(
    defineProps<{
        organizing: OrganizingPoll[];
        invited: InvitedPoll[];
        headingId?: string;
        title?: string;
        /** Pendientes que no caben aquí. */
        more?: number;
        /** Página con todas las consultas; sin ella no se enlaza. */
        allUrl?: string | null;
    }>(),
    {
        headingId: 'availability-heading',
        title: 'Buscando fecha',
        more: 0,
        allUrl: null,
    },
);

const visible = computed(
    () => props.organizing.length + props.invited.length > 0,
);
</script>

<template>
    <section
        v-if="visible"
        class="clover-premium availability space-y-2"
        :aria-labelledby="headingId"
        data-availability-polls
    >
        <div class="flex flex-wrap items-center justify-between gap-x-3">
            <h2
                :id="headingId"
                class="premium-heading flex items-center gap-2 text-lg font-black"
            >
                <CalendarSearch class="size-5" aria-hidden="true" />{{ title }}
            </h2>
            <Link
                v-if="allUrl"
                :href="allUrl"
                class="inline-flex min-h-11 items-center gap-0.5 text-sm font-bold text-brand-ink dark:text-highlight-ink"
                data-availability-all
                >{{ more > 0 ? `Ver todas (${more} más)` : 'Ver todas'
                }}<ChevronRight class="size-4" aria-hidden="true"
            /></Link>
        </div>

        <Link
            v-for="poll in invited"
            :key="`i-${poll.id}`"
            :href="poll.url"
            class="availability-card flex min-h-16 items-center gap-3 rounded-2xl p-3"
            :data-invited-poll="poll.id"
        >
            <span class="min-w-0 flex-1">
                <span
                    class="availability-badge inline-flex rounded-full px-2 py-0.5 text-[0.7rem] font-black uppercase"
                    >{{ poll.pending ? 'Te toca' : 'Ya respondiste' }}</span
                >
                <span
                    class="premium-heading mt-1 block text-base font-black wrap-anywhere"
                    >{{ poll.name }}</span
                >
                <span class="premium-metadata block text-sm font-semibold"
                    >{{
                        poll.organizer
                            ? `${poll.organizer} busca fecha · `
                            : ''
                    }}{{ poll.days }}</span
                >
                <span
                    v-if="poll.closes"
                    class="premium-metadata block text-xs"
                    >{{ poll.closes }}</span
                >
            </span>
            <span
                class="premium-primary inline-flex min-h-11 shrink-0 items-center gap-1 rounded-xl px-3 text-sm font-black"
            >
                {{ poll.pending ? 'Marcar' : 'Cambiar'
                }}<ChevronRight class="size-4" aria-hidden="true" />
            </span>
        </Link>

        <Link
            v-for="poll in organizing"
            :key="`o-${poll.id}`"
            :href="poll.url"
            class="availability-card flex min-h-16 items-center gap-3 rounded-2xl p-3"
            :data-organizing-poll="poll.id"
        >
            <span class="min-w-0 flex-1">
                <span
                    class="availability-badge inline-flex rounded-full px-2 py-0.5 text-[0.7rem] font-black uppercase"
                >
                    {{
                        poll.status === 'open'
                            ? poll.self_pending
                                ? 'Falta la tuya'
                                : 'Recibiendo respuestas'
                            : 'Elige fecha'
                    }}
                </span>
                <span
                    class="premium-heading mt-1 block text-base font-black wrap-anywhere"
                    >{{ poll.name }}</span
                >
                <span class="premium-metadata block text-sm font-semibold">{{
                    poll.days
                }}</span>
                <span class="mt-1.5 flex items-center gap-2">
                    <span
                        class="av-track relative h-1.5 w-24 overflow-hidden rounded-full"
                        aria-hidden="true"
                    >
                        <span
                            class="av-yes absolute inset-y-0 left-0"
                            :style="{
                                width: `${poll.total ? (poll.responded / poll.total) * 100 : 0}%`,
                            }"
                        />
                    </span>
                    <span class="premium-metadata text-xs font-bold"
                        >{{ poll.responded }} de {{ poll.total }} han
                        respondido</span
                    >
                </span>
            </span>
            <ChevronRight
                class="premium-metadata size-5 shrink-0"
                aria-hidden="true"
            />
        </Link>
    </section>
</template>
