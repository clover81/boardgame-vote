<script setup lang="ts">
import InputError from '@/components/InputError.vue';

defineProps<{
    processing: boolean;
    parentPoll: { name: string } | null;
    fromMeetup: boolean;
    maximumRankingSlots: number;
    rankingDescription: string;
    playerCount: number;
    candidateCount: number;
    nameError?: string;
    rankingError?: string;
}>();

const createSecondGame = defineModel<boolean>('createSecondGame', {
    required: true,
});
const name = defineModel<string>('name', { required: true });
const rankingSlots = defineModel<number | null>('rankingSlots', {
    required: true,
});
</script>

<template>
    <section
        :inert="processing"
        class="premium-panel box-border w-full min-w-0 scroll-mt-24 rounded-2xl p-4 sm:p-6"
    >
        <div
            v-if="parentPoll"
            class="mb-5 rounded-xl border border-violet-200 bg-violet-50 p-4 dark:border-violet-900 dark:bg-violet-950/20"
        >
            <p class="font-bold text-brand-ink dark:text-highlight-ink">
                Segunda partida
            </p>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
                La primera votación, «{{ parentPoll.name }}», ya está creada
                como borrador.
                {{
                    fromMeetup
                        ? 'Los jugadores se han seleccionado según la asistencia a la segunda partida. Puedes modificarlos.'
                        : 'Hemos preseleccionado sus jugadores y colecciones; puedes modificarlos para esta segunda partida.'
                }}
            </p>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                Los candidatos se eligen de nuevo y no se comparten los votos.
            </p>
        </div>

        <fieldset v-else-if="!fromMeetup" class="mb-5">
            <legend class="font-bold text-zinc-900 dark:text-zinc-100">
                ¿Cuántos juegos vais a jugar?
            </legend>
            <div class="mt-3 grid grid-cols-2 gap-2 sm:gap-3">
                <label
                    class="flex min-h-14 min-w-0 cursor-pointer items-center justify-center gap-2 rounded-xl border px-2 py-3 transition-colors focus-within:ring-2 focus-within:ring-violet-400 sm:min-h-16 sm:gap-3 sm:p-4"
                    :class="
                        !createSecondGame
                            ? 'border-brand bg-violet-50 dark:bg-violet-950/30'
                            : 'border-zinc-300 dark:border-zinc-700'
                    "
                >
                    <input
                        v-model="createSecondGame"
                        type="radio"
                        :value="false"
                        class="size-5 accent-brand"
                    />
                    <span class="font-bold">1 juego</span>
                </label>
                <label
                    class="flex min-h-14 min-w-0 cursor-pointer items-center justify-center gap-2 rounded-xl border px-2 py-3 transition-colors focus-within:ring-2 focus-within:ring-violet-400 sm:min-h-16 sm:gap-3 sm:p-4"
                    :class="
                        createSecondGame
                            ? 'border-brand bg-violet-50 dark:bg-violet-950/30'
                            : 'border-zinc-300 dark:border-zinc-700'
                    "
                >
                    <input
                        v-model="createSecondGame"
                        type="radio"
                        :value="true"
                        class="size-5 accent-brand"
                    />
                    <span class="font-bold">2 juegos</span>
                </label>
            </div>
            <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
                {{
                    createSecondGame
                        ? 'Primero prepararás la primera partida. Después elegirás participantes y candidatos para la segunda.'
                        : 'Crearás una única votación.'
                }}
            </p>
        </fieldset>

        <label for="poll-name" class="mb-2 block font-semibold">
            Nombre de la votación
        </label>

        <input
            id="poll-name"
            v-model="name"
            type="text"
            class="premium-control min-h-11 w-full rounded-xl px-3 py-3"
            placeholder="Votación del domingo"
        />

        <InputError :message="nameError" />

        <div
            class="mt-5 rounded-xl border border-violet-200 p-4 dark:border-violet-900"
        >
            <label for="poll-ranking-slots" class="block font-bold">
                Sistema de puntuación
            </label>

            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                Se recomienda automáticamente según el número de participantes y
                juegos candidatos.
            </p>

            <select
                id="poll-ranking-slots"
                v-model="rankingSlots"
                class="premium-control mt-3 min-h-11 w-full rounded-xl px-3 py-3"
            >
                <option :value="null">Automático (recomendado)</option>
                <option :value="1">Una preferencia · 1 punto</option>
                <option :value="2" :disabled="maximumRankingSlots < 2">
                    Dos preferencias · 2 y 1 puntos
                </option>
                <option :value="3" :disabled="maximumRankingSlots < 3">
                    Tres preferencias · 3, 2 y 1 puntos
                </option>
            </select>

            <p
                class="mt-3 text-sm font-semibold text-brand-ink dark:text-highlight-ink"
                role="status"
            >
                {{
                    rankingSlots === null
                        ? 'Sistema recomendado: '
                        : 'Sistema personalizado: '
                }}
                {{ rankingDescription }}
            </p>

            <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                {{ playerCount }} participantes · {{ candidateCount }} juegos
                candidatos. La recomendación se actualiza mientras los
                seleccionas.
            </p>

            <InputError :message="rankingError" />
        </div>
    </section>
</template>
