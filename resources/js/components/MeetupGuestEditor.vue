<script setup lang="ts">
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Pencil, KeyRound, Copy } from '@lucide/vue';
import AlertError from '@/components/AlertError.vue';

type Answer = 'yes' | 'no' | 'maybe' | null;

interface Guest {
    id: number;
    display_name: string;
    first_game: Answer;
    second_game: Answer;
    dinner: Answer;
    comment: string | null;
    responded_at: string | null;
}

const props = defineProps<{
    meetupId: number;
    guest: Guest;
    hasSecondGame: boolean;
    hasDinner: boolean;
    status: string;
    recoveryUrl: string | null;
}>();

const editing = ref(false);
const confirmRecovery = ref(false);
const copyMessage = ref('');
const connectionError = ref('');

const form = useForm({
    first_game: null as Answer,
    second_game: null as Answer,
    dinner: null as Answer,
    comment: '',
});

const recoveryForm = useForm({
    recovery: '',
});

const beginEditing = () => {
    form.first_game = props.guest.first_game;
    form.second_game = props.guest.second_game;
    form.dinner = props.guest.dinner;
    form.comment = props.guest.comment ?? '';

    form.clearErrors();
    connectionError.value = '';
    editing.value = true;
};

const save = () => {
    if (
        form.processing
        || !form.first_game
        || (props.hasSecondGame && !form.second_game)
        || (props.hasDinner && !form.dinner)
    ) return;

    connectionError.value = '';

    form.patch(
        `/meetups/${props.meetupId}/guests/${props.guest.id}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                editing.value = false;
            },
            onNetworkError: () => {
                connectionError.value =
                    'No se ha podido confirmar el guardado. Revisa tu conexión.';
                return false;
            },
        }
    );
};

const generateRecovery = () => {
    if (recoveryForm.processing) return;

    copyMessage.value = '';

    recoveryForm.post(
        `/meetups/${props.meetupId}/guests/${props.guest.id}/recovery`,
        {
            preserveScroll: true,
            onSuccess: () => {
                confirmRecovery.value = false;
            },
        }
    );
};

const copyRecovery = async () => {
    if (!props.recoveryUrl) return;

    try {
        await navigator.clipboard.writeText(props.recoveryUrl);
        copyMessage.value = 'Enlace copiado. Envíalo solo a este invitado.';
    } catch {
        copyMessage.value = 'Copia manualmente el enlace.';
    }
};
</script>

<template>
    <div v-if="status !== 'cancelled'" class="mt-3 space-y-3">
        <button
            v-if="!editing"
            type="button"
            class="premium-outline flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold"
            @click="beginEditing"
        >
            <Pencil class="size-4 shrink-0" aria-hidden="true" />
            {{ guest.responded_at ? 'Editar asistencia' : 'Registrar asistencia' }}
        </button>

        <form
            v-else
            class="premium-panel space-y-3 rounded-xl p-3"
            @submit.prevent="save"
        >
            <h3 class="premium-heading text-sm font-bold">
                Asistencia de {{ guest.display_name }}
            </h3>

            <label class="block text-sm font-semibold">
                Primera partida

                <select
                    v-model="form.first_game"
                    required
                    class="premium-control mt-1 min-h-11 w-full rounded-lg px-3 py-2"
                >
                    <option :value="null" disabled>Seleccionar</option>
                    <option value="yes">Sí</option>
                    <option value="no">No</option>
                    <option value="maybe">Quizás</option>
                </select>
            </label>

            <label v-if="hasSecondGame" class="block text-sm font-semibold">
                Segunda partida

                <select
                    v-model="form.second_game"
                    required
                    class="premium-control mt-1 min-h-11 w-full rounded-lg px-3 py-2"
                >
                    <option :value="null" disabled>Seleccionar</option>
                    <option value="yes">Sí</option>
                    <option value="no">No</option>
                    <option value="maybe">Quizás</option>
                </select>
            </label>

            <label v-if="hasDinner" class="block text-sm font-semibold">
                Cena

                <select
                    v-model="form.dinner"
                    required
                    class="premium-control mt-1 min-h-11 w-full rounded-lg px-3 py-2"
                >
                    <option :value="null" disabled>Seleccionar</option>
                    <option value="yes">Sí</option>
                    <option value="no">No</option>
                    <option value="maybe">Quizás</option>
                </select>
            </label>

            <label class="block text-sm font-semibold">
                Comentario

                <textarea
                    v-model="form.comment"
                    rows="3"
                    maxlength="1000"
                    class="premium-control mt-1 w-full rounded-lg px-3 py-2"
                />
            </label>

            <AlertError
                v-if="form.hasErrors || connectionError"
                title="No se ha podido guardar"
                :errors="[...Object.values(form.errors), ...(connectionError ? [connectionError] : [])]"
            />

            <div class="grid grid-cols-2 gap-2">
                <button
                    type="button"
                    :disabled="form.processing"
                    class="premium-outline min-h-11 rounded-xl px-2 text-sm font-bold"
                    @click="editing = false"
                >
                    Cancelar
                </button>

                <button
                    type="submit"
                    :disabled="form.processing || !form.first_game || (hasSecondGame && !form.second_game) || (hasDinner && !form.dinner)"
                    class="premium-primary min-h-11 rounded-xl px-2 text-sm font-bold disabled:opacity-40"
                >
                    {{ form.processing ? 'Guardando...' : 'Guardar' }}
                </button>
            </div>
        </form>

        <template v-if="guest.responded_at && status !== 'draft'">
            <button
                v-if="!confirmRecovery"
                type="button"
                class="premium-metadata flex min-h-11 w-full items-center justify-center gap-2 rounded-lg text-xs font-semibold hover:underline"
                @click="confirmRecovery = true"
            >
                <KeyRound class="size-4 shrink-0" aria-hidden="true" />
                Generar nuevo enlace personal
            </button>

            <div
                v-else
                class="rounded-xl border border-amber-200 bg-amber-50 p-3 dark:border-amber-900 dark:bg-amber-950/30"
            >
                <p class="text-sm text-amber-900 dark:text-amber-200">
                    El acceso personal anterior dejará de funcionar.
                    La respuesta seguirá guardada.
                </p>

                <div class="mt-3 grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        :disabled="recoveryForm.processing"
                        class="premium-outline min-h-11 rounded-lg text-sm font-bold"
                        @click="confirmRecovery = false"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        :disabled="recoveryForm.processing"
                        class="premium-primary min-h-11 rounded-lg text-sm font-bold disabled:opacity-50"
                        @click="generateRecovery"
                    >
                        {{ recoveryForm.processing ? 'Generando...' : 'Generar' }}
                    </button>
                </div>
            </div>

            <p
                v-if="recoveryForm.errors.recovery"
                role="alert"
                class="text-sm text-red-700 dark:text-red-300"
            >
                {{ recoveryForm.errors.recovery }}
            </p>
        </template>

        <div v-if="recoveryUrl" class="premium-pill rounded-xl p-3">
            <p class="text-sm font-bold">Nuevo enlace personal</p>

            <input
                :value="recoveryUrl"
                readonly
                aria-label="Nuevo enlace personal"
                class="premium-control mt-2 w-full min-w-0 rounded-lg px-3 py-2 text-xs"
            />

            <button
                type="button"
                class="premium-outline mt-2 flex min-h-11 w-full items-center justify-center gap-2 rounded-lg text-sm font-bold"
                @click="copyRecovery"
            >
                <Copy class="size-4" aria-hidden="true" />
                Copiar enlace
            </button>

            <p role="status" class="mt-2 text-xs">
                {{ copyMessage || 'Compártelo únicamente con este invitado.' }}
            </p>
        </div>
    </div>
</template>
