<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import PollDrawDialog from '@/components/polls/PollDrawDialog.vue';
import PollRegisteredPlays from '@/components/polls/PollRegisteredPlays.vue';
import PollResultRow from '@/components/polls/PollResultRow.vue';
import PollResultShare from '@/components/polls/PollResultShare.vue';
import PollWinnerBanner from '@/components/polls/PollWinnerBanner.vue';
import { usePollShowReturn } from '@/composables/usePollShowReturn';
import { pollStatusLabel } from '@/lib/poll-list';
import { pollResultShareText } from '@/lib/poll-result-share';
import {
    drawFinalists,
    getSecondPreferenceTieBreak,
    pollScoringExplanation,
} from '@/lib/poll-tiebreak';
import type { PollExpansion, PollResult, PollShow } from '@/types/poll';

/**
 * Resultados de una votación cerrada: clasificación, empate y desempate,
 * compartir y registrar la partida.
 */
const props = defineProps<{
    poll: PollShow;
    results: PollResult[];
    sharedResultsUrl: string | null;
}>();

const page = usePage();
const {
    fromMeetup,
    fromHistory,
    backToPolls,
    withPollReturn,
    pollNavigationUrl,
} = usePollShowReturn(() => props.poll.meetup_id);

const secondPreferenceTieBreak = computed(() =>
    getSecondPreferenceTieBreak(props.results, props.poll.scoring_version),
);

const finalists = computed(() =>
    drawFinalists(props.results, props.poll.tie_break_outcome?.draw_game_ids),
);

const finalTieBreakWinner = computed(
    () => props.poll.tie_break_outcome?.winner ?? null,
);

// Cerrada con empate y sin ganador todavía (ni desempate ni sorteo).
const unresolvedTie = computed(
    () =>
        props.poll.status === 'closed' &&
        !props.poll.has_clear_winner &&
        !finalTieBreakWinner.value,
);

const resultLink = computed(() =>
    props.sharedResultsUrl && typeof window !== 'undefined'
        ? new URL(props.sharedResultsUrl, window.location.origin).href
        : null,
);

const resultText = computed(() =>
    pollResultShareText(props.poll, props.results, resultLink.value),
);

const resultExpansion = (candidateId: number): PollExpansion | null =>
    props.poll.candidates.find((candidate) => candidate.id === candidateId)
        ?.expansion ?? null;

const creatingTieBreak = ref(false);

const createTieBreak = () => {
    if (creatingTieBreak.value || !props.poll.can_create_tie_break) return;

    router.post(
        withPollReturn(`/polls/${props.poll.id}/tie-break`),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                creatingTieBreak.value = true;
            },
            onFinish: () => {
                creatingTieBreak.value = false;
            },
        },
    );
};

const drawDialogOpen = ref(false);
const heading = ref<HTMLElement | null>(null);

defineExpose({ heading });
</script>

<template>
    <section class="mt-8 sm:mt-10">
        <div class="mb-6">
            <p class="font-semibold text-brand-ink">RESULTADOS</p>

            <h2
                ref="heading"
                class="mt-1 text-2xl font-bold text-zinc-900 dark:text-zinc-100"
                tabindex="-1"
            >
                Clasificación final
            </h2>

            <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                {{ pollScoringExplanation(poll) }}
            </p>
        </div>

        <!-- Con un empate sin resolver, primero el aviso y sus botones:
             compartir un empate antes de resolverlo no sirve de mucho. -->
        <div class="flex flex-col">
            <PollResultShare
                v-if="results.length"
                class="mb-5"
                :class="{ 'order-last': unresolvedTie }"
                :text="resultText"
                :link="resultLink"
                :shareable="poll.status === 'closed'"
                :secondary="unresolvedTie"
            />

            <PollWinnerBanner
                v-if="results.length && poll.status === 'closed'"
                :results="results"
                :has-clear-winner="poll.has_clear_winner"
                :second-preference-tie-break="secondPreferenceTieBreak"
                :final-tie-break-winner="finalTieBreakWinner"
                :finalists="finalists"
                :single-vote="poll.single_choice || poll.ranking_slots === 1"
                :tie-break-outcome="poll.tie_break_outcome"
                :tie-break-url="
                    poll.tie_break_poll
                        ? pollNavigationUrl(poll.tie_break_poll.id)
                        : null
                "
                :tie-break-status="
                    poll.tie_break_poll
                        ? pollStatusLabel(poll.tie_break_poll.status)
                        : null
                "
                :can-create-tie-break="poll.can_create_tie_break"
                :can-draw-tie-break="poll.can_draw_tie_break"
                :creating-tie-break="creatingTieBreak"
                @create-tie-break="createTieBreak"
                @draw="drawDialogOpen = true"
            />
        </div>

        <div v-if="results.length" class="space-y-4">
            <PollResultRow
                v-for="result in results"
                :key="result.candidate_id"
                :result="result"
                :expansion="resultExpansion(result.candidate_id)"
                :game-url="`/games/${result.game.id}?poll_return=${encodeURIComponent(page.url)}`"
                :show-preferences="!poll.single_choice"
                :show-third-votes="poll.required_vote_count === 3"
                :counts-votes="poll.single_choice || poll.ranking_slots === 1"
            />
        </div>

        <p
            v-else
            class="mt-5 rounded-2xl border border-dashed border-zinc-300 p-6 text-center text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
        >
            No hay votos registrados.
        </p>

        <!-- PARTIDAS REALMENTE JUGADAS -->

        <PollRegisteredPlays
            v-if="poll.plays.length"
            :plays="poll.plays"
            :return-url="page.url"
            :from-meetup="fromMeetup"
            :edit-back="fromHistory ? '/plays' : backToPolls"
        />

        <!-- TODAVÍA NO REGISTRADA -->

        <div v-else-if="poll.original_poll" class="mt-8">
            <Link
                :href="pollNavigationUrl(poll.original_poll.id)"
                class="inline-flex min-h-11 items-center rounded-xl bg-brand px-5 py-2.5 font-bold text-white hover:bg-brand-hover"
            >
                Volver a la votación original para registrar la partida
            </Link>
        </div>

        <div v-else class="mt-8">
            <Link
                :href="withPollReturn(`/polls/${poll.id}/register-play`)"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand px-5 py-2.5 font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                <PlayingCardsFanIcon
                    class="size-5 shrink-0 text-highlight-ink"
                    aria-hidden="true"
                />
                Registrar partida
            </Link>
        </div>

        <PollDrawDialog
            v-model:open="drawDialogOpen"
            :draw-url="withPollReturn(`/polls/${poll.id}/tie-break/draw`)"
            :can-draw="poll.can_draw_tie_break"
            :finalists="finalists"
        />
    </section>
</template>
