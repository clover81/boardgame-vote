<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<{
    meetupId: number;
    /** Diferencias entre la asistencia de la quedada y la votación. */
    attendance: {
        confirmed_not_in_poll: string[];
        poll_not_confirmed: string[];
    };
    addableGuests: { id: number; display_name: string }[];
    additionError: string | null;
    addingGuest: boolean;
    canAddCandidates: boolean;
    canRemoveCandidates: boolean;
    canRemoveParticipants: boolean;
}>();

const emit = defineEmits<{
    addGuest: [invitationId: number];
    findAlternative: [];
    reviewCandidates: [];
    manageParticipants: [];
}>();

const disclosure = ref<HTMLDetailsElement | null>(null);

defineExpose({
    /** Despliega las diferencias y lleva el foco a su título. */
    open: () => {
        if (!disclosure.value) return;

        disclosure.value.open = true;
        disclosure.value.querySelector('summary')?.focus();
    },
});
</script>

<template>
    <details
        ref="disclosure"
        class="mb-3 rounded-xl border border-amber-200 bg-amber-50 px-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200"
    >
        <summary class="min-h-11 cursor-pointer py-3 font-semibold">
            Revisar diferencias de asistencia
        </summary>
        <div class="space-y-2 pb-3 leading-5">
            <div v-if="addableGuests.length && !additionError">
                <p class="font-bold">Confirmados fuera de la votación</p>
                <ul class="mt-1 space-y-1">
                    <li v-for="guest in addableGuests" :key="guest.id">
                        <button
                            type="button"
                            :disabled="addingGuest"
                            class="premium-outline min-h-11 max-w-full rounded-lg px-3 text-left font-semibold wrap-anywhere disabled:opacity-50"
                            @click="emit('addGuest', guest.id)"
                        >
                            Añadir a {{ guest.display_name }}
                        </button>
                    </li>
                </ul>
            </div>
            <p
                v-else-if="attendance.confirmed_not_in_poll.length"
                class="wrap-anywhere"
            >
                <strong>Confirmados fuera de la votación:</strong>
                {{ attendance.confirmed_not_in_poll.join(', ') }}.
            </p>
            <template v-if="additionError">
                <p class="font-semibold wrap-anywhere">
                    {{ additionError }}
                </p>
                <div class="flex flex-wrap gap-x-4">
                    <button
                        v-if="canAddCandidates"
                        type="button"
                        class="min-h-11 font-semibold underline underline-offset-2"
                        @click="emit('findAlternative')"
                    >
                        Buscar otro juego
                    </button>
                    <button
                        v-if="canRemoveCandidates"
                        type="button"
                        class="min-h-11 text-left font-semibold underline underline-offset-2"
                        @click="emit('reviewCandidates')"
                    >
                        Revisar juegos candidatos
                    </button>
                </div>
            </template>
            <div v-if="attendance.poll_not_confirmed.length">
                <p class="wrap-anywhere">
                    <strong>En la votación sin confirmación disponible:</strong>
                    {{ attendance.poll_not_confirmed.join(', ') }}.
                </p>
                <button
                    v-if="canRemoveParticipants"
                    type="button"
                    class="min-h-11 text-left font-semibold underline underline-offset-2"
                    @click="emit('manageParticipants')"
                >
                    Gestionar jugadores
                </button>
            </div>
            <p>La votación conserva los participantes que seleccionaste.</p>
            <Link
                :href="`/meetups/${meetupId}#asistencia`"
                class="inline-flex min-h-11 items-center font-semibold underline underline-offset-2"
            >
                Ir a asistencia
            </Link>
        </div>
    </details>
</template>
