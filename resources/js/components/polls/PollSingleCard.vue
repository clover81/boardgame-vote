<script setup lang="ts">
import { slotName } from '@/lib/session-slots';
import { Link } from '@inertiajs/vue3';
import { CalendarHeart, Trash2, UsersRound } from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import PollListOutcome from '@/components/polls/PollListOutcome.vue';
import {
    canRegisterPollPlay,
    formatPollDate,
    linkedPollStatusLabel,
    pollPrimaryActionLabel,
    pollRegisterIsSecondary,
    pollSecondaryActionCount,
    pollStatusLabel,
} from '@/lib/poll-list';
import type { PollListPoll } from '@/types/poll-list';

defineProps<{
    poll: PollListPoll;
    deleting: boolean;
    listReturn: (path: string) => string;
}>();

const emit = defineEmits<{
    leave: [];
    remember: [event: MouseEvent, pollId: number];
    delete: [poll: PollListPoll, event: MouseEvent];
}>();
</script>

<template>
    <article
        class="poll-premium-card group rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-violet-500/30 hover:border-violet-400 hover:shadow-lg hover:shadow-violet-500/10 motion-safe:hover:-translate-y-0.5 sm:p-5 dark:border-zinc-800 dark:bg-zinc-950 dark:hover:border-violet-500"
    >
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-5"
        >
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex basis-full items-start gap-2">
                        <h2
                            class="premium-heading min-w-0 flex-1 text-lg font-black tracking-tight sm:text-xl"
                        >
                            <Link
                                :id="`poll-card-link-${poll.id}`"
                                @start="emit('leave')"
                                @click="emit('remember', $event, poll.id)"
                                :href="listReturn(`/polls/${poll.id}`)"
                                class="inline-block max-w-full rounded break-words text-zinc-900 transition-colors duration-200 hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 dark:hover:text-violet-300"
                            >
                                {{ poll.name }}
                            </Link>
                        </h2>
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
                            :title="
                                poll.delete_block_reason ?? 'Eliminar votación'
                            "
                            class="-mt-1.5 -mr-2 inline-flex size-11 shrink-0 items-center justify-center rounded-xl transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 disabled:opacity-50"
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

                    <span
                        v-if="poll.tie_break_for_poll_id !== null"
                        class="rounded-full border border-orange-200 bg-orange-50 px-3 py-1 text-xs font-bold text-orange-900 dark:border-orange-800 dark:bg-orange-950/30 dark:text-orange-200"
                    >
                        Ronda de desempate
                    </span>

                    <span
                        v-if="poll.session_position"
                        class="rounded-full border border-violet-200 bg-violet-50 px-3 py-1 text-xs font-black text-brand-ink dark:border-violet-800 dark:bg-violet-950/40 dark:text-violet-200"
                    >
                        {{ slotName(poll.session_position) }}
                    </span>

                    <span
                        v-if="
                            poll.can_prepare_second_game ||
                            poll.prepare_second_meetup_game_url
                        "
                        class="rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-bold text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                    >
                        Segunda partida pendiente
                    </span>

                    <span
                        class="rounded-full px-3 py-1 text-xs font-black"
                        :class="{
                            'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300':
                                poll.status === 'draft',

                            'bg-highlight text-black': poll.status === 'open',

                            'bg-purple-100 text-purple-700 dark:bg-purple-950/40 dark:text-purple-300':
                                poll.status === 'closed',
                        }"
                    >
                        {{ pollStatusLabel(poll.status) }}
                    </span>

                    <span
                        v-if="poll.has_registered_play"
                        class="rounded-full bg-green-100 px-3 py-1 text-xs font-bold text-green-700 dark:bg-green-950/40 dark:text-green-300"
                    >
                        ✓ Partida registrada
                    </span>
                </div>

                <PollListOutcome :poll="poll" class="mt-2.5" />

                <div
                    class="premium-metadata mt-3 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs sm:text-sm"
                >
                    <span class="whitespace-nowrap">
                        <UsersRound
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                            :stroke-width="2.2"
                            role="img"
                            aria-label="Jugadores"
                        />
                        {{ poll.participants_count }}
                        jugadores
                    </span>

                    <span class="inline-flex items-center gap-1.5">
                        <PlayingCardsFanIcon
                            class="size-4 shrink-0 text-violet-600 dark:text-[#BBA6FF]"
                            aria-hidden="true"
                        />
                        {{ poll.candidates_count }}
                        {{ poll.candidates_count === 1 ? 'juego' : 'juegos' }}
                    </span>

                    <span class="inline-flex items-center gap-1.5">
                        <CalendarHeart
                            class="size-4 shrink-0 text-violet-600 dark:text-[#BBA6FF]"
                            :stroke-width="2.2"
                            aria-hidden="true"
                        />
                        {{
                            poll.meetup_date
                                ? formatPollDate(`${poll.meetup_date}T12:00:00`)
                                : formatPollDate(poll.created_at)
                        }}
                    </span>
                </div>
            </div>

            <!-- ACCIONES -->

            <div
                class="poll-list-actions grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-stretch"
            >
                <Link
                    @start="emit('leave')"
                    @click="emit('remember', $event, poll.id)"
                    :href="listReturn(`/polls/${poll.id}`)"
                    class="premium-primary inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2.5 text-center text-sm font-bold"
                    :class="
                        pollSecondaryActionCount(poll) === 1
                            ? ''
                            : 'max-sm:col-span-2'
                    "
                >
                    {{ pollPrimaryActionLabel(poll) }}
                </Link>

                <Link
                    @start="emit('leave')"
                    @click="emit('remember', $event, poll.id)"
                    v-if="
                        poll.can_prepare_second_game ||
                        poll.prepare_second_meetup_game_url
                    "
                    :href="
                        poll.prepare_second_meetup_game_url ??
                        listReturn(`/polls/create?parent_poll_id=${poll.id}`)
                    "
                    aria-label="Preparar votación de la segunda partida"
                    class="inline-flex min-h-11 items-center justify-center rounded-xl bg-highlight px-2 py-2.5 text-center text-sm font-black text-black transition hover:brightness-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:px-4"
                >
                    Preparar segunda partida
                </Link>

                <Link
                    @start="emit('leave')"
                    @click="emit('remember', $event, poll.id)"
                    v-if="poll.tie_break_for_poll_id !== null"
                    :href="listReturn(`/polls/${poll.tie_break_for_poll_id}`)"
                    class="inline-flex min-h-11 items-center justify-center rounded-xl border border-violet-300 px-2 py-2.5 text-center text-sm font-bold text-brand-ink hover:bg-violet-50 sm:px-4 dark:border-violet-700 dark:text-violet-300"
                >
                    Ver votación original
                </Link>

                <Link
                    @start="emit('leave')"
                    @click="emit('remember', $event, poll.id)"
                    v-if="poll.linked_poll_id"
                    :href="listReturn(`/polls/${poll.linked_poll_id}`)"
                    class="premium-outline poll-list-linked inline-flex min-h-11 flex-col items-center justify-center gap-0.5 rounded-xl border border-violet-300 px-2 py-2.5 text-center text-sm font-bold text-brand-ink transition hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:px-4 dark:border-violet-700 dark:text-violet-300 dark:hover:bg-violet-950"
                >
                    <span>{{
                        poll.session_position === 1
                            ? 'Ver segunda partida'
                            : 'Ver primera partida'
                    }}</span>
                    <span
                        v-if="linkedPollStatusLabel(poll)"
                        class="text-xs leading-tight font-medium"
                    >
                        {{ linkedPollStatusLabel(poll) }}
                    </span>
                </Link>

                <Link
                    @start="emit('leave')"
                    @click="emit('remember', $event, poll.id)"
                    v-if="canRegisterPollPlay(poll)"
                    :href="listReturn(`/polls/${poll.id}/register-play`)"
                    class="inline-flex min-h-11 items-center justify-center rounded-xl px-2 py-2.5 text-center text-sm transition-all duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:px-4"
                    :class="
                        pollRegisterIsSecondary(poll)
                            ? 'premium-outline font-bold'
                            : 'bg-highlight font-black text-black hover:shadow-md hover:brightness-95'
                    "
                >
                    <span>Registrar partida</span>
                </Link>
            </div>
        </div>
    </article>
</template>
