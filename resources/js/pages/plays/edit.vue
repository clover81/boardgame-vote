<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLabel } from '@/lib/back-link';
import { playerNameColor } from '@/lib/player-colors';
import { gameSearchTerms, matchesGameName } from '@/lib/search-text';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { computed, nextTick, watch, ref } from 'vue';

import { Head, Link, useForm } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import AlertError from '@/components/AlertError.vue';
import PlayWinnersPicker from '@/components/PlayWinnersPicker.vue';
import PlayTeamResultPicker from '@/components/PlayTeamResultPicker.vue';
import type { TeamResult } from '@/lib/play-results';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import PlayMeetupSelect from '@/components/PlayMeetupSelect.vue';
import type { PlayMeetupOption } from '@/components/PlayMeetupSelect.vue';

interface Expansion {
    id: number;
    name: string;
}

interface Game {
    id: number;
    name: string;
    uses_team_result: boolean;
    image_url: string | null;
    expansions: Expansion[];
}

interface Player {
    id: number;
    name: string;
}

interface Play {
    id: number;
    version: string;
    game_id: number;

    expansion_id: number | null;

    played_at: string;

    notes: string | null;

    player_ids: number[];
    winner_player_ids: number[];
    team_result: TeamResult | null;
    is_manual: boolean;
    meetup_id: number | null;
}

const props = defineProps<{
    play: Play;
    pollReturn: { url: string; back: string | null; from?: 'meetup' } | null;
    gameReturn: string | null;
    games: Game[];
    players: Player[];
    meetupOptions: PlayMeetupOption[];
}>();

/*
|--------------------------------------------------------------------------
| Formulario
|--------------------------------------------------------------------------
*/

const form = useForm({
    play_version: props.play.version,
    game_id: props.play.game_id,

    expansion_id: props.play.expansion_id,

    played_at: props.play.played_at,

    player_ids: [...props.play.player_ids],

    winner_player_ids: [...props.play.winner_player_ids],

    team_result: props.play.team_result,

    notes: props.play.notes ?? '',

    // Solo las partidas manuales cambian de quedada (el servidor ignora el
    // campo en las de una votación).
    meetup_id: props.play.meetup_id,
});

/*
|--------------------------------------------------------------------------
| Juego seleccionado
|--------------------------------------------------------------------------
*/

const selectedGame = computed(
    () => props.games.find((game) => game.id === form.game_id) ?? null,
);

const usesTeamResult = computed(() =>
    Boolean(
        selectedGame.value?.uses_team_result ||
        (form.game_id === props.play.game_id &&
            props.play.team_result !== null),
    ),
);

const availableExpansions = computed(() => {
    return selectedGame.value?.expansions ?? [];
});

// Mostrar solo el juego actual hasta que se solicite cambiarlo.
const isGamePickerOpen = ref(
    !props.games.some((game) => game.id === props.play.game_id),
);
const gameSearch = ref('');
const gameSearchInput = ref<HTMLInputElement | null>(null);
const gamePickerButton = ref<HTMLButtonElement | null>(null);

const toggleGamePicker = async (event: MouseEvent) => {
    isGamePickerOpen.value = !isGamePickerOpen.value;

    if (isGamePickerOpen.value && event.detail === 0) {
        await nextTick();
        gameSearchInput.value?.focus();
    }
};

const visibleGameLimit = ref(12);
const failedGameImages = ref<Record<number, boolean>>({});

const matchingGames = computed(() => {
    const terms = gameSearchTerms(gameSearch.value);
    const matches = props.games.filter((game) =>
        matchesGameName(game.name, terms),
    );

    // El juego de la partida permanece visible al abrir el selector.
    return matches.sort(
        (a, b) => Number(b.id === form.game_id) - Number(a.id === form.game_id),
    );
});
const displayedGames = computed(() =>
    matchingGames.value.slice(0, visibleGameLimit.value),
);
const gameResults = ref<HTMLDivElement | null>(null);

const showMoreGames = async () => {
    const visibleIds = new Set(displayedGames.value.map((game) => game.id));
    visibleGameLimit.value += 12;

    const firstNewGame = displayedGames.value.find(
        (game) => !visibleIds.has(game.id),
    );
    if (!firstNewGame) return;

    await nextTick();
    gameResults.value
        ?.querySelector<HTMLInputElement>(
            `input[data-game-id="${firstNewGame.id}"]`,
        )
        ?.focus();
};

watch(gameSearch, () => {
    visibleGameLimit.value = 12;
});

const finishGameSelection = async () => {
    isGamePickerOpen.value = false;
    gameSearch.value = '';
    visibleGameLimit.value = 12;
    await nextTick();
    gamePickerButton.value?.focus();
};

/*
|--------------------------------------------------------------------------
| Cambio de juego
|--------------------------------------------------------------------------
|
| Solo reseteamos la expansión cuando el usuario
| cambia realmente el juego.
|
*/

let initialGameId = form.game_id;

watch(
    () => form.game_id,
    (newGameId) => {
        if (newGameId !== initialGameId) {
            form.expansion_id = null;
            form.team_result =
                newGameId === props.play.game_id
                    ? props.play.team_result
                    : null;
        }

        initialGameId = newGameId;
    },
);

/*
|--------------------------------------------------------------------------
| Guardar
|--------------------------------------------------------------------------
*/

watch(
    () => [...form.player_ids],
    (ids) => {
        form.winner_player_ids = form.winner_player_ids.filter((id) =>
            ids.includes(id),
        );
    },
);

const preventSearchSubmit = (event: KeyboardEvent) => {
    if (!event.isComposing) {
        event.preventDefault();
    }
};

const saveError = ref<HTMLDivElement | null>(null);
const saveConnectionError = ref('');

const handleSaveConnectionError = () => {
    saveConnectionError.value =
        'Comprueba tu conexión y verifica si los cambios se han guardado antes de volver a intentarlo.';

    void nextTick(() => {
        saveError.value?.scrollIntoView({ block: 'center' });
        saveError.value?.focus({ preventScroll: true });
    });

    return false;
};

const reloadPlay = () => window.location.reload();

const submit = () => {
    if (form.errors.play_version) return;
    if (form.processing || !selectedGame.value || form.player_ids.length === 0)
        return;

    const url = `/plays/${props.play.id}`;
    const query = new URLSearchParams();
    if (props.pollReturn) {
        query.set('from', props.pollReturn.from ?? 'poll');
        if (props.pollReturn.back) query.set('back', props.pollReturn.back);
    } else if (props.gameReturn) {
        query.set('back', props.gameReturn);
    }

    saveConnectionError.value = '';

    form.transform(({ winner_player_ids, team_result, ...data }) =>
        usesTeamResult.value
            ? { ...data, team_result }
            : { ...data, winner_player_ids },
    ).put(query.size ? `${url}?${query}` : url, {
        preserveScroll: 'errors',
        onError: async () => {
            await nextTick();
            saveError.value?.scrollIntoView({ block: 'center' });
            saveError.value?.focus({ preventScroll: true });
        },
        onNetworkError: handleSaveConnectionError,
    });
};

useUnsavedChanges(() => form.isDirty);
</script>

<template>
    <Head title="Editar partida" />

    <AppLayout>
        <div
            class="clover-premium play-form-premium mx-auto w-full max-w-5xl px-4 py-4 sm:px-6 sm:py-6"
        >
            <Link
                data-back-link
                :href="pollReturn?.url ?? gameReturn ?? '/plays'"
                class="-my-3 inline-block py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                ← {{ backLabel(pollReturn?.url ?? gameReturn ?? '/plays') }}
            </Link>

            <!-- CABECERA -->

            <div class="mt-4">
                <h1
                    class="premium-heading text-2xl font-black tracking-tight sm:text-3xl"
                >
                    Editar partida
                </h1>
            </div>

            <form class="mt-6 space-y-5" @submit.prevent="submit">
                <!-- ================================================== -->
                <!-- JUEGO                                              -->
                <!-- ================================================== -->

                <section
                    :inert="form.processing"
                    class="premium-panel rounded-2xl p-4 sm:p-5"
                >
                    <!-- Selector compacto de juego para edicion -->
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div>
                            <h2 class="text-xl font-bold">
                                Juego de la partida
                            </h2>
                            <p
                                class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                            >
                                Conserva el juego actual o elige otro si te
                                equivocaste.
                            </p>
                        </div>
                        <button
                            ref="gamePickerButton"
                            type="button"
                            :aria-expanded="isGamePickerOpen"
                            aria-controls="edit-play-game-picker"
                            class="rounded-xl border border-brand px-4 py-2 text-sm font-bold text-brand-ink transition hover:bg-violet-50 focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none dark:text-highlight-ink dark:hover:bg-violet-950/30"
                            @click="toggleGamePicker"
                        >
                            {{
                                isGamePickerOpen
                                    ? 'Ocultar buscador'
                                    : 'Cambiar juego'
                            }}
                        </button>
                    </div>

                    <div
                        v-if="selectedGame"
                        class="mt-4 flex min-w-0 items-center gap-4 rounded-2xl border border-violet-400/50 bg-violet-50/60 p-3 dark:bg-violet-950/20"
                    >
                        <div
                            class="flex h-28 w-20 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-zinc-100 p-1 dark:bg-zinc-800"
                        >
                            <img
                                v-if="
                                    selectedGame.image_url &&
                                    !failedGameImages[selectedGame.id]
                                "
                                :src="selectedGame.image_url"
                                :alt="`Portada de ${selectedGame.name}`"
                                loading="lazy"
                                class="h-full w-full object-contain"
                                @error="
                                    failedGameImages[selectedGame.id] = true
                                "
                            />
                            <span
                                v-else
                                class="px-1 text-center text-xs text-zinc-500 dark:text-zinc-400"
                                >Sin portada</span
                            >
                        </div>
                        <div class="min-w-0 flex-1">
                            <p
                                class="mb-1 text-xs font-bold tracking-wide text-violet-600 uppercase dark:text-highlight-ink"
                            >
                                Juego seleccionado
                            </p>
                            <p
                                class="text-lg leading-snug font-bold break-words"
                            >
                                {{ selectedGame.name }}
                            </p>
                        </div>
                    </div>
                    <p
                        v-else
                        class="mt-3 text-sm text-amber-700 dark:text-amber-300"
                    >
                        Este juego ya no está disponible en tus colecciones.
                        Selecciona otro.
                    </p>

                    <div
                        v-if="isGamePickerOpen"
                        id="edit-play-game-picker"
                        class="mt-5 border-t border-zinc-200 pt-5 dark:border-zinc-800"
                    >
                        <label
                            for="edit-play-game-search"
                            class="block text-sm font-bold"
                        >
                            Buscar juego en tu colección
                        </label>
                        <input
                            id="edit-play-game-search"
                            ref="gameSearchInput"
                            v-model="gameSearch"
                            @keydown.enter="preventSearchSubmit"
                            type="search"
                            autocomplete="off"
                            placeholder="Escribe el nombre del juego..."
                            class="premium-control mt-2 min-h-11 w-full min-w-0 rounded-xl px-3 py-3"
                        />
                        <p
                            class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
                            aria-live="polite"
                        >
                            {{ matchingGames.length }}
                            {{
                                matchingGames.length === 1
                                    ? 'juego encontrado'
                                    : 'juegos encontrados'
                            }}
                        </p>

                        <div
                            ref="gameResults"
                            class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                        >
                            <label
                                v-for="game in displayedGames"
                                :key="game.id"
                                class="group relative cursor-pointer"
                            >
                                <input
                                    v-model="form.game_id"
                                    type="radio"
                                    :value="game.id"
                                    :data-game-id="game.id"
                                    class="peer sr-only"
                                    @change="finishGameSelection"
                                />
                                <span
                                    class="flex h-full min-w-0 items-center gap-3 rounded-xl border border-zinc-200 bg-white p-2.5 transition-all duration-200 peer-checked:border-brand peer-checked:ring-2 peer-checked:ring-brand peer-focus-visible:ring-2 peer-focus-visible:ring-brand peer-focus-visible:outline-none hover:-translate-y-0.5 hover:border-violet-500 hover:shadow-[0_6px_20px_rgba(82,0,255,0.12)] motion-reduce:transition-none dark:border-zinc-800 dark:bg-zinc-900"
                                >
                                    <span
                                        class="flex h-20 w-14 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800"
                                    >
                                        <img
                                            v-if="
                                                game.image_url &&
                                                !failedGameImages[game.id]
                                            "
                                            :src="game.image_url"
                                            :alt="`Portada de ${game.name}`"
                                            loading="lazy"
                                            class="h-full w-full object-contain"
                                            @error="
                                                failedGameImages[game.id] = true
                                            "
                                        />
                                        <span
                                            v-else
                                            class="text-center text-[10px] text-zinc-500 dark:text-zinc-400"
                                            >Sin portada</span
                                        >
                                    </span>
                                    <span
                                        class="min-w-0 text-sm leading-snug font-semibold break-words"
                                        >{{ game.name }}</span
                                    >
                                </span>
                            </label>
                        </div>

                        <p
                            v-if="matchingGames.length === 0"
                            class="mt-3 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            {{
                                selectedGame
                                    ? 'No hay coincidencias. El juego seleccionado se mantiene.'
                                    : 'No hay coincidencias.'
                            }}
                        </p>
                        <button
                            v-if="matchingGames.length > displayedGames.length"
                            type="button"
                            class="mt-4 w-full rounded-xl border border-violet-500 px-4 py-3 text-sm font-bold text-violet-700 transition hover:bg-violet-50 focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none dark:text-violet-300 dark:hover:bg-violet-950/30"
                            @click="showMoreGames"
                        >
                            Mostrar más juegos ({{
                                matchingGames.length - displayedGames.length
                            }}
                            restantes)
                        </button>
                    </div>

                    <InputError :message="form.errors.game_id" />
                </section>

                <!-- ================================================== -->
                <!-- EXPANSIÓN                                          -->
                <!-- ================================================== -->

                <!-- Expansión y fecha comparten bloque para acortar el formulario. -->
                <section
                    :inert="form.processing"
                    class="premium-panel grid gap-5 rounded-2xl p-4 sm:grid-cols-2 sm:p-5"
                >
                    <div class="min-w-0">
                        <label
                            for="edit-play-expansion"
                            class="block text-sm font-bold"
                        >
                            Expansión jugada

                            <span
                                class="font-normal text-zinc-500 dark:text-zinc-400"
                            >
                                (opcional)
                            </span>
                        </label>

                        <select
                            id="edit-play-expansion"
                            v-model="form.expansion_id"
                            :disabled="
                                !selectedGame || !availableExpansions.length
                            "
                            class="premium-control mt-2 min-h-11 w-full min-w-0 rounded-xl px-3 py-3 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <option :value="null">Sin expansión</option>

                            <option
                                v-for="expansion in availableExpansions"
                                :key="expansion.id"
                                :value="expansion.id"
                            >
                                {{ expansion.name }}
                            </option>
                        </select>

                        <p
                            v-if="selectedGame && !availableExpansions.length"
                            class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
                        >
                            Este juego no tiene expansiones registradas.
                        </p>

                        <InputError :message="form.errors.expansion_id" />
                    </div>

                    <div class="min-w-0">
                        <label
                            for="edit-play-date"
                            class="block text-sm font-bold"
                        >
                            Fecha de la partida
                        </label>

                        <input
                            id="edit-play-date"
                            v-model="form.played_at"
                            type="date"
                            class="premium-control mt-2 min-h-11 w-full min-w-0 rounded-xl px-3 py-3 [color-scheme:light] dark:[color-scheme:dark]"
                        />

                        <InputError :message="form.errors.played_at" />
                    </div>

                    <PlayMeetupSelect
                        v-if="play.is_manual"
                        v-model="form.meetup_id"
                        input-id="edit-play-meetup"
                        :options="meetupOptions"
                        :date="form.played_at"
                        :error="form.errors.meetup_id"
                    />
                </section>

                <!-- PARTICIPANTES -->

                <section
                    :inert="form.processing"
                    class="premium-panel rounded-2xl p-4 sm:p-5"
                >
                    <h2 class="text-xl font-bold">¿Quién jugó?</h2>

                    <div
                        class="mt-4 grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-3"
                    >
                        <label
                            v-for="player in players"
                            :key="player.id"
                            class="cursor-pointer"
                        >
                            <input
                                v-model="form.player_ids"
                                type="checkbox"
                                :value="player.id"
                                class="peer sr-only"
                            />

                            <div
                                class="flex h-full min-h-12 items-center justify-between gap-2 rounded-xl border border-zinc-200 bg-zinc-50 px-3.5 py-2.5 font-semibold text-zinc-900 transition-all duration-200 peer-checked:border-violet-500 peer-checked:bg-violet-50 peer-checked:ring-2 peer-checked:ring-violet-400/40 peer-focus-visible:ring-2 peer-focus-visible:ring-brand hover:-translate-y-0.5 hover:border-violet-400 hover:shadow-sm motion-reduce:transition-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-100 dark:peer-checked:border-violet-400 dark:peer-checked:bg-violet-950/30 dark:hover:border-violet-400"
                            >
                                <span class="min-w-0 break-words"
                                    ><span
                                        :class="[
                                            'inline-flex items-center gap-1.5',
                                            playerNameColor(player.name),
                                        ]"
                                        ><MeepleIcon
                                            class="h-3.5 w-3.5 shrink-0"
                                        />{{ player.name }}</span
                                    ></span
                                >
                                <svg
                                    v-if="form.player_ids.includes(player.id)"
                                    class="ml-auto h-4 w-4 shrink-0 text-brand-ink dark:text-highlight-ink"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2.5"
                                    aria-hidden="true"
                                >
                                    <path
                                        d="m5 12 4 4L19 6"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    />
                                </svg>
                            </div>
                        </label>
                    </div>

                    <InputError :message="form.errors.player_ids" />
                </section>

                <PlayTeamResultPicker
                    :inert="form.processing"
                    v-if="usesTeamResult"
                    v-model="form.team_result"
                />
                <PlayWinnersPicker
                    :inert="form.processing"
                    v-else
                    v-model="form.winner_player_ids"
                    :players="players"
                    :participant-ids="form.player_ids"
                />

                <InputError
                    :message="
                        form.errors.winner_player_ids || form.errors.team_result
                    "
                />

                <!-- NOTAS -->

                <section
                    :inert="form.processing"
                    class="premium-panel rounded-2xl p-4 sm:p-5"
                >
                    <label for="edit-play-notes" class="font-bold">
                        Notas
                    </label>

                    <textarea
                        id="edit-play-notes"
                        v-model="form.notes"
                        rows="4"
                        class="premium-control mt-3 w-full min-w-0 rounded-xl px-3 py-3"
                        placeholder="Notas de la partida..."
                    />

                    <InputError :message="form.errors.notes" />
                </section>

                <!-- GUARDAR -->

                <div
                    v-if="form.hasErrors || saveConnectionError"
                    ref="saveError"
                    tabindex="-1"
                >
                    <AlertError
                        :title="
                            saveConnectionError
                                ? 'No se ha podido confirmar el guardado'
                                : 'No se han podido guardar los cambios'
                        "
                        :errors="[
                            ...Object.values(form.errors),
                            ...(saveConnectionError
                                ? [saveConnectionError]
                                : []),
                        ]"
                    />
                    <button
                        v-if="form.errors.play_version"
                        type="button"
                        class="mt-2 min-h-11 font-bold text-brand-ink"
                        @click="reloadPlay"
                    >
                        Descartar mi edición y ver la partida actual
                    </button>
                </div>

                <p role="status" class="sr-only">
                    {{ form.processing ? 'Guardando la partida…' : '' }}
                </p>

                <!-- En móvil el botón queda siempre a mano sobre la barra inferior. -->
                <div
                    class="sticky bottom-[calc(var(--bottom-nav-offset,0px)+0.5rem)] z-20 -mx-1 rounded-3xl bg-background/90 p-1 backdrop-blur-md sm:static sm:mx-0 sm:bg-transparent sm:p-0 sm:backdrop-blur-none"
                >
                    <p
                        v-if="
                            !form.processing &&
                            (!selectedGame || form.player_ids.length === 0)
                        "
                        aria-live="polite"
                        class="mb-2 px-2 text-sm text-zinc-600 sm:mb-3 sm:px-0 dark:text-zinc-400"
                    >
                        <span v-if="!selectedGame" class="block">
                            Selecciona un juego disponible en tus colecciones.
                        </span>
                        <span v-if="form.player_ids.length === 0" class="block">
                            Selecciona al menos un participante.
                        </span>
                    </p>

                    <button
                        type="submit"
                        :disabled="
                            form.processing ||
                            !!form.errors.play_version ||
                            !selectedGame ||
                            form.player_ids.length === 0
                        "
                        class="play-premium-submit w-full rounded-2xl bg-brand px-6 py-3.5 text-lg font-black text-white transition hover:bg-brand-hover disabled:cursor-not-allowed disabled:opacity-50 sm:py-4"
                    >
                        {{
                            form.processing ? 'Guardando...' : 'Guardar cambios'
                        }}
                    </button>
                </div>
            </form>
        </div>
        <ScrollToTopProgress
            :remember-position="false"
            compact-on-mobile
            hide-on-mobile
            hide-near-bottom
            :hide-near-bottom-distance="96"
        />
    </AppLayout>
</template>
