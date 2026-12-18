<script setup lang="ts">
import { computed } from 'vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import type { BggGameDetail } from '@/types/games';

const props = defineProps<{
    game: BggGameDetail;
    canLoadExpansions: boolean;
    expansionsLoading: boolean;
    expansionsError: string;
    expansionsCount: number | null;
    busy: boolean;
    showContinue: boolean;
}>();

const emit = defineEmits<{
    loadExpansions: [];
    continue: [];
}>();

const playtime = computed((): string => {
    const game = props.game;
    if (game.min_playtime !== null && game.max_playtime !== null) {
        if (game.min_playtime === game.max_playtime) {
            return `${game.min_playtime} min`;
        }

        return `${game.min_playtime}–${game.max_playtime} min`;
    }

    if (game.playing_time !== null) {
        return `${game.playing_time} min`;
    }

    return 'Sin dato';
});
</script>

<template>
    <section
        class="mt-6 overflow-hidden rounded-2xl border border-zinc-200 bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900"
    >
        <div class="grid gap-0 sm:grid-cols-[180px_1fr]">
            <!-- PORTADA -->

            <div
                class="flex min-h-64 items-center justify-center bg-zinc-200 dark:bg-zinc-800"
            >
                <img
                    v-if="game.image_url"
                    :src="game.image_url"
                    :alt="game.name"
                    class="h-full max-h-72 w-full object-contain"
                />

                <span v-else class="text-4xl">
                    <PlayingCardsFanIcon
                        class="mr-1 inline-block size-10 shrink-0 align-[-0.14em] text-brand-ink dark:text-highlight-ink"
                        aria-hidden="true"
                    />
                </span>
            </div>

            <!-- DATOS -->

            <div class="p-5 sm:p-6">
                <div
                    class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between"
                >
                    <div>
                        <p
                            class="text-xs font-black tracking-wide text-brand-ink uppercase dark:text-highlight-ink"
                        >
                            Juego seleccionado
                        </p>

                        <h3 class="mt-1 text-2xl font-black">
                            {{ game.name }}
                        </h3>

                        <p
                            class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            BGG #{{ game.bgg_id }}

                            <template v-if="game.year_published">
                                ·
                                {{ game.year_published }}
                            </template>
                        </p>
                    </div>

                    <span
                        class="w-fit rounded-full bg-zinc-100 px-3 py-1 text-xs font-black text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                    >
                        BGG
                    </span>
                </div>

                <!-- DATOS PRINCIPALES -->

                <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl bg-white p-3 dark:bg-zinc-950">
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            Jugadores
                        </p>

                        <p class="mt-1 font-black">
                            {{ game.min_players ?? '?' }}
                            –
                            {{ game.max_players ?? '?' }}
                        </p>
                    </div>

                    <div class="rounded-xl bg-white p-3 dark:bg-zinc-950">
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            Duración
                        </p>

                        <p class="mt-1 font-black">
                            {{ playtime }}
                        </p>
                    </div>

                    <div class="rounded-xl bg-white p-3 dark:bg-zinc-950">
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            Complejidad
                        </p>

                        <p class="mt-1 font-black">
                            {{ game.complexity ?? '?' }}
                            <span
                                v-if="game.complexity !== null"
                                class="font-normal text-zinc-400"
                            >
                                / 5
                            </span>
                        </p>
                    </div>

                    <div class="rounded-xl bg-white p-3 dark:bg-zinc-950">
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            Ideal BGG
                        </p>

                        <div
                            v-if="game.suggested_ideal_player_counts.length"
                            class="mt-1 flex flex-wrap gap-1"
                        >
                            <span
                                v-for="number in game.suggested_ideal_player_counts"
                                :key="number"
                                class="flex h-7 min-w-7 items-center justify-center rounded-full bg-highlight px-2 text-sm font-black text-black"
                            >
                                {{ number }}
                            </span>
                        </div>

                        <p v-else class="mt-1 font-black">—</p>
                    </div>
                </div>

                <p class="mt-5 text-sm text-zinc-500 dark:text-zinc-400">
                    Estos datos se han copiado al formulario. Puedes
                    modificarlos antes de guardar el juego.
                </p>
                <button
                    v-if="canLoadExpansions"
                    type="button"
                    :disabled="expansionsLoading || busy"
                    class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-brand px-4 py-2.5 text-sm font-bold text-brand-ink transition hover:bg-brand/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50 sm:mr-3 sm:w-auto dark:border-highlight/70 dark:bg-zinc-900 dark:text-highlight-ink dark:hover:bg-brand/20 dark:focus-visible:outline-highlight"
                    @click="emit('loadExpansions')"
                >
                    {{
                        expansionsLoading
                            ? 'Consultando expansiones...'
                            : 'Consultar expansiones (opcional)'
                    }}
                </button>

                <p
                    v-if="expansionsError"
                    role="alert"
                    class="mt-2 text-sm font-semibold text-red-600 dark:text-red-300"
                >
                    {{ expansionsError }}
                </p>

                <p
                    v-if="expansionsCount !== null"
                    class="mt-2 text-sm text-zinc-600 dark:text-zinc-300"
                >
                    {{ expansionsCount }}
                    {{
                        expansionsCount === 1
                            ? 'expansión encontrada'
                            : 'expansiones encontradas'
                    }}. Puedes revisarlas más abajo.
                </p>

                <button
                    v-if="showContinue"
                    type="button"
                    class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-5 py-2.5 text-sm font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:w-auto"
                    @click="emit('continue')"
                >
                    Continuar: revisar y guardar ↓
                </button>
            </div>
        </div>
    </section>
</template>
