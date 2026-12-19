<script setup lang="ts">
import {
    BrainCog,
    HourglassCog,
    Link as ChainIcon,
    UsersRound,
} from '@lucide/vue';
import { ref } from 'vue';
import GameModeIcons from '@/components/GameModeIcons.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import type { GameDetails } from '@/types/games';

defineProps<{
    game: GameDetails;
}>();

const coverHasError = ref(false);

const formatGameMode = (modes: string[], maxPlayers: number): string => {
    const labels: Record<string, string> = {
        competitive: 'Competitivo',
        cooperative: 'Cooperativo',
        semi_cooperative: 'Semicooperativo',
    };

    if (modes.length === 0) {
        return maxPlayers === 1 ? 'Solitario' : 'Sin clasificar';
    }

    return modes.map((mode) => labels[mode] ?? mode).join(' · ');
};
</script>

<template>
    <div class="mt-4 grid items-start gap-4 sm:mt-8 sm:gap-8 md:grid-cols-2">
        <!-- PORTADA -->

        <!-- Sin portada, en el móvil no ocupa sitio: las características
             son lo importante. -->
        <div
            class="premium-card mx-auto w-full max-w-md overflow-hidden rounded-3xl"
            :class="{
                'max-md:hidden': !game.image_url || coverHasError,
            }"
        >
            <img
                v-if="game.image_url && !coverHasError"
                :src="game.image_url"
                :alt="game.name"
                class="premium-cover aspect-square max-h-72 w-full object-contain p-3 sm:max-h-none sm:p-4 md:aspect-[3/4]"
                @error="coverHasError = true"
            />

            <div
                v-else
                class="premium-cover flex h-28 items-center justify-center text-5xl sm:aspect-square sm:h-auto md:aspect-[3/4]"
            >
                <PlayingCardsFanIcon
                    class="mr-1 inline-block size-12 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                    aria-hidden="true"
                />
            </div>
        </div>

        <!-- CARACTERÍSTICAS -->

        <div class="premium-panel rounded-2xl p-4 sm:p-6">
            <h2 class="text-xl font-bold">Características</h2>

            <div
                class="mt-4 grid grid-cols-[repeat(auto-fit,minmax(max(6.25rem,calc((100%-0.5rem)/2-1px)),1fr))] gap-2 sm:mt-5 sm:grid-cols-2 sm:gap-3"
            >
                <div class="premium-pill min-w-0 rounded-xl p-2.5 sm:p-4">
                    <p class="premium-metadata text-xs font-bold uppercase">
                        Jugadores
                    </p>

                    <p
                        class="premium-heading mt-1 text-base font-black wrap-anywhere sm:text-lg"
                    >
                        <UsersRound
                            class="mr-1 inline-block size-5 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                            :stroke-width="2.2"
                            role="img"
                            aria-label="Jugadores"
                        />
                        {{
                            game.min_players === game.max_players
                                ? game.min_players
                                : `${game.min_players}–${game.max_players}`
                        }}
                    </p>
                </div>

                <div class="premium-pill min-w-0 rounded-xl p-2.5 sm:p-4">
                    <p class="premium-metadata text-xs font-bold uppercase">
                        Duración
                    </p>

                    <p
                        class="premium-heading mt-1 text-base font-black wrap-anywhere sm:text-lg"
                    >
                        <HourglassCog
                            class="mr-1 inline-block size-5 shrink-0 align-[-0.15em] text-[#1D4ED8] dark:text-highlight-ink"
                            :stroke-width="2.2"
                            role="img"
                            aria-label="Duración"
                        />
                        <template
                            v-if="
                                game.min_playtime !== null ||
                                game.max_playtime !== null
                            "
                        >
                            {{ game.min_playtime ?? game.max_playtime
                            }}<template
                                v-if="
                                    game.min_playtime !== null &&
                                    game.max_playtime !== null &&
                                    game.max_playtime !== game.min_playtime
                                "
                                >–{{ game.max_playtime }}</template
                            >
                            min
                        </template>
                        <template v-else>—</template>
                    </p>
                </div>

                <div class="premium-pill min-w-0 rounded-xl p-2.5 sm:p-4">
                    <p class="premium-metadata text-xs font-bold uppercase">
                        Complejidad
                    </p>

                    <p
                        class="premium-heading mt-1 inline-flex items-center gap-2 text-base font-black sm:text-lg"
                    >
                        <BrainCog
                            class="size-5 shrink-0 text-pink-400 dark:text-pink-300"
                            :stroke-width="2.2"
                            aria-hidden="true"
                        />
                        {{
                            game.complexity === null
                                ? '—'
                                : Number(game.complexity).toLocaleString(
                                      'es-ES',
                                      {
                                          minimumFractionDigits: 2,
                                          maximumFractionDigits: 2,
                                      },
                                  ) + ' / 5'
                        }}
                    </p>
                </div>

                <div class="premium-pill min-w-0 rounded-xl p-2.5 sm:p-4">
                    <!-- En el móvil los iconos van junto a la etiqueta para que
                         «Competitivo» quepa entero en media casilla. -->
                    <p
                        class="premium-metadata flex items-center gap-1.5 text-xs font-bold uppercase"
                    >
                        Tipo
                        <GameModeIcons
                            :modes="game.game_modes"
                            class="size-3.5 shrink-0 sm:hidden"
                        />
                    </p>

                    <p
                        class="premium-heading mt-1 flex min-w-0 items-center gap-1.5 text-sm font-black sm:text-lg"
                    >
                        <GameModeIcons
                            :modes="game.game_modes"
                            class="hidden size-4 shrink-0 sm:inline-block"
                        />
                        <span class="min-w-0 break-words hyphens-auto">{{
                            formatGameMode(game.game_modes, game.max_players)
                        }}</span>
                    </p>
                </div>
            </div>

            <!-- IDEAL -->

            <div class="premium-divider mt-5 border-t pt-4 sm:mt-6 sm:pt-5">
                <h3 class="font-bold">Número ideal de jugadores</h3>

                <div
                    v-if="game.ideal_player_counts.length"
                    class="mt-3 flex flex-wrap gap-2"
                >
                    <span
                        v-for="number in game.ideal_player_counts"
                        :key="number"
                        class="premium-ideal rounded-full px-3 py-1.5 text-sm font-bold sm:px-4 sm:py-2"
                    >
                        Ideal a {{ number }}
                    </span>
                </div>

                <p v-else class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                    No se han indicado jugadores ideales.
                </p>
            </div>

            <div
                v-if="game.bgg_url || game.youtube_url"
                class="premium-divider mt-5 flex flex-wrap gap-4 border-t pt-4 sm:mt-6 sm:pt-5"
            >
                <a
                    v-if="game.bgg_url"
                    :href="game.bgg_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    BoardGameGeek
                    <ChainIcon
                        class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                        aria-hidden="true"
                    />
                </a>

                <a
                    v-if="game.youtube_url"
                    :href="game.youtube_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    Tutorial YouTube
                    <ChainIcon
                        class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                        aria-hidden="true"
                    />
                </a>
            </div>
        </div>
    </div>
</template>
