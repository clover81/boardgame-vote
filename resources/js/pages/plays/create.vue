<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLink, fromDashboard } from '@/lib/back-link';
import { getPollBackPath } from '@/lib/poll-return';
import { today } from '@/lib/local-date';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerNameColor } from '@/lib/player-colors';
import { BuildingComplexPlus } from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { computed, nextTick, ref, watch } from 'vue';

import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import AlertError from '@/components/AlertError.vue';
import PlayWinnersPicker from '@/components/PlayWinnersPicker.vue';
import PlayTeamResultPicker from '@/components/PlayTeamResultPicker.vue';
import type { TeamResult } from '@/lib/play-results';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';

const page = usePage();
const pollReturnQuery = computed(() => {
    const back = getPollBackPath(
        new URLSearchParams(page.url.split('?')[1]).get('back'),
    );

    return back ? `?back=${encodeURIComponent(back)}` : '';
});

interface Player {
    id: number;
    name: string;
}

interface Expansion {
    id: number;
    name: string;
}

interface Game {
    id: number;
    name: string;
    uses_team_result: boolean;
    image_url: string | null;

    /*
     * Expansión indicada al crear
     * la votación.
     */
    planned_expansion_id: number | null;

    expansions: Expansion[];
}

interface Poll {
    id: number;
    name: string;
    has_clear_winner: boolean;
    has_recorded_votes: boolean;
}

interface Candidate {
    id: number;
    game: {
        id: number;
        name: string;
    };
    planned_expansion_id: number | null;
}

interface Defaults {
    game_ids: number[];
    expansion_ids: Record<number, number | null>;
    player_ids: number[];
    played_at: string;
}

const props = defineProps<{
    poll: Poll;
    candidates: Candidate[];
    players: Player[];
    games: Game[];
    defaults: Defaults;
    initial_game_id?: number | null;
    initial_expansion_id?: number | null;
    initial_played_at?: string | null;
    meetup_return_url: string | null;
    initial_player_ids?: number[] | null;
}>();

/*
|--------------------------------------------------------------------------
| Formulario
|--------------------------------------------------------------------------
*/

const requestedInitialGameId =
    props.initial_game_id !== undefined
        ? props.initial_game_id
        : (props.defaults.game_ids[0] ?? null);

const initialGameId = props.games.some(
    (game) => game.id === requestedInitialGameId,
)
    ? requestedInitialGameId
    : null;

const initialExpansionId =
    props.initial_expansion_id !== undefined
        ? props.initial_expansion_id
        : requestedInitialGameId !== null
          ? (props.defaults.expansion_ids[requestedInitialGameId] ?? null)
          : null;

const form = useForm({
    poll_id: props.poll.id,

    game_ids: initialGameId !== null ? [initialGameId] : ([] as number[]),

    expansion_ids: {} as Record<number, number | null>,

    played_at: props.initial_played_at ?? today(),

    player_ids: [...(props.initial_player_ids ?? props.defaults.player_ids)],

    winner_player_ids: {} as Record<number, number[]>,

    team_results: {} as Record<number, TeamResult | null>,

    notes: '',
});

const toggleGame = (gameId: number) => {
    if (form.game_ids.includes(gameId)) {
        form.game_ids = form.game_ids.filter((id) => id !== gameId);
    } else {
        form.game_ids = [...form.game_ids, gameId];
    }
};

const isGameSelected = (gameId: number) => {
    return form.game_ids.includes(gameId);
};

// Con el ganador ya marcado, el resto de juegos se pliega: casi siempre
// se juega el ganador y la lista completa ocupa casi una pantalla.
const showAllCandidates = ref(initialGameId === null);

const shownCandidates = computed(() =>
    showAllCandidates.value
        ? props.candidates
        : props.candidates.filter(
              (candidate) =>
                  candidate.game.id === initialGameId ||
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
    props.games.filter((game) => !candidateGameIds.value.includes(game.id)),
);

const selectedOtherGameId = computed({
    get: () =>
        form.game_ids.find((gameId) =>
            otherGames.value.some((game) => game.id === gameId),
        ) ?? null,
    set: (gameId: number | null) => {
        const selectedCandidates = form.game_ids.filter((id) =>
            candidateGameIds.value.includes(id),
        );

        form.game_ids =
            gameId === null
                ? selectedCandidates
                : [...selectedCandidates, gameId];
    },
});

/*
|--------------------------------------------------------------------------
| Juegos seleccionados
|--------------------------------------------------------------------------
*/

const selectedGames = computed(() =>
    props.games.filter((game) => form.game_ids.includes(game.id)),
);

/*
|--------------------------------------------------------------------------
| Expansión inicial de cada juego
|--------------------------------------------------------------------------
*/

watch(
    selectedGames,
    (games) => {
        for (const game of games) {
            if (game.id in form.expansion_ids) {
                continue;
            }

            const expansionId =
                game.id === initialGameId
                    ? initialExpansionId
                    : game.planned_expansion_id;

            form.expansion_ids[game.id] = game.expansions.some(
                (expansion) => expansion.id === expansionId,
            )
                ? expansionId
                : null;
        }
    },
    { immediate: true },
);
// Las expansiones iniciales forman parte de los valores de partida.
form.defaults();

/*
|--------------------------------------------------------------------------
| Guardar
|--------------------------------------------------------------------------
*/

watch(
    () => [...form.player_ids],
    (ids) => {
        for (const key of Object.keys(form.winner_player_ids)) {
            const gameId = Number(key);
            const current = form.winner_player_ids[gameId] ?? [];
            form.winner_player_ids[gameId] = current.filter((id) =>
                ids.includes(id),
            );
        }
    },
);

const saveError = ref<HTMLDivElement | null>(null);
const saveConnectionError = ref('');

const handleSaveConnectionError = () => {
    saveConnectionError.value =
        'Comprueba tu conexión y verifica si las partidas ya se han registrado desde la votación.';

    void nextTick(() => {
        saveError.value?.scrollIntoView({ block: 'center' });
        saveError.value?.focus({ preventScroll: true });
    });

    return false;
};

const submit = () => {
    if (
        form.processing ||
        form.game_ids.length === 0 ||
        form.player_ids.length === 0
    )
        return;

    saveConnectionError.value = '';

    form.transform((data) => ({
        ...data,
        expansion_ids: Object.fromEntries(
            data.game_ids.map((gameId) => [
                gameId,
                data.expansion_ids[gameId] ?? null,
            ]),
        ),
        winner_player_ids: Object.fromEntries(
            selectedGames.value
                .filter((game) => !game.uses_team_result)
                .map((game) => [
                    game.id,
                    data.winner_player_ids[game.id] ?? [],
                ]),
        ),
        team_results: Object.fromEntries(
            selectedGames.value
                .filter((game) => game.uses_team_result)
                .map((game) => [game.id, data.team_results[game.id] ?? null]),
        ),
    })).post(
        props.meetup_return_url
            ? '/plays?from=meetup'
            : `/plays${pollReturnQuery.value}`,
        {
            preserveScroll: 'errors',
            onError: async () => {
                await nextTick();
                saveError.value?.scrollIntoView({ block: 'center' });
                saveError.value?.focus({ preventScroll: true });
            },
            onNetworkError: handleSaveConnectionError,
        },
    );
};

// Desde Inicio se vuelve a Inicio; desde la quedada, a la quedada.
const registerBackLink = computed(() =>
    backLink(
        fromDashboard(page.url)
            ? '/dashboard'
            : (props.meetup_return_url ??
                  `/polls/${props.poll.id}${pollReturnQuery.value}`),
    ),
);

useUnsavedChanges(() => form.isDirty);
</script>

<template>
    <Head title="Registrar partida" />

    <AppLayout>
        <div
            class="clover-premium play-form-premium mx-auto w-full max-w-7xl px-4 py-4 sm:px-6 sm:py-6"
        >
            <!-- VOLVER -->

            <Link
                data-back-link
                :href="registerBackLink.href"
                class="-my-3 inline-block py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                ← {{ registerBackLink.label }}
            </Link>

            <!-- CABECERA -->

            <div class="mt-4">
                <h1
                    class="premium-heading text-2xl font-black tracking-tight sm:text-3xl"
                >
                    Registrar partida
                </h1>

                <p class="mt-2 text-zinc-500 dark:text-zinc-400">
                    {{ poll.name }}
                </p>
            </div>

            <form
                class="mt-5 space-y-5 sm:mt-8 sm:space-y-8"
                @submit.prevent="submit"
            >
                <div
                    class="rounded-2xl border border-violet-200 bg-violet-50 p-5 dark:border-violet-900 dark:bg-violet-950/20"
                >
                    <p
                        v-if="!poll.has_clear_winner"
                        class="mb-2 font-black text-orange-700 dark:text-orange-300"
                    >
                        {{
                            poll.has_recorded_votes
                                ? 'Resultado: empate'
                                : 'No hay votos registrados'
                        }}
                    </p>

                    <p class="font-black text-brand-ink dark:text-violet-300">
                        <PlayingCardsFanIcon
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                            aria-hidden="true"
                        />
                        ¿Qué acabasteis jugando?
                    </p>

                    <p
                        v-if="initialGameId !== null"
                        class="mt-2 text-sm leading-6 text-zinc-600 dark:text-zinc-300"
                    >
                        El ganador está seleccionado. Desmárcalo si no lo
                        jugasteis.
                    </p>
                    <p
                        v-else
                        class="mt-2 text-sm leading-6 text-zinc-600 dark:text-zinc-300"
                    >
                        Selecciona los juegos que jugasteis<template
                            v-if="otherGames.length"
                        >
                            o añade uno fuera de la votación</template
                        >.
                    </p>
                </div>

                <!-- ================================================== -->
                <!-- JUEGO                                              -->
                <!-- ================================================== -->

                <section
                    :inert="form.processing"
                    class="premium-panel rounded-2xl p-4 sm:p-6"
                >
                    <h2 class="text-xl font-bold">Juego jugado</h2>

                    <div v-if="candidates.length" class="mt-5">
                        <h3
                            class="text-sm font-black text-zinc-500 dark:text-zinc-400"
                        >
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
                                :aria-pressed="
                                    isGameSelected(candidate.game.id)
                                "
                                :disabled="
                                    !games.some(
                                        (game) => game.id === candidate.game.id,
                                    )
                                "
                                @click="toggleGame(candidate.game.id)"
                            >
                                <span
                                    class="flex h-24 w-[4.75rem] shrink-0 items-center justify-center overflow-hidden rounded-xl bg-zinc-100 p-1.5 sm:h-28 sm:w-20 dark:bg-zinc-800"
                                >
                                    <img
                                        v-if="
                                            coverFor(candidate.game.id) &&
                                            !brokenCoverIds.includes(
                                                candidate.game.id,
                                            )
                                        "
                                        :src="
                                            coverFor(candidate.game.id) ??
                                            undefined
                                        "
                                        :alt="`Portada de ${candidate.game.name}`"
                                        loading="lazy"
                                        class="h-full w-full object-contain transition-transform duration-200 group-hover:scale-105 motion-reduce:transition-none"
                                        @error="
                                            markCoverAsBroken(candidate.game.id)
                                        "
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
                                                (game) =>
                                                    game.id ===
                                                    candidate.game.id,
                                            )
                                        "
                                        class="mt-2 block text-sm text-zinc-500 dark:text-zinc-400"
                                    >
                                        Este juego está inactivo o ya no
                                        pertenece a tus colecciones.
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

                    <div
                        v-if="showAllCandidates || !candidates.length"
                        class="mt-6"
                    >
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

                    <InputError :message="form.errors.game_ids" />
                </section>

                <!-- ================================================== -->
                <!-- EXPANSIÓN                                          -->
                <!-- ================================================== -->

                <!-- Solo si algún juego elegido tiene expansiones. -->
                <section
                    :inert="form.processing"
                    v-if="selectedGames.some((game) => game.expansions.length)"
                    class="premium-panel rounded-2xl p-4 sm:p-6"
                >
                    <h2 class="text-xl font-bold">Expansiones jugadas</h2>

                    <div
                        v-for="game in selectedGames.filter(
                            (game) => game.expansions.length,
                        )"
                        :key="game.id"
                        class="mt-5"
                    >
                        <label
                            :for="`played-expansion-${game.id}`"
                            class="block text-sm font-bold"
                        >
                            {{ game.name }}

                            <span
                                class="font-normal text-zinc-500 dark:text-zinc-400"
                            >
                                (opcional)
                            </span>
                        </label>

                        <select
                            :id="`played-expansion-${game.id}`"
                            v-model="form.expansion_ids[game.id]"
                            :disabled="!game.expansions.length"
                            class="premium-control mt-2 min-h-11 w-full min-w-0 rounded-xl px-3 py-3 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <option :value="null">Sin expansión</option>

                            <option
                                v-for="expansion in game.expansions"
                                :key="expansion.id"
                                :value="expansion.id"
                            >
                                {{ expansion.name }}
                            </option>
                        </select>

                        <p
                            v-if="!game.expansions.length"
                            class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
                        >
                            Este juego no tiene expansiones activas.
                        </p>
                    </div>

                    <InputError :message="form.errors.expansion_ids" />
                </section>

                <!-- ================================================== -->
                <!-- FECHA                                              -->
                <!-- ================================================== -->

                <section
                    :inert="form.processing"
                    class="premium-panel rounded-2xl p-4 sm:p-6"
                >
                    <label for="play-date" class="font-bold">
                        Fecha de la partida
                    </label>

                    <p
                        v-if="initial_played_at"
                        id="play-date-hint"
                        class="premium-metadata mt-1 text-sm"
                    >
                        Hemos puesto la fecha prevista. Puedes cambiarla si
                        jugasteis otro día.
                    </p>

                    <input
                        v-model="form.played_at"
                        id="play-date"
                        type="date"
                        :aria-describedby="
                            initial_played_at ? 'play-date-hint' : undefined
                        "
                        class="premium-control mt-3 min-h-11 w-full min-w-0 rounded-xl px-3 py-3 [color-scheme:light] dark:[color-scheme:dark]"
                    />

                    <InputError :message="form.errors.played_at" />
                </section>

                <!-- ================================================== -->
                <!-- JUGADORES                                          -->
                <!-- ================================================== -->

                <section
                    :inert="form.processing"
                    class="premium-panel rounded-2xl p-4 sm:p-6"
                >
                    <h2 class="text-xl font-bold">Participantes</h2>

                    <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                        Los participantes de la votación vienen marcados. Puedes
                        añadir otros jugadores habituales o desmarcar a quienes
                        no jugaron.
                    </p>

                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        <label
                            v-for="participant in players"
                            :key="participant.id"
                            class="cursor-pointer"
                        >
                            <input
                                v-model="form.player_ids"
                                type="checkbox"
                                :value="participant.id"
                                class="peer sr-only"
                            />

                            <div
                                class="flex min-h-14 items-center justify-between gap-3 rounded-xl border-2 border-zinc-200 p-4 font-semibold transition-[transform,border-color,background-color,box-shadow] duration-200 peer-checked:border-brand peer-checked:bg-violet-50 peer-checked:ring-2 peer-checked:ring-brand/20 peer-focus-visible:ring-4 peer-focus-visible:ring-violet-400/40 hover:-translate-y-0.5 hover:border-violet-400 hover:shadow-[0_8px_20px_rgba(82,0,255,0.10)] motion-reduce:transform-none motion-reduce:transition-none dark:border-zinc-800 dark:peer-checked:bg-violet-950/30"
                            >
                                <span
                                    :class="playerNameColor(participant.name)"
                                    class="inline-flex min-w-0 items-center gap-2"
                                >
                                    <MeepleIcon
                                        class="h-4 w-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span class="min-w-0 break-words">{{
                                        participant.name
                                    }}</span>
                                </span>
                                <span
                                    v-if="
                                        form.player_ids.includes(participant.id)
                                    "
                                    aria-hidden="true"
                                    class="shrink-0 rounded-full bg-brand px-2 py-0.5 text-xs font-bold text-white"
                                    >✓</span
                                >
                            </div>
                        </label>
                    </div>

                    <InputError :message="form.errors.player_ids" />
                </section>

                <div
                    :inert="form.processing"
                    v-if="selectedGames.length"
                    class="space-y-4"
                >
                    <template v-for="game in selectedGames" :key="game.id">
                        <PlayTeamResultPicker
                            v-if="game.uses_team_result"
                            :model-value="form.team_results[game.id] ?? null"
                            :heading="`Resultado de ${game.name}`"
                            @update:model-value="
                                form.team_results[game.id] = $event
                            "
                        />
                        <PlayWinnersPicker
                            v-else
                            :players="players"
                            :participant-ids="form.player_ids"
                            :model-value="form.winner_player_ids[game.id] ?? []"
                            :heading="`Ganadores de ${game.name}`"
                            @update:model-value="
                                (ids: number[]) =>
                                    (form.winner_player_ids[game.id] = ids)
                            "
                        />
                    </template>
                </div>

                <InputError
                    :message="
                        form.errors.winner_player_ids ||
                        form.errors.team_results
                    "
                />

                <!-- ================================================== -->
                <!-- NOTAS                                              -->
                <!-- ================================================== -->

                <section
                    :inert="form.processing"
                    class="premium-panel rounded-2xl p-4 sm:p-6"
                >
                    <label for="play-notes" class="font-bold"> Notas </label>

                    <textarea
                        id="play-notes"
                        v-model="form.notes"
                        rows="4"
                        class="premium-control mt-3 w-full min-w-0 rounded-xl px-3 py-3"
                        placeholder="Ej: Partida muy ajustada..."
                    />

                    <InputError :message="form.errors.notes" />
                </section>

                <!-- ================================================== -->
                <!-- GUARDAR                                            -->
                <!-- ================================================== -->

                <ul
                    v-if="selectedGames.length"
                    aria-label="Juegos que se registrarán"
                    class="flex flex-wrap gap-2"
                >
                    <li
                        v-for="game in selectedGames"
                        :key="game.id"
                        class="max-w-full min-w-0 rounded-xl bg-zinc-100 px-3 py-2 text-sm font-semibold break-words text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                    >
                        {{ game.name }}
                    </li>
                </ul>

                <div
                    v-if="form.hasErrors || saveConnectionError"
                    ref="saveError"
                    tabindex="-1"
                >
                    <AlertError
                        :title="
                            saveConnectionError
                                ? 'No se ha podido confirmar el guardado'
                                : 'No se ha podido registrar la partida'
                        "
                        :errors="[
                            ...Object.values(form.errors),
                            ...(saveConnectionError
                                ? [saveConnectionError]
                                : []),
                        ]"
                    />
                </div>

                <p role="status" class="sr-only">
                    {{ form.processing ? 'Guardando la partida…' : '' }}
                </p>

                <p
                    v-if="
                        !form.processing &&
                        (form.game_ids.length === 0 ||
                            form.player_ids.length === 0)
                    "
                    aria-live="polite"
                    class="mb-3 text-sm text-zinc-600 dark:text-zinc-400"
                >
                    {{
                        form.game_ids.length === 0 &&
                        form.player_ids.length === 0
                            ? 'Selecciona al menos un juego y un jugador.'
                            : form.game_ids.length === 0
                              ? 'Selecciona al menos un juego.'
                              : 'Selecciona al menos un jugador.'
                    }}
                </p>

                <button
                    type="submit"
                    :disabled="
                        form.processing ||
                        form.game_ids.length === 0 ||
                        form.player_ids.length === 0
                    "
                    class="play-premium-submit w-full rounded-2xl bg-brand px-6 py-4 text-lg font-black text-white shadow-[0_12px_28px_rgba(82,0,255,0.18)] transition-[background-color,transform,box-shadow] duration-200 hover:-translate-y-0.5 hover:bg-brand-hover hover:shadow-[0_14px_32px_rgba(82,0,255,0.28)] focus-visible:ring-4 focus-visible:ring-violet-400/40 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:translate-y-0 motion-reduce:transform-none motion-reduce:transition-none"
                >
                    {{
                        form.processing
                            ? 'Guardando...'
                            : form.game_ids.length > 1
                              ? `Registrar ${form.game_ids.length} partidas`
                              : 'Registrar partida'
                    }}
                </button>
            </form>
        </div>
        <ScrollToTopProgress
            :remember-position="false"
            compact-on-mobile
            hide-near-bottom
            :hide-near-bottom-distance="96"
        />
    </AppLayout>
</template>
