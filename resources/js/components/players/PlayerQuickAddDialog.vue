<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { UserPlus } from '@lucide/vue';
import { nextTick, ref } from 'vue';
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
import { newSubmissionKey } from '@/lib/submission-key';

/*
 * Añade un jugador habitual sin salir del formulario de una sesión. El
 * servidor vuelve a la misma pantalla y Inertia conserva lo ya escrito.
 */
const props = defineProps<{
    // Ruta del formulario, que el servidor acepta como vuelta.
    back: string;
    players: { id: number; name: string }[];
    label?: string;
}>();

const emit = defineEmits<{ created: [playerId: number] }>();

const open = ref(false);
const connectionError = ref('');
const nameInput = ref<HTMLInputElement | null>(null);
let knownIds = new Set<number>();

// Una clave por jugador: un doble toque o un reintento sin conexión no lo
// duplica. Solo cambia tras guardarlo o al cancelar.
const form = useForm({ name: '', submission_key: newSubmissionKey() });

const setOpen = (value: boolean) => {
    if (form.processing) return;
    open.value = value;
    connectionError.value = '';
    form.clearErrors();
    if (value) {
        knownIds = new Set(props.players.map((player) => player.id));
    } else {
        form.reset();
        form.submission_key = newSubmissionKey();
    }
};

const submit = () => {
    const name = form.name.trim();
    if (form.processing || !name) return;

    form.name = name;
    connectionError.value = '';
    form.post(`/players?back=${encodeURIComponent(props.back)}`, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: (page) => {
            const players = (page.props.players ?? []) as {
                id: number;
                name: string;
            }[];
            const added = players.filter((player) => !knownIds.has(player.id));
            const created =
                added.find((player) => player.name === name) ?? added.at(-1);
            if (created) emit('created', created.id);
            open.value = false;
            form.reset();
            form.submission_key = newSubmissionKey();
        },
        onError: async () => {
            await nextTick();
            nameInput.value?.focus();
        },
        onNetworkError: () => {
            connectionError.value =
                'No se ha podido confirmar si se guardó. Vuelve a pulsar «Guardar jugador»: no se duplicará.';
            return false;
        },
    });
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
                        :disabled="form.processing"
                        :aria-invalid="Boolean(form.errors.name)"
                        :aria-describedby="
                            form.errors.name
                                ? 'quick-player-name-error'
                                : undefined
                        "
                        class="min-h-12 w-full rounded-xl border border-input bg-background px-3 text-base focus-visible:ring-2 focus-visible:ring-brand"
                    />
                    <InputError
                        id="quick-player-name-error"
                        :message="form.errors.name"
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
                        :disabled="form.processing"
                        class="min-h-11 rounded-xl border border-input px-4 text-sm font-bold disabled:opacity-50"
                        @click="setOpen(false)"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing || !form.name.trim()"
                        class="min-h-11 rounded-xl bg-brand px-4 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{
                            form.processing ? 'Guardando...' : 'Guardar jugador'
                        }}
                    </button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
