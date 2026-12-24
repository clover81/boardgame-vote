<script setup lang="ts">
import { ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { LockKeyholeOpen } from '@lucide/vue';
import type { MeetupDetails } from '@/types/meetups';

defineProps<{
    meetup: MeetupDetails;
    displayStatus: string;
    hasMeetupPoll: boolean;
    processing: boolean;
    error?: string;
}>();

const closeConfirmation = defineModel<boolean>('closeConfirmation', {
    required: true,
});

defineEmits<{ change: [action: 'open' | 'close'] }>();

// El botón pulsado desaparece al pedir o descartar la confirmación: el foco
// pasa a «Cancelar» (la opción segura) y, al descartar, vuelve al botón.
const closeButton = ref<HTMLButtonElement | null>(null);
const keepOpenButton = ref<HTMLButtonElement | null>(null);
const heading = ref<HTMLHeadingElement | null>(null);

watch(
    closeConfirmation,
    (asking) => {
        // Solo si el foco se ha perdido (el botón pulsado ya no existe).
        if (document.activeElement && document.activeElement !== document.body)
            return;

        // Tras cerrar, el botón ya no está: el foco va al encabezado.
        (
            (asking ? keepOpenButton : closeButton).value ?? heading.value
        )?.focus();
    },
    { flush: 'post' },
);
</script>

<template>
    <div
        v-if="meetup.status !== 'cancelled' || error"
        class="premium-divider mt-4 border-t pt-3"
    >
        <h3
            ref="heading"
            tabindex="-1"
            class="premium-heading text-sm font-black"
        >
            Confirmaciones
        </h3>
        <template v-if="meetup.status === 'draft'">
            <p
                v-if="!meetup.opening_issue"
                class="premium-metadata mt-2 text-sm"
            >
                Abre las confirmaciones para generar los enlaces personales de
                asistencia.
            </p>
            <button
                v-if="!meetup.opening_issue"
                type="button"
                :disabled="processing"
                class="premium-primary mt-4 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl px-4 py-3 font-bold disabled:opacity-50"
                @click="$emit('change', 'open')"
            >
                <LockKeyholeOpen class="size-5" aria-hidden="true" />
                Abrir confirmaciones
            </button>
        </template>

        <template v-else-if="meetup.status !== 'cancelled'">
            <!-- Estado y botón de cerrar en la misma fila. -->
            <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                <p
                    class="inline-flex rounded-full px-3 py-1 text-xs font-bold"
                    :class="
                        meetup.accepting_responses
                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                            : 'premium-pill'
                    "
                >
                    {{
                        meetup.accepting_responses
                            ? 'Recibiendo confirmaciones'
                            : 'No admite nuevas respuestas'
                    }}
                </p>
                <button
                    v-if="meetup.status === 'open' && !closeConfirmation"
                    ref="closeButton"
                    type="button"
                    class="min-h-11 rounded-xl border border-red-300 px-3 text-sm font-bold text-red-700 dark:border-red-900 dark:text-red-300"
                    @click="closeConfirmation = true"
                >
                    Cerrar confirmaciones
                </button>
            </div>

            <p
                v-if="meetup.accepting_responses"
                class="premium-metadata mt-2 text-xs leading-5"
            >
                Envía a cada invitado su enlace personal desde su fila.
            </p>
            <p
                v-if="displayStatus === 'expired' && meetup.can_edit"
                class="premium-metadata mt-2 text-sm leading-6"
            >
                <Link
                    :href="`/meetups/${meetup.id}/edit#confirmaciones`"
                    class="font-bold underline underline-offset-2"
                >
                    Ampliar el plazo
                </Link>
                para volver a recibir confirmaciones con los mismos enlaces.
            </p>

            <div
                v-if="meetup.status === 'open' && closeConfirmation"
                class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3 dark:border-red-900 dark:bg-red-950/30"
            >
                <p class="text-sm font-semibold text-red-800 dark:text-red-200">
                    Los invitados ya no podrán modificar sus respuestas.
                    ¿Continuar?
                </p>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <button
                        ref="keepOpenButton"
                        type="button"
                        :disabled="processing"
                        class="premium-outline min-h-11 rounded-xl font-bold"
                        @click="closeConfirmation = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        :disabled="processing"
                        class="min-h-11 rounded-xl bg-red-700 px-2 font-bold text-white disabled:opacity-50"
                        @click="$emit('change', 'close')"
                    >
                        Cerrar
                    </button>
                </div>
            </div>
        </template>

        <button
            v-if="meetup.status === 'closed' && !meetup.opening_issue"
            type="button"
            :disabled="processing"
            class="mt-3 min-h-11 w-full rounded-xl px-3 font-bold disabled:opacity-50"
            :class="
                hasMeetupPoll ? 'premium-outline text-sm' : 'premium-primary'
            "
            @click="$emit('change', 'open')"
        >
            Reabrir confirmaciones
        </button>

        <p
            v-if="meetup.opening_issue === 'past'"
            class="premium-metadata mt-3 text-sm"
        >
            Ya ha pasado la fecha de esta sesión.
        </p>
        <p
            v-else-if="meetup.opening_issue === 'expired' && meetup.can_edit"
            class="premium-metadata mt-3 text-sm"
        >
            El plazo ha vencido.
            <Link
                :href="`/meetups/${meetup.id}/edit#confirmaciones`"
                class="font-bold underline underline-offset-2"
            >
                Ampliar el plazo
            </Link>
            antes de abrir las confirmaciones.
        </p>
        <p
            v-else-if="meetup.opening_issue === 'no_guests' && meetup.can_edit"
            class="premium-metadata mt-3 text-sm"
        >
            <Link
                :href="`/meetups/${meetup.id}/edit#invitados`"
                class="font-bold underline underline-offset-2"
            >
                Añadir invitados
            </Link>
            antes de abrir las confirmaciones.
        </p>

        <p
            v-if="error"
            role="alert"
            class="mt-3 text-sm text-red-700 dark:text-red-300"
        >
            {{ error }}
        </p>
    </div>
</template>
