<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLabel } from '@/lib/back-link';
import { computed, nextTick, watch, ref } from 'vue';

import { Head, Link, useForm } from '@inertiajs/vue3';

import AlertError from '@/components/AlertError.vue';
import PlayWinnersPicker from '@/components/PlayWinnersPicker.vue';
import PlayTeamResultPicker from '@/components/PlayTeamResultPicker.vue';
import type { TeamResult } from '@/lib/play-results';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import PlayMeetupSelect from '@/components/PlayMeetupSelect.vue';
import type { PlayMeetupOption } from '@/components/PlayMeetupSelect.vue';
import PlayEditGamePicker from '@/components/play-form/PlayEditGamePicker.vue';
import PlayNotesField from '@/components/play-form/PlayNotesField.vue';
import PlayParticipantsField from '@/components/play-form/PlayParticipantsField.vue';
import PlaySaveBar from '@/components/play-form/PlaySaveBar.vue';
import PlayResultCarryNotice from '@/components/play-form/PlayResultCarryNotice.vue';
import PlayScoresField from '@/components/play-form/PlayScoresField.vue';
import {
    scoreServerError,
    keepParticipantScores,
    parseScore,
    scoreInput,
    scoreInputs,
    scoresPayload,
} from '@/lib/play-scores';
import { usePlayResultCarry } from '@/composables/usePlayResultCarry';
import type { PlayFormGame, PlayFormPlayer } from '@/types/play-form';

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
    scores: Record<number, number>;
    team_score: number | null;
    // Modalidad ya registrada: equipo (true), individual (false) o ninguna.
    saved_team_mode: boolean | null;
    is_manual: boolean;
    meetup_id: number | null;
}

const props = defineProps<{
    play: Play;
    pollReturn: { url: string; back: string | null; from?: 'meetup' } | null;
    gameReturn: string | null;
    games: PlayFormGame[];
    players: PlayFormPlayer[];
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

    // Puntuaciones opcionales (texto de cada campo; vacío = sin puntos).
    scores: scoreInputs(props.play.scores),
    team_score: scoreInput(props.play.team_score),

    notes: props.play.notes ?? '',

    // Solo las partidas manuales cambian de sesión (el servidor ignora el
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

// Con el mismo juego manda lo ya registrado (puntos individuales, o
// resultado o puntos del equipo), aunque el juego se haya reclasificado;
// si aún no hay nada, o con otro juego, su clasificación actual.
const usesTeamResult = computed(() =>
    form.game_id === props.play.game_id && props.play.saved_team_mode !== null
        ? props.play.saved_team_mode
        : Boolean(selectedGame.value?.uses_team_result),
);

const availableExpansions = computed(() => {
    return selectedGame.value?.expansions ?? [];
});

/*
|--------------------------------------------------------------------------
| Cambio de juego
|--------------------------------------------------------------------------
|
| La expansión no pasa de un juego a otro. Al volver al juego original se
| recupera la que tenía elegida (la guardada, o «Sin expansión» si el
| usuario la quitó a propósito), siempre que siga disponible.
|
*/

let originalExpansionId = props.play.expansion_id;

watch(
    () => form.expansion_id,
    (expansionId) => {
        if (form.game_id === props.play.game_id)
            originalExpansionId = expansionId;
    },
);

const originalExpansionFor = (gameId: number) =>
    props.games
        .find((game) => game.id === gameId)
        ?.expansions.some((expansion) => expansion.id === originalExpansionId)
        ? originalExpansionId
        : null;

let initialGameId = form.game_id;

watch(
    () => form.game_id,
    (newGameId) => {
        if (newGameId !== initialGameId) {
            form.expansion_id =
                newGameId === props.play.game_id
                    ? originalExpansionFor(newGameId)
                    : null;

            // Los puntos no pasan de un juego a otro; al volver al juego
            // original se recuperan los guardados (de quien siga jugando).
            const original = newGameId === props.play.game_id;
            form.scores = original
                ? keepParticipantScores(
                      scoreInputs(props.play.scores),
                      form.player_ids,
                  )
                : {};
            form.team_score = original ? scoreInput(props.play.team_score) : '';
        }

        initialGameId = newGameId;
    },
);

// El resultado no pasa a otro juego sin querer: se ofrece conservarlo (si
// solo se corrige el juego) y volver al original recupera el guardado.
const resultCarry = usePlayResultCarry({
    gameId: () => form.game_id,
    gameName: (id) => props.games.find((game) => game.id === id)?.name ?? null,
    usesTeamResult: () => usesTeamResult.value,
    participantIds: () => form.player_ids,
    read: () => ({
        winners: form.winner_player_ids,
        teamResult: form.team_result,
    }),
    write: ({ winners, teamResult }) => {
        form.winner_player_ids = winners;
        form.team_result = teamResult;
    },
    original: {
        gameId: props.play.game_id,
        result: {
            winners: [...props.play.winner_player_ids],
            teamResult: props.play.team_result,
        },
    },
});

/*
|--------------------------------------------------------------------------
| Guardar
|--------------------------------------------------------------------------
*/

// Quien se desmarca deja de contar, pero se guardan aparte sus puntos y si
// ganó: si se vuelve a marcar con el mismo juego (un toque por error), los
// recupera en lugar de perderlos al guardar.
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
                winner: form.winner_player_ids.includes(id),
            });
        }

        form.winner_player_ids = form.winner_player_ids.filter((id) =>
            ids.includes(id),
        );
        form.scores = keepParticipantScores(form.scores, ids);

        for (const id of ids.filter((id) => !previous.includes(id))) {
            const removed = removedParticipants.get(id);
            removedParticipants.delete(id);
            if (!removed || removed.gameId !== form.game_id) continue;

            if (removed.score !== undefined)
                form.scores = { ...form.scores, [id]: removed.score };
            if (removed.winner && !usesTeamResult.value)
                form.winner_player_ids = [...form.winner_player_ids, id];
        }
    },
);

const saveHints = computed(() => [
    ...(selectedGame.value ? [] : ['un juego de tus colecciones']),
    ...(form.player_ids.length === 0 ? ['quién jugó'] : []),
]);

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

const scoresField = ref<InstanceType<typeof PlayScoresField> | null>(null);
const scoresError = computed(() =>
    scoreServerError(form.errors, ['scores', 'team_score']),
);

const submit = () => {
    if (form.errors.play_version) return;
    if (form.processing || !selectedGame.value || form.player_ids.length === 0)
        return;

    if (scoresField.value?.hasInvalid) {
        void scoresField.value.revealInvalid();
        return;
    }

    const url = `/plays/${props.play.id}`;
    const query = new URLSearchParams();
    if (props.pollReturn) {
        query.set('from', props.pollReturn.from ?? 'poll');
        if (props.pollReturn.back) query.set('back', props.pollReturn.back);
    } else if (props.gameReturn) {
        query.set('back', props.gameReturn);
    }

    saveConnectionError.value = '';

    form.transform(
        ({ winner_player_ids, team_result, scores, team_score, ...data }) =>
            usesTeamResult.value
                ? {
                      ...data,
                      team_mode: true,
                      team_result,
                      team_score: parseScore(team_score) ?? null,
                  }
                : {
                      ...data,
                      team_mode: false,
                      winner_player_ids,
                      scores: scoresPayload(scores, data.player_ids),
                  },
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

        <form
            class="mt-5 space-y-5 sm:mt-8 sm:space-y-8"
            @submit.prevent="submit"
        >
            <!-- ================================================== -->
            <!-- JUEGO                                              -->
            <!-- ================================================== -->

            <PlayEditGamePicker
                v-model:game-id="form.game_id"
                :inert="form.processing"
                :games="games"
                :selected-game="selectedGame"
                :current-game-id="play.game_id"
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
                        :disabled="!selectedGame || !availableExpansions.length"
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
                    <label for="edit-play-date" class="block text-sm font-bold">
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
                    v-model:date="form.played_at"
                    :error="form.errors.meetup_id"
                />
            </section>

            <!-- PARTICIPANTES -->

            <PlayParticipantsField
                v-model:player-ids="form.player_ids"
                :inert="form.processing"
                :players="players"
                heading="¿Quién jugó?"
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

            <PlayScoresField
                ref="scoresField"
                :key="`${form.game_id}-${usesTeamResult}`"
                :error="scoresError"
                v-model:scores="form.scores"
                v-model:team-score="form.team_score"
                :inert="form.processing"
                :players="players"
                :participant-ids="form.player_ids"
                :team="usesTeamResult"
            />

            <!-- NOTAS -->

            <PlayNotesField
                v-model="form.notes"
                :inert="form.processing"
                input-id="edit-play-notes"
                placeholder="Notas de la partida..."
                :error="form.errors.notes"
            />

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
                        ...(saveConnectionError ? [saveConnectionError] : []),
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

            <PlaySaveBar
                :hints="saveHints"
                :disabled="
                    form.processing ||
                    !!form.errors.play_version ||
                    !selectedGame ||
                    form.player_ids.length === 0
                "
                :processing="form.processing"
                label="Guardar cambios"
                processing-label="Guardando..."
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
