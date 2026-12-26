<script setup lang="ts">
import {
    CalendarHeart,
    BuildingComplexPlus,
    NotebookPen,
    Trophy,
} from '@lucide/vue';
import { Link, usePage } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import PlayScoreValue from '@/components/PlayScoreValue.vue';
import PlayTeamResultBadge from '@/components/PlayTeamResultBadge.vue';
import PlayTeamScoreBadge from '@/components/PlayTeamScoreBadge.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { shortExpansionName } from '@/lib/expansion-name';
import { playerNameColor } from '@/lib/player-colors';
import type { GameHistory } from '@/types/games';

defineProps<{
    gameName: string;
    history: GameHistory;
}>();

const page = usePage();
const historyHeading = ref<HTMLHeadingElement | null>(null);

const gameHistoryPageUrl = (number: number) => {
    const [path, search] = page.url.split('?');
    const query = new URLSearchParams(search);
    if (number === 1) query.delete('plays_page');
    else query.set('plays_page', String(number));

    return query.size ? `${path}?${query}` : path;
};

const focusGameHistory = async () => {
    await nextTick();
    historyHeading.value?.scrollIntoView({ block: 'start' });
    historyHeading.value?.focus({ preventScroll: true });
};

const formatDate = (date: string | null): string => {
    if (!date) {
        return 'Sin partidas';
    }

    return new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${date}T12:00:00`));
};
</script>

<template>
    <section class="mt-6 sm:mt-12">
        <div class="mb-3 sm:mb-6">
            <p
                class="text-xs font-semibold text-violet-700 sm:text-base dark:text-violet-300"
            >
                MI HISTORIAL
            </p>

            <h2 class="mt-1 text-xl font-bold sm:text-2xl">
                <PlayingCardsFanIcon
                    class="mr-1 inline-block size-6 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                    aria-hidden="true"
                />
                Partidas jugadas
            </h2>
        </div>

        <!-- SIN PARTIDAS -->

        <div
            v-if="history.total_plays === 0"
            class="premium-panel rounded-2xl border-dashed p-4 text-center sm:p-8"
        >
            <p class="text-lg font-semibold">
                Todavía no has registrado ninguna partida.
            </p>
        </div>

        <template v-else>
            <!-- RESUMEN -->

            <!-- Las dos cifras en una sola tarjeta. -->
            <dl
                class="premium-panel grid grid-cols-2 divide-x divide-border rounded-2xl"
            >
                <div class="min-w-0 p-3 sm:p-6">
                    <dt
                        class="text-xs font-semibold text-zinc-500 sm:text-sm dark:text-zinc-400"
                    >
                        Partidas registradas
                    </dt>

                    <dd
                        class="premium-heading mt-1 text-3xl font-black sm:mt-3 sm:text-4xl"
                    >
                        {{ history.total_plays }}
                    </dd>
                </div>

                <div class="min-w-0 p-3 sm:p-6">
                    <dt
                        class="text-xs font-semibold text-zinc-500 sm:text-sm dark:text-zinc-400"
                    >
                        Última partida
                    </dt>

                    <dd
                        class="mt-1 text-base leading-snug font-bold sm:mt-3 sm:text-xl"
                    >
                        {{ formatDate(history.last_played_at) }}
                    </dd>
                </div>
            </dl>

            <!-- PARTIDAS -->

            <div class="mt-5 sm:mt-8">
                <h3
                    ref="historyHeading"
                    tabindex="-1"
                    class="scroll-mt-4 text-lg font-bold sm:text-xl"
                >
                    Historial de partidas
                </h3>

                <div class="mt-3 space-y-3 sm:mt-4 sm:space-y-4">
                    <article
                        v-for="play in history.plays"
                        :key="play.id"
                        class="premium-panel rounded-2xl p-4 sm:p-6"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-3"
                        >
                            <div>
                                <h4 class="text-lg font-bold">
                                    <CalendarHeart
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-lime-700 dark:text-highlight-ink"
                                        :stroke-width="2.2"
                                        aria-hidden="true"
                                    />
                                    {{ formatDate(play.played_at) }}
                                </h4>

                                <div class="mt-3 flex flex-wrap gap-2">
                                    <span
                                        v-if="play.expansion"
                                        class="rounded-full bg-brand/10 px-3 py-1 text-sm font-bold text-brand-ink dark:bg-highlight/10 dark:text-highlight-ink"
                                    >
                                        <BuildingComplexPlus
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                            :stroke-width="2"
                                            aria-hidden="true"
                                        />
                                        {{
                                            shortExpansionName(
                                                gameName,
                                                play.expansion.name,
                                            )
                                        }}
                                    </span>

                                    <span
                                        v-else
                                        class="rounded-full bg-zinc-100 px-3 py-1 text-sm text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400"
                                    >
                                        Sin expansión
                                    </span>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <span
                                    class="rounded-full bg-zinc-100 px-3 py-1 text-xs font-bold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                                >
                                    {{ play.players.length }}
                                    {{
                                        play.players.length === 1
                                            ? 'jugador'
                                            : 'jugadores'
                                    }}
                                </span>

                                <Link
                                    :href="`/plays/${play.id}/edit?back=${encodeURIComponent(page.url)}`"
                                    class="rounded-lg border border-zinc-300 px-3 py-1.5 text-xs font-bold transition hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-900"
                                >
                                    <span
                                        class="inline-flex items-center justify-center gap-1.5"
                                        ><PencilSparklesIcon
                                            class="h-4 w-4 shrink-0 text-violet-500 dark:text-highlight-ink"
                                        />Editar</span
                                    >
                                </Link>
                            </div>
                        </div>

                        <!-- PARTICIPANTES -->

                        <div class="mt-5">
                            <p
                                class="text-sm font-semibold text-zinc-500 dark:text-zinc-400"
                            >
                                Participantes
                            </p>

                            <div class="mt-3 flex flex-wrap gap-2">
                                <span
                                    v-for="player in play.players"
                                    :key="player.id"
                                    class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-sm font-medium dark:border-zinc-700"
                                    :class="playerNameColor(player.name)"
                                >
                                    <MeepleIcon class="h-4 w-4 shrink-0" />
                                    {{ player.name }}
                                    <Trophy
                                        v-if="player.is_winner"
                                        class="ml-1 h-4 w-4 shrink-0 text-amber-500"
                                        role="img"
                                        aria-label="Ganador de la partida"
                                    />
                                    <PlayScoreValue
                                        v-if="player.score != null"
                                        :value="player.score"
                                    />
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="play.team_result || play.team_score != null"
                            class="mt-3 flex flex-wrap gap-1.5"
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

                        <!-- NOTAS -->

                        <div
                            v-if="play.notes"
                            class="mt-5 rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900"
                        >
                            <p
                                class="inline-flex items-center gap-2 text-sm font-bold"
                            >
                                <NotebookPen
                                    class="h-4 w-4 shrink-0 text-brand-ink dark:text-highlight-ink"
                                    aria-hidden="true"
                                />
                                Notas
                            </p>

                            <p
                                class="mt-2 text-sm leading-6 wrap-anywhere whitespace-pre-line text-zinc-600 dark:text-zinc-300"
                            >
                                {{ play.notes }}
                            </p>
                        </div>
                    </article>
                </div>
                <nav
                    v-if="history.last_page > 1"
                    aria-label="Páginas del historial"
                    class="mt-4 flex flex-wrap items-center gap-3"
                >
                    <Link
                        v-if="history.current_page > 1"
                        :href="gameHistoryPageUrl(history.current_page - 1)"
                        :only="['history']"
                        preserve-scroll
                        preserve-state
                        :on-success="focusGameHistory"
                        class="inline-flex min-h-11 items-center rounded-xl border px-4 font-semibold text-brand-ink hover:underline dark:border-zinc-700 dark:text-highlight-ink"
                        >Anterior</Link
                    >
                    <span class="text-sm text-zinc-600 dark:text-zinc-300">
                        Página {{ history.current_page }} de
                        {{ history.last_page }}
                    </span>
                    <Link
                        v-if="history.current_page < history.last_page"
                        :href="gameHistoryPageUrl(history.current_page + 1)"
                        :only="['history']"
                        preserve-scroll
                        preserve-state
                        :on-success="focusGameHistory"
                        class="inline-flex min-h-11 items-center rounded-xl border px-4 font-semibold text-brand-ink hover:underline dark:border-zinc-700 dark:text-highlight-ink"
                        >Siguiente</Link
                    >
                </nav>
            </div>
        </template>
    </section>
</template>
