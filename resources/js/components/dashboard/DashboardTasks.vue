<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight, PartyPopper, Scale, Vote } from '@lucide/vue';
import { computed } from 'vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import type {
    DashboardOpenPoll,
    DashboardPendingPlay,
    DashboardSummary,
} from '@/types/dashboard';

const props = defineProps<{
    summary: DashboardSummary;
    openPolls: DashboardOpenPoll[];
    pendingPlays: DashboardPendingPlay[];
}>();

const hasTasks = computed(
    () => props.pendingPlays.length > 0 || props.openPolls.length > 0,
);
</script>

<template>
    <section aria-labelledby="tasks-heading">
        <div class="flex items-baseline justify-between gap-3">
            <h2 id="tasks-heading" class="text-lg font-black text-foreground">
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
            <li v-for="poll in pendingPlays" :key="`p${poll.id}`">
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
                        <Scale v-if="poll.is_tied" class="size-5" />
                        <PlayingCardsFanIcon v-else class="size-5" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-bold text-foreground">
                            {{ poll.name }}
                        </span>
                        <span class="block text-sm text-muted-foreground">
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
                        <span class="block truncate font-bold text-foreground">
                            {{ poll.name }}
                        </span>
                        <span class="block text-sm text-muted-foreground">
                            <template v-if="poll.slot_label"
                                >{{ poll.slot_label }} ·
                            </template>
                            Votación abierta ·
                            <span class="whitespace-nowrap"
                                >{{ poll.participants_count }} jugadores</span
                            >
                            ·
                            <span class="whitespace-nowrap"
                                >{{ poll.candidates_count }} juegos</span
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
            Todo al día: no hay votaciones abiertas ni partidas por registrar.
        </p>

        <p
            v-if="
                summary.open_polls_count > openPolls.length ||
                summary.pending_plays_count > pendingPlays.length
            "
            class="mt-2 text-xs text-muted-foreground"
        >
            Mostrando las más recientes.
            {{ summary.open_polls_count }} abiertas y
            {{ summary.pending_plays_count }} por registrar en total.
        </p>
    </section>
</template>
