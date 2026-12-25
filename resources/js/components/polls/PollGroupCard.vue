<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { CalendarHeart, ChevronRight, Trash2 } from '@lucide/vue';
import {
    canRegisterPollPlay,
    formatPollDate,
    pollGameLabel,
    pollPrimaryActionLabel,
    pollRegisterIsSecondary,
    pollStatusLabel,
    splitGroupByStatus,
} from '@/lib/poll-list';
import PollListOutcome from '@/components/polls/PollListOutcome.vue';
import type {
    PollListGroup,
    PollListPoll,
    PollListStatusFilter,
} from '@/types/poll-list';

const props = withDefaults(
    defineProps<{
        group: PollListGroup;
        deleting: boolean;
        listReturn: (path: string) => string;
        /** Dirección del listado con sus filtros, para volver desde la sesión. */
        listUrl?: string;
        statusFilter?: PollListStatusFilter;
    }>(),
    { listUrl: '/polls', statusFilter: 'all' },
);

// Con un filtro de estado se ve entera la votación que coincide; las demás
// de la sesión quedan como acceso breve (el contador cuenta solo las
// primeras, así que lo que se ve y lo que se cuenta coinciden).
const split = computed(() =>
    splitGroupByStatus(props.group.polls, props.statusFilter),
);

// La ficha de la sesión vuelve aquí, con los mismos filtros.
const meetupHref = computed(
    () =>
        `/meetups/${props.group.meetupId}?back=${encodeURIComponent(props.listUrl)}`,
);

const emit = defineEmits<{
    leave: [];
    remember: [event: MouseEvent, pollId: number];
    delete: [poll: PollListPoll, event: MouseEvent];
}>();
</script>

<template>
    <article
        class="poll-premium-card rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-5 dark:border-zinc-800 dark:bg-zinc-950"
    >
        <header class="flex flex-wrap items-start justify-between gap-x-3">
            <div class="min-w-[min(100%,10rem)] flex-1">
                <p
                    class="premium-metadata flex flex-wrap items-center gap-x-1.5 text-xs font-semibold sm:text-sm"
                >
                    <CalendarHeart
                        class="size-4 shrink-0 text-violet-600 dark:text-[#BBA6FF]"
                        :stroke-width="2.2"
                        aria-hidden="true"
                    />
                    <span>{{
                        group.kind === 'meetup'
                            ? 'Sesión'
                            : 'Sesión de dos juegos'
                    }}</span>
                    <span v-if="group.date" aria-hidden="true">·</span>
                    <span v-if="group.date" class="whitespace-nowrap">{{
                        formatPollDate(group.date)
                    }}</span>
                </p>
                <h2
                    class="premium-heading mt-1 text-lg font-black tracking-tight break-words sm:text-xl"
                >
                    {{ group.title }}
                </h2>
            </div>
            <Link
                v-if="group.meetupId !== null"
                @start="emit('leave')"
                @click="emit('remember', $event, group.polls[0].id)"
                :href="meetupHref"
                class="-mt-1 -mr-1 inline-flex min-h-11 shrink-0 items-center gap-0.5 rounded-xl px-2 text-sm font-bold text-brand-ink hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-highlight-ink dark:hover:bg-violet-950/40"
            >
                Ver sesión
                <ChevronRight class="size-4" aria-hidden="true" />
            </Link>
        </header>

        <ul class="mt-3 space-y-2">
            <li
                v-for="poll in split.shown"
                :key="poll.id"
                class="rounded-xl border border-zinc-200 bg-zinc-50/70 p-3 dark:border-zinc-800 dark:bg-zinc-900/50"
            >
                <div class="flex items-start gap-2">
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2">
                            <Link
                                :id="`poll-card-link-${poll.id}`"
                                @start="emit('leave')"
                                @click="emit('remember', $event, poll.id)"
                                :href="listReturn(`/polls/${poll.id}`)"
                                class="rounded text-base font-black text-zinc-900 hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 dark:hover:text-violet-300"
                            >
                                {{ pollGameLabel(poll, group) }}
                            </Link>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-xs font-black"
                                :class="{
                                    'bg-zinc-200 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300':
                                        poll.status === 'draft',
                                    'bg-highlight text-black':
                                        poll.status === 'open',
                                    'bg-purple-100 text-purple-700 dark:bg-purple-950/40 dark:text-purple-300':
                                        poll.status === 'closed',
                                }"
                            >
                                {{ pollStatusLabel(poll.status) }}
                            </span>
                            <span
                                v-if="poll.has_registered_play"
                                class="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-bold text-green-700 dark:bg-green-950/40 dark:text-green-300"
                            >
                                ✓ Partida registrada
                            </span>
                        </p>
                        <PollListOutcome :poll="poll" class="mt-1.5" />
                        <p class="premium-metadata mt-1 text-xs sm:text-sm">
                            <span class="whitespace-nowrap"
                                >{{ poll.participants_count }} jugadores</span
                            >
                            ·
                            <span class="whitespace-nowrap"
                                >{{ poll.candidates_count }}
                                {{
                                    poll.candidates_count === 1
                                        ? 'juego'
                                        : 'juegos'
                                }}</span
                            >
                        </p>
                    </div>
                    <button
                        type="button"
                        :disabled="deleting"
                        :aria-disabled="
                            poll.delete_block_reason !== null
                                ? 'true'
                                : undefined
                        "
                        :aria-label="
                            poll.delete_block_reason === null
                                ? `Eliminar votación ${poll.name}`
                                : `No se puede eliminar ${poll.name}: ${poll.delete_block_reason}`
                        "
                        :title="poll.delete_block_reason ?? 'Eliminar votación'"
                        class="-mt-1.5 -mr-1.5 inline-flex size-11 shrink-0 items-center justify-center rounded-xl transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 disabled:opacity-50"
                        :class="
                            poll.delete_block_reason === null
                                ? 'text-zinc-400 hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40 dark:hover:text-red-300'
                                : 'text-zinc-300 hover:bg-zinc-100 dark:text-zinc-600 dark:hover:bg-zinc-800'
                        "
                        @click="emit('delete', poll, $event)"
                    >
                        <Trash2 class="size-4.5" aria-hidden="true" />
                    </button>
                </div>

                <div
                    class="mt-2.5 grid gap-2"
                    :class="
                        canRegisterPollPlay(poll)
                            ? 'grid-cols-2'
                            : 'grid-cols-1'
                    "
                >
                    <Link
                        @start="emit('leave')"
                        @click="emit('remember', $event, poll.id)"
                        :href="listReturn(`/polls/${poll.id}`)"
                        class="premium-primary inline-flex min-h-11 items-center justify-center rounded-xl px-3 py-2 text-center text-sm font-bold"
                    >
                        {{ pollPrimaryActionLabel(poll) }}
                    </Link>
                    <Link
                        v-if="canRegisterPollPlay(poll)"
                        @start="emit('leave')"
                        @click="emit('remember', $event, poll.id)"
                        :href="listReturn(`/polls/${poll.id}/register-play`)"
                        class="inline-flex min-h-11 items-center justify-center rounded-xl px-2 py-2 text-center text-sm transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        :class="
                            pollRegisterIsSecondary(poll)
                                ? 'premium-outline font-bold'
                                : 'bg-highlight font-black text-black hover:brightness-95'
                        "
                    >
                        Registrar partida
                    </Link>
                </div>
            </li>

            <!-- Las demás votaciones de la sesión, con otro estado. -->
            <li
                v-if="split.others.length"
                class="flex flex-wrap items-center gap-x-2 gap-y-1 px-1 text-xs sm:text-sm"
            >
                <span class="premium-metadata">También en esta sesión:</span>
                <Link
                    v-for="poll in split.others"
                    :key="poll.id"
                    :id="`poll-card-link-${poll.id}`"
                    @start="emit('leave')"
                    @click="emit('remember', $event, poll.id)"
                    :href="listReturn(`/polls/${poll.id}`)"
                    class="-my-2 inline-flex min-h-11 items-center rounded font-bold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-highlight-ink"
                >
                    {{ pollGameLabel(poll, group) }} ·
                    {{ pollStatusLabel(poll.status).toLowerCase() }}
                </Link>
            </li>

            <li
                v-if="group.pendingSecondGameUrl && statusFilter === 'all'"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed border-amber-300 p-3 dark:border-amber-800"
            >
                <p class="min-w-24 flex-1">
                    <span
                        class="block text-base font-black text-zinc-900 dark:text-zinc-100"
                        >Segunda partida</span
                    >
                    <span
                        class="text-xs text-amber-900 sm:text-sm dark:text-amber-200"
                        >Sin preparar</span
                    >
                </p>
                <Link
                    @start="emit('leave')"
                    :href="group.pendingSecondGameUrl"
                    class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-highlight px-3 py-2 text-sm font-black text-black hover:brightness-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    Preparar votación
                </Link>
            </li>
        </ul>
    </article>
</template>
