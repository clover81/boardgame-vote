<script setup lang="ts">
import { shortExpansionName } from '@/lib/expansion-name';
import { BuildingComplexPlus } from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerNameColor } from '@/lib/player-colors';
import { CalendarHeart, NotebookPen, Trophy } from '@lucide/vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    backLink,
    playerBackPath,
    playerPageWithFullOrigin,
    playerPageWithOrigin,
} from '@/lib/back-link';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';

import PlayerAccountPanel from '@/components/PlayerAccountPanel.vue';
import PlayerInterests from '@/components/players/PlayerInterests.vue';
import type { PlayerInterestsData } from '@/components/players/PlayerInterests.vue';
import PlayerSelfPanel from '@/components/PlayerSelfPanel.vue';
import type { PlayerSelf } from '@/components/PlayerSelfPanel.vue';
import PlayerAlertsPanel from '@/components/PlayerAlertsPanel.vue';
import type { PlayerAlerts } from '@/components/PlayerAlertsPanel.vue';
import type { AccountLink } from '@/components/PlayerAccountPanel.vue';
import PlayScoreValue from '@/components/PlayScoreValue.vue';
import PlayTeamResultBadge from '@/components/PlayTeamResultBadge.vue';
import PlayTeamScoreBadge from '@/components/PlayTeamScoreBadge.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import type { TeamResult } from '@/lib/play-results';

interface Player {
    id: number;
    name: string;
    color?: string | null;
    is_active: boolean;
}

interface Stats {
    total_plays: number;
    unique_games: number;
    wins: number;
    /** Partidas individuales con ganador registrado. */
    known_results: number;
    win_rate: number | null;
    team_wins: number;
    known_team_results: number;

    last_played_at: string | null;
}

interface TopGame {
    can_view: boolean;
    id: number;
    name: string;

    image_url: string | null;

    plays_count: number;

    last_played_at: string;
}

interface FrequentPlayer {
    can_view: boolean;
    id: number;
    name: string;

    plays_together: number;
}

interface PlayPlayer {
    id: number;
    name: string;
    is_winner: boolean;
    score?: number | null;
}

interface RecentPlay {
    id: number;

    played_at: string;
    team_result: TeamResult | null;
    team_score?: number | null;

    notes: string | null;

    game: {
        can_view: boolean;
        id: number;
        name: string;

        image_url: string | null;
    };

    expansion: {
        id: number;
        name: string;
    } | null;

    players: PlayPlayer[];
}

const props = defineProps<{
    player: Player;
    accountLink: AccountLink;
    alerts: PlayerAlerts;
    selfPlayer: PlayerSelf;

    stats: Stats;

    top_games: TopGame[];

    frequent_players: FrequentPlayer[];

    recent_plays: RecentPlay[];

    interests: PlayerInterestsData;
}>();

const hasPlays = computed(() => props.stats.total_plays > 0);

const page = usePage();
const playerCardReturnKey = `player-game-card-return:${page.props.auth.user?.id}`;

// «Volver» lleva a la ficha desde la que se abrió (otro jugador) o al
// listado; esta ficha, con su origen, es a la que vuelven las que se abren
// desde aquí y su edición.
const playerBack = computed(() =>
    backLink(playerBackPath(page.url, props.player.id)),
);
const thisPage = computed(() =>
    playerPageWithOrigin(page.url, props.player.id),
);
// La edición conserva todo el origen; al saltar a otro jugador se recorta.
const thisPageForEdit = computed(() =>
    playerPageWithFullOrigin(page.url, props.player.id),
);
const rememberPlayerGame = (event: MouseEvent, cardId: string) =>
    rememberListCard(
        playerCardReturnKey,
        String(props.player.id),
        event,
        cardId,
    );
const restorePlayerGame = () =>
    restoreListCard(
        playerCardReturnKey,
        String(props.player.id),
        'player-game-link-',
    );

const formatDate = (date: string | null): string => {
    if (!date) {
        return 'Sin partidas';
    }

    return new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(`${date}T12:00:00`));
};
</script>

<template>
    <Head :title="player.name" />

    <div
        class="clover-premium players-premium mx-auto w-full max-w-7xl px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
    >
        <!-- VOLVER -->

        <Link
            data-back-link
            :href="playerBack.href"
            class="-my-3 inline-block py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
        >
            ← {{ playerBack.label }}
        </Link>

        <!-- CABECERA PERSONALIZADA -->
        <header
            class="premium-panel player-premium-hero mt-5 rounded-2xl p-4 sm:p-6"
        >
            <div
                class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between"
            >
                <div class="flex min-w-0 items-center gap-4">
                    <div
                        class="player-premium-avatar flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl shadow-sm sm:h-20 sm:w-20"
                        aria-hidden="true"
                    >
                        <MeepleIcon
                            class="h-11 w-11 sm:h-14 sm:w-14"
                            :class="playerNameColor(player.name, player.color)"
                        />
                    </div>
                    <div class="min-w-0">
                        <h1
                            class="text-2xl font-bold break-words sm:text-3xl"
                            :class="playerNameColor(player.name, player.color)"
                        >
                            {{ player.name }}
                        </h1>
                        <span
                            class="mt-2 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold"
                            :class="
                                player.is_active
                                    ? 'bg-lime-200 text-lime-950 dark:bg-highlight dark:text-black'
                                    : 'bg-zinc-200 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300'
                            "
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full bg-current"
                                aria-hidden="true"
                            />
                            {{ player.is_active ? 'Activo' : 'Inactivo' }}
                        </span>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2 sm:items-center">
                    <Link
                        :href="`/players/${player.id}/edit?back=${encodeURIComponent(thisPageForEdit)}`"
                        class="premium-outline inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold"
                    >
                        <PencilSparklesIcon
                            class="h-4 w-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span
                            >Editar<span class="max-[25rem]:sr-only">
                                jugador</span
                            ></span
                        >
                    </Link>
                    <Link
                        :href="`/plays/create?player_id=${player.id}&back=%2Fplayers%2F${player.id}`"
                        class="premium-primary inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-sm font-bold whitespace-nowrap sm:flex-none sm:px-5"
                    >
                        <PlayingCardsFanIcon
                            class="h-4 w-4 shrink-0 text-white max-[22.5rem]:hidden"
                            aria-hidden="true"
                        />
                        Registrar partida
                    </Link>
                </div>
            </div>
        </header>

        <!-- SIN PARTIDAS: un solo aviso en vez de contadores a cero y tres
             tarjetas vacías. «Registrar partida» ya está en la cabecera. -->
        <section
            v-if="!hasPlays"
            class="premium-panel mt-5 flex items-start gap-3 rounded-2xl p-4 sm:p-6"
        >
            <PlayingCardsFanIcon
                class="premium-heading mt-0.5 size-6 shrink-0"
                aria-hidden="true"
            />
            <div class="min-w-0">
                <h2 class="premium-heading font-bold">
                    {{ player.name }} todavía no tiene partidas registradas
                </h2>
                <p class="premium-metadata mt-1 text-sm">
                    Cuando juegue, aquí verás sus juegos más jugados, con quién
                    suele jugar y sus últimas partidas.
                </p>
            </div>
        </section>

        <!-- ESTADÍSTICAS -->

        <section
            v-if="hasPlays"
            class="premium-panel mt-5 grid grid-cols-[repeat(auto-fit,minmax(max(5.5rem,calc(100%/3-1px)),1fr))] gap-y-3 divide-x divide-zinc-200 rounded-2xl py-4 text-center sm:grid-cols-3 sm:py-6 dark:divide-zinc-800"
            aria-label="Resumen del jugador"
        >
            <div class="min-w-0 px-2">
                <p
                    class="text-xs font-bold tracking-wide text-zinc-500 uppercase sm:text-sm dark:text-zinc-400"
                >
                    Partidas
                </p>
                <p
                    class="premium-heading mt-1 text-3xl font-black sm:mt-2 sm:text-4xl"
                >
                    {{ stats.total_plays }}
                </p>
            </div>
            <div class="min-w-0 px-2">
                <p
                    class="text-xs font-bold tracking-wide text-zinc-500 uppercase sm:text-sm dark:text-zinc-400"
                >
                    Juegos<span class="max-sm:sr-only"> distintos</span>
                </p>
                <p
                    class="premium-heading mt-1 text-3xl font-black sm:mt-2 sm:text-4xl"
                >
                    {{ stats.unique_games }}
                </p>
            </div>
            <div class="flex min-w-0 flex-col px-2">
                <p
                    class="text-xs font-bold tracking-wide text-zinc-500 uppercase sm:text-sm dark:text-zinc-400"
                >
                    Última<span class="max-sm:sr-only"> partida</span>
                </p>
                <p
                    class="premium-heading flex flex-1 items-center justify-center text-sm leading-tight font-black sm:mt-2 sm:text-xl"
                >
                    {{ formatDate(stats.last_played_at) }}
                </p>
            </div>
        </section>

        <!-- VICTORIAS: con el mismo criterio que las estadísticas del grupo -->

        <section
            v-if="
                hasPlays &&
                (stats.known_results > 0 || stats.known_team_results > 0)
            "
            class="premium-panel mt-3 flex items-start gap-3 rounded-2xl px-4 py-3.5"
            aria-label="Victorias"
        >
            <Trophy
                class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-300"
                :stroke-width="2.2"
                aria-hidden="true"
            />
            <div
                class="min-w-0 space-y-0.5 text-sm text-zinc-700 dark:text-zinc-200"
            >
                <p v-if="stats.known_results > 0">
                    <strong
                        class="text-base font-black text-zinc-950 dark:text-white"
                        >{{ stats.wins }}
                        {{
                            stats.wins === 1 ? 'victoria' : 'victorias'
                        }}</strong
                    >
                    <span class="text-zinc-600 dark:text-zinc-400">
                        · {{ stats.win_rate }}&nbsp;% de
                        {{ stats.known_results }}
                        {{
                            stats.known_results === 1
                                ? 'partida con ganador'
                                : 'partidas con ganador'
                        }}</span
                    >
                </p>
                <p v-if="stats.known_team_results > 0">
                    <strong class="font-black text-zinc-950 dark:text-white"
                        >En equipo:</strong
                    >
                    {{ stats.team_wins }}
                    {{ stats.team_wins === 1 ? 'ganada' : 'ganadas' }} de
                    {{ stats.known_team_results }}
                    {{
                        stats.known_team_results === 1
                            ? 'cooperativa'
                            : 'cooperativas'
                    }}
                </p>
            </div>
        </section>

        <!-- DOS COLUMNAS -->

        <div v-if="hasPlays" class="mt-6 grid gap-5 lg:grid-cols-2">
            <!-- JUEGOS MÁS JUGADOS -->

            <section class="premium-panel rounded-2xl p-4 sm:p-6">
                <p class="font-semibold text-brand-ink">PREFERENCIAS</p>

                <h2 class="premium-heading mt-1 text-xl font-bold">
                    Juegos más jugados
                </h2>

                <div v-if="top_games.length" class="mt-5 space-y-3">
                    <component
                        :is="game.can_view ? Link : 'div'"
                        v-for="(game, index) in top_games"
                        :key="game.id"
                        :id="
                            game.can_view
                                ? `player-game-link-top-${game.id}`
                                : undefined
                        "
                        @click="
                            game.can_view &&
                            rememberPlayerGame($event, `top-${game.id}`)
                        "
                        :href="
                            game.can_view
                                ? `/games/${game.id}?player_return=${player.id}`
                                : undefined
                        "
                        class="group flex min-w-0 flex-wrap items-center gap-2.5 rounded-xl border border-zinc-200 bg-zinc-50 p-3 sm:gap-3 dark:border-zinc-800 dark:bg-zinc-900"
                        :class="
                            game.can_view &&
                            'transition-all duration-200 hover:border-violet-400 hover:shadow-md hover:shadow-violet-500/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-safe:hover:-translate-y-0.5 dark:hover:border-violet-500'
                        "
                    >
                        <div
                            class="flex size-7 shrink-0 items-center justify-center rounded-full bg-brand text-sm font-black text-white sm:size-8 sm:text-base"
                        >
                            {{ index + 1 }}
                        </div>

                        <div
                            class="size-12 shrink-0 overflow-hidden rounded-lg bg-zinc-100 sm:size-14 dark:bg-zinc-800"
                        >
                            <img
                                v-if="game.image_url"
                                :src="game.image_url"
                                :alt="game.name"
                                class="h-full w-full object-contain"
                            />

                            <div
                                v-else
                                class="flex h-full items-center justify-center"
                            >
                                <PlayingCardsFanIcon
                                    class="h-6 w-6 text-violet-600 dark:text-violet-300"
                                    aria-hidden="true"
                                />
                            </div>
                        </div>

                        <div class="min-w-[8rem] flex-1">
                            <p
                                class="line-clamp-2 leading-snug font-bold break-words text-zinc-900 dark:text-zinc-100"
                            >
                                {{ game.name }}
                            </p>

                            <p
                                class="mt-1 text-xs text-zinc-500 sm:text-sm dark:text-zinc-400"
                            >
                                <span class="sm:hidden"
                                    >{{ game.plays_count }}
                                    {{
                                        game.plays_count === 1
                                            ? 'partida'
                                            : 'partidas'
                                    }}
                                    ·
                                </span>
                                Última:
                                {{ formatDate(game.last_played_at) }}
                            </p>
                        </div>

                        <div class="hidden shrink-0 text-right sm:block">
                            <p class="premium-heading text-xl font-black">
                                {{ game.plays_count }}
                            </p>

                            <p class="text-xs text-zinc-400">partidas</p>
                        </div>
                    </component>
                </div>

                <p v-else class="mt-5 text-sm text-zinc-500 dark:text-zinc-400">
                    Todavía no hay partidas registradas para este jugador.
                </p>
            </section>

            <!-- COMPAÑEROS -->
            <section class="premium-panel rounded-2xl p-4 sm:p-6">
                <p
                    class="text-xs font-extrabold tracking-wide text-orange-700 uppercase dark:text-orange-400"
                >
                    GRUPO
                </p>
                <h2 class="premium-heading mt-1 text-xl font-bold">
                    Suele jugar con
                </h2>
                <div v-if="frequent_players.length" class="mt-5 space-y-3">
                    <component
                        :is="otherPlayer.can_view ? Link : 'div'"
                        v-for="otherPlayer in frequent_players"
                        :key="otherPlayer.id"
                        :href="
                            otherPlayer.can_view
                                ? `/players/${otherPlayer.id}?back=${encodeURIComponent(thisPage)}`
                                : undefined
                        "
                        class="group flex min-w-0 items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-zinc-50 p-3.5 dark:border-zinc-800 dark:bg-zinc-900"
                        :class="
                            otherPlayer.can_view &&
                            'transition-all duration-200 hover:border-violet-400 hover:shadow-md hover:shadow-violet-500/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-safe:hover:-translate-y-0.5 dark:hover:border-violet-500'
                        "
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <span
                                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-950"
                                aria-hidden="true"
                            >
                                <MeepleIcon
                                    class="h-7 w-7"
                                    :class="playerNameColor(otherPlayer.name)"
                                />
                            </span>
                            <div class="min-w-0">
                                <p
                                    class="truncate font-bold"
                                    :class="playerNameColor(otherPlayer.name)"
                                >
                                    {{ otherPlayer.name }}
                                </p>
                                <p
                                    class="text-xs text-zinc-500 dark:text-zinc-400"
                                >
                                    {{ otherPlayer.plays_together }}
                                    {{
                                        otherPlayer.plays_together === 1
                                            ? 'partida juntos'
                                            : 'partidas juntos'
                                    }}
                                </p>
                            </div>
                        </div>
                    </component>
                </div>
                <p v-else class="mt-5 text-sm text-zinc-500 dark:text-zinc-400">
                    Todavía no hay suficientes partidas registradas.
                </p>
            </section>
        </div>

        <PlayerInterests
            :player-id="player.id"
            :player-name="player.name"
            :interests="interests"
        />

        <!-- HISTORIAL -->
        <section
            v-if="hasPlays"
            class="premium-panel mt-6 rounded-2xl p-4 sm:p-6"
        >
            <p
                class="text-xs font-extrabold tracking-wide text-brand-ink uppercase dark:text-violet-400"
            >
                HISTORIAL
            </p>
            <h2 class="premium-heading mt-1 text-xl font-bold">
                Últimas partidas
            </h2>

            <div
                v-if="recent_plays.length"
                class="mt-5 grid gap-3 lg:grid-cols-2"
            >
                <article
                    v-for="play in recent_plays"
                    :key="play.id"
                    class="min-w-0 rounded-xl border border-zinc-200 bg-zinc-50 p-3.5 transition-colors hover:border-violet-400 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-violet-500"
                >
                    <div class="flex min-w-0 flex-wrap items-start gap-3">
                        <div
                            class="flex h-20 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-800"
                        >
                            <img
                                v-if="play.game.image_url"
                                :src="play.game.image_url"
                                :alt="play.game.name"
                                loading="lazy"
                                class="h-full w-full object-contain"
                            />
                            <PlayingCardsFanIcon
                                v-else
                                class="h-7 w-7 text-violet-600 dark:text-violet-300"
                                aria-hidden="true"
                            />
                        </div>
                        <div class="min-w-[8rem] flex-1">
                            <Link
                                v-if="play.game.can_view"
                                :id="`player-game-link-recent-${play.id}`"
                                @click="
                                    rememberPlayerGame(
                                        $event,
                                        `recent-${play.id}`,
                                    )
                                "
                                :href="`/games/${play.game.id}?player_return=${player.id}`"
                                class="block text-base font-bold break-words text-zinc-900 hover:text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 dark:hover:text-violet-300"
                                >{{ play.game.name }}</Link
                            >
                            <p
                                v-else
                                class="text-base font-bold break-words text-zinc-900 dark:text-zinc-100"
                            >
                                {{ play.game.name }}
                            </p>
                            <p
                                v-if="play.expansion"
                                class="mt-1 flex items-start gap-1.5 text-xs font-semibold text-brand-ink dark:text-violet-300"
                            >
                                <BuildingComplexPlus
                                    class="mt-0.5 h-4 w-4 shrink-0 text-brand-ink-strong dark:text-highlight-ink"
                                    :stroke-width="2"
                                    aria-hidden="true"
                                />
                                <span class="min-w-0 break-words">{{
                                    shortExpansionName(
                                        play.game.name,
                                        play.expansion.name,
                                    )
                                }}</span>
                            </p>
                            <p
                                class="mt-1.5 flex items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-400"
                            >
                                <CalendarHeart
                                    class="h-4 w-4 shrink-0 text-lime-700 dark:text-highlight-ink"
                                    :stroke-width="2.2"
                                    aria-hidden="true"
                                />
                                {{ formatDate(play.played_at) }}
                            </p>
                            <div
                                v-if="
                                    play.team_result || play.team_score != null
                                "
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
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                <span
                                    v-for="playPlayer in play.players"
                                    :key="playPlayer.id"
                                    class="inline-flex min-w-0 items-center gap-1 rounded-full bg-zinc-100 px-2 py-1 text-xs font-semibold dark:bg-zinc-800"
                                    :class="playerNameColor(playPlayer.name)"
                                >
                                    <MeepleIcon
                                        class="h-3.5 w-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span class="break-words">{{
                                        playPlayer.name
                                    }}</span>
                                    <span
                                        v-if="playPlayer.is_winner"
                                        class="inline-flex items-center text-amber-600 dark:text-amber-400"
                                        title="Ganador de la partida"
                                    >
                                        <Trophy
                                            class="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                        <span class="sr-only"
                                            >Ganador de la partida</span
                                        >
                                    </span>
                                    <PlayScoreValue
                                        v-if="playPlayer.score != null"
                                        :value="playPlayer.score"
                                    />
                                </span>
                            </div>
                        </div>
                    </div>
                    <details
                        v-if="play.notes?.trim()"
                        class="mt-3 border-t border-zinc-200 dark:border-zinc-800"
                    >
                        <summary
                            class="min-h-11 cursor-pointer rounded-sm py-3 text-sm font-semibold text-zinc-600 hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-300 dark:hover:text-highlight-ink dark:focus-visible:outline-highlight"
                        >
                            <NotebookPen
                                class="mr-1 inline-block size-4 align-[-0.14em] text-brand-ink dark:text-highlight-ink"
                                aria-hidden="true"
                            />
                            Ver notas de la partida
                        </summary>
                        <p
                            class="pb-1 text-sm leading-relaxed wrap-anywhere whitespace-pre-line text-zinc-700 dark:text-zinc-300"
                        >
                            {{ play.notes }}
                        </p>
                    </details>
                </article>
            </div>
            <div
                v-else
                class="mt-5 rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700"
            >
                <p class="font-semibold text-zinc-700 dark:text-zinc-300">
                    No hay partidas registradas con {{ player.name }}.
                </p>
            </div>
        </section>

        <!-- AVISOS: enlace para instalar la app y recibir notificaciones -->
        <!-- Si es el propio organizador: sus avisos van a su cuenta y no se le invita. -->
        <PlayerSelfPanel
            :key="`self-${player.id}`"
            :player="player"
            :self-player="selfPlayer"
        />

        <PlayerAlertsPanel
            v-if="!selfPlayer.is_self"
            :key="`alerts-${player.id}`"
            :player="player"
            :alerts="alerts"
        />

        <!-- CUENTA: se usa pocas veces, por eso va al final -->
        <PlayerAccountPanel
            v-if="!selfPlayer.is_self"
            :key="accountLink.version"
            :player="player"
            :account-link="accountLink"
        />
    </div>
    <ScrollToTopProgress
        :remember-position="false"
        @position-restored="restorePlayerGame"
        compact-on-mobile
    />
</template>
