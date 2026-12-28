<script setup lang="ts">
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { backLink, fromDashboard } from '@/lib/back-link';
import { getPollBackPath } from '@/lib/poll-return';
import { today } from '@/lib/local-date';
import { computed, nextTick, ref, watch } from 'vue';

import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

import AlertError from '@/components/AlertError.vue';
import PlayWinnersPicker from '@/components/PlayWinnersPicker.vue';
import PlayTeamResultPicker from '@/components/PlayTeamResultPicker.vue';
import type { TeamResult } from '@/lib/play-results';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import PlayPollExpansions from '@/components/play-form/PlayPollExpansions.vue';
import PlayPollGamePicker from '@/components/play-form/PlayPollGamePicker.vue';
import PlayPollIntro from '@/components/play-form/PlayPollIntro.vue';
import PlayNotesField from '@/components/play-form/PlayNotesField.vue';
import PlayParticipantsField from '@/components/play-form/PlayParticipantsField.vue';
import PlaySaveBar from '@/components/play-form/PlaySaveBar.vue';
import PlayScoresField from '@/components/play-form/PlayScoresField.vue';
import {
    scoreServerError,
    keepParticipantScores,
    parseScore,
    scoresPayload,
} from '@/lib/play-scores';
import type { ScoreInputs } from '@/lib/play-scores';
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

    // Puntuaciones opcionales de cada juego, por separado.
    scores: {} as Record<number, ScoreInputs>,
    team_scores: {} as Record<number, string>,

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

// Quien se desmarca deja de contar, pero se guardan aparte sus puntos y en
// qué juegos ganó: si se vuelve a marcar (un toque por error), los recupera
// en los juegos que sigan marcados. Igual que al editar una partida.
const removedParticipants = new Map<
    number,
    { scores: Record<number, string>; winnerGameIds: number[] }
>();

watch(
    () => [...form.player_ids],
    (ids, previous) => {
        for (const id of previous.filter((id) => !ids.includes(id))) {
            removedParticipants.set(id, {
                scores: Object.fromEntries(
                    Object.entries(form.scores).flatMap(([gameId, scores]) =>
                        scores[id] === undefined ? [] : [[gameId, scores[id]]],
                    ),
                ),
                winnerGameIds: Object.entries(form.winner_player_ids)
                    .filter(([, winners]) => winners.includes(id))
                    .map(([gameId]) => Number(gameId)),
            });
        }

        for (const key of Object.keys(form.winner_player_ids)) {
            const gameId = Number(key);
            const current = form.winner_player_ids[gameId] ?? [];
            form.winner_player_ids[gameId] = current.filter((id) =>
                ids.includes(id),
            );
        }
        for (const key of Object.keys(form.scores)) {
            const gameId = Number(key);
            form.scores[gameId] = keepParticipantScores(
                form.scores[gameId] ?? {},
                ids,
            );
        }

        for (const id of ids.filter((id) => !previous.includes(id))) {
            const removed = removedParticipants.get(id);
            removedParticipants.delete(id);
            if (!removed) continue;

            for (const [key, score] of Object.entries(removed.scores)) {
                const gameId = Number(key);
                if (!form.game_ids.includes(gameId)) continue;
                form.scores[gameId] = { ...form.scores[gameId], [id]: score };
            }
            for (const gameId of removed.winnerGameIds) {
                if (!form.game_ids.includes(gameId)) continue;
                form.winner_player_ids[gameId] = [
                    ...(form.winner_player_ids[gameId] ?? []),
                    id,
                ];
            }
        }
    },
);

// Al quitar un juego se descartan sus puntos: si se vuelve a marcar,
// empieza sin puntuaciones.
watch(
    () => [...form.game_ids],
    (ids) => {
        // Tampoco vuelven con quien se desmarcó: el juego empieza de cero.
        for (const removed of removedParticipants.values()) {
            for (const key of Object.keys(removed.scores))
                if (!ids.includes(Number(key)))
                    delete removed.scores[Number(key)];
            removed.winnerGameIds = removed.winnerGameIds.filter((id) =>
                ids.includes(id),
            );
        }
        form.scores = Object.fromEntries(
            Object.entries(form.scores).filter(([id]) =>
                ids.includes(Number(id)),
            ),
        );
        form.team_scores = Object.fromEntries(
            Object.entries(form.team_scores).filter(([id]) =>
                ids.includes(Number(id)),
            ),
        );
    },
);

// Un bloque de puntuaciones por juego, para abrir el que tenga el error.
const scoresFields: Record<number, InstanceType<typeof PlayScoresField>> = {};
const setScoresField = (gameId: number, field: unknown) => {
    if (field) {
        scoresFields[gameId] = field as InstanceType<typeof PlayScoresField>;
    } else {
        delete scoresFields[gameId];
    }
};
const scoresErrorFor = (gameId: number) =>
    scoreServerError(form.errors, [
        `scores.${gameId}`,
        `team_scores.${gameId}`,
    ]);
const generalScoresError = computed(
    () => form.errors.scores || form.errors.team_scores,
);

/*
|--------------------------------------------------------------------------
| Fecha, participantes y notas
|--------------------------------------------------------------------------
| Plegados en una línea cuando ya vienen de la votación. Se abren solos si
| falta quién jugó o si el servidor devuelve un error de alguno de ellos.
*/

const detailsOpen = ref(form.player_ids.length === 0);

const openDetails = async () => {
    detailsOpen.value = true;
    await nextTick();
    document.getElementById('play-date')?.focus();
};

watch(
    () => [form.errors.played_at, form.errors.player_ids, form.errors.notes],
    (messages) => {
        if (messages.some(Boolean)) detailsOpen.value = true;
    },
);

const detailsSummary = computed(() => {
    const [year, month, day] = form.played_at.split('-').map(Number);
    const date =
        year && month && day
            ? new Intl.DateTimeFormat('es-ES', {
                  weekday: 'short',
                  day: 'numeric',
                  month: 'short',
              }).format(new Date(year, month - 1, day))
            : 'Sin fecha';
    const count = form.player_ids.length;
    const players = `${count} ${count === 1 ? 'participante' : 'participantes'}`;

    return [date, players, form.notes.trim() ? 'con notas' : 'sin notas'].join(
        ' · ',
    );
});

const saveHints = computed(() => [
    ...(form.game_ids.length === 0 ? ['el juego'] : []),
    ...(form.player_ids.length === 0 ? ['quién jugó'] : []),
]);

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

    // Se abre el bloque del primer juego (en orden) con un valor no válido.
    const invalid = selectedGames.value
        .map((game) => scoresFields[game.id])
        .find((field) => field?.hasInvalid);
    if (invalid) {
        void invalid.revealInvalid();
        return;
    }

    saveConnectionError.value = '';

    form.transform((data) => ({
        ...data,
        scores: Object.fromEntries(
            selectedGames.value
                .filter((game) => !game.uses_team_result)
                .map((game) => [
                    game.id,
                    scoresPayload(data.scores[game.id] ?? {}, data.player_ids),
                ]),
        ),
        team_scores: Object.fromEntries(
            selectedGames.value
                .filter((game) => game.uses_team_result)
                .map((game) => [
                    game.id,
                    parseScore(data.team_scores[game.id]) ?? null,
                ]),
        ),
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
        // Guardar vuelve adonde lleva «Volver».
        fromDashboard(page.url)
            ? '/plays?from=dashboard'
            : props.meetup_return_url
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

// Desde Inicio se vuelve a Inicio; desde la sesión, a la sesión.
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
            <!-- Con el ganador ya marcado sobra la explicación: el juego
                 está a la vista y se pasa directamente a quién ganó. -->
            <PlayPollIntro
                v-if="initialGameId === null"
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
            <!-- QUIÉN GANÓ Y PUNTOS                                -->
            <!-- ================================================== -->

            <!-- Justo después del juego: es lo que se viene a apuntar. -->
            <div
                :inert="form.processing"
                v-if="selectedGames.length"
                class="space-y-4"
            >
                <template v-for="game in selectedGames" :key="game.id">
                    <PlayTeamResultPicker
                        v-if="game.uses_team_result"
                        :model-value="form.team_results[game.id] ?? null"
                        :heading="
                            selectedGames.length > 1
                                ? `Resultado de ${game.name}`
                                : '¿Cómo acabó la partida?'
                        "
                        @update:model-value="
                            form.team_results[game.id] = $event
                        "
                    />
                    <PlayWinnersPicker
                        v-else
                        :players="players"
                        :participant-ids="form.player_ids"
                        :model-value="form.winner_player_ids[game.id] ?? []"
                        :heading="
                            selectedGames.length > 1
                                ? `¿Quién ganó ${game.name}?`
                                : '¿Quién ganó?'
                        "
                        @update:model-value="
                            (ids: number[]) =>
                                (form.winner_player_ids[game.id] = ids)
                        "
                    />
                    <PlayScoresField
                        :ref="(field) => setScoresField(game.id, field)"
                        :error="scoresErrorFor(game.id)"
                        :players="players"
                        :participant-ids="form.player_ids"
                        :team="game.uses_team_result"
                        :game-name="game.name"
                        :scores="form.scores[game.id] ?? {}"
                        :team-score="form.team_scores[game.id] ?? ''"
                        @update:scores="form.scores[game.id] = $event"
                        @update:team-score="form.team_scores[game.id] = $event"
                    />
                </template>
            </div>

            <InputError
                :message="
                    form.errors.winner_player_ids ||
                    form.errors.team_results ||
                    generalScoresError
                "
            />

            <!-- ================================================== -->
            <!-- FECHA, PARTICIPANTES Y NOTAS                       -->
            <!-- ================================================== -->

            <!-- Vienen de la votación y casi nunca cambian: se resumen en
                 una línea y se abren con «Cambiar». -->
            <section
                v-if="!detailsOpen"
                data-play-details-summary
                class="premium-panel rounded-2xl p-4 sm:p-6"
            >
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="font-bold">Fecha, participantes y notas</h2>
                        <p class="premium-metadata mt-1 text-sm">
                            {{ detailsSummary }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="premium-outline inline-flex min-h-11 shrink-0 items-center rounded-xl px-4 text-sm font-bold"
                        aria-controls="play-details"
                        aria-expanded="false"
                        aria-label="Cambiar fecha, participantes o notas"
                        @click="openDetails"
                    >
                        Cambiar
                    </button>
                </div>
            </section>

            <div
                v-show="detailsOpen"
                id="play-details"
                class="space-y-5 sm:space-y-8"
            >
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

                <PlayParticipantsField
                    v-model:player-ids="form.player_ids"
                    :inert="form.processing"
                    :players="players"
                    heading="Participantes"
                    description="Los participantes de la votación vienen marcados. Puedes añadir otros jugadores habituales o desmarcar a quienes no jugaron."
                    :error="form.errors.player_ids"
                />

                <!-- ================================================== -->
                <!-- NOTAS                                              -->
                <!-- ================================================== -->

                <PlayNotesField
                    v-model="form.notes"
                    :inert="form.processing"
                    input-id="play-notes"
                    placeholder="Ej: Partida muy ajustada..."
                    :error="form.errors.notes"
                />
            </div>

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
                        ...(saveConnectionError ? [saveConnectionError] : []),
                    ]"
                />
            </div>

            <PlaySaveBar
                :hints="saveHints"
                :disabled="
                    form.processing ||
                    form.game_ids.length === 0 ||
                    form.player_ids.length === 0
                "
                :processing="form.processing"
                :label="
                    form.game_ids.length > 1
                        ? `Registrar ${form.game_ids.length} partidas`
                        : 'Registrar partida'
                "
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
