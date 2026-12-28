<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { UserPlus } from '@lucide/vue';
import { computed, nextTick, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { quickAddPlayer, type QuickAddedPlayer } from '@/lib/player-quick-add';
import { newSubmissionKey } from '@/lib/submission-key';

/*
 * Añade un jugador habitual sin salir del formulario de una sesión. La
 * respuesta de esta petición trae el jugador guardado (también si es un
 * reintento), así que otra pestaña que añada jugadores a la vez no se mezcla.
 * El formulario lo añade a su lista al momento, sin esperar a otra petición,
 * y después recarga solo la lista de jugadores: lo escrito se conserva.
 */
defineProps<{ label?: string }>();

const emit = defineEmits<{ created: [player: QuickAddedPlayer] }>();

const open = ref(false);
const processing = ref(false);
const connectionError = ref('');
const nameError = ref('');
const nameInput = ref<HTMLInputElement | null>(null);

// Una clave por jugador: un doble toque o un reintento sin conexión no lo
// duplica. Solo cambia tras guardarlo o al cancelar.
const form = reactive({ name: '', submission_key: newSubmissionKey() });
const canSubmit = computed(() => !processing.value && form.name.trim() !== '');

const reset = () => {
    form.name = '';
    form.submission_key = newSubmissionKey();
};

const setOpen = (value: boolean) => {
    if (processing.value) return;
    open.value = value;
    connectionError.value = '';
    nameError.value = '';
    if (!value) reset();
};

const submit = async () => {
    const name = form.name.trim();
    if (processing.value || !name) return;

    form.name = name;
    connectionError.value = '';
    nameError.value = '';
    processing.value = true;
    const outcome = await quickAddPlayer({
        name,
        submission_key: form.submission_key,
    });
    processing.value = false;

    if (outcome.kind === 'created') {
        // La respuesta trae el jugador guardado: el formulario lo añade a su
        // lista sin pedirla otra vez, por si la conexión se corta ahora.
        emit('created', outcome.player);
        open.value = false;
        reset();
        toast.success('Jugador añadido correctamente.');
        // Solo para traer jugadores añadidos desde otras pestañas: si falla,
        // el recién guardado ya está en la lista.
        router.reload({ only: ['players'] });
        return;
    }
    if (outcome.kind === 'invalid') {
        nameError.value = outcome.message;
        await nextTick();
        nameInput.value?.focus();
        return;
    }
    connectionError.value = outcome.message;
};
</script>

<template>
    <Dialog :open="open" @update:open="setOpen">
        <DialogTrigger as-child>
            <button
                type="button"
                data-player-quick-add
                class="premium-outline inline-flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm font-bold"
            >
                <UserPlus class="size-4 shrink-0" aria-hidden="true" />
                {{ label ?? 'Añadir jugador' }}
            </button>
        </DialogTrigger>
        <DialogContent
            class="max-h-[calc(100dvh-2rem)] max-w-[calc(100%-2rem)] gap-3 overflow-y-auto rounded-2xl p-4 sm:max-w-md sm:p-6"
        >
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <UserPlus class="size-5 shrink-0" aria-hidden="true" />
                    Añadir jugador
                </DialogTitle>
                <DialogDescription class="text-left">
                    Se guardará en tus jugadores habituales y quedará invitado a
                    esta sesión. Su color y su contacto se cambian después desde
                    su ficha.
                </DialogDescription>
            </DialogHeader>
            <form class="min-w-0 space-y-3" @submit.prevent="submit">
                <div>
                    <label for="quick-player-name" class="mb-2 block font-bold">
                        Nombre
                    </label>
                    <input
                        id="quick-player-name"
                        ref="nameInput"
                        v-model="form.name"
                        type="text"
                        maxlength="255"
                        autocomplete="off"
                        required
                        placeholder="Juan"
                        :disabled="processing"
                        :aria-invalid="Boolean(nameError)"
                        :aria-describedby="
                            nameError ? 'quick-player-name-error' : undefined
                        "
                        class="min-h-12 w-full rounded-xl border border-input bg-background px-3 text-base focus-visible:ring-2 focus-visible:ring-brand"
                    />
                    <InputError
                        id="quick-player-name-error"
                        :message="nameError"
                    />
                </div>
                <p
                    v-if="connectionError"
                    role="alert"
                    class="text-sm text-red-700 dark:text-red-300"
                >
                    {{ connectionError }}
                </p>
                <DialogFooter class="grid grid-cols-2 gap-2 sm:grid-cols-2">
                    <button
                        type="button"
                        :disabled="processing"
                        class="min-h-11 rounded-xl border border-input px-4 text-sm font-bold disabled:opacity-50"
                        @click="setOpen(false)"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :disabled="!canSubmit"
                        class="min-h-11 rounded-xl bg-brand px-4 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ processing ? 'Guardando...' : 'Guardar jugador' }}
                    </button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
