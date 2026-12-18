<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{
    gameId: number;
}>();

const open = ref(false);

const form = useForm({
    name: '',
    image_url: '',
    bgg_url: '',
    youtube_url: '',
    notes: '',
});

const submit = () => {
    form.post(`/games/${props.gameId}/expansions`, {
        preserveScroll: true,

        onSuccess: () => {
            form.reset();
            open.value = false;
        },
    });
};
</script>

<template>
    <div class="mt-6">
        <button
            type="button"
            :aria-expanded="open"
            aria-controls="manual-expansion-form"
            class="rounded-xl border border-zinc-300 px-5 py-3 text-sm font-bold text-zinc-800 transition hover:border-brand hover:text-brand-ink dark:border-zinc-700 dark:text-zinc-200 dark:hover:text-highlight-ink"
            @click="open = !open"
        >
            {{ open ? '− Ocultar formulario manual' : '+ Añadir manualmente' }}
        </button>
    </div>

    <form
        v-if="open"
        id="manual-expansion-form"
        class="premium-panel mt-4 rounded-2xl p-4 sm:p-6"
        @submit.prevent="submit"
    >
        <h3 class="text-lg font-bold">+ Añadir expansión</h3>

        <div class="mt-5 grid gap-4 md:grid-cols-2">
            <div>
                <label class="text-sm font-semibold"> Nombre * </label>

                <input
                    v-model="form.name"
                    type="text"
                    class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="Ej: Matcha"
                />

                <p
                    v-if="form.errors.name"
                    class="mt-2 text-sm text-red-700 dark:text-red-400"
                >
                    {{ form.errors.name }}
                </p>
            </div>

            <div>
                <label class="text-sm font-semibold"> Imagen </label>

                <input
                    v-model="form.image_url"
                    type="url"
                    class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="https://..."
                />
            </div>

            <div>
                <label class="text-sm font-semibold"> BoardGameGeek </label>

                <input
                    v-model="form.bgg_url"
                    type="url"
                    class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="https://boardgamegeek.com/..."
                />
            </div>

            <div>
                <label class="text-sm font-semibold"> Tutorial YouTube </label>

                <input
                    v-model="form.youtube_url"
                    type="url"
                    class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="https://youtube.com/..."
                />
            </div>
        </div>

        <div class="mt-4">
            <label class="text-sm font-semibold"> Notas </label>

            <textarea
                v-model="form.notes"
                rows="3"
                class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                placeholder="Información sobre la expansión..."
            />
        </div>

        <button
            type="submit"
            :disabled="form.processing"
            class="mt-5 rounded-xl bg-brand px-5 py-3 font-bold text-white transition hover:opacity-90 disabled:opacity-50"
        >
            {{ form.processing ? 'Guardando...' : 'Añadir expansión' }}
        </button>
    </form>
</template>
