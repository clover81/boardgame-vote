<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CircleX, Crown, Trophy } from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { playerInitials, shortDashboardDate } from '@/lib/dashboard';
import { shortExpansionName } from '@/lib/expansion-name';
import { avatarSwatchFor, swatchTextFor } from '@/lib/player-colors';
import type { DashboardRecentPlay } from '@/types/dashboard';

defineProps<{
    plays: DashboardRecentPlay[];
    /** Partidas del grupo: no están en su colección y van sin enlace. */
    groupPlays: boolean;
}>();

const playerAvatarClass = (color: string | null) =>
    `${avatarSwatchFor(color)} ${swatchTextFor(color)}`;

const winners = (play: DashboardRecentPlay) =>
    play.players.filter((player) => player.is_winner);
</script>

<template>
    <section aria-labelledby="plays-heading">
        <div class="flex items-baseline justify-between gap-3">
            <h2 id="plays-heading" class="text-lg font-black text-foreground">
                {{
                    groupPlays
                        ? 'Últimas partidas del grupo'
                        : 'Últimas partidas'
                }}
            </h2>
            <Link
                :href="groupPlays ? '/group' : '/plays'"
                class="-my-3 inline-block py-3 text-sm font-bold text-brand-ink dark:text-highlight-ink"
            >
                Historial
            </Link>
        </div>

        <ul v-if="plays.length" class="mt-3 space-y-2">
            <li
                v-for="play in plays"
                :key="play.id"
                class="flex gap-3 rounded-2xl border border-border bg-card p-3"
            >
                <div
                    class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-muted"
                >
                    <img
                        v-if="play.game.image_url"
                        :src="play.game.image_url"
                        :alt="play.game.name"
                        loading="lazy"
                        class="h-full w-full object-cover"
                    />
                    <PlayingCardsFanIcon
                        v-else
                        class="size-6 text-muted-foreground"
                        aria-hidden="true"
                    />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex items-start justify-between gap-2">
                        <!-- Los juegos del grupo no están en su colección: sin enlace. -->
                        <span
                            v-if="groupPlays"
                            class="line-clamp-2 font-bold text-foreground"
                        >
                            {{ play.game.name }}
                        </span>
                        <Link
                            v-else
                            :href="`/games/${play.game.id}?from=dashboard`"
                            class="line-clamp-2 font-bold text-foreground hover:text-brand-ink dark:hover:text-highlight-ink"
                        >
                            {{ play.game.name }}
                        </Link>
                        <span class="shrink-0 text-xs text-muted-foreground">
                            {{ shortDashboardDate(play.played_at) }}
                        </span>
                    </div>
                    <p
                        v-if="play.expansion"
                        class="line-clamp-2 text-xs font-semibold text-brand-ink dark:text-highlight-ink"
                        :title="play.expansion.name"
                    >
                        +
                        {{
                            shortExpansionName(
                                play.game.name,
                                play.expansion.name,
                            )
                        }}
                    </p>
                    <p
                        v-if="play.team_result"
                        class="mt-1.5 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-bold"
                        :class="
                            play.team_result === 'won'
                                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                                : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200'
                        "
                    >
                        <component
                            :is="play.team_result === 'won' ? Trophy : CircleX"
                            class="size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        {{
                            play.team_result === 'won'
                                ? 'Victoria del equipo'
                                : 'Derrota del equipo'
                        }}
                    </p>
                    <p
                        v-else-if="winners(play).length"
                        class="mt-1 flex items-center gap-1 truncate text-sm font-semibold text-foreground"
                    >
                        <Crown
                            class="size-4 shrink-0 text-amber-500"
                            aria-label="Ganó"
                        />
                        {{
                            winners(play)
                                .map((player) => player.name)
                                .join(', ')
                        }}
                    </p>
                    <div
                        class="mt-1.5 flex flex-wrap items-center gap-1"
                        role="img"
                        :aria-label="
                            play.players.map((player) => player.name).join(', ')
                        "
                    >
                        <span
                            v-for="player in play.players.slice(0, 6)"
                            :key="player.id"
                            :title="player.name"
                            class="flex size-7 items-center justify-center rounded-full text-[11px] font-black"
                            :class="playerAvatarClass(player.color)"
                            aria-hidden="true"
                        >
                            {{ playerInitials(play.players, player.name) }}
                        </span>
                        <span
                            v-if="play.players.length > 6"
                            class="flex size-7 items-center justify-center rounded-full bg-muted text-[11px] font-bold text-muted-foreground"
                            aria-hidden="true"
                        >
                            +{{ play.players.length - 6 }}
                        </span>
                    </div>
                </div>
            </li>
        </ul>

        <p
            v-else
            class="mt-3 rounded-2xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground"
        >
            Todavía no has registrado partidas.
        </p>
    </section>
</template>
