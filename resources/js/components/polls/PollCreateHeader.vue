<script setup lang="ts">
import { CalendarHeart } from '@lucide/vue';

defineProps<{
    parentPoll: { id: number } | null;
    meetupSource: { name: string; slot: number; player_ids: number[] } | null;
    selectedCandidateName: string | null;
}>();
</script>

<template>
    <div class="mt-4">
        <h1
            class="premium-heading text-2xl font-black tracking-tight sm:text-3xl"
        >
            {{ parentPoll ? 'Segunda partida de la sesión' : 'Nueva votación' }}
        </h1>

        <p class="mt-2 text-zinc-500 dark:text-zinc-400">
            {{
                parentPoll
                    ? 'Puedes cambiar jugadores, colecciones y juegos. Los votos y resultados serán independientes.'
                    : meetupSource
                      ? `Prepara la votación de la ${meetupSource.slot === 1 ? 'primera' : 'segunda'} partida: elige los juegos candidatos y revisa quién vota.`
                      : 'Elige si vais a jugar uno o dos juegos y prepara los participantes y candidatos.'
            }}
        </p>

        <div
            v-if="meetupSource"
            class="premium-panel mt-4 rounded-xl p-3 sm:p-4"
        >
            <p class="premium-heading flex items-center gap-2 font-black">
                <CalendarHeart class="size-5 shrink-0" aria-hidden="true" />
                Desde tu sesión
            </p>
            <p
                class="premium-metadata mt-2 text-sm font-semibold wrap-anywhere"
            >
                {{ meetupSource.name }} ·
                {{
                    meetupSource.slot === 1
                        ? 'Primera partida'
                        : 'Segunda partida'
                }}
            </p>
            <p class="mt-2 text-sm leading-6">
                Hemos preseleccionado
                {{ meetupSource.player_ids.length }}
                jugadores que han confirmado su asistencia. Puedes ajustar la
                selección antes de crear la votación.
            </p>
            <p
                v-if="meetupSource.player_ids.length < 2"
                class="mt-2 text-sm font-semibold text-amber-700 dark:text-amber-300"
            >
                Necesitas al menos dos jugadores para crear la votación.
            </p>
        </div>

        <p
            v-if="selectedCandidateName"
            class="mt-3 text-sm font-semibold wrap-anywhere text-violet-800 dark:text-violet-200"
        >
            Candidato seleccionado: {{ selectedCandidateName }}
        </p>
    </div>
</template>
