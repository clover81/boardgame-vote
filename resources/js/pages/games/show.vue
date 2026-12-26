<script setup lang="ts">
import { backLink } from '@/lib/back-link';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';

import RollingDicesIcon from '@/components/icons/RollingDicesIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

import { computed, ref } from 'vue';

import { Head, Link, usePage } from '@inertiajs/vue3';

import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { getPollReturnUrl } from '@/lib/poll-return';
import GameInfoPanel from '@/components/games/GameInfoPanel.vue';
import GameAbout from '@/components/games/GameAbout.vue';
import GameHistorySection from '@/components/games/GameHistorySection.vue';
import GameScoreStats from '@/components/games/GameScoreStats.vue';
import type { GameScoreStats as GameScoreStatsData } from '@/lib/score-stats';
import GameExpansionsSection from '@/components/games/GameExpansionsSection.vue';
import type { GameDetails, GameHistory } from '@/types/games';

interface Collection {
    id: number;
    name: string;
    is_default: boolean;
}

const props = defineProps<{
    game: GameDetails;
    sharedGame: boolean;
    globalFieldsReadOnly: boolean;
    return_player_id: number | null;

    history: GameHistory;
    // Solo si hay partidas con puntos.
    score_stats?: GameScoreStatsData | null;

    collections: Collection[];
}>();

const page = usePage();
const thumbBroken = ref(false);
const pollReturn = computed(() => getPollReturnUrl(page.url));

// Cada pagina del historial tiene su propio contexto de desplazamiento.
const gamePositionContext = computed(() =>
    JSON.stringify([
        page.props.auth.user?.id,
        props.game.id,
        props.return_player_id,
        props.history.current_page,
    ]),
);

const gameSource = computed(() =>
    new URLSearchParams(page.url.split('?')[1]).get('from'),
);
const fromHistory = computed(() => gameSource.value === 'history');

const backToGames = computed(() => {
    const query = page.url.split('?')[1] ?? '';
    const params = new URLSearchParams(query);
    const back = params.get('back');

    // Solo permitir regresar al catálogo privado.
    if (back === '/games' || back?.startsWith('/games?')) {
        return back;
    }

    return '/games';
});

const gameBackLink = computed(() => {
    if (pollReturn.value) return backLink(pollReturn.value);
    if (props.return_player_id)
        return backLink(`/players/${props.return_player_id}`);
    if (fromHistory.value) return backLink('/plays');
    if (gameSource.value === 'statistics') return backLink('/statistics');
    if (gameSource.value === 'dashboard') return backLink('/dashboard');

    return backLink(backToGames.value);
});

const gameEditUrl = computed(() => {
    const path = `/games/${props.game.id}/edit`;
    const url = (query: string) => `${path}?${query}&desde=ficha`;
    if (pollReturn.value)
        return url(`poll_return=${encodeURIComponent(pollReturn.value)}`);
    if (props.return_player_id)
        return url(`player_return=${props.return_player_id}`);
    if (
        fromHistory.value ||
        gameSource.value === 'statistics' ||
        gameSource.value === 'dashboard'
    )
        return url(`from=${gameSource.value}`);
    return url(`back=${encodeURIComponent(backToGames.value)}`);
});

const createPollUrl = computed(() => {
    const query = new URLSearchParams({
        game_id: String(props.game.id),
        back: page.url,
    });

    return `/polls/create?${query}`;
});

const registerPlayUrl = computed(() => {
    const query = new URLSearchParams({
        game_id: String(props.game.id),
        back: page.url,
    });
    if (props.return_player_id)
        query.set('player_id', String(props.return_player_id));

    return `/plays/create?${query}`;
});
</script>

<template>
    <Head :title="game.name" />

    <div
        class="clover-premium mx-auto w-full max-w-6xl px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
    >
        <!-- VOLVER -->

        <Link
            data-back-link
            :href="gameBackLink.href"
            class="-my-3 inline-block py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
        >
            ← {{ gameBackLink.label }}
        </Link>

        <!-- CABECERA -->

        <div
            class="mt-3 flex flex-col gap-3 sm:mt-6 sm:flex-row sm:items-start sm:justify-between"
        >
            <!-- En el móvil la portada va pequeña junto al nombre. -->
            <div class="flex min-w-0 items-center gap-3">
                <span
                    v-if="game.image_url && !thumbBroken"
                    class="premium-cover flex h-20 w-16 shrink-0 items-center justify-center overflow-hidden rounded-xl p-1 md:hidden"
                >
                    <img
                        :src="game.image_url"
                        :alt="`Portada de ${game.name}`"
                        class="h-full w-full object-contain"
                        @error="thumbBroken = true"
                    />
                </span>
                <div class="min-w-0">
                    <h1
                        class="premium-heading text-2xl font-black tracking-tight wrap-anywhere sm:text-3xl"
                    >
                        {{ game.name }}
                    </h1>

                    <div
                        v-if="collections.length"
                        class="mt-2 flex flex-wrap gap-1.5 sm:mt-3 sm:gap-2"
                    >
                        <div
                            v-for="collection in collections"
                            :key="collection.id"
                            class="premium-pill max-w-full rounded-xl px-2.5 py-1 text-xs font-bold wrap-anywhere sm:px-3 sm:py-1.5"
                        >
                            <!-- Quitarlo de una colección se hace en Editar: aquí
                             un toque sin querer lo sacaba de la colección. -->
                            {{ collection.name }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- En móvil: la acción principal a lo ancho y las otras dos debajo. -->
            <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                <Link
                    :href="registerPlayUrl"
                    class="premium-primary col-span-2 inline-flex min-h-11 items-center justify-center rounded-xl px-3 py-2.5 text-center text-sm font-bold sm:px-5 sm:py-3 sm:text-base"
                >
                    <PlayingCardsFanIcon
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-current"
                        aria-hidden="true"
                    />
                    Registrar partida
                </Link>

                <Link
                    v-if="game.is_active"
                    :href="createPollUrl"
                    class="premium-outline inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-center text-sm font-bold sm:px-5 sm:py-3 sm:text-base"
                >
                    <RollingDicesIcon
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    Nueva votación
                </Link>

                <Link
                    :href="gameEditUrl"
                    :class="{ 'col-span-2': !game.is_active }"
                    class="premium-outline inline-flex min-h-11 items-center justify-center rounded-xl px-3 py-2.5 text-center text-sm font-bold sm:px-5 sm:py-3 sm:text-base"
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

        <GameInfoPanel :game="game" />

        <GameAbout :game="game" />

        <GameExpansionsSection
            :game-id="game.id"
            :bgg-id="game.bgg_id"
            :expansions="game.expansions"
            :read-only="globalFieldsReadOnly"
            :can-delete="!sharedGame"
        />

        <!-- Puntuaciones: solo si alguna partida tiene puntos. -->
        <GameScoreStats v-if="score_stats" :stats="score_stats" />

        <!-- Sin partidas del juego, la sección solo diría que no hay
             ninguna: «Registrar partida» ya está arriba. -->
        <GameHistorySection
            v-if="history.total_plays > 0"
            :game-name="game.name"
            :history="history"
        />
        <ScrollToTopProgress
            :position-context="gamePositionContext"
            compact-on-mobile
        />
    </div>
</template>
