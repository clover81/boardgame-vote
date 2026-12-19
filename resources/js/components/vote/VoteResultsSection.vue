<script setup lang="ts">
import { Medal } from '@lucide/vue';
import { computed, ref } from 'vue';

import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import PushOptIn from '@/components/PushOptIn.vue';
import VoteCelebration from '@/components/VoteCelebration.vue';
import VoteResultRow from '@/components/vote/VoteResultRow.vue';
import VoteTieNotice from '@/components/vote/VoteTieNotice.vue';
import VoteWinnerCard from '@/components/vote/VoteWinnerCard.vue';
import {
    drawFinalists,
    getSecondPreferenceTieBreak,
} from '@/lib/poll-tiebreak';
import { pushDescription } from '@/lib/push-copy';
import {
    preferencePointsLabel as pointsLabelFor,
    resultUnit as unitFor,
} from '@/lib/vote-page';
import type {
    VoteExpansion as Expansion,
    VotePoll as Poll,
    VoteResult as Result,
} from '@/types/vote';

/*
|--------------------------------------------------------------------------
| Resultado de una votación cerrada
|--------------------------------------------------------------------------
*/

const props = defineProps<{
    poll: Poll;
    results: Result[];
    currentParticipantId: number | null;
    winnerCandidateId: number | null;
    brokenCoverIds: number[];
    push?: { public_key: string; url: string } | null;
}>();

const emit = defineEmits<{
    coverError: [candidateId: number];
}>();

const resultsHeading = ref<HTMLElement | null>(null);

defineExpose({ heading: resultsHeading });

const needsSecondChoice = computed(() => props.poll.required_vote_count >= 2);
const needsThirdChoice = computed(() => props.poll.required_vote_count === 3);

const preferencePointsLabel = (position: 1 | 2 | 3): string =>
    pointsLabelFor(props.poll, position);
const resultUnit = (points: number): string => unitFor(props.poll, points);

const resultExpansion = (candidateId: number): Expansion | null =>
    props.poll.candidates.find((candidate) => candidate.id === candidateId)
        ?.expansion ?? null;

const hasRecordedVotes = computed(() =>
    props.results.some((result) => result.points > 0),
);

const finalists = computed(() =>
    drawFinalists(props.results, props.poll.tie_break_outcome?.draw_game_ids),
);

const finalTieBreakWinner = computed(
    () => props.poll.tie_break_outcome?.winner ?? null,
);

const winningResult = computed(() =>
    props.results.find((result) => result.is_winner),
);
const featuredWinnerName = computed(
    () =>
        winningResult.value?.game.name ?? finalTieBreakWinner.value?.game_name,
);

const secondPreferenceTieBreak = computed(() =>
    getSecondPreferenceTieBreak(props.results, props.poll.scoring_version),
);

const winningCandidate = computed(() =>
    props.poll.candidates.find(
        (candidate) => candidate.id === props.winnerCandidateId,
    ),
);
</script>

<template>
    <section class="mx-auto max-w-3xl">
        <h2
            ref="resultsHeading"
            tabindex="-1"
            class="scroll-mt-6 text-2xl font-bold sm:text-3xl"
        >
            Resultado de la votación
        </h2>
        <VoteCelebration
            v-if="featuredWinnerName"
            :key="poll.id + ':' + currentParticipantId"
            :poll-id="poll.id"
            :participant-id="currentParticipantId"
        />

        <a
            v-if="!featuredWinnerName"
            href="#session-games"
            class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-xl border border-violet-200 bg-white px-4 py-2.5 text-sm font-bold text-brand-ink shadow-sm hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        >
            <YoutubeLogoIcon class="size-5 shrink-0" aria-hidden="true" />
            Ver juegos y tutoriales
        </a>

        <div v-if="hasRecordedVotes" class="mt-2 text-sm text-zinc-600">
            <ul
                v-if="needsSecondChoice"
                aria-label="Puntuación por preferencia"
                class="flex flex-wrap gap-2"
            >
                <li class="rounded-lg bg-zinc-100 px-2.5 py-1">
                    1.ª opción ·
                    <span class="font-semibold whitespace-nowrap">{{
                        preferencePointsLabel(1)
                    }}</span>
                </li>
                <li class="rounded-lg bg-zinc-100 px-2.5 py-1">
                    2.ª opción ·
                    <span class="font-semibold whitespace-nowrap">{{
                        preferencePointsLabel(2)
                    }}</span>
                </li>
                <li
                    v-if="needsThirdChoice"
                    class="rounded-lg bg-zinc-100 px-2.5 py-1"
                >
                    3.ª opción ·
                    <span class="font-semibold whitespace-nowrap">{{
                        preferencePointsLabel(3)
                    }}</span>
                </li>
            </ul>
            <p v-else>
                <template v-if="poll.single_choice || poll.ranking_slots === 1"
                    >Un voto por persona.</template
                >
                <template v-else>
                    Cada voto vale
                    <span class="font-semibold whitespace-nowrap">{{
                        preferencePointsLabel(1)
                    }}</span
                    >.
                </template>
            </p>
        </div>

        <div v-if="hasRecordedVotes || featuredWinnerName" class="mt-5 mb-5">
            <VoteWinnerCard
                v-if="featuredWinnerName"
                :winner-name="featuredWinnerName"
                :candidate="winningCandidate"
                :result="winningResult"
                :final-tie-break-winner="finalTieBreakWinner"
                :second-preference-tie-break="secondPreferenceTieBreak"
                :cover-broken="
                    !!winningCandidate &&
                    brokenCoverIds.includes(winningCandidate.id)
                "
                :result-unit="resultUnit"
                @cover-error="
                    winningCandidate && emit('coverError', winningCandidate.id)
                "
            />

            <VoteTieNotice
                v-else
                :results="results"
                :finalists="finalists"
                :single-vote="poll.single_choice || poll.ranking_slots === 1"
                :tie-break-outcome="poll.tie_break_outcome"
            />
        </div>

        <PushOptIn
            v-if="push"
            :public-key="push.public_key"
            :url="push.url"
            :description="pushDescription('result')"
        />

        <details
            v-if="hasRecordedVotes"
            :open="results.length <= 4"
            class="group/classification mt-7"
        >
            <summary
                class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-white px-4 py-3 font-bold text-brand-ink shadow-sm hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand [&::-webkit-details-marker]:hidden"
            >
                <span class="inline-flex min-w-0 items-center gap-2">
                    <Medal
                        class="size-5 shrink-0"
                        :stroke-width="2"
                        aria-hidden="true"
                    />
                    <span v-if="finalTieBreakWinner && !winningResult"
                        >Clasificación original</span
                    >
                    <span v-else
                        >Clasificación<span class="hidden sm:inline">
                            completa</span
                        ></span
                    >
                    <span
                        class="shrink-0 rounded-md bg-violet-50 px-1.5 text-xs"
                    >
                        {{ results.length
                        }}<span class="sr-only">
                            {{
                                results.length === 1 ? 'juego' : 'juegos'
                            }}</span
                        >
                    </span>
                </span>
                <span
                    aria-hidden="true"
                    class="shrink-0 text-xl transition-transform group-open/classification:rotate-180"
                    >⌄</span
                >
            </summary>
            <div class="mt-4 space-y-4">
                <VoteResultRow
                    v-for="result in results"
                    :key="result.candidate_id"
                    :result="result"
                    :expansion="resultExpansion(result.candidate_id)"
                    :cover-broken="brokenCoverIds.includes(result.candidate_id)"
                    :needs-second-choice="needsSecondChoice"
                    :needs-third-choice="needsThirdChoice"
                    :unit="resultUnit(result.points)"
                    @cover-error="emit('coverError', result.candidate_id)"
                />
            </div>
        </details>

        <div
            v-else
            class="mt-7 rounded-2xl border border-dashed p-6 text-center text-zinc-500"
        >
            No hay votos registrados.
        </div>
    </section>
</template>
