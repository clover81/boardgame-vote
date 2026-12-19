<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import PollDeadlineControl from '@/components/PollDeadlineControl.vue';

defineProps<{
    pollId: number;
    deadline: string | null;
    deadlineLabel: string | null;
    deadlinePassed: boolean;
    canOpen: boolean;
    opening: boolean;
    /** Jugadores que faltan para llegar a dos. */
    missingPlayers: number;
    missingCandidate: boolean;
    /** Hay confirmados de la quedada que se pueden añadir. */
    hasAddableGuests: boolean;
    meetupId: number | null;
    meetupError: string | null;
    candidateError: string | null;
    canAddCandidates: boolean;
    participantsCount: number;
}>();

const emit = defineEmits<{
    open: [];
    reviewConfirmed: [];
    findAlternative: [];
    reviewCandidates: [];
}>();
</script>

<template>
    <div class="premium-panel rounded-2xl p-4 sm:p-5">
        <p
            class="text-xs font-black tracking-wide text-zinc-500 uppercase dark:text-zinc-400"
        >
            Siguiente paso
        </p>

        <h2 class="mt-1 text-lg font-black text-zinc-900 dark:text-zinc-100">
            Abrir la votación
        </h2>

        <p class="mt-2 text-sm leading-6 text-zinc-500 dark:text-zinc-400">
            Abre la votación para poder compartir el enlace personal de cada
            jugador.
        </p>

        <PollDeadlineControl
            :poll-id="pollId"
            :deadline="deadline"
            :deadline-label="deadlineLabel"
            :deadline-passed="deadlinePassed"
            draft
        />

        <button
            type="button"
            :disabled="!canOpen || opening"
            class="mt-5 w-full rounded-xl bg-brand px-5 py-3 font-black text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-40"
            @click="emit('open')"
        >
            {{ opening ? 'Abriendo…' : 'Abrir votación' }}
        </button>

        <ul
            v-if="!canOpen"
            class="mt-3 space-y-1 text-sm font-semibold text-orange-800 dark:text-orange-300"
        >
            <li v-if="missingPlayers">
                <p>
                    {{
                        missingPlayers === 1
                            ? 'Falta 1 jugador.'
                            : 'Faltan 2 jugadores.'
                    }}
                </p>
                <button
                    v-if="hasAddableGuests"
                    type="button"
                    class="min-h-11 text-left underline underline-offset-2"
                    @click="emit('reviewConfirmed')"
                >
                    Revisar confirmados
                </button>
            </li>
            <li v-if="missingCandidate">Falta añadir un juego.</li>
            <li v-if="meetupError" class="wrap-anywhere">
                <p>{{ meetupError }}</p>
                <Link
                    v-if="meetupId"
                    :href="`/meetups/${meetupId}`"
                    class="inline-flex min-h-11 items-center underline underline-offset-2"
                >
                    Ir a la quedada
                </Link>
            </li>
            <li v-if="candidateError" class="wrap-anywhere">
                <p>{{ candidateError }}</p>
                <div class="flex flex-wrap gap-x-4">
                    <button
                        v-if="canAddCandidates"
                        type="button"
                        class="min-h-11 text-left underline underline-offset-2"
                        @click="emit('findAlternative')"
                    >
                        Buscar juego para
                        {{ participantsCount }} jugadores
                    </button>
                    <button
                        type="button"
                        class="min-h-11 text-left underline underline-offset-2"
                        @click="emit('reviewCandidates')"
                    >
                        Revisar juegos candidatos
                    </button>
                </div>
            </li>
        </ul>
    </div>
</template>
