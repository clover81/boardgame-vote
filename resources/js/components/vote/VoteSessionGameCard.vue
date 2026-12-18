<script setup lang="ts">
import {
    CircleStar,
    HourglassCog,
    Link as ChainIcon,
    SquareStar,
    Trophy,
    UsersRound,
} from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import {
    externalUrl,
    formatPlayerRange,
    formatPlaytime,
    tutorialUrl,
} from '@/lib/vote-format';
import type { VoteCandidate } from '@/types/vote';

defineProps<{
    candidate: VoteCandidate;
    winner: boolean;
    topTie: boolean;
    myChoice: string | null;
    coverBroken: boolean;
}>();

const emit = defineEmits<{
    coverError: [];
}>();
</script>

<template>
    <article
        class="flex min-w-0 flex-col rounded-2xl border-2 bg-white p-4 shadow-sm"
        :class="
            winner
                ? 'border-[#9BCB00] ring-1 ring-highlight'
                : 'border-zinc-200'
        "
    >
        <div class="flex min-w-0 items-start gap-3">
            <div
                class="flex h-28 w-20 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 p-1"
            >
                <img
                    v-if="candidate.game.image_url && !coverBroken"
                    :src="candidate.game.image_url"
                    :alt="`Portada de ${candidate.game.name}`"
                    loading="lazy"
                    class="h-full w-full object-contain"
                    @error="emit('coverError')"
                />
                <PlayingCardsFanIcon
                    v-else
                    class="size-7 text-violet-700"
                    aria-label="Juego sin portada"
                />
            </div>

            <div class="min-w-0 flex-1">
                <p
                    v-if="winner"
                    class="mb-2 inline-flex max-w-full items-center gap-1.5 rounded-full bg-highlight px-2.5 py-1 text-xs font-black text-zinc-950"
                >
                    <Trophy
                        class="size-4 shrink-0 text-brand-ink"
                        :stroke-width="2.2"
                        aria-hidden="true"
                    />
                    Juego ganador
                </p>
                <p
                    v-else-if="topTie"
                    class="mb-1 text-xs font-bold text-orange-800"
                >
                    <CircleStar
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em]"
                        :stroke-width="2.2"
                        aria-hidden="true"
                    />
                    Empate en primera posición
                </p>

                <p
                    v-if="myChoice"
                    class="mb-1 text-xs font-bold text-brand-ink"
                >
                    <SquareStar
                        class="mr-1 inline-block size-4 align-[-0.15em]"
                        :stroke-width="2"
                        aria-hidden="true"
                    />
                    {{ myChoice }}
                </p>

                <h3 class="leading-snug font-black break-words text-zinc-900">
                    {{ candidate.game.name }}
                </h3>

                <div
                    class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-zinc-600"
                >
                    <span class="inline-flex items-center gap-1">
                        <UsersRound
                            class="size-3.5 text-brand-ink"
                            aria-hidden="true"
                        />
                        {{ formatPlayerRange(candidate.game) }}
                    </span>
                    <span
                        v-if="
                            candidate.game.min_playtime ||
                            candidate.game.max_playtime
                        "
                        class="inline-flex items-center gap-1"
                    >
                        <HourglassCog
                            class="size-3.5 text-blue-700"
                            aria-hidden="true"
                        />
                        {{ formatPlaytime(candidate.game) }}
                    </span>
                </div>

                <p
                    v-if="candidate.expansion"
                    class="mt-1 text-xs font-semibold text-brand-ink"
                >
                    Con expansión:
                    {{ candidate.expansion.name }}
                </p>

                <p
                    v-if="candidate.note"
                    class="mt-2 text-xs break-words whitespace-pre-line text-zinc-600"
                >
                    {{ candidate.note }}
                </p>
            </div>
        </div>

        <p
            v-if="candidate.game.short_description"
            class="mt-3 line-clamp-3 text-sm leading-relaxed text-zinc-600"
        >
            {{ candidate.game.short_description }}
        </p>

        <div class="mt-auto flex flex-wrap items-stretch gap-2 pt-4">
            <a
                :href="tutorialUrl(candidate.game)"
                :aria-label="`${externalUrl(candidate.game.youtube_url) ? 'Ver tutorial' : 'Buscar tutorial'} de ${candidate.game.name}`"
                target="_blank"
                rel="noopener noreferrer"
                class="vote-premium-primary inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-brand px-3 py-2.5 text-center text-sm font-bold text-white hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                <YoutubeLogoIcon class="size-5 shrink-0" aria-hidden="true" />
                {{
                    externalUrl(candidate.game.youtube_url)
                        ? 'Ver tutorial'
                        : 'Buscar tutorial'
                }}
            </a>

            <a
                v-if="externalUrl(candidate.game.bgg_url)"
                :href="externalUrl(candidate.game.bgg_url)"
                :aria-label="`Ver BGG de ${candidate.game.name}`"
                target="_blank"
                rel="noopener noreferrer"
                class="vote-premium-outline inline-flex min-h-11 items-center justify-center gap-1 rounded-xl border border-zinc-300 px-3 text-sm font-bold text-brand-ink hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                BGG
                <ChainIcon class="size-4 shrink-0" aria-hidden="true" />
            </a>
        </div>
    </article>
</template>
