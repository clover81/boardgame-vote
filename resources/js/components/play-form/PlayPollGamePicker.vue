<script setup lang="ts">
import { BuildingComplexPlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { pollOtherGames } from '@/lib/play-form';
import type { PlayPollCandidate, PlayPollGame } from '@/types/play-form';

const gameIds = defineModel<number[]>('gameIds', { required: true });

const props = defineProps<{
    candidates: PlayPollCandidate[];
    games: PlayPollGame[];
    // Ganador de la votación marcado al entrar.
    initialGameId: number | null;
    error?: string;
}>();

const toggleGame = (gameId: number) => {
    if (gameIds.value.includes(gameId)) {
        gameIds.value = gameIds.value.filter((id) => id !== gameId);
    } else {
        gameIds.value = [...gameIds.value, gameId];
    }
};

const isGameSelected = (gameId: number) => {
    return gameIds.value.includes(gameId);
};

// Con el ganador ya marcado, el resto de juegos se pliega: casi siempre
// se juega el ganador y la lista completa ocupa casi una pantalla.
const showAllCandidates = ref(props.initialGameId === null);

const shownCandidates = computed(() =>
    showAllCandidates.value
        ? props.candidates
        : props.candidates.filter(
              (candidate) =>
                  candidate.game.id === props.initialGameId ||
                  isGameSelected(candidate.game.id),
          ),
);

// Las portadas vienen de la lista de juegos, no de los candidatos.
const gameById = computed(
    () => new Map(props.games.map((game) => [game.id, game])),
);

const brokenCoverIds = ref<number[]>([]);

const coverFor = (gameId: number): string | null =>
    gameById.value.get(gameId)?.image_url ?? null;

const markCoverAsBroken = (gameId: number) => {
    if (!brokenCoverIds.value.includes(gameId)) {
        brokenCoverIds.value.push(gameId);
    }
};

const candidateGameIds = computed(() =>
    props.candidates.map((candidate) => candidate.game.id),
);

const otherGames = computed(() =>
    pollOtherGames(props.games, props.candidates),
);

const selectedOtherGameId = computed({
    get: () =>
        gameIds.value.find((gameId) =>
            otherGames.value.some((game) => game.id === gameId),
        ) ?? null,
    set: (gameId: number | null) => {
        const selectedCandidates = gameIds.value.filter((id) =>
            candidateGameIds.value.includes(id),
        );

        gameIds.value =
            gameId === null
                ? selectedCandidates
                : [...selectedCandidates, gameId];
    },
});
</script>

<template>
    <section class="premium-panel rounded-2xl p-4 sm:p-6">
        <h2 class="text-xl font-bold">Juego jugado</h2>

        <div
            v-if="candidates.length"
            :class="showAllCandidates ? 'mt-5' : 'mt-3'"
        >
            <h3 class="text-sm font-black text-zinc-500 dark:text-zinc-400">
                {{
                    showAllCandidates
                        ? 'JUEGOS DE LA VOTACIÓN'
                        : 'GANADOR DE LA VOTACIÓN'
                }}
            </h3>

            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <button
                    v-for="candidate in shownCandidates"
                    :key="candidate.id"
                    type="button"
                    class="group flex min-w-0 items-center gap-3 rounded-2xl border-2 p-3 text-left shadow-sm transition-[transform,border-color,box-shadow,background-color] duration-200 focus-visible:ring-4 focus-visible:ring-violet-400/40 focus-visible:outline-none enabled:hover:-translate-y-0.5 enabled:hover:border-violet-500 enabled:hover:shadow-[0_12px_26px_rgba(82,0,255,0.14)] disabled:cursor-not-allowed disabled:opacity-50 motion-reduce:transform-none motion-reduce:transition-none sm:gap-4 sm:p-4"
                    :class="
                        isGameSelected(candidate.game.id)
                            ? 'border-brand bg-violet-50 ring-2 ring-brand/30 dark:bg-violet-950/30'
                            : 'border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900'
                    "
                    :aria-pressed="isGameSelected(candidate.game.id)"
                    :disabled="
                        !games.some((game) => game.id === candidate.game.id)
                    "
                    @click="toggleGame(candidate.game.id)"
                >
                    <!-- Solo el ganador a la vista: portada más pequeña para
                         llegar antes a quién ganó. -->
                    <span
                        class="flex shrink-0 items-center justify-center overflow-hidden rounded-xl bg-zinc-100 p-1.5 dark:bg-zinc-800"
                        :class="
                            showAllCandidates
                                ? 'h-24 w-[4.75rem] sm:h-28 sm:w-20'
                                : 'h-16 w-14 sm:h-20 sm:w-16'
                        "
                    >
                        <img
                            v-if="
                                coverFor(candidate.game.id) &&
                                !brokenCoverIds.includes(candidate.game.id)
                            "
                            :src="coverFor(candidate.game.id) ?? undefined"
                            :alt="`Portada de ${candidate.game.name}`"
                            loading="lazy"
                            class="h-full w-full object-contain transition-transform duration-200 group-hover:scale-105 motion-reduce:transition-none"
                            @error="markCoverAsBroken(candidate.game.id)"
                        />
                        <span
                            v-else
                            class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                        >
                            <PlayingCardsFanIcon
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                aria-hidden="true"
                            />
                            Sin portada
                        </span>
                    </span>

                    <span class="min-w-0 flex-1">
                        <span
                            class="block leading-snug font-black break-words text-zinc-900 dark:text-zinc-100"
                        >
                            {{ candidate.game.name }}
                        </span>

                        <span
                            v-if="isGameSelected(candidate.game.id)"
                            class="mt-2 inline-flex rounded-full bg-brand px-2.5 py-1 text-xs font-bold text-white"
                        >
                            ✓ Seleccionado
                        </span>

                        <span
                            v-if="
                                !games.some(
                                    (game) => game.id === candidate.game.id,
                                )
                            "
                            class="mt-2 block text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            Este juego está inactivo o ya no pertenece a tus
                            colecciones.
                        </span>

                        <span
                            v-if="candidate.planned_expansion_id"
                            class="mt-2 block text-sm font-semibold text-brand-ink dark:text-violet-300"
                        >
                            <BuildingComplexPlus
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                :stroke-width="2"
                                aria-hidden="true"
                            />
                            Expansión prevista
                        </span>
                    </span>
                </button>
            </div>
        </div>

        <button
            v-if="!showAllCandidates"
            type="button"
            class="premium-outline mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl px-4 text-sm font-bold sm:w-auto"
            @click="showAllCandidates = true"
        >
            ¿Jugasteis otro juego?
        </button>

        <div v-if="showAllCandidates || !candidates.length" class="mt-6">
            <label
                v-if="otherGames.length"
                for="other-game"
                class="mb-2 block text-sm font-bold text-zinc-700 dark:text-zinc-300"
            >
                Añadir un juego fuera de la votación
            </label>

            <select
                v-if="otherGames.length"
                id="other-game"
                v-model="selectedOtherGameId"
                class="premium-control min-h-11 w-full min-w-0 rounded-xl px-3 py-3"
            >
                <option :value="null">
                    {{
                        selectedOtherGameId === null
                            ? 'Selecciona otro juego…'
                            : 'Quitar juego adicional'
                    }}
                </option>
                <option
                    v-for="game in otherGames"
                    :key="game.id"
                    :value="game.id"
                >
                    {{ game.name }}
                </option>
            </select>

            <p
                v-if="!otherGames.length"
                class="mt-3 text-sm text-zinc-500 dark:text-zinc-400"
            >
                No hay otros juegos activos en tus colecciones.
            </p>
        </div>

        <InputError :message="error" />
    </section>
</template>
