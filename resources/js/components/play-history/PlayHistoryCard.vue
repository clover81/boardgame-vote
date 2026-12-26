<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BuildingComplexPlus,
    CalendarHeart,
    NotebookPen,
    Trash2,
    Trophy,
} from '@lucide/vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import PlayScoreValue from '@/components/PlayScoreValue.vue';
import PlayTeamResultBadge from '@/components/PlayTeamResultBadge.vue';
import PlayTeamScoreBadge from '@/components/PlayTeamScoreBadge.vue';
import { shortExpansionName } from '@/lib/expansion-name';
import { formatPlayDate } from '@/lib/play-history';
import { playerNameColor } from '@/lib/player-colors';
import type { PlayHistoryPlay } from '@/types/play-history';

defineProps<{
    play: PlayHistoryPlay;
    coverBroken: boolean;
}>();

const emit = defineEmits<{
    coverError: [];
    open: [event: MouseEvent];
    delete: [event: MouseEvent];
}>();
</script>

<template>
    <article class="premium-card overflow-hidden rounded-2xl">
        <!-- La portada y los datos principales comparten una sola fila. -->
        <div
            class="grid grid-cols-[6rem_minmax(0,1fr)] items-start gap-x-3 gap-y-2 p-3 @min-[38rem]/history:grid-cols-[9rem_minmax(0,1fr)] @min-[38rem]/history:gap-x-5 @min-[38rem]/history:p-4"
        >
            <div
                class="premium-cover flex w-24 shrink-0 items-center justify-center rounded-xl p-2 @min-[38rem]/history:row-span-2 @min-[38rem]/history:w-36 @min-[38rem]/history:p-3"
            >
                <img
                    v-if="play.game.image_url && !coverBroken"
                    :src="play.game.image_url"
                    :alt="`Portada de ${play.game.name}`"
                    loading="lazy"
                    class="max-h-36 w-full object-contain @min-[38rem]/history:max-h-44"
                    @error="emit('coverError')"
                />
                <div
                    v-else
                    class="flex min-h-20 items-center justify-center text-center text-xs text-zinc-500 @min-[38rem]/history:min-h-28 dark:text-zinc-400"
                >
                    <PlayingCardsFanIcon
                        class="inline-block size-5 shrink-0 align-[-0.14em] text-violet-600 @min-[38rem]/history:mr-1 @min-[38rem]/history:size-4 dark:text-violet-300"
                        aria-hidden="true"
                    />
                    <span class="sr-only @min-[38rem]/history:not-sr-only"
                        >Sin portada</span
                    >
                </div>
            </div>

            <div class="min-w-0 flex-1">
                <Link
                    :id="`play-card-link-${play.id}`"
                    :href="`/games/${play.game.id}?from=history`"
                    @click="emit('open', $event)"
                    class="premium-card-title block text-lg leading-snug font-bold wrap-anywhere transition sm:text-xl"
                >
                    {{ play.game.name }}
                </Link>
                <p class="premium-metadata mt-1 text-sm font-semibold">
                    <CalendarHeart
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-lime-700 dark:text-highlight-ink"
                        :stroke-width="2.2"
                        aria-hidden="true"
                    />
                    {{ formatPlayDate(play.played_at) }}
                </p>

                <Link
                    v-if="play.poll"
                    :href="`/polls/${play.poll.id}?from=history`"
                    @click="emit('open', $event)"
                    class="mt-2 inline-block max-w-full text-sm font-semibold break-words text-violet-700 hover:underline dark:text-violet-300"
                >
                    Votación: {{ play.poll.name }}
                </Link>

                <p
                    v-if="play.expansion"
                    class="mt-2 text-sm font-semibold break-words text-violet-700 dark:text-violet-300"
                >
                    <BuildingComplexPlus
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                        :stroke-width="2"
                        aria-hidden="true"
                    />
                    {{
                        shortExpansionName(play.game.name, play.expansion.name)
                    }}
                </p>
            </div>

            <div
                class="col-span-2 min-w-0 @min-[38rem]/history:col-span-1 @min-[38rem]/history:col-start-2"
            >
                <p
                    class="text-xs font-bold tracking-wide text-zinc-500 uppercase dark:text-zinc-400"
                >
                    Participantes ({{ play.players.length }})
                </p>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <span
                        v-for="player in play.players"
                        :key="player.id"
                        class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-semibold text-zinc-700 sm:text-sm dark:bg-zinc-800 dark:text-zinc-200"
                    >
                        <span
                            :class="[
                                'inline-flex items-center gap-1.5',
                                playerNameColor(player.name),
                            ]"
                            ><MeepleIcon class="h-3.5 w-3.5 shrink-0" />{{
                                player.name
                            }}</span
                        >
                        <span
                            v-if="player.is_winner"
                            class="ml-1 inline-flex items-center text-amber-600 dark:text-amber-400"
                            title="Ganador de la partida"
                        >
                            <Trophy class="h-4 w-4" aria-hidden="true" />
                            <span class="sr-only">Ganador de la partida</span>
                        </span>
                        <PlayScoreValue
                            v-if="player.score != null"
                            :value="player.score"
                        />
                    </span>
                    <span
                        v-if="play.players.length === 0"
                        class="text-xs text-zinc-500 dark:text-zinc-400"
                    >
                        Sin participantes registrados
                    </span>
                </div>
            </div>
        </div>

        <div
            v-if="play.team_result || play.team_score != null"
            class="mx-3 mb-3 flex flex-wrap gap-1.5 sm:mx-4"
        >
            <PlayTeamResultBadge
                v-if="play.team_result"
                :result="play.team_result"
            />
            <PlayTeamScoreBadge
                v-if="play.team_score != null"
                :value="play.team_score"
            />
        </div>

        <!-- Las notas siguen disponibles sin alargar todas las tarjetas. -->
        <details
            v-if="play.notes"
            class="premium-divider mx-3 border-t sm:mx-4"
        >
            <summary
                class="cursor-pointer py-3 text-sm font-semibold text-zinc-600 hover:text-brand-ink dark:text-zinc-300 dark:hover:text-highlight-ink"
            >
                <NotebookPen
                    class="mr-1 inline-block size-4 align-[-0.14em] text-brand-ink dark:text-highlight-ink"
                    aria-hidden="true"
                />
                Ver notas de la partida
            </summary>
            <p
                class="pb-3 text-sm leading-relaxed break-words whitespace-pre-line text-zinc-700 dark:text-zinc-300"
            >
                {{ play.notes }}
            </p>
        </details>

        <div
            class="premium-divider mx-3 flex flex-wrap items-center gap-x-4 gap-y-2 border-t py-3 text-sm sm:mx-4"
        >
            <Link
                :href="`/games/${play.game.id}?from=history`"
                @click="emit('open', $event)"
                class="-my-2 inline-flex min-h-11 items-center font-bold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                Ver ficha →
            </Link>
            <Link
                :href="`/plays/${play.id}/edit`"
                @click="emit('open', $event)"
                class="-my-2 inline-flex min-h-11 items-center font-semibold text-zinc-600 hover:underline dark:text-zinc-300"
            >
                <span class="inline-flex items-center justify-center gap-1.5"
                    ><PencilSparklesIcon
                        class="h-4 w-4 shrink-0 text-violet-500 dark:text-highlight-ink"
                    />Editar</span
                >
            </Link>
            <button
                type="button"
                class="-my-2 ml-auto inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 font-semibold text-zinc-500 hover:bg-red-50 hover:text-red-700 dark:text-zinc-400 dark:hover:bg-red-950/40 dark:hover:text-red-300"
                :aria-label="`Eliminar partida de ${play.game.name} del ${formatPlayDate(play.played_at)}`"
                @click="emit('delete', $event)"
            >
                <Trash2 class="size-4 shrink-0" aria-hidden="true" />
                Eliminar
            </button>
        </div>
    </article>
</template>
