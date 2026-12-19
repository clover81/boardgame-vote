<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLink, fromDashboard } from '@/lib/back-link';
import { getPollBackPath } from '@/lib/poll-return';
import { today } from '@/lib/local-date';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerNameColor } from '@/lib/player-colors';
import { computed, nextTick, ref, watch } from 'vue';

import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import AlertError from '@/components/AlertError.vue';
import PlayWinnersPicker from '@/components/PlayWinnersPicker.vue';
import PlayTeamResultPicker from '@/components/PlayTeamResultPicker.vue';
import type { TeamResult } from '@/lib/play-results';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import PlayPollExpansions from '@/components/play-form/PlayPollExpansions.vue';
import PlayPollGamePicker from '@/components/play-form/PlayPollGamePicker.vue';
import PlayPollIntro from '@/components/play-form/PlayPollIntro.vue';
import { pollOtherGames } from '@/lib/play-form';
import type {
    PlayFormPlayer,
    PlayPollCandidate,
    PlayPollGame,
    PlayPollSummary,
} from '@/types/play-form';

const page = usePage();
const pollReturnQuery = computed(() => {
    const back = getPollBackPath(
        new URLSearchParams(page.url.split('?')[1]).get('back'),
    );

    return back ? `?back=${encodeURIComponent(back)}` : '';
});

interface Defaults {
    game_ids: number[];
    expansion_ids: Record<number, number | null>;
    player_ids: number[];
    played_at: string;
}

const props = defineProps<{
    poll: PlayPollSummary;
    candidates: PlayPollCandidate[];
    players: PlayFormPlayer[];
    games: PlayPollGame[];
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

// Para ofrecer un juego fuera de la votación.
const hasOtherGames = computed(
    () => pollOtherGames(props.games, props.candidates).length > 0,
);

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
                <PlayPollIntro
                    :poll="poll"
                    :winner-preselected="initialGameId !== null"
                    :has-other-games="hasOtherGames"
                />

                <!-- ================================================== -->
                <!-- JUEGO                                              -->
                <!-- ================================================== -->

                <PlayPollGamePicker
                    v-model:game-ids="form.game_ids"
                    :inert="form.processing"
                    :candidates="candidates"
                    :games="games"
                    :initial-game-id="initialGameId"
                    :error="form.errors.game_ids"
                />

                <!-- ================================================== -->
                <!-- EXPANSIÓN                                          -->
                <!-- ================================================== -->

                <!-- Solo si algún juego elegido tiene expansiones. -->
                <PlayPollExpansions
                    v-if="selectedGames.some((game) => game.expansions.length)"
                    v-model:expansion-ids="form.expansion_ids"
                    :inert="form.processing"
                    :selected-games="selectedGames"
                    :error="form.errors.expansion_ids"
                />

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
