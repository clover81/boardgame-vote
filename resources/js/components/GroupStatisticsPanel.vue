<script setup lang="ts">
import { computed, ref } from 'vue';
import GroupPlayerRanking from '@/components/GroupPlayerRanking.vue';
import GroupNavigation from '@/components/GroupNavigation.vue';
import GroupHero from '@/components/GroupHero.vue';
import GroupCatalogCover from '@/components/GroupCatalogCover.vue';
import { Link } from '@inertiajs/vue3';
import {
    UsersRound,
    Dices,
    LibraryBig,
    Trophy,
    History,
    CircleX,
} from '@lucide/vue';

import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerNameColor, playerMeepleColor } from '@/lib/player-colors';
import type { GroupStatistics, GroupView } from '@/types/group-statistics';
import { groupHref } from '@/lib/group-view';
import { rankGroupItems } from '@/lib/group-ranking';

const props = defineProps<{
    statistics: GroupStatistics;
    groupView?: GroupView;
}>();

const ownerOverview = computed(
    () =>
        !!props.groupView?.is_owner &&
        props.groupView.preview_player_id === null,
);
const isPreview = computed(
    () =>
        !!props.groupView?.is_owner &&
        props.groupView.preview_player_id !== null,
);
const counters = computed(() =>
    [
        {
            label: 'Partidas del grupo',
            value: props.statistics.total_plays,
            icon: Dices,
        },
        {
            label: 'Juegos diferentes',
            value: props.statistics.unique_games,
            icon: LibraryBig,
        },
        {
            label: isPreview.value
                ? `Partidas de ${props.statistics.player_name}`
                : 'Mis partidas con el grupo',
            value: props.statistics.personal_plays,
            icon: UsersRound,
        },
        {
            label: isPreview.value
                ? `Victorias de ${props.statistics.player_name}`
                : 'Mis victorias registradas',
            value: props.statistics.personal_wins,
            icon: Trophy,
        },
    ]
        .slice(0, ownerOverview.value ? 2 : 4)
        .concat(
            ownerOverview.value
                ? [
                      {
                          label: 'Jugadores participantes',
                          value: props.statistics.ranking.length,
                          icon: UsersRound,
                      },
                  ]
                : [],
        ),
);

const rankedGames = computed(() =>
    rankGroupItems(props.statistics.top_games, (game) => game.times_played),
);

const maximum = computed(() =>
    Math.max(1, ...props.statistics.top_games.map((game) => game.times_played)),
);

const brokenImages = ref<string[]>([]);

const markBroken = (url: string | null) => {
    if (url && !brokenImages.value.includes(url)) {
        brokenImages.value.push(url);
    }
};

const formatDate = (date: string) =>
    new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(date.slice(0, 10) + 'T12:00:00Z'));
</script>

<template>
    <section class="min-w-0 space-y-4 sm:space-y-6">
        <GroupHero
            title="Estadísticas del grupo"
            subtitle="Todas nuestras partidas, en un mismo lugar."
            :icon="UsersRound"
        />

        <GroupNavigation active="statistics" :group-view="groupView" />

        <div
            v-if="!ownerOverview"
            class="premium-panel flex items-center gap-3 rounded-2xl p-4"
        >
            <div
                class="premium-pill flex size-12 shrink-0 items-center justify-center rounded-xl"
            >
                <MeepleIcon
                    :class="[
                        'size-8',
                        playerMeepleColor(
                            statistics.player_name,
                            statistics.player_color,
                        ),
                    ]"
                    aria-hidden="true"
                />
            </div>

            <div class="min-w-0">
                <p class="premium-metadata text-xs font-semibold">
                    {{
                        isPreview
                            ? 'Jugador de la vista previa'
                            : 'Tu jugador en el grupo'
                    }}
                </p>

                <p
                    :class="[
                        'text-lg font-black wrap-anywhere',
                        playerNameColor(
                            statistics.player_name,
                            statistics.player_color,
                        ),
                    ]"
                >
                    {{ statistics.player_name }}
                </p>
            </div>
        </div>

        <div
            class="grid gap-2 sm:gap-3"
            :class="
                ownerOverview ? 'grid-cols-3' : 'grid-cols-2 lg:grid-cols-4'
            "
        >
            <article
                v-for="counter in counters"
                :key="counter.label"
                class="premium-card statistics-premium-counter min-w-0 rounded-2xl p-2.5 sm:p-5"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-x-1 gap-y-1 sm:gap-2"
                >
                    <p
                        class="premium-heading min-w-0 text-xl font-black wrap-anywhere tabular-nums sm:text-3xl"
                    >
                        {{ counter.value }}
                    </p>

                    <component
                        :is="counter.icon"
                        class="statistics-counter-icon size-5 shrink-0 sm:size-6"
                        aria-hidden="true"
                    />
                </div>

                <p
                    class="premium-metadata mt-1 text-xs leading-snug font-semibold sm:text-sm"
                >
                    {{ counter.label }}
                </p>
            </article>
        </div>

        <GroupPlayerRanking
            :ranking="statistics.ranking"
            :companions="statistics.companions"
            :show-companions="!ownerOverview"
            :preview="isPreview"
            :preview-players="groupView?.is_owner ? groupView.players : []"
        />

        <div class="grid min-w-0 gap-3 lg:grid-cols-2">
            <section class="premium-panel min-w-0 rounded-2xl p-3 sm:p-6">
                <h2
                    class="premium-heading flex items-center gap-2 text-xl font-black"
                >
                    <Dices class="size-5 shrink-0" aria-hidden="true" />
                    Los más jugados
                </h2>

                <p class="premium-metadata mt-2 text-sm">
                    Los juegos que más veces hemos jugado entre todos.
                </p>

                <ol v-if="statistics.top_games.length" class="mt-4 space-y-2">
                    <li
                        v-for="game in rankedGames"
                        :key="game.id"
                        class="statistics-premium-row flex min-w-0 items-center gap-2 rounded-xl p-2 sm:gap-3 sm:p-2.5"
                    >
                        <span
                            class="premium-pill flex size-7 shrink-0 items-center justify-center rounded-lg text-sm font-black tabular-nums"
                        >
                            {{ game.position }}
                        </span>

                        <GroupCatalogCover
                            :href="game.catalog_url"
                            :name="game.name"
                            class="flex h-12 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 sm:h-14 sm:w-12 dark:bg-zinc-800"
                        >
                            <img
                                v-if="
                                    game.image_url &&
                                    !brokenImages.includes(game.image_url)
                                "
                                :src="game.image_url"
                                alt=""
                                loading="lazy"
                                class="h-full w-full object-contain"
                                @error="markBroken(game.image_url)"
                            />
                            <Dices v-else class="size-6" aria-hidden="true" />
                        </GroupCatalogCover>

                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold wrap-anywhere">
                                {{ game.name }}
                            </p>

                            <div
                                class="statistics-premium-track mt-2 h-1.5 overflow-hidden rounded-full"
                                aria-hidden="true"
                            >
                                <div
                                    class="statistics-premium-bar h-full rounded-full"
                                    :style="{
                                        width: `${(game.times_played / maximum) * 100}%`,
                                    }"
                                />
                            </div>
                        </div>

                        <div class="shrink-0 text-right">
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

                <p v-else class="premium-metadata mt-4 text-sm">
                    Todavía no hay partidas registradas en el grupo.
                </p>
            </section>

            <section class="premium-panel min-w-0 rounded-2xl p-3 sm:p-6">
                <h2
                    class="premium-heading flex items-center gap-2 text-xl font-black"
                >
                    <History class="size-5 shrink-0" aria-hidden="true" />
                    {{
                        ownerOverview
                            ? 'Últimas partidas del grupo'
                            : isPreview
                              ? `Últimas partidas de ${statistics.player_name}`
                              : 'Mis últimas partidas'
                    }}
                </h2>

                <p class="premium-metadata mt-2 text-sm">
                    {{
                        ownerOverview
                            ? 'Las últimas diez partidas registradas por el organizador.'
                            : 'Las últimas diez partidas del jugador con el grupo.'
                    }}
                </p>

                <ul
                    v-if="statistics.recent_plays.length"
                    class="mt-4 space-y-2"
                >
                    <li
                        v-for="play in statistics.recent_plays"
                        :key="play.id"
                        class="statistics-premium-row flex min-w-0 items-center gap-2 rounded-xl p-2 sm:gap-3 sm:p-2.5"
                    >
                        <GroupCatalogCover
                            :href="play.catalog_url"
                            :name="play.game_name"
                            class="flex h-12 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 sm:h-14 sm:w-12 dark:bg-zinc-800"
                        >
                            <img
                                v-if="
                                    play.image_url &&
                                    !brokenImages.includes(play.image_url)
                                "
                                :src="play.image_url"
                                alt=""
                                loading="lazy"
                                class="h-full w-full object-contain"
                                @error="markBroken(play.image_url)"
                            />
                            <Dices v-else class="size-6" aria-hidden="true" />
                        </GroupCatalogCover>

                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold wrap-anywhere">
                                {{ play.game_name }}
                            </p>

                            <p class="premium-metadata mt-1 text-xs">
                                {{ formatDate(play.played_at) }}
                            </p>

                            <span
                                v-if="play.team_result"
                                class="mt-2 inline-flex items-center gap-1 rounded-full px-2 py-1 text-xs font-bold"
                                :class="
                                    play.team_result === 'won'
                                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                                        : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200'
                                "
                            >
                                <component
                                    :is="
                                        play.team_result === 'won'
                                            ? Trophy
                                            : CircleX
                                    "
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                {{
                                    play.team_result === 'won'
                                        ? 'Victoria del equipo'
                                        : 'Derrota del equipo'
                                }}
                            </span>
                            <span
                                v-else-if="play.is_winner"
                                class="premium-ideal mt-2 inline-flex items-center gap-1 rounded-full px-2 py-1 text-xs font-bold"
                            >
                                <Trophy class="size-3.5" aria-hidden="true" />
                                Victoria
                            </span>
                        </div>
                    </li>
                </ul>

                <p v-else class="premium-metadata mt-4 text-sm">
                    Todavía no hay partidas registradas en esta vista.
                </p>
            </section>
        </div>

        <Link
            :href="groupHref('/group', groupView)"
            class="premium-primary inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-4 py-3 text-sm font-bold sm:w-auto"
        >
            <History class="size-5" aria-hidden="true" />
            Ver historial completo del grupo
        </Link>

        <p class="premium-metadata text-xs leading-5">
            Estas estadísticas se actualizan automáticamente a partir del
            historial compartido por el organizador. Solo se contabilizan como
            victorias aquellas que se han registrado expresamente.
        </p>
    </section>
</template>
