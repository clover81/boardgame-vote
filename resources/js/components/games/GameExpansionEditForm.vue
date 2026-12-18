<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import type { GameExpansion } from '@/types/games';

const props = defineProps<{
    gameId: number;
    expansion: GameExpansion;
}>();

const emit = defineEmits<{
    close: [];
}>();

const form = useForm({
    name: props.expansion.name,
    image_url: props.expansion.image_url ?? '',
    bgg_url: props.expansion.bgg_url ?? '',
    youtube_url: props.expansion.youtube_url ?? '',
    notes: props.expansion.notes ?? '',
});

const submit = () => {
    form.patch(`/games/${props.gameId}/expansions/${props.expansion.id}`, {
        preserveScroll: true,

        onSuccess: () => {
            emit('close');
        },
    });
};
</script>

<template>
    <form class="p-5" @submit.prevent="submit">
        <h3 class="font-bold">Editar expansión</h3>

        <div class="mt-4 space-y-4">
            <input
                v-model="form.name"
                type="text"
                class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                placeholder="Nombre"
            />

            <input
                v-model="form.image_url"
                type="url"
                class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                placeholder="URL de imagen"
            />

            <input
                v-model="form.bgg_url"
                type="url"
                class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                placeholder="URL de BoardGameGeek"
            />

            <input
                v-model="form.youtube_url"
                type="url"
                class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                placeholder="URL de tutorial"
            />

            <textarea
                v-model="form.notes"
                rows="3"
                class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                placeholder="Notas..."
            />
        </div>

        <div class="mt-5 flex gap-3">
            <button
                type="submit"
                :disabled="form.processing"
                class="rounded-xl bg-brand px-4 py-2 font-bold text-white disabled:opacity-50"
            >
                Guardar
            </button>

            <button
                type="button"
                class="rounded-xl border px-4 py-2 font-semibold"
                @click="emit('close')"
            >
                Cancelar
            </button>
        </div>
    </form>
</template>
