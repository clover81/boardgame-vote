<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Pencil, KeyRound, Copy, MoreHorizontal } from '@lucide/vue';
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
    response_version: string;
}

const props = defineProps<{
    meetupId: number;
    guest: Guest;
    hasSecondGame: boolean;
    hasDinner: boolean;
    status: string;
    recoveryUrl: string | null;
    hasPersonalLink?: boolean;
}>();

const editing = ref(false);
const editButton = ref<HTMLButtonElement | null>(null);
const firstAnswer = ref<HTMLSelectElement | null>(null);
const confirmRecovery = ref(false);
const moreOptions = ref(false);
const recoveryMessage = ref('');
const recoveryError = ref('');
const copyMessage = ref('');
const connectionError = ref('');

const form = useForm({
    first_game: null as Answer,
    second_game: null as Answer,
    dinner: null as Answer,
    comment: '',
    response_version: '',
});

const recoveryForm = useForm({
    recovery: '',
});

const beginEditing = () => {
    form.response_version = props.guest.response_version;
    form.first_game = props.guest.first_game;
    form.second_game = props.guest.second_game;
    form.dinner = props.guest.dinner;
    form.comment = props.guest.comment ?? '';

    form.clearErrors();
    connectionError.value = '';
    editing.value = true;
    void nextTick(() => firstAnswer.value?.focus());
};

const closeEditor = () => {
    editing.value = false;
    void nextTick(() => editButton.value?.focus());
};

const save = () => {
    if (
        form.processing ||
        recoveryForm.processing ||
        form.errors.response_version ||
        !form.first_game ||
        (props.hasSecondGame && !form.second_game) ||
        (props.hasDinner && !form.dinner)
    )
        return;

    connectionError.value = '';

    form.patch(`/meetups/${props.meetupId}/guests/${props.guest.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            closeEditor();
        },
        onNetworkError: () => {
            connectionError.value =
                'No se ha podido confirmar el guardado. Revisa tu conexión.';
            return false;
        },
    });
};

const generateRecovery = () => {
    if (recoveryForm.processing || form.processing) return;

    copyMessage.value = '';
    recoveryMessage.value = '';
    recoveryError.value = '';

    recoveryForm.post(
        `/meetups/${props.meetupId}/guests/${props.guest.id}/recovery`,
        {
            preserveScroll: true,
            onSuccess: () => {
                confirmRecovery.value = false;
                recoveryMessage.value =
                    'Nuevo enlace generado. Copia o reenvía el enlace actualizado.';
            },
            onNetworkError: () => {
                recoveryError.value =
                    'No se ha podido confirmar la regeneración. Actualiza la asistencia antes de copiar o reenviar el enlace.';
                confirmRecovery.value = false;
                return false;
            },
        },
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
    <!-- «contents»: los botones se colocan en la misma fila que el nombre
         del invitado y lo demás (formularios, avisos) ocupa la fila de
         debajo a todo lo ancho. -->
    <div v-if="status !== 'cancelled'" class="contents">
        <div
            class="ml-auto flex shrink-0 items-center gap-1.5 max-[359px]:gap-1"
        >
            <slot name="share" />
            <button
                type="button"
                ref="editButton"
                :disabled="editing || recoveryForm.processing"
                :aria-label="`${guest.responded_at ? 'Editar' : 'Registrar'} asistencia de ${guest.display_name}`"
                :title="
                    guest.responded_at
                        ? 'Editar asistencia'
                        : 'Registrar asistencia'
                "
                :aria-expanded="editing"
                :aria-controls="`guest-editor-${guest.id}`"
                :class="
                    hasPersonalLink
                        ? 'size-11 shrink-0 max-[359px]:size-10'
                        : 'min-h-11 px-2.5 sm:px-3'
                "
                class="premium-outline flex items-center justify-center gap-2 rounded-xl text-sm font-bold disabled:opacity-50"
                @click="beginEditing"
            >
                <Pencil class="size-4 shrink-0" aria-hidden="true" />
                <span :class="{ 'sr-only': hasPersonalLink }">
                    {{ guest.responded_at ? 'Editar' : 'Registrar' }}
                    <span class="hidden sm:inline"> asistencia</span>
                </span>
            </button>
            <button
                v-if="status !== 'draft'"
                type="button"
                :disabled="recoveryForm.processing"
                :aria-expanded="moreOptions"
                :aria-controls="`guest-options-${guest.id}`"
                :aria-label="`Más opciones de ${guest.display_name}`"
                title="Más opciones"
                class="premium-outline flex size-11 shrink-0 items-center justify-center rounded-xl max-[359px]:size-10"
                @click="moreOptions = !moreOptions"
            >
                <MoreHorizontal class="size-5" aria-hidden="true" />
            </button>
        </div>
        <div class="contents">
            <slot name="feedback" />
            <p
                v-if="recoveryMessage"
                role="status"
                class="w-full basis-full text-xs font-semibold text-emerald-700 dark:text-emerald-300"
            >
                {{ recoveryMessage }}
            </p>
            <p
                v-if="recoveryError"
                role="alert"
                class="w-full basis-full text-xs leading-5 text-red-700 dark:text-red-300"
            >
                {{ recoveryError }}
            </p>

            <form
                v-show="editing"
                :id="`guest-editor-${guest.id}`"
                class="premium-panel w-full basis-full space-y-3 rounded-xl p-3"
                @submit.prevent="save"
            >
                <h3 class="premium-heading text-sm font-bold">
                    Asistencia de {{ guest.display_name }}
                </h3>

                <label class="block text-sm font-semibold">
                    Primera partida

                    <select
                        ref="firstAnswer"
                        v-model="form.first_game"
                        :disabled="form.processing"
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
                        :disabled="form.processing"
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
                        :disabled="form.processing"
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
                        :disabled="form.processing"
                        rows="3"
                        maxlength="1000"
                        class="premium-control mt-1 w-full rounded-lg px-3 py-2"
                    />
                </label>

                <AlertError
                    v-if="form.hasErrors || connectionError"
                    title="No se ha podido guardar"
                    :errors="[
                        ...Object.values(form.errors),
                        ...(connectionError ? [connectionError] : []),
                    ]"
                />

                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        :disabled="form.processing"
                        class="premium-outline min-h-11 rounded-xl px-2 text-sm font-bold"
                        @click="closeEditor"
                    >
                        Cancelar
                    </button>

                    <button
                        v-if="form.errors.response_version"
                        type="button"
                        class="premium-primary min-h-11 rounded-xl px-2 text-sm font-bold"
                        @click="beginEditing"
                    >
                        Cargar datos actuales
                    </button>

                    <button
                        v-else
                        type="submit"
                        :disabled="
                            form.processing ||
                            recoveryForm.processing ||
                            !form.first_game ||
                            (hasSecondGame && !form.second_game) ||
                            (hasDinner && !form.dinner)
                        "
                        class="premium-primary min-h-11 rounded-xl px-2 text-sm font-bold disabled:opacity-40"
                    >
                        {{ form.processing ? 'Guardando...' : 'Guardar' }}
                    </button>
                </div>
            </form>

            <div
                v-if="status !== 'draft'"
                v-show="moreOptions"
                :id="`guest-options-${guest.id}`"
                class="premium-panel w-full basis-full space-y-2 rounded-xl p-2.5"
            >
                <!-- Lo que se usa poco va aquí para que cada fila sea corta. -->
                <slot name="options" />
                <slot name="link" />
                <button
                    v-if="!confirmRecovery"
                    type="button"
                    :disabled="form.processing"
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
                        El acceso personal anterior dejará de funcionar. Si ya
                        hay una respuesta, seguirá guardada.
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
                            :disabled="
                                recoveryForm.processing || form.processing
                            "
                            class="premium-primary min-h-11 rounded-lg text-sm font-bold disabled:opacity-50"
                            @click="generateRecovery"
                        >
                            {{
                                recoveryForm.processing
                                    ? 'Generando...'
                                    : 'Generar'
                            }}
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
            </div>

            <div
                v-if="recoveryUrl"
                class="premium-pill w-full basis-full rounded-xl p-3"
            >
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
                    {{
                        copyMessage ||
                        'Compártelo únicamente con este invitado.'
                    }}
                </p>
            </div>
        </div>
    </div>
</template>
