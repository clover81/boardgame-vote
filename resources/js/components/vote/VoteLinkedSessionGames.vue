<script setup lang="ts">
import { slotName } from '@/lib/session-slots';
import {
    HourglassCog,
    Link as ChainIcon,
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
import type { VoteLinkedSession } from '@/types/vote';

defineProps<{
    session: VoteLinkedSession;
    brokenCoverIds: number[];
}>();

const emit = defineEmits<{
    coverError: [candidateId: number];
}>();
</script>

<template>
    <div class="mt-9 border-t border-zinc-200 pt-7">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <p class="text-xs font-bold tracking-wide text-brand-ink uppercase">
                {{ slotName(session.session_position) }}
            </p>
            <span class="text-xs font-semibold text-zinc-600">
                {{
                    session.status === 'open'
                        ? 'Votación abierta'
                        : 'Votación cerrada'
                }}
            </span>
        </div>
        <h3
            id="linked-session-games"
            tabindex="-1"
            class="mt-1 scroll-mt-6 text-xl font-black wrap-anywhere"
        >
            {{ session.name }}
        </h3>
        <p class="mt-2 mb-4 text-sm text-zinc-600">
            Juegos y tutoriales de la otra votación de esta sesión. Puedes
            consultarlos sin modificar ningún voto.
        </p>

        <p
            v-if="session.is_tied"
            class="mb-4 rounded-xl bg-orange-100 px-3 py-2 text-sm font-semibold text-orange-900"
        >
            Empate en primera posición. Aún no hay ganador.
        </p>

        <div class="grid gap-3 sm:grid-cols-2">
            <article
                v-for="candidate in session.candidates"
                :key="candidate.id"
                class="flex min-w-0 flex-col rounded-2xl border bg-white p-3 shadow-sm"
                :class="
                    candidate.is_winner
                        ? 'border-[#9BCB00] ring-1 ring-highlight'
                        : 'border-zinc-200'
                "
            >
                <div class="flex min-w-0 items-start gap-3">
                    <div
                        class="flex h-24 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100"
                    >
                        <img
                            v-if="
                                candidate.game.image_url &&
                                !brokenCoverIds.includes(candidate.id)
                            "
                            :src="candidate.game.image_url"
                            :alt="`Portada de ${candidate.game.name}`"
                            loading="lazy"
                            class="h-full w-full object-contain"
                            @error="emit('coverError', candidate.id)"
                        />
                        <PlayingCardsFanIcon
                            v-else
                            class="size-6 text-violet-700"
                            aria-label="Juego sin portada"
                        />
                    </div>

                    <div class="min-w-0 flex-1">
                        <p
                            v-if="candidate.is_winner"
                            class="mb-2 inline-flex max-w-full items-center gap-1.5 rounded-full bg-highlight px-2.5 py-1 text-xs font-black text-zinc-950"
                        >
                            <Trophy
                                class="size-4 shrink-0 text-brand-ink"
                                :stroke-width="2.2"
                                aria-hidden="true"
                            />
                            Ganador
                        </p>
                        <h4 class="leading-snug font-black break-words">
                            {{ candidate.game.name }}
                        </h4>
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
                            v-if="candidate.expansion_name"
                            class="mt-1 text-xs font-semibold text-brand-ink"
                        >
                            Con expansión:
                            {{ candidate.expansion_name }}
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
                    class="mt-3 line-clamp-3 text-sm text-zinc-600"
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
                        <YoutubeLogoIcon
                            class="size-5 shrink-0"
                            aria-hidden="true"
                        />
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
        </div>
    </div>
</template>
