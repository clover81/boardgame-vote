<script setup lang="ts">
import { BrainCog, HourglassCog, UsersRound } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import GameModeIcons from '@/components/GameModeIcons.vue';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { formatCatalogPlaytime } from '@/lib/catalog-playtime';
import { gameModeLabels } from '@/lib/game-catalog';
import type { CatalogGame } from '@/types/games';

defineProps<{
    game: CatalogGame;
    index: number;
    returnUrl: string;
    coverBroken: boolean;
}>();

const emit = defineEmits<{
    linkClick: [event: MouseEvent];
    linkStart: [];
    coverError: [];
}>();

const visibleGameModes = (game: CatalogGame): string[] =>
    game.game_modes.length
        ? game.game_modes
        : game.game_mode
          ? [game.game_mode]
          : [];

const formatDate = (date: string | null): string => {
    if (!date) {
        return 'Nunca';
    }

    return new Date(`${date}T12:00:00`).toLocaleDateString('es-ES', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
};
</script>

<template>
    <article
        class="premium-card group flex h-full flex-wrap overflow-hidden rounded-2xl @min-[32rem]/games:flex-col @min-[32rem]/games:flex-nowrap"
    >
        <!-- PORTADA -->

        <Link
            :id="`private-game-card-link-${game.id}`"
            :href="`/games/${game.id}?back=${encodeURIComponent(returnUrl)}`"
            @click="emit('linkClick', $event)"
            @start="emit('linkStart')"
            :aria-label="`Ver ficha de ${game.name}`"
            class="m-3 mr-0 block w-16 shrink-0 self-start overflow-hidden rounded-xl @min-[32rem]/games:m-0 @min-[32rem]/games:w-auto @min-[32rem]/games:self-auto @min-[32rem]/games:rounded-none"
        >
            <!-- En móvil, miniatura junto a los datos; en pantallas anchas, portada arriba. -->
            <div
                class="premium-cover aspect-square overflow-hidden @min-[32rem]/games:aspect-[5/4]"
            >
                <img
                    v-if="game.image_url && !coverBroken"
                    :src="game.image_url"
                    @error="emit('coverError')"
                    :alt="game.name"
                    class="h-full w-full object-contain p-0.5 @min-[32rem]/games:p-2"
                    :loading="index === 0 ? 'eager' : 'lazy'"
                    :fetchpriority="index === 0 ? 'high' : 'auto'"
                    decoding="async"
                />

                <div
                    v-else
                    class="flex h-full items-center justify-center p-1 text-center text-xs text-zinc-400 @min-[32rem]/games:text-sm"
                >
                    Sin portada
                </div>
            </div>
        </Link>

        <!-- En móvil: nombre y datos junto a la portada; etiquetas e
             historial, a lo ancho debajo. -->
        <div
            class="flex min-w-0 flex-1 flex-col justify-center p-3 pb-0 sm:p-5 sm:pb-0 @min-[32rem]/games:flex-none @min-[32rem]/games:p-3.5 @min-[32rem]/games:pb-0"
        >
            <!-- NOMBRE -->

            <div class="flex items-start justify-between gap-2">
                <Link
                    :href="`/games/${game.id}?back=${encodeURIComponent(returnUrl)}`"
                    @click="emit('linkClick', $event)"
                    @start="emit('linkStart')"
                    class="min-w-0"
                >
                    <h2
                        class="premium-card-title line-clamp-3 text-base leading-snug font-black @min-[32rem]/games:text-lg"
                        :title="game.name"
                    >
                        {{ game.name }}
                    </h2>
                </Link>

                <!-- En móvil, editar va junto al título para no añadir una fila. -->
                <Link
                    :href="`/games/${game.id}/edit?back=${encodeURIComponent(returnUrl)}`"
                    @click="emit('linkClick', $event)"
                    @start="emit('linkStart')"
                    class="premium-outline -mt-0.5 -mr-0.5 inline-flex size-10 shrink-0 items-center justify-center rounded-xl @min-[32rem]/games:hidden"
                    :aria-label="`Editar ${game.name}`"
                    title="Editar"
                >
                    <PencilSparklesIcon
                        class="size-4 shrink-0 text-brand-ink dark:text-highlight-ink"
                        aria-hidden="true"
                    />
                </Link>
            </div>
        </div>

        <div
            class="flex basis-full flex-col px-3 pb-3 sm:px-5 sm:pb-5 @min-[32rem]/games:flex-1 @min-[32rem]/games:basis-auto @min-[32rem]/games:px-3.5 @min-[32rem]/games:pb-3.5"
        >
            <!-- DATOS -->

            <div
                class="premium-metadata mt-2 flex flex-wrap gap-x-3 gap-y-1 text-sm sm:gap-x-4"
            >
                <span>
                    <UsersRound
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                        :stroke-width="2.2"
                        role="img"
                        aria-label="Jugadores"
                    />
                    {{
                        game.min_players === game.max_players
                            ? game.min_players
                            : `${game.min_players}–${game.max_players}`
                    }}
                </span>

                <span
                    v-if="
                        game.min_playtime !== null || game.max_playtime !== null
                    "
                >
                    <HourglassCog
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#1D4ED8] dark:text-highlight-ink"
                        :stroke-width="2.2"
                        role="img"
                        aria-label="Duración"
                    />
                    {{ formatCatalogPlaytime(game) }}
                </span>

                <span
                    v-if="game.complexity !== null"
                    class="inline-flex items-center gap-1.5"
                >
                    <BrainCog
                        class="size-[18px] shrink-0 text-pink-400 dark:text-pink-300"
                        :stroke-width="2.2"
                        aria-hidden="true"
                    />
                    Dificultad
                    {{
                        Number(game.complexity).toLocaleString('es-ES', {
                            minimumFractionDigits: 1,
                            maximumFractionDigits: 1,
                        })
                    }}/5
                </span>

                <!-- En móvil, el historial va con los demás datos. -->
                <span
                    class="inline-flex items-center gap-1 @min-[32rem]/games:hidden"
                    :class="
                        game.total_plays
                            ? 'font-bold text-brand-ink dark:text-highlight-ink'
                            : ''
                    "
                >
                    <PlayingCardsFanIcon
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <template v-if="game.total_plays === 0">
                        Sin partidas
                    </template>
                    <template v-else>
                        {{ game.total_plays }}
                        {{ game.total_plays === 1 ? 'partida' : 'partidas' }}
                        <span
                            class="font-medium text-zinc-500 dark:text-zinc-400"
                            >· {{ formatDate(game.last_played_at) }}</span
                        >
                    </template>
                </span>
            </div>
            <!-- ETIQUETAS: modalidad, jugadores ideales y colecciones juntas. -->

            <div class="mt-2 flex flex-wrap gap-1.5 sm:mt-3">
                <span
                    v-for="mode in visibleGameModes(game)"
                    :key="mode"
                    class="premium-mode rounded-full px-2 py-0.5 text-xs font-bold"
                    :data-mode="mode"
                >
                    <GameModeIcons
                        :modes="[mode]"
                        tone="current"
                        class="mr-1 inline-block size-3.5 shrink-0 align-[-0.12em]"
                    />
                    {{ gameModeLabels[mode] ?? mode }}
                </span>

                <span
                    v-if="visibleGameModes(game).length === 0"
                    class="premium-mode rounded-full px-2 py-0.5 text-xs font-bold"
                >
                    {{
                        game.max_players === 1 ? 'Solitario' : 'Sin clasificar'
                    }}
                </span>

                <span
                    v-for="number in game.ideal_player_counts"
                    :key="`ideal-${number}`"
                    class="premium-ideal rounded-full px-2 py-0.5 text-xs font-black"
                >
                    Ideal {{ number }}
                </span>

                <span
                    v-if="game.bgg_id"
                    class="premium-pill rounded-full px-2 py-0.5 text-xs font-bold"
                    title="Datos de BoardGameGeek"
                >
                    BGG
                </span>

                <span
                    v-for="collection in game.collections"
                    :key="collection.id"
                    class="premium-pill max-w-full rounded-full px-2 py-0.5 text-xs font-semibold wrap-anywhere"
                >
                    {{ collection.name }}
                </span>
            </div>

            <!-- HISTORIAL -->

            <div
                class="premium-divider mt-4 hidden min-h-10 items-center gap-2 border-t pt-3 @min-[32rem]/games:flex"
            >
                <p
                    v-if="game.total_plays === 0"
                    class="min-w-0 flex-1 text-xs font-medium text-zinc-500 dark:text-zinc-400"
                >
                    Sin partidas registradas
                </p>

                <div
                    v-else
                    class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-0.5 text-sm @min-[32rem]/games:justify-between"
                >
                    <p class="font-bold text-brand-ink dark:text-highlight-ink">
                        <PlayingCardsFanIcon
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-brand-ink dark:text-highlight-ink"
                            aria-hidden="true"
                        />
                        {{ game.total_plays }}
                        {{ game.total_plays === 1 ? 'partida' : 'partidas' }}
                    </p>

                    <p
                        class="text-xs text-zinc-500 sm:text-sm dark:text-zinc-400"
                    >
                        Última:
                        {{ formatDate(game.last_played_at) }}
                    </p>
                </div>
            </div>

            <!-- ACCIONES -->

            <div
                class="mt-auto hidden justify-end gap-2 pt-3 sm:pt-5 @min-[32rem]/games:flex"
            >
                <!-- En móvil la portada y el título ya abren la ficha. -->
                <Link
                    :href="`/games/${game.id}?back=${encodeURIComponent(returnUrl)}`"
                    @click="emit('linkClick', $event)"
                    @start="emit('linkStart')"
                    class="premium-primary hidden min-h-11 flex-1 items-center justify-center rounded-xl px-3 py-2.5 text-center text-sm font-bold @min-[32rem]/games:flex"
                >
                    Ver ficha
                </Link>

                <Link
                    :href="`/games/${game.id}/edit?back=${encodeURIComponent(returnUrl)}`"
                    @click="emit('linkClick', $event)"
                    @start="emit('linkStart')"
                    class="premium-outline flex min-h-10 items-center justify-center rounded-xl px-4 py-2 text-center text-sm font-bold @min-[32rem]/games:min-h-11 @min-[32rem]/games:flex-1 @min-[32rem]/games:px-3 @min-[32rem]/games:py-2.5"
                    :aria-label="`Editar ${game.name}`"
                >
                    <span
                        class="inline-flex items-center justify-center gap-1.5"
                        ><PencilSparklesIcon
                            class="h-4 w-4 shrink-0 text-brand-ink dark:text-highlight-ink"
                        />Editar</span
                    >
                </Link>
            </div>
        </div>
    </article>
</template>
