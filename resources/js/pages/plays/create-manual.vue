<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLabel } from '@/lib/back-link';
import { today } from '@/lib/local-date';
import { playerNameColor } from '@/lib/player-colors';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { computed, nextTick, ref, watch } from 'vue';
import { CalendarHeart } from '@lucide/vue';

import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import AlertError from '@/components/AlertError.vue';
import PlayWinnersPicker from '@/components/PlayWinnersPicker.vue';
import PlayTeamResultPicker from '@/components/PlayTeamResultPicker.vue';
import type { TeamResult } from '@/lib/play-results';
import type { PlayFormGame, PlayFormPlayer } from '@/types/play-form';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import PlayMeetupSelect from '@/components/PlayMeetupSelect.vue';
import PlayManualGamePicker from '@/components/play-form/PlayManualGamePicker.vue';

const props = defineProps<{
    games: PlayFormGame[];
    players: PlayFormPlayer[];

    selected_game_id: number | null;
    selected_player_id: number | null;
    submissionKey: string;
    // Quedada sin votación para la que se registra la partida.
    meetup?: { id: number; name: string; starts_on: string } | null;
    meetupOptions?: { id: number; name: string; starts_on: string }[];
}>();
const currentPage = usePage();

const requestedBack = computed(() =>
    new URLSearchParams(currentPage.url.split('?')[1] ?? '').get('back'),
);

// Solo aceptamos regresar a la ficha del juego preseleccionado.
const gameReturnUrl = computed(() => {
    const back = requestedBack.value;
    if (!back || props.selected_game_id === null) return null;

    const expected = `/games/${props.selected_game_id}`;

    return back === expected || back.startsWith(`${expected}?`) ? back : null;
});

const playerReturnUrl = computed(() => {
    const playerId = props.selected_player_id;
    const back = requestedBack.value;

    return playerId !== null && back === `/players/${playerId}` ? back : null;
});

const meetupUrl = computed(() =>
    props.meetup ? `/meetups/${props.meetup.id}` : null,
);

const manualBackHref = computed(
    () =>
        meetupUrl.value ??
        gameReturnUrl.value ??
        playerReturnUrl.value ??
        (requestedBack.value === '/dashboard' ? '/dashboard' : '/plays'),
);

/*
|--------------------------------------------------------------------------
| Formulario
|--------------------------------------------------------------------------
*/

const form = useForm({
    submission_key: props.submissionKey,
    game_id: props.selected_game_id,

    expansion_id: null as number | null,

    played_at: props.meetup?.starts_on ?? today(),

    meetup_id: props.meetup?.id ?? null,

    player_ids: (props.selected_player_id !== null
        ? [props.selected_player_id]
        : []) as number[],

    winner_ids: [] as number[],

    team_result: null as TeamResult | null,

    notes: '',
});

/*
| Quedada sin votación: se elige a la vista (ver PlayMeetupSelect).
*/
const meetupChoices = computed(() => {
    const options = props.meetupOptions ?? [];

    return props.meetup && !options.some((m) => m.id === props.meetup?.id)
        ? [props.meetup, ...options]
        : options;
});

const playStoreUrl = computed(() => {
    let back =
        gameReturnUrl.value ??
        (requestedBack.value === '/plays' ? '/plays' : null);
    const playerId = props.selected_player_id;
    if (playerReturnUrl.value && playerId !== null) {
        back = form.player_ids.includes(playerId)
            ? playerReturnUrl.value
            : '/plays';
    }

    return back ? `/plays?back=${encodeURIComponent(back)}` : '/plays';
});

/*
|--------------------------------------------------------------------------
| Juego seleccionado
|--------------------------------------------------------------------------
*/

const selectedGame = computed(
    () => props.games.find((game) => game.id === form.game_id) ?? null,
);

/*
|--------------------------------------------------------------------------
| Expansiones disponibles
|--------------------------------------------------------------------------
*/

const availableExpansions = computed(() => {
    return selectedGame.value?.expansions ?? [];
});

/*
|--------------------------------------------------------------------------
| Cambio de juego
|--------------------------------------------------------------------------
*/

watch(
    () => form.game_id,
    (newGameId, oldGameId) => {
        if (oldGameId !== null && newGameId !== oldGameId) {
            form.team_result = null;
            form.expansion_id = null;
        }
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
        form.winner_ids = form.winner_ids.filter((id) => ids.includes(id));
    },
);

const saveError = ref<HTMLDivElement | null>(null);
const saveConnectionError = ref('');

const handleSaveConnectionError = () => {
    saveConnectionError.value =
        'Comprueba tu conexión y vuelve a intentarlo desde este mismo formulario. Si la partida ya estaba registrada, no se duplicará.';

    void nextTick(() => {
        saveError.value?.scrollIntoView({ block: 'center' });
        saveError.value?.focus({ preventScroll: true });
    });

    return false;
};

const submit = () => {
    if (
        form.processing ||
        form.game_id === null ||
        form.player_ids.length === 0
    )
        return;

    saveConnectionError.value = '';

    form.transform(
        ({ game_id, expansion_id, winner_ids, team_result, ...data }) => ({
            ...data,
            game_ids: game_id === null ? [] : [game_id],
            expansion_ids: game_id === null ? {} : { [game_id]: expansion_id },
            winner_player_ids:
                game_id !== null && !selectedGame.value?.uses_team_result
                    ? { [game_id]: winner_ids }
                    : {},
            team_results:
                game_id !== null && selectedGame.value?.uses_team_result
                    ? { [game_id]: team_result }
                    : {},
        }),
    ).post(playStoreUrl.value, {
        preserveScroll: 'errors',
        onError: async (errors) => {
            const gameError = errors.game_ids ?? errors['game_ids.0'];
            if (gameError) {
                form.setError('game_id', gameError);
            }

            const expansionError =
                errors.expansion_ids ?? errors[`expansion_ids.${form.game_id}`];
            if (expansionError) {
                form.setError('expansion_id', expansionError);
            }

            const teamError =
                errors.team_results ?? errors[`team_results.${form.game_id}`];
            if (teamError) {
                form.setError('team_result', teamError);
            }

            const winnerError = errors.winner_player_ids;

            if (winnerError) {
                form.setError('winner_ids', winnerError);
            }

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
    <Head title="Registrar partida" />

    <AppLayout>
        <div
            class="clover-premium play-form-premium mx-auto w-full max-w-7xl px-4 py-4 sm:px-6 sm:py-6"
        >
            <!-- VOLVER -->

            <Link
                data-back-link
                :href="manualBackHref"
                class="-my-3 inline-block py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                ← {{ backLabel(manualBackHref) }}
            </Link>

            <!-- CABECERA -->

            <div class="mt-4">
                <h1
                    class="premium-heading text-2xl font-black tracking-tight sm:text-3xl"
                >
                    Registrar partida
                </h1>
                <p
                    v-if="meetup"
                    class="mt-2 inline-flex max-w-full items-center gap-1.5 rounded-full bg-brand/10 px-3 py-1 text-sm font-bold text-brand-ink dark:bg-highlight/10 dark:text-highlight-ink"
                >
                    <CalendarHeart class="size-4 shrink-0" aria-hidden="true" />
                    <span class="truncate"
                        >Para la quedada {{ meetup.name }}</span
                    >
                </p>
            </div>

            <form
                class="mt-5 space-y-5 sm:mt-8 sm:space-y-8"
                @submit.prevent="submit"
            >
                <!-- ================================================== -->
                <!-- JUEGO                                              -->
                <!-- ================================================== -->

                <PlayManualGamePicker
                    v-model:game-id="form.game_id"
                    :inert="form.processing"
                    :games="games"
                    :error="form.errors.game_id"
                />

                <!-- ================================================== -->
                <!-- EXPANSIÓN                                          -->
                <!-- ================================================== -->

                <!-- Expansión y fecha comparten bloque para acortar el formulario. -->
                <section
                    :inert="form.processing"
                    class="premium-panel grid gap-5 rounded-2xl p-4 sm:grid-cols-2 sm:p-6"
                >
                    <div class="min-w-0">
                        <label
                            for="played-expansion"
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
                            id="played-expansion"
                            v-model="form.expansion_id"
                            :disabled="
                                !form.game_id || !availableExpansions.length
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
                            v-if="form.game_id && !availableExpansions.length"
                            class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
                        >
                            Este juego no tiene expansiones activas.
                        </p>

                        <InputError :message="form.errors.expansion_id" />
                    </div>

                    <div class="min-w-0">
                        <label for="play-date" class="block text-sm font-bold">
                            Fecha de la partida
                        </label>

                        <input
                            v-model="form.played_at"
                            id="play-date"
                            type="date"
                            class="premium-control mt-2 min-h-11 w-full min-w-0 rounded-xl px-3 py-3 [color-scheme:light] dark:[color-scheme:dark]"
                        />

                        <InputError :message="form.errors.played_at" />
                    </div>

                    <PlayMeetupSelect
                        v-model="form.meetup_id"
                        :options="meetupChoices"
                        :date="form.played_at"
                        :error="form.errors.meetup_id"
                    />
                </section>

                <!-- ================================================== -->
                <!-- PARTICIPANTES                                      -->
                <!-- ================================================== -->

                <section
                    :inert="form.processing"
                    class="premium-panel rounded-2xl p-4 sm:p-6"
                >
                    <h2 class="text-xl font-bold">¿Quién jugó?</h2>

                    <p
                        v-if="players.length"
                        class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                    >
                        Selecciona los participantes reales de la partida.
                    </p>

                    <div
                        v-if="players.length"
                        class="mt-4 grid grid-cols-2 gap-2 sm:mt-5 sm:gap-3"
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
                                class="flex h-full min-h-12 items-center justify-between gap-2 rounded-xl border-2 border-zinc-200 bg-white px-3 py-2.5 font-semibold text-zinc-900 shadow-sm transition-[transform,border-color,background-color,box-shadow] duration-200 peer-checked:border-brand peer-checked:bg-violet-50 peer-checked:ring-2 peer-checked:ring-brand/20 peer-focus-visible:ring-4 peer-focus-visible:ring-violet-400/40 hover:-translate-y-0.5 hover:border-violet-400 hover:shadow-[0_8px_20px_rgba(82,0,255,0.10)] motion-reduce:transform-none motion-reduce:transition-none sm:min-h-14 sm:gap-3 sm:p-4 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-100 dark:peer-checked:bg-violet-950/30"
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
                                <span
                                    v-if="form.player_ids.includes(player.id)"
                                    class="shrink-0 rounded-full bg-brand px-2 py-0.5 text-xs font-bold text-white"
                                >
                                    ✓
                                </span>
                            </div>
                        </label>
                    </div>

                    <div v-else class="mt-3">
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">
                            Añade o reactiva un jugador para poder
                            seleccionarlo.
                        </p>
                        <Link
                            href="/players"
                            class="mt-1 inline-flex min-h-11 items-center rounded text-sm font-bold text-brand-ink underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 dark:text-highlight-ink"
                        >
                            Gestionar jugadores
                        </Link>
                    </div>

                    <InputError :message="form.errors.player_ids" />
                </section>

                <PlayTeamResultPicker
                    :inert="form.processing"
                    v-if="selectedGame?.uses_team_result"
                    v-model="form.team_result"
                />
                <PlayWinnersPicker
                    :inert="form.processing"
                    v-else
                    v-model="form.winner_ids"
                    :players="players"
                    :participant-ids="form.player_ids"
                />

                <InputError
                    :message="form.errors.winner_ids || form.errors.team_result"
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
                        placeholder="Ej: Primera partida con Matcha, partida muy igualada..."
                    ></textarea>

                    <InputError :message="form.errors.notes" />
                </section>

                <!-- ================================================== -->
                <!-- GUARDAR                                            -->
                <!-- ================================================== -->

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

                <!-- En móvil el botón queda siempre a mano sobre la barra inferior. -->
                <div
                    class="sticky bottom-[calc(var(--bottom-nav-offset,0px)+0.5rem)] z-20 -mx-1 rounded-3xl bg-background/90 p-1 backdrop-blur-md sm:static sm:mx-0 sm:bg-transparent sm:p-0 sm:backdrop-blur-none"
                >
                    <p
                        v-if="
                            !form.processing &&
                            (form.game_id === null ||
                                form.player_ids.length === 0)
                        "
                        aria-live="polite"
                        class="mb-2 px-2 text-sm text-zinc-600 sm:mb-3 sm:px-0 dark:text-zinc-400"
                    >
                        {{
                            form.game_id === null &&
                            form.player_ids.length === 0
                                ? 'Selecciona al menos un juego y un jugador.'
                                : form.game_id === null
                                  ? 'Selecciona al menos un juego.'
                                  : 'Selecciona al menos un jugador.'
                        }}
                    </p>

                    <button
                        type="submit"
                        :disabled="
                            form.processing ||
                            form.game_id === null ||
                            form.player_ids.length === 0
                        "
                        class="play-premium-submit w-full rounded-2xl bg-brand px-6 py-3.5 text-lg font-black text-white shadow-[0_12px_28px_rgba(82,0,255,0.18)] transition-[background-color,transform,box-shadow] duration-200 hover:-translate-y-0.5 hover:bg-brand-hover hover:shadow-[0_14px_32px_rgba(82,0,255,0.28)] focus-visible:ring-4 focus-visible:ring-violet-400/40 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0 motion-reduce:transform-none motion-reduce:transition-none sm:py-4"
                    >
                        {{
                            form.processing
                                ? 'Registrando...'
                                : 'Registrar partida'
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
