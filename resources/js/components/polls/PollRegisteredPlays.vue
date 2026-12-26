<script setup lang="ts">
import {
    BuildingComplexPlus,
    CalendarHeart,
    Trophy,
    UsersRound,
} from '@lucide/vue';
import { Link } from '@inertiajs/vue3';

import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import PlayScoreValue from '@/components/PlayScoreValue.vue';
import PlayTeamResultBadge from '@/components/PlayTeamResultBadge.vue';
import PlayTeamScoreBadge from '@/components/PlayTeamScoreBadge.vue';
import type { PollRegisteredPlay } from '@/types/poll';

const props = defineProps<{
    plays: PollRegisteredPlay[];
    /** Dirección de esta votación, para volver desde la ficha del juego. */
    returnUrl: string;
    /** Se llegó desde la sesión: al editar se vuelve a ella. */
    fromMeetup: boolean;
    /** Lista a la que vuelve la edición cuando no se viene de la sesión. */
    editBack: string;
}>();

const editUrl = (playId: number): string =>
    props.fromMeetup
        ? `/plays/${playId}/edit?from=meetup`
        : `/plays/${playId}/edit?from=poll&back=${encodeURIComponent(props.editBack)}`;

const formatPlayedDate = (date: string): string => {
    return new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${date}T12:00:00`));
};
</script>

<template>
    <div class="premium-panel mt-6 rounded-2xl p-4 sm:p-5">
        <p class="text-sm font-bold tracking-wide text-brand-ink uppercase">
            <PlayingCardsFanIcon
                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                aria-hidden="true"
            />
            {{
                plays.length === 1
                    ? 'Partida registrada'
                    : 'Partidas registradas'
            }}
        </p>

        <div class="mt-4 space-y-3">
            <div
                v-for="play in plays"
                :key="play.id"
                class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-900"
            >
                <Link
                    :href="`/games/${play.game.id}?poll_return=${encodeURIComponent(returnUrl)}`"
                    class="font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    {{ play.game.name }} →
                </Link>

                <p
                    v-if="play.expansion"
                    class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                >
                    <BuildingComplexPlus
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                        :stroke-width="2"
                        aria-hidden="true"
                    />
                    {{ play.expansion.name }}
                </p>

                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    <CalendarHeart
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-lime-700 dark:text-highlight-ink"
                        :stroke-width="2.2"
                        aria-hidden="true"
                    />
                    {{ formatPlayedDate(play.played_at) }}
                </p>

                <p
                    v-if="play.players.length"
                    class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                >
                    <UsersRound
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                        :stroke-width="2.2"
                        role="img"
                        aria-label="Jugadores"
                    />
                    {{ play.players.map((player) => player.name).join(', ') }}
                </p>

                <div
                    v-if="play.team_result || play.team_score != null"
                    class="mt-2 flex flex-wrap gap-1.5"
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
                <p
                    v-else-if="play.players.some((player) => player.is_winner)"
                    class="mt-2 flex flex-wrap items-center gap-1.5 text-sm font-semibold text-amber-700 dark:text-amber-300"
                >
                    <Trophy class="h-4 w-4 shrink-0" aria-hidden="true" />
                    {{
                        play.players.filter((player) => player.is_winner)
                            .length > 1
                            ? 'Ganaron:'
                            : 'Ganó:'
                    }}
                    {{
                        play.players
                            .filter((player) => player.is_winner)
                            .map((player) => player.name)
                            .join(', ')
                    }}
                </p>

                <p
                    v-if="play.players.some((player) => player.score != null)"
                    class="mt-1 text-sm text-zinc-600 dark:text-zinc-300"
                    data-play-scores-summary
                >
                    <span class="font-semibold">Puntos:</span>
                    <template
                        v-for="(player, index) in play.players.filter(
                            (item) => item.score != null,
                        )"
                        :key="player.id"
                        >{{ index ? ' · ' : ' ' }}{{ player.name
                        }}<PlayScoreValue :value="player.score!"
                    /></template>
                </p>

                <Link
                    :href="editUrl(play.id)"
                    class="mt-3 inline-block text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    <span
                        class="inline-flex items-center justify-center gap-1.5"
                        ><PencilSparklesIcon
                            class="h-4 w-4 shrink-0 text-violet-500 dark:text-highlight-ink"
                        />Editar registro</span
                    >
                </Link>
            </div>
        </div>
    </div>
</template>
