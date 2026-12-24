<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { ref } from 'vue';
import { Minus, Plus } from '@lucide/vue';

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
            class="inline-flex items-center gap-2 rounded-xl border border-zinc-300 px-5 py-3 text-sm font-bold text-zinc-800 transition hover:border-brand hover:text-brand-ink dark:border-zinc-700 dark:text-zinc-200 dark:hover:text-highlight-ink"
            @click="open = !open"
        >
            <component
                :is="open ? Minus : Plus"
                class="size-4 shrink-0"
                aria-hidden="true"
            />
            {{ open ? 'Ocultar formulario manual' : 'Añadir manualmente' }}
        </button>
    </div>

    <form
        v-if="open"
        id="manual-expansion-form"
        class="premium-panel mt-4 rounded-2xl p-4 sm:p-6"
        @submit.prevent="submit"
    >
        <h3 class="text-lg font-bold">Añadir expansión</h3>

        <div class="mt-5 grid gap-4 md:grid-cols-2">
            <div>
                <label
                    for="manual-expansion-name"
                    class="text-sm font-semibold"
                >
                    Nombre *
                </label>

                <input
                    id="manual-expansion-name"
                    v-model="form.name"
                    :aria-invalid="form.errors.name ? true : undefined"
                    type="text"
                    class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="Ej: Matcha"
                />

                <InputError :message="form.errors.name" />
            </div>

            <div>
                <label
                    for="manual-expansion-image-url"
                    class="text-sm font-semibold"
                >
                    Imagen
                </label>

                <input
                    id="manual-expansion-image-url"
                    v-model="form.image_url"
                    :aria-invalid="form.errors.image_url ? true : undefined"
                    type="url"
                    class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="https://..."
                />

                <InputError :message="form.errors.image_url" />
            </div>

            <div>
                <label
                    for="manual-expansion-bgg-url"
                    class="text-sm font-semibold"
                >
                    BoardGameGeek
                </label>

                <input
                    id="manual-expansion-bgg-url"
                    v-model="form.bgg_url"
                    :aria-invalid="form.errors.bgg_url ? true : undefined"
                    type="url"
                    class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="https://boardgamegeek.com/..."
                />

                <InputError :message="form.errors.bgg_url" />
            </div>

            <div>
                <label
                    for="manual-expansion-youtube-url"
                    class="text-sm font-semibold"
                >
                    Tutorial YouTube
                </label>

                <input
                    id="manual-expansion-youtube-url"
                    v-model="form.youtube_url"
                    :aria-invalid="form.errors.youtube_url ? true : undefined"
                    type="url"
                    class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                    placeholder="https://youtube.com/..."
                />

                <InputError :message="form.errors.youtube_url" />
            </div>
        </div>

        <div class="mt-4">
            <label for="manual-expansion-notes" class="text-sm font-semibold">
                Notas
            </label>

            <textarea
                id="manual-expansion-notes"
                v-model="form.notes"
                :aria-invalid="form.errors.notes ? true : undefined"
                rows="3"
                class="mt-2 w-full rounded-xl border bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                placeholder="Información sobre la expansión..."
            />

            <InputError :message="form.errors.notes" />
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
