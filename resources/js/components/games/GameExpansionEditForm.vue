<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import InputError from '@/components/InputError.vue';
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

const nameInput = ref<HTMLInputElement | null>(null);

onMounted(() => nameInput.value?.focus());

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
            <div>
                <input
                    ref="nameInput"
                    v-model="form.name"
                    aria-label="Nombre"
                    :aria-invalid="form.errors.name ? true : undefined"
                    type="text"
                    class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="Nombre"
                />

                <InputError :message="form.errors.name" />
            </div>

            <div>
                <input
                    v-model="form.image_url"
                    aria-label="URL de imagen"
                    :aria-invalid="form.errors.image_url ? true : undefined"
                    type="url"
                    class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="URL de imagen"
                />

                <InputError :message="form.errors.image_url" />
            </div>

            <div>
                <input
                    v-model="form.bgg_url"
                    aria-label="URL de BoardGameGeek"
                    :aria-invalid="form.errors.bgg_url ? true : undefined"
                    type="url"
                    class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="URL de BoardGameGeek"
                />

                <InputError :message="form.errors.bgg_url" />
            </div>

            <div>
                <input
                    v-model="form.youtube_url"
                    aria-label="URL de tutorial"
                    :aria-invalid="form.errors.youtube_url ? true : undefined"
                    type="url"
                    class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="URL de tutorial"
                />

                <InputError :message="form.errors.youtube_url" />
            </div>

            <div>
                <textarea
                    v-model="form.notes"
                    aria-label="Notas"
                    :aria-invalid="form.errors.notes ? true : undefined"
                    rows="3"
                    class="w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="Notas..."
                />

                <InputError :message="form.errors.notes" />
            </div>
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
