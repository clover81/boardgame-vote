<script setup lang="ts">
import PhotoHero from '@/components/PhotoHero.vue';
import { BarChart3 } from '@lucide/vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    LibraryBig,
    Dices,
    CircleCheck,
    ChevronRight,
    Clock,
    UsersRound,
} from '@lucide/vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { rankSortedItems } from '@/lib/group-ranking';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';

interface GameSummary {
    id: number;
    name: string;
    image_url: string | null;
    times_played: number;
    last_played_at: string | null;
}

interface UnpickedGame extends GameSummary {
    last_poll_id: number;
    poll_count: number;
}

interface Summary {
    total_plays: number;
    games_count: number;
    games_with_plays: number;
    games_without_plays: number;
}

const props = defineProps<{
    summary: Summary;
    mostPlayed: GameSummary[];
    unpickedGames: UnpickedGame[];
}>();

const page = usePage();
const positionContext = `statistics:${page.props.auth.user?.id}`;
const cardReturnKey = `statistics-card-return:${page.props.auth.user?.id}`;
const rememberLink = (event: MouseEvent, linkId: string) =>
    rememberListCard(cardReturnKey, positionContext, event, linkId);
const restoreLink = () =>
    restoreListCard(cardReturnKey, positionContext, 'statistics-link-');

const rankedGames = computed(() =>
    rankSortedItems(props.mostPlayed, (game) => game.times_played),
);

const maxPlayedCount = computed(() =>
    Math.max(1, ...props.mostPlayed.map((game) => game.times_played)),
);

const playedBarWidth = (count: number): string =>
    `${Math.min(100, Math.max(0, (count / maxPlayedCount.value) * 100))}%`;

const brokenCoverIds = ref<number[]>([]);
const markCoverBroken = (id: number) => {
    if (!brokenCoverIds.value.includes(id)) brokenCoverIds.value.push(id);
};

const lastPlayedDate = new Intl.DateTimeFormat('es-ES', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

const formatDate = (date: string | null): string =>
    date
        ? lastPlayedDate.format(new Date(`${date.slice(0, 10)}T12:00:00`))
        : 'Sin fecha';

const counters = [
    {
        key: 'games_count',
        label: 'Juegos en tu colección',
        icon: LibraryBig,
        href: '/games',
    },
    {
        key: 'total_plays',
        label: 'Partidas registradas',
        icon: Dices,
        href: '/plays',
    },
    {
        key: 'games_with_plays',
        label: 'Juegos con partidas',
        icon: CircleCheck,
        href: '/games?played=yes',
    },
    {
        key: 'games_without_plays',
        label: 'Juegos sin partidas',
        icon: Clock,
        href: '/games?played=no',
    },
] as const;
</script>

<template>
    <Head title="Estadísticas" />
    <AppLayout>
        <div
            class="clover-premium statistics-premium mx-auto w-full max-w-7xl px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
        >
            <PhotoHero
                title="Estadísticas"
                subtitle="Qué jugáis, cuánto y quién gana."
                kicker="Grupo · Clover"
                :icon="BarChart3"
            />

            <header
                class="mt-3 flex flex-wrap items-center justify-between gap-3"
            >
                <Link
                    v-if="page.props.can_access_group === true"
                    id="statistics-link-group"
                    href="/group/statistics"
                    @click="rememberLink($event, 'group')"
                    class="premium-outline inline-flex min-h-11 items-center gap-2 rounded-xl px-3 py-2 text-sm font-bold"
                >
                    <UsersRound class="size-4 shrink-0" aria-hidden="true" />
                    <span
                        ><span class="max-sm:hidden">Estadísticas del </span
                        ><span class="sm:hidden">Del </span>grupo</span
                    >
                </Link>
            </header>

            <section
                aria-label="Resumen"
                class="mt-5 grid grid-cols-2 gap-2.5 sm:mt-7 sm:gap-3 lg:grid-cols-4"
            >
                <Link
                    v-for="counter in counters"
                    :key="counter.key"
                    :id="`statistics-link-counter-${counter.key}`"
                    :href="counter.href"
                    @click="rememberLink($event, `counter-${counter.key}`)"
                    class="premium-card statistics-premium-counter min-w-0 rounded-2xl p-3 transition-[border-color,box-shadow] sm:p-5"
                >
                    <div class="flex items-center justify-between gap-2">
                        <p
                            class="premium-heading statistics-counter-value text-2xl font-black tabular-nums sm:text-3xl"
                        >
                            {{ props.summary[counter.key] }}
                        </p>
                        <component
                            :is="counter.icon"
                            class="statistics-counter-icon size-5 shrink-0 sm:size-6"
                            aria-hidden="true"
                        />
                    </div>
                    <!-- Se tocan: la flecha lo dice, como en el resto de listas. -->
                    <p
                        class="statistics-counter-label premium-metadata mt-1 flex items-end justify-between gap-1 text-xs leading-snug font-semibold sm:mt-2 sm:text-sm"
                    >
                        <span>{{ counter.label }}</span>
                        <ChevronRight
                            class="size-4 shrink-0 opacity-70"
                            aria-hidden="true"
                        />
                    </p>
                </Link>
            </section>

            <div class="mt-5 grid gap-4 sm:mt-8 sm:gap-6 lg:grid-cols-2">
                <section class="premium-panel min-w-0 rounded-2xl p-4 sm:p-6">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 class="text-xl font-black">Los más jugados</h2>
                        <Link
                            id="statistics-link-history"
                            href="/plays"
                            @click="rememberLink($event, 'history')"
                            class="-my-2 inline-flex min-h-11 shrink-0 items-center text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                            >Historial</Link
                        >
                    </div>
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        Tus 10 juegos con más partidas registradas.
                    </p>
                    <ol v-if="mostPlayed.length" class="mt-5 space-y-2">
                        <li
                            v-for="game in rankedGames"
                            :key="game.id"
                            class="statistics-premium-row flex items-center gap-2.5 rounded-xl p-2.5 sm:gap-3"
                        >
                            <span
                                class="premium-pill flex size-7 shrink-0 items-center justify-center rounded-lg text-sm font-black tabular-nums"
                                >{{ game.position }}</span
                            >
                            <div
                                class="flex h-12 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 sm:h-14 sm:w-12 dark:bg-zinc-800"
                            >
                                <img
                                    v-if="
                                        game.image_url &&
                                        !brokenCoverIds.includes(game.id)
                                    "
                                    :src="game.image_url"
                                    :alt="`Portada de ${game.name}`"
                                    loading="lazy"
                                    class="h-full w-full object-contain"
                                    @error="markCoverBroken(game.id)"
                                />
                                <span v-else aria-hidden="true">🎲</span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <Link
                                    :id="`statistics-link-played-${game.id}`"
                                    :href="`/games/${game.id}?from=statistics`"
                                    @click="
                                        rememberLink(
                                            $event,
                                            `played-${game.id}`,
                                        )
                                    "
                                    class="line-clamp-2 rounded-sm leading-snug font-bold wrap-anywhere text-zinc-900 hover:text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 dark:hover:text-highlight-ink dark:focus-visible:outline-highlight"
                                    >{{ game.name }}</Link
                                >
                                <p
                                    class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400"
                                >
                                    <span class="sm:hidden"
                                        >{{ game.times_played }}
                                        {{
                                            game.times_played === 1
                                                ? 'partida'
                                                : 'partidas'
                                        }}
                                        ·
                                    </span>
                                    Última:
                                    {{ formatDate(game.last_played_at) }}
                                </p>
                                <div
                                    class="statistics-premium-track mt-2 h-1.5 overflow-hidden rounded-full"
                                    aria-hidden="true"
                                >
                                    <div
                                        class="statistics-premium-bar h-full rounded-full"
                                        :style="{
                                            width: playedBarWidth(
                                                game.times_played,
                                            ),
                                        }"
                                    />
                                </div>
                            </div>
                            <div class="hidden shrink-0 text-right sm:block">
                                <p
                                    class="premium-heading text-xl font-black tabular-nums"
                                >
                                    {{ game.times_played }}
                                </p>
                                <p class="premium-metadata text-xs">
                                    {{
                                        game.times_played === 1
                                            ? 'partida'
                                            : 'partidas'
                                    }}
                                </p>
                            </div>
                        </li>
                    </ol>
                    <p
                        v-else
                        class="mt-5 rounded-xl bg-zinc-50 p-4 text-sm text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400"
                    >
                        Todavía no has registrado partidas de los juegos de tu
                        colección.
                    </p>
                </section>

                <section class="premium-panel min-w-0 rounded-2xl p-4 sm:p-6">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 class="text-xl font-black">Para repescar</h2>
                        <Link
                            id="statistics-link-new-poll"
                            href="/polls/create?back=%2Fstatistics"
                            @click="rememberLink($event, 'new-poll')"
                            aria-label="Nueva votación"
                            class="-my-2 inline-flex min-h-11 shrink-0 items-center text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                            ><span class="min-[25rem]:hidden">Votar</span
                            ><span class="max-[25rem]:hidden"
                                >Nueva votación</span
                            ></Link
                        >
                    </div>
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">
                        Candidatos de votaciones resueltas que nunca han ganado
                        y siguen sin partidas registradas.
                    </p>
                    <ul v-if="unpickedGames.length" class="mt-5 space-y-2">
                        <li
                            v-for="game in unpickedGames"
                            :key="game.id"
                            class="statistics-premium-row flex items-center gap-2.5 rounded-xl p-2.5 sm:gap-3"
                        >
                            <div
                                class="flex h-12 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-800"
                            >
                                <img
                                    v-if="
                                        game.image_url &&
                                        !brokenCoverIds.includes(game.id)
                                    "
                                    :src="game.image_url"
                                    :alt="`Portada de ${game.name}`"
                                    loading="lazy"
                                    class="h-full w-full object-contain"
                                    @error="markCoverBroken(game.id)"
                                />
                                <span v-else aria-hidden="true">🎲</span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <Link
                                    :id="`statistics-link-candidate-${game.id}`"
                                    :href="`/games/${game.id}?from=statistics`"
                                    @click="
                                        rememberLink(
                                            $event,
                                            `candidate-${game.id}`,
                                        )
                                    "
                                    class="line-clamp-2 rounded-sm leading-snug font-bold wrap-anywhere text-zinc-900 hover:text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 dark:hover:text-highlight-ink dark:focus-visible:outline-highlight"
                                    >{{ game.name }}</Link
                                >
                                <p
                                    class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-400"
                                >
                                    {{ game.poll_count }}
                                    {{
                                        game.poll_count === 1 ? 'vez' : 'veces'
                                    }}
                                    como candidato
                                    <span aria-hidden="true"> · </span>
                                    <Link
                                        :id="`statistics-link-poll-${game.id}`"
                                        :href="`/polls/${game.last_poll_id}?back=%2Fstatistics`"
                                        @click="
                                            rememberLink(
                                                $event,
                                                `poll-${game.id}`,
                                            )
                                        "
                                        class="font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
                                        :aria-label="`Ver última votación de ${game.name}`"
                                        >Ver votación</Link
                                    >
                                </p>
                                <Link
                                    :id="`statistics-link-propose-${game.id}`"
                                    :href="`/polls/create?game_id=${game.id}&back=%2Fstatistics`"
                                    @click="
                                        rememberLink(
                                            $event,
                                            `propose-${game.id}`,
                                        )
                                    "
                                    :aria-label="`Volver a proponer ${game.name}`"
                                    class="inline-flex min-h-11 items-center text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                                >
                                    Volver a proponer
                                </Link>
                            </div>
                        </li>
                    </ul>
                    <p
                        v-else
                        class="mt-5 rounded-xl bg-zinc-50 p-4 text-sm text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400"
                    >
                        Todavía no hay juegos pendientes de volver a proponer.
                    </p>
                </section>
            </div>
        </div>
        <ScrollToTopProgress
            :position-context="positionContext"
            @position-restored="restoreLink"
            compact-on-mobile
        />
    </AppLayout>
</template>
