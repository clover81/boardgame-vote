<script setup lang="ts">
import { ChevronDown, Hash } from '@lucide/vue';
import { computed, nextTick, ref, useId, watch } from 'vue';
import {
    hasAnyScore,
    isValidScore,
    scoreProblem,
    toggleScoreSign,
} from '@/lib/play-scores';
import type { ScoreInputs } from '@/lib/play-scores';

interface Player {
    id: number;
    name: string;
}

// Puntuaciones opcionales, plegadas para que registrar sin puntos siga
// siendo igual de rápido: por participante o, en cooperativos, del equipo.
const props = withDefaults(
    defineProps<{
        players: Player[];
        participantIds: number[];
        team: boolean;
        gameName?: string;
        // Error del servidor para estas puntuaciones.
        error?: string;
    }>(),
    { gameName: '', error: '' },
);

const scores = defineModel<ScoreInputs>('scores', { required: true });
const teamScore = defineModel<string>('teamScore', { required: true });

const id = useId();
const open = ref(hasAnyScore(scores.value, teamScore.value) || !!props.error);
const root = ref<HTMLElement | null>(null);
const firstInput = ref<HTMLInputElement[] | HTMLInputElement | null>(null);

// Un error del servidor abre el bloque para que se vea.
watch(
    () => props.error,
    (error) => {
        if (error) open.value = true;
    },
);

const participants = computed(() =>
    props.players.filter((player) => props.participantIds.includes(player.id)),
);

const heading = computed(() =>
    props.gameName ? `Puntuación de ${props.gameName}` : 'Puntuación',
);

const filled = computed(() =>
    props.team
        ? Number((teamScore.value ?? '').trim() !== '')
        : participants.value.filter(
              (player) => (scores.value[player.id] ?? '').trim() !== '',
          ).length,
);

const summary = computed(() => {
    if (props.team) {
        return filled.value ? 'Con puntuación del equipo' : 'Sin puntuación';
    }

    return filled.value
        ? `${filled.value} de ${participants.value.length} con puntos`
        : 'Sin puntuaciones';
});

const setScore = (playerId: number, value: string) => {
    scores.value = { ...scores.value, [playerId]: value };
};

const toggle = async () => {
    open.value = !open.value;
    if (!open.value) return;

    await nextTick();
    const inputs = firstInput.value;
    (Array.isArray(inputs) ? inputs[0] : inputs)?.focus();
};

const hasInvalid = computed(() =>
    props.team
        ? !isValidScore(teamScore.value)
        : participants.value.some(
              (player) => !isValidScore(scores.value[player.id]),
          ),
);

// Al intentar guardar con un valor no válido: abrir el bloque y llevar el
// foco al campo, ya visible. Devuelve si había algo que corregir.
const revealInvalid = async (): Promise<boolean> => {
    if (!hasInvalid.value) return false;

    open.value = true;
    await nextTick();
    const field = root.value?.querySelector<HTMLInputElement>(
        'input[aria-invalid="true"]',
    );
    field?.scrollIntoView({ block: 'center' });
    field?.focus({ preventScroll: true });

    return true;
};

defineExpose({ revealInvalid, hasInvalid });
</script>

<template>
    <section
        ref="root"
        class="rounded-2xl border border-zinc-200 bg-white p-4 sm:p-6 dark:border-zinc-800 dark:bg-zinc-950"
        data-play-scores
    >
        <button
            type="button"
            class="-m-2 flex w-[calc(100%+1rem)] min-w-0 items-center justify-between gap-3 rounded-xl p-2 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            :aria-expanded="open"
            :aria-controls="`${id}-panel`"
            @click="toggle"
        >
            <span class="min-w-0">
                <span
                    class="flex items-start gap-2 text-lg font-bold text-zinc-900 dark:text-zinc-100"
                >
                    <Hash
                        class="mt-[0.3em] size-4 shrink-0 text-brand-ink dark:text-highlight-ink"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 break-words"
                        >{{ heading }}
                        <span
                            class="text-sm font-normal whitespace-nowrap text-zinc-500 dark:text-zinc-400"
                            >(opcional)</span
                        ></span
                    >
                </span>
                <span
                    class="mt-0.5 block pl-6 text-sm text-zinc-600 dark:text-zinc-400"
                    >{{ summary
                    }}<span
                        v-if="hasInvalid || error"
                        class="font-semibold text-red-700 dark:text-red-300"
                    >
                        · Revisa los puntos</span
                    ></span
                >
            </span>
            <ChevronDown
                class="size-5 shrink-0 text-zinc-500 transition-transform motion-reduce:transition-none"
                :class="{ 'rotate-180': open }"
                aria-hidden="true"
            />
        </button>

        <div v-show="open" :id="`${id}-panel`" class="mt-4">
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                {{
                    team
                        ? 'Los puntos del equipo, si los contasteis. No cambian si ganasteis o perdisteis.'
                        : 'Deja en blanco a quien no puntuó. Admite cero, negativos y decimales; no deciden quién gana.'
                }}
            </p>

            <p
                v-if="!team && !participants.length"
                class="mt-4 text-sm text-zinc-500 dark:text-zinc-400"
            >
                Primero selecciona quién participó en la partida.
            </p>

            <!-- Puntuación del equipo -->
            <div v-else-if="team" class="mt-4">
                <label
                    :for="`${id}-team`"
                    class="block text-sm font-bold text-zinc-800 dark:text-zinc-100"
                    >Puntos del equipo</label
                >
                <div class="mt-2 flex items-center gap-2">
                    <input
                        :id="`${id}-team`"
                        ref="firstInput"
                        v-model="teamScore"
                        type="text"
                        inputmode="decimal"
                        autocomplete="off"
                        enterkeyhint="done"
                        placeholder="—"
                        :aria-invalid="!isValidScore(teamScore)"
                        :aria-describedby="
                            !isValidScore(teamScore)
                                ? `${id}-team-error`
                                : undefined
                        "
                        class="premium-control min-h-11 w-36 min-w-0 rounded-xl px-3 py-2 text-right text-lg font-bold tabular-nums"
                    />
                    <button
                        type="button"
                        class="min-h-11 min-w-11 rounded-xl border border-zinc-200 px-3 font-bold text-zinc-700 hover:border-violet-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:border-zinc-700 dark:text-zinc-200"
                        aria-label="Cambiar el signo de los puntos del equipo"
                        @click="teamScore = toggleScoreSign(teamScore)"
                    >
                        ±
                    </button>
                </div>
                <p
                    v-if="!isValidScore(teamScore)"
                    :id="`${id}-team-error`"
                    class="mt-2 text-sm text-red-700 dark:text-red-300"
                >
                    {{ scoreProblem(teamScore) }}
                </p>
            </div>

            <!-- Puntuación de cada participante -->
            <ul
                v-else
                class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-800"
            >
                <li
                    v-for="player in participants"
                    :key="player.id"
                    class="py-2 first:pt-0 last:pb-0"
                >
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <label
                            :for="`${id}-player-${player.id}`"
                            class="min-w-[5rem] flex-1 font-semibold break-words text-zinc-800 dark:text-zinc-100"
                            >{{ player.name }}</label
                        >
                        <div class="ml-auto flex items-center gap-2">
                            <input
                                :id="`${id}-player-${player.id}`"
                                ref="firstInput"
                                :value="scores[player.id] ?? ''"
                                type="text"
                                inputmode="decimal"
                                autocomplete="off"
                                enterkeyhint="next"
                                placeholder="—"
                                :aria-invalid="!isValidScore(scores[player.id])"
                                :aria-describedby="
                                    !isValidScore(scores[player.id])
                                        ? `${id}-player-${player.id}-error`
                                        : undefined
                                "
                                class="premium-control min-h-11 w-24 min-w-0 rounded-xl px-3 py-2 text-right text-lg font-bold tabular-nums sm:w-32"
                                @input="
                                    setScore(
                                        player.id,
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                            />
                            <button
                                type="button"
                                class="min-h-11 min-w-11 rounded-xl border border-zinc-200 px-3 font-bold text-zinc-700 hover:border-violet-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:border-zinc-700 dark:text-zinc-200"
                                :aria-label="`Cambiar el signo de los puntos de ${player.name}`"
                                @click="
                                    setScore(
                                        player.id,
                                        toggleScoreSign(
                                            scores[player.id] ?? '',
                                        ),
                                    )
                                "
                            >
                                ±
                            </button>
                        </div>
                    </div>
                    <p
                        v-if="!isValidScore(scores[player.id])"
                        :id="`${id}-player-${player.id}-error`"
                        class="mt-1 text-right text-sm text-red-700 dark:text-red-300"
                    >
                        {{ scoreProblem(scores[player.id]) }}
                    </p>
                </li>
            </ul>

            <p
                v-if="error"
                class="mt-3 text-sm font-medium text-red-700 dark:text-red-300"
                role="alert"
            >
                {{ error }}
            </p>
        </div>
    </section>
</template>
