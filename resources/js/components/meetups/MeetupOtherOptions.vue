<script setup lang="ts">
import { ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { CopyPlus } from '@lucide/vue';
import MeetupDeleteDialog from '@/components/MeetupDeleteDialog.vue';

defineProps<{
    meetup: { id: number; name: string; status: string };
    processing: boolean;
}>();

const cancelConfirmation = defineModel<boolean>('cancelConfirmation', {
    required: true,
});

defineEmits<{ cancel: [] }>();

// Igual que al cerrar confirmaciones: el foco va a «Volver» y, al
// descartar, regresa a «Cancelar quedada».
const cancelButton = ref<HTMLButtonElement | null>(null);
const backButton = ref<HTMLButtonElement | null>(null);
const heading = ref<HTMLHeadingElement | null>(null);

watch(
    cancelConfirmation,
    (asking) => {
        // Solo si el foco se ha perdido (el botón pulsado ya no existe).
        if (document.activeElement && document.activeElement !== document.body)
            return;

        // Tras cancelar, el botón ya no está: el foco va al encabezado.
        ((asking ? backButton : cancelButton).value ?? heading.value)?.focus();
    },
    { flush: 'post' },
);
</script>

<template>
    <section
        class="premium-panel mt-5 rounded-2xl p-4 sm:p-6"
        aria-labelledby="otras-opciones"
    >
        <h2
            id="otras-opciones"
            ref="heading"
            tabindex="-1"
            class="premium-heading text-lg font-black"
        >
            Otras opciones
        </h2>
        <p class="premium-metadata mt-1 text-sm">
            Crea otra quedada con los mismos datos e invitados.
        </p>
        <div class="mt-3 grid">
            <Link
                :href="`/meetups/${meetup.id}/duplicate`"
                class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 py-2.5 text-sm font-bold"
            >
                <CopyPlus class="size-4 shrink-0" aria-hidden="true" />
                Duplicar quedada
            </Link>
        </div>

        <!-- Acciones destructivas plegadas para no tocarlas sin querer. -->
        <details class="premium-divider mt-4 border-t pt-2">
            <summary
                class="premium-metadata min-h-11 cursor-pointer py-3 text-sm font-semibold"
            >
                Cancelar o eliminar la quedada
            </summary>

            <template v-if="meetup.status !== 'cancelled'">
                <button
                    v-if="!cancelConfirmation"
                    ref="cancelButton"
                    type="button"
                    class="min-h-11 w-full rounded-xl border border-red-300 px-3 text-sm font-bold text-red-700 dark:border-red-900 dark:text-red-300"
                    @click="cancelConfirmation = true"
                >
                    Cancelar quedada
                </button>

                <div
                    v-else
                    class="rounded-xl border border-red-200 bg-red-50 p-3 dark:border-red-900 dark:bg-red-950/30"
                >
                    <p
                        class="text-sm font-semibold text-red-800 dark:text-red-200"
                    >
                        La reunión quedará cancelada y no admitirá nuevas
                        respuestas. Se conservará su historial. Si ya hay
                        votaciones asociadas, deberás gestionarlas por separado.
                    </p>

                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <button
                            ref="backButton"
                            type="button"
                            :disabled="processing"
                            class="premium-outline min-h-11 rounded-xl text-sm font-bold"
                            @click="cancelConfirmation = false"
                        >
                            Volver
                        </button>

                        <button
                            type="button"
                            :disabled="processing"
                            class="min-h-11 rounded-xl bg-red-700 px-2 text-sm font-bold text-white disabled:opacity-50"
                            @click="$emit('cancel')"
                        >
                            Confirmar
                        </button>
                    </div>
                </div>
            </template>

            <div class="mt-2">
                <MeetupDeleteDialog
                    :meetup-id="meetup.id"
                    :meetup-name="meetup.name"
                />
            </div>
        </details>
    </section>
</template>
