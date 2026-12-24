<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { Plus } from '@lucide/vue';

import { useForm } from '@inertiajs/vue3';

import InputError from '@/components/InputError.vue';

const showCreateForm = ref(false);
const createCollectionButton = ref<HTMLButtonElement | null>(null);
const collectionNameInput = ref<HTMLInputElement | null>(null);

const form = useForm({
    name: '',
});

const toggleCreateForm = async () => {
    if (form.processing) return;

    showCreateForm.value = !showCreateForm.value;
    if (showCreateForm.value) {
        await nextTick();
        collectionNameInput.value?.focus();
    }
};

const submit = () => {
    if (form.processing) return;

    form.post('/collections', {
        preserveScroll: true,

        onSuccess: async () => {
            form.reset();
            showCreateForm.value = false;
            await nextTick();
            createCollectionButton.value?.focus();
        },

        onError: async () => {
            await nextTick();
            collectionNameInput.value?.focus();
        },
    });
};
</script>

<template>
    <div
        class="mt-3 flex flex-col gap-4 @min-[38rem]/collections:flex-row @min-[38rem]/collections:items-center @min-[38rem]/collections:justify-between"
    >
        <button
            type="button"
            class="premium-primary inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-5 py-2.5 font-bold sm:py-3 @min-[38rem]/collections:w-auto"
            ref="createCollectionButton"
            :aria-expanded="showCreateForm"
            :aria-disabled="form.processing"
            @click="toggleCreateForm"
        >
            <Plus
                v-if="!showCreateForm"
                class="size-5 shrink-0"
                aria-hidden="true"
            />
            {{ showCreateForm ? 'Cancelar' : 'Nueva colección' }}
        </button>
    </div>

    <form
        v-if="showCreateForm"
        class="premium-panel mt-4 rounded-2xl p-4 sm:mt-8 sm:p-6"
        @submit.prevent="submit"
    >
        <h2 class="text-lg font-bold text-zinc-900 dark:text-zinc-100">
            Crear colección
        </h2>

        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            Por ejemplo: "Colección de Ana" o "Juegos del grupo".
        </p>

        <div class="mt-5 flex flex-col gap-3 sm:flex-row">
            <div class="flex-1">
                <input
                    ref="collectionNameInput"
                    v-model="form.name"
                    type="text"
                    aria-label="Nombre de la colección"
                    :aria-invalid="Boolean(form.errors.name)"
                    :aria-describedby="
                        form.errors.name ? 'collection-name-error' : undefined
                    "
                    class="premium-control min-h-11 w-full rounded-xl px-4 py-3"
                    placeholder="Nombre de la colección"
                />

                <InputError
                    id="collection-name-error"
                    :message="form.errors.name"
                />
            </div>

            <button
                type="submit"
                :disabled="form.processing"
                class="rounded-xl bg-highlight px-5 py-3 font-bold text-black transition hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50 dark:focus-visible:outline-highlight"
            >
                {{ form.processing ? 'Creando...' : 'Crear' }}
            </button>
        </div>
    </form>
</template>
