<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLabel } from '@/lib/back-link';
import { today } from '@/lib/local-date';
import { computed, nextTick, ref, watch } from 'vue';
import { CalendarHeart, History } from '@lucide/vue';
import PhotoHero from '@/components/PhotoHero.vue';

import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

import AlertError from '@/components/AlertError.vue';
import PlayWinnersPicker from '@/components/PlayWinnersPicker.vue';
import PlayTeamResultPicker from '@/components/PlayTeamResultPicker.vue';
import type { TeamResult } from '@/lib/play-results';
import type { PlayFormGame, PlayFormPlayer } from '@/types/play-form';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import PlayMeetupSelect from '@/components/PlayMeetupSelect.vue';
import PlayManualGamePicker from '@/components/play-form/PlayManualGamePicker.vue';
import PlayNotesField from '@/components/play-form/PlayNotesField.vue';
import PlayParticipantsField from '@/components/play-form/PlayParticipantsField.vue';
import PlaySaveBar from '@/components/play-form/PlaySaveBar.vue';
import PlayResultCarryNotice from '@/components/play-form/PlayResultCarryNotice.vue';
import PlayScoresField from '@/components/play-form/PlayScoresField.vue';
import {
    scoreServerError,
    keepParticipantScores,
    parseScore,
    scoresPayload,
} from '@/lib/play-scores';
import type { ScoreInputs } from '@/lib/play-scores';
import { usePlayResultCarry } from '@/composables/usePlayResultCarry';

const props = defineProps<{
    games: PlayFormGame[];
    players: PlayFormPlayer[];

    selected_game_id: number | null;
    selected_player_id: number | null;
    submissionKey: string;
    // Sesión sin votación para la que se registra la partida.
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

// Inicio, Grupo o Partidas: desde donde se abre el registro y adonde
// vuelve también al guardar.
const listReturnUrl = computed(() =>
    ['/dashboard', '/group', '/plays'].includes(requestedBack.value ?? '')
        ? requestedBack.value
        : null,
);

// Abierto para una sesión desde Inicio: se vuelve a Inicio, aunque la
// partida siga yendo a esa sesión.
const returnsToDashboard = computed(() => requestedBack.value === '/dashboard');

const manualBackHref = computed(
    () =>
        (returnsToDashboard.value ? '/dashboard' : null) ??
        meetupUrl.value ??
        gameReturnUrl.value ??
        playerReturnUrl.value ??
        listReturnUrl.value ??
        '/plays',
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

    // Puntuaciones opcionales (texto de cada campo; vacío = sin puntos).
    scores: {} as ScoreInputs,
    team_score: '',

    notes: '',
});

/*
| Sesión sin votación: se elige a la vista (ver PlayMeetupSelect).
*/
const meetupChoices = computed(() => {
    const options = props.meetupOptions ?? [];

    return props.meetup && !options.some((m) => m.id === props.meetup?.id)
        ? [props.meetup, ...options]
        : options;
});

const playStoreUrl = computed(() => {
    // Abierto desde una sesión, guardar vuelve a ella (el servidor la toma
    // de la partida) o a Inicio si se abrió desde allí; si no, al mismo
    // sitio que «Volver».
    if (meetupUrl.value) {
        return returnsToDashboard.value ? '/plays?back=%2Fdashboard' : '/plays';
    }

    let back = gameReturnUrl.value ?? listReturnUrl.value;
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
            form.expansion_id = null;
            // Los puntos de un juego no valen para otro.
            form.scores = {};
            form.team_score = '';
        }
    },
);

// El resultado del juego anterior no pasa al nuevo sin querer.
const resultCarry = usePlayResultCarry({
    gameId: () => form.game_id,
    gameName: (id) => props.games.find((game) => game.id === id)?.name ?? null,
    usesTeamResult: () => Boolean(selectedGame.value?.uses_team_result),
    participantIds: () => form.player_ids,
    read: () => ({ winners: form.winner_ids, teamResult: form.team_result }),
    write: ({ winners, teamResult }) => {
        form.winner_ids = winners;
        form.team_result = teamResult;
    },
});

/*
|--------------------------------------------------------------------------
| Guardar
|--------------------------------------------------------------------------
*/

// Quien se desmarca deja de contar, pero se guardan aparte sus puntos y si
// ganó: si se vuelve a marcar con el mismo juego (un toque por error), los
// recupera. Igual que al editar una partida.
const removedParticipants = new Map<
    number,
    { gameId: number | null; score: string | undefined; winner: boolean }
>();

watch(
    () => [...form.player_ids],
    (ids, previous) => {
        for (const id of previous.filter((id) => !ids.includes(id))) {
            removedParticipants.set(id, {
                gameId: form.game_id,
                score: form.scores[id],
                winner: form.winner_ids.includes(id),
            });
        }

        form.winner_ids = form.winner_ids.filter((id) => ids.includes(id));
        form.scores = keepParticipantScores(form.scores, ids);

        for (const id of ids.filter((id) => !previous.includes(id))) {
            const removed = removedParticipants.get(id);
            removedParticipants.delete(id);
            if (!removed || removed.gameId !== form.game_id) continue;

            if (removed.score !== undefined)
                form.scores = { ...form.scores, [id]: removed.score };
            if (removed.winner && !selectedGame.value?.uses_team_result)
                form.winner_ids = [...form.winner_ids, id];
        }
    },
);

const saveHints = computed(() => [
    ...(form.game_id === null ? ['el juego'] : []),
    ...(form.player_ids.length === 0 ? ['quién jugó'] : []),
]);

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

const scoresField = ref<InstanceType<typeof PlayScoresField> | null>(null);
const scoresError = computed(() =>
    scoreServerError(form.errors, ['scores', 'team_scores']),
);

const submit = () => {
    if (
        form.processing ||
        form.game_id === null ||
        form.player_ids.length === 0
    )
        return;

    if (scoresField.value?.hasInvalid) {
        void scoresField.value.revealInvalid();
        return;
    }

    saveConnectionError.value = '';

    form.transform(
        ({
            game_id,
            expansion_id,
            winner_ids,
            team_result,
            scores,
            team_score,
            ...data
        }) => ({
            ...data,
            scores:
                game_id !== null && !selectedGame.value?.uses_team_result
                    ? { [game_id]: scoresPayload(scores, data.player_ids) }
                    : {},
            team_scores:
                game_id !== null && selectedGame.value?.uses_team_result
                    ? { [game_id]: parseScore(team_score) ?? null }
                    : {},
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

        <PhotoHero
            class="mt-3"
            title="Registrar partida"
            subtitle="A qué jugasteis, quién jugó y quién ganó."
            kicker="Organizar"
            :icon="History"
        >
            <p
                v-if="meetup"
                class="mt-3 inline-flex max-w-full items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-sm font-bold text-white"
            >
                <CalendarHeart class="size-4 shrink-0" aria-hidden="true" />
                <span class="truncate">Para la sesión {{ meetup.name }}</span>
            </p>
        </PhotoHero>

        <form
            class="mt-3 space-y-5 sm:mt-6 sm:space-y-8"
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
                <!-- Solo si el juego elegido tiene expansiones. -->
                <div v-if="availableExpansions.length" class="min-w-0">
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
                    v-model:date="form.played_at"
                    :error="form.errors.meetup_id"
                />
            </section>

            <!-- ================================================== -->
            <!-- PARTICIPANTES                                      -->
            <!-- ================================================== -->

            <PlayParticipantsField
                v-model:player-ids="form.player_ids"
                :inert="form.processing"
                :players="players"
                heading="¿Quién jugó?"
                description="Selecciona los participantes reales de la partida."
                :error="form.errors.player_ids"
            />

            <PlayResultCarryNotice
                v-if="resultCarry.offer.value"
                :offer="resultCarry.offer.value"
                :players="players"
                @keep="resultCarry.keep"
            />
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

            <PlayScoresField
                v-if="selectedGame"
                ref="scoresField"
                :key="selectedGame.id"
                :error="scoresError"
                v-model:scores="form.scores"
                v-model:team-score="form.team_score"
                :inert="form.processing"
                :players="players"
                :participant-ids="form.player_ids"
                :team="selectedGame.uses_team_result"
            />

            <!-- ================================================== -->
            <!-- NOTAS                                              -->
            <!-- ================================================== -->

            <PlayNotesField
                v-model="form.notes"
                :inert="form.processing"
                input-id="play-notes"
                placeholder="Ej: Primera partida con Matcha, partida muy igualada..."
                :error="form.errors.notes"
            />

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
                        ...(saveConnectionError ? [saveConnectionError] : []),
                    ]"
                />
            </div>

            <PlaySaveBar
                :hints="saveHints"
                :disabled="
                    form.processing ||
                    form.game_id === null ||
                    form.player_ids.length === 0
                "
                :processing="form.processing"
                label="Registrar partida"
                processing-label="Registrando..."
            />
        </form>
    </div>
    <ScrollToTopProgress
        :remember-position="false"
        compact-on-mobile
        hide-on-mobile
        hide-near-bottom
        :hide-near-bottom-distance="96"
    />
</template>
