<script setup lang="ts">
import { HourglassCog, Trophy, UsersRound } from '@lucide/vue';
import { computed } from 'vue';

import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import {
    externalUrl,
    formatPlayerRange,
    formatPlaytime,
    tutorialUrl,
} from '@/lib/vote-format';
import type { VoteCandidate, VotePoll, VoteResult } from '@/types/vote';

const props = defineProps<{
    winnerName: string;
    /** Candidato ganador, ya sea por votos o por la ronda de desempate. */
    candidate: VoteCandidate | undefined;
    /** Resultado del ganador por votos; vacío si ganó un desempate. */
    result: VoteResult | undefined;
    finalTieBreakWinner: NonNullable<VotePoll['tie_break_outcome']>['winner'];
    secondPreferenceTieBreak: {
        winnerSecondVotes: number;
        nextBestSecondVotes: number;
    } | null;
    coverBroken: boolean;
    resultUnit: (points: number) => string;
}>();

const emit = defineEmits<{ coverError: [] }>();

const game = computed(() => props.candidate?.game);
</script>

<template>
    <div
        class="overflow-hidden rounded-2xl border border-lime-200 bg-[#F7FAED] p-4 text-zinc-900 shadow-sm sm:p-5"
    >
        <span
            class="inline-flex items-center gap-1.5 rounded-full bg-highlight px-3 py-1.5 text-xs font-black text-zinc-950"
        >
            <Trophy
                class="size-4 shrink-0 text-brand-ink"
                :stroke-width="2.2"
                aria-hidden="true"
            />
            {{ result ? 'Juego ganador' : 'Ganador definitivo' }}
        </span>

        <div class="mt-4 flex min-w-0 items-start gap-4 sm:gap-5">
            <img
                v-if="game?.image_url && !coverBroken"
                :src="game.image_url"
                :alt="`Portada de ${game.name}`"
                loading="lazy"
                class="h-28 w-20 shrink-0 rounded-lg border border-zinc-200/70 object-contain shadow-sm sm:h-36 sm:w-28"
                @error="emit('coverError')"
            />
            <div
                v-else
                class="flex h-28 w-20 shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-100 sm:h-36 sm:w-28"
                role="img"
                :aria-label="`Sin portada de ${winnerName}`"
            >
                <PlayingCardsFanIcon
                    class="size-8 text-violet-700"
                    aria-hidden="true"
                />
            </div>

            <div class="min-w-0 flex-1">
                <h3
                    class="text-xl leading-snug font-black break-words sm:text-2xl"
                >
                    {{ winnerName }}
                </h3>
                <p
                    v-if="candidate?.expansion"
                    class="mt-1 text-sm font-semibold wrap-anywhere text-brand-ink"
                >
                    Con expansión ·
                    {{ candidate.expansion.name }}
                </p>
                <p v-if="result" class="mt-2 text-sm font-bold text-zinc-700">
                    {{ result.points }}
                    {{ resultUnit(result.points) }}
                </p>
                <p
                    v-else-if="finalTieBreakWinner"
                    class="mt-2 text-sm font-bold text-zinc-700"
                >
                    <template v-if="finalTieBreakWinner.method === 'draw'">
                        Sorteo tras empatar a
                        {{ finalTieBreakWinner.votes }}
                        {{ finalTieBreakWinner.votes === 1 ? 'voto' : 'votos' }}
                        en la ronda de desempate.
                    </template>
                    <template v-else>
                        Ganó la ronda de desempate con
                        {{ finalTieBreakWinner.votes }}
                        {{
                            finalTieBreakWinner.votes === 1 ? 'voto' : 'votos'
                        }}.
                    </template>
                </p>
                <p
                    v-if="result && secondPreferenceTieBreak"
                    class="mt-2 text-sm font-bold text-lime-900"
                >
                    Desempate resuelto por más segundas opciones ({{
                        secondPreferenceTieBreak.winnerSecondVotes
                    }}
                    frente a
                    {{ secondPreferenceTieBreak.nextBestSecondVotes }}).
                </p>

                <div
                    v-if="game"
                    class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-xs font-medium text-zinc-600 sm:text-sm"
                >
                    <span class="inline-flex items-center gap-1.5">
                        <UsersRound
                            class="size-4 text-brand-ink"
                            aria-hidden="true"
                        />
                        {{ formatPlayerRange(game) }}
                        {{ game.max_players === 1 ? 'jugador' : 'jugadores' }}
                    </span>
                    <span
                        v-if="game.min_playtime || game.max_playtime"
                        class="inline-flex items-center gap-1.5"
                    >
                        <HourglassCog
                            class="size-4 text-blue-700"
                            aria-hidden="true"
                        />
                        {{ formatPlaytime(game) }}
                    </span>
                </div>
            </div>
        </div>

        <p
            v-if="game?.short_description"
            class="mt-4 line-clamp-3 text-sm leading-relaxed text-zinc-700 sm:text-base"
        >
            {{ game.short_description }}
        </p>

        <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center">
            <a
                v-if="game"
                :href="tutorialUrl(game)"
                target="_blank"
                rel="noopener noreferrer"
                class="vote-premium-primary inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-brand px-4 py-3 text-center text-sm font-bold text-white shadow-sm transition-colors hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                <YoutubeLogoIcon class="size-5 shrink-0" aria-hidden="true" />
                {{
                    externalUrl(game.youtube_url)
                        ? 'Ver tutorial del ganador'
                        : 'Buscar tutorial del ganador'
                }}
            </a>

            <a
                href="#session-games"
                class="inline-flex min-h-11 items-center justify-center rounded-xl px-3 py-2 text-center text-sm font-bold text-brand-ink underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                Ver todos los juegos
                <span class="ml-2" aria-hidden="true">↓</span>
            </a>
        </div>
    </div>
</template>
