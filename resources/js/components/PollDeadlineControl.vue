<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { AlarmClock } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';

const props = defineProps<{
    pollId: number;
    deadline: string | null;
    deadlineLabel: string | null;
    // Vencido sin votos: sigue abierta hasta que el organizador decida.
    deadlinePassed?: boolean;
    // En borrador, un plazo pasado impide abrirla.
    draft?: boolean;
}>();

const editing = ref(false);

const form = useForm({
    voting_deadline_at: props.deadline ?? '',
});

// No se puede elegir un momento pasado (hora local del dispositivo).
const minValue = computed(() => {
    const now = new Date(Date.now() + 10 * 60 * 1000);
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
});

const save = (value: string | null) => {
    if (form.processing) return;

    form.voting_deadline_at = value ?? '';
    form.transform((data) => ({
        voting_deadline_at: data.voting_deadline_at || null,
    })).patch(`/polls/${props.pollId}/deadline`, {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = false;
        },
    });
};

const startEditing = () => {
    form.clearErrors();
    form.voting_deadline_at = props.deadline ?? '';
    editing.value = true;
};
</script>

<template>
    <section
        class="mt-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-800"
        aria-labelledby="poll-deadline-title"
    >
        <div class="flex items-start gap-3">
            <AlarmClock
                class="mt-0.5 size-5 shrink-0 text-brand-ink dark:text-highlight-ink"
                aria-hidden="true"
            />
            <div class="min-w-0 flex-1">
                <h3 id="poll-deadline-title" class="font-bold">
                    Plazo para votar
                </h3>
                <p
                    v-if="deadlineLabel && deadlinePassed && draft && !editing"
                    class="mt-1 text-sm font-semibold text-orange-800 dark:text-orange-300"
                >
                    El plazo era {{ deadlineLabel }} y ya ha pasado. Cámbialo o
                    quítalo para poder abrir la votación.
                </p>
                <p
                    v-else-if="deadlineLabel && deadlinePassed && !editing"
                    class="mt-1 text-sm font-semibold text-orange-800 dark:text-orange-300"
                >
                    El plazo venció {{ deadlineLabel }} sin ningún voto
                    completo, así que sigue abierta. Ciérrala cuando alguien
                    vote o pon un plazo nuevo.
                </p>
                <p
                    v-else-if="deadlineLabel && !editing"
                    class="mt-1 text-sm text-zinc-700 dark:text-zinc-300"
                >
                    Se cerrará sola {{ deadlineLabel }} si ya ha votado alguien;
                    si no, seguirá abierta y te avisaremos. 4&nbsp;horas antes
                    se recordará por correo a quien no haya votado.
                </p>
                <p
                    v-else-if="!editing"
                    class="mt-1 text-sm text-zinc-600 dark:text-zinc-400"
                >
                    Sin plazo: la cierras tú cuando quieras. Con plazo se cierra
                    sola a esa hora (si ya ha votado alguien) y recuerda a quien
                    falte por votar.
                </p>
            </div>
        </div>

        <form
            v-if="editing"
            class="mt-3 space-y-3"
            @submit.prevent="save(form.voting_deadline_at)"
        >
            <label for="poll-deadline-input" class="block text-sm font-bold">
                Día y hora
            </label>
            <input
                id="poll-deadline-input"
                v-model="form.voting_deadline_at"
                type="datetime-local"
                required
                :min="minValue"
                :aria-invalid="Boolean(form.errors.voting_deadline_at)"
                :aria-describedby="
                    form.errors.voting_deadline_at
                        ? 'poll-deadline-error'
                        : undefined
                "
                class="premium-control min-h-11 w-full rounded-xl px-3 py-2"
            />
            <InputError
                id="poll-deadline-error"
                :message="form.errors.voting_deadline_at"
            />
            <div class="grid grid-cols-2 gap-2">
                <button
                    type="button"
                    class="premium-outline min-h-11 rounded-xl px-3 font-bold"
                    @click="editing = false"
                >
                    Cancelar
                </button>
                <button
                    type="submit"
                    :disabled="form.processing || !form.voting_deadline_at"
                    class="premium-primary min-h-11 rounded-xl px-3 font-bold disabled:opacity-50"
                >
                    {{ form.processing ? 'Guardando…' : 'Guardar plazo' }}
                </button>
            </div>
        </form>

        <div v-else class="mt-3 flex flex-wrap gap-2">
            <button
                type="button"
                class="premium-outline min-h-11 flex-1 rounded-xl px-3 text-sm font-bold"
                @click="startEditing"
            >
                {{ deadline ? 'Cambiar plazo' : 'Poner plazo' }}
            </button>
            <button
                v-if="deadline"
                type="button"
                :disabled="form.processing"
                class="min-h-11 rounded-xl px-3 text-sm font-bold text-red-700 hover:bg-red-50 disabled:opacity-50 dark:text-red-400 dark:hover:bg-red-950/30"
                @click="save(null)"
            >
                Quitar plazo
            </button>
        </div>
    </section>
</template>
