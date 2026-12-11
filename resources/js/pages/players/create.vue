<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import InputError from '@/components/InputError.vue';
import PlayerColorPicker from '@/components/PlayerColorPicker.vue';
import PlayerContactFields from '@/components/PlayerContactFields.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';

const form = useForm({
    name: '',
    color: 'violet',
    contact_email: '',
    contact_phone: '',
});

const nameInput = ref<HTMLInputElement | null>(null);

const submit = () => {
    if (form.processing || !form.name.trim()) return;

    form.name = form.name.trim();

    form.post('/players', {
        preserveScroll: true,
        onError: async (errors) => {
            await nextTick();
            if (errors.name) nameInput.value?.focus();
        },
    });
};
</script>

<template>
    <Head title="Añadir jugador" />

    <AppLayout>
        <div
            class="clover-premium players-premium mx-auto w-full max-w-3xl px-4 py-4 sm:px-6 sm:py-6"
        >
            <Link
                data-back-link
                href="/players"
                class="-my-3 inline-block py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                ← Volver a jugadores
            </Link>

            <h1
                class="premium-heading mt-4 text-2xl font-black tracking-tight sm:text-3xl"
            >
                Añadir jugador
            </h1>

            <form
                class="premium-panel mt-5 space-y-5 rounded-2xl p-4 sm:mt-6 sm:space-y-6 sm:p-7"
                @submit.prevent="submit"
            >
                <div>
                    <label
                        for="create-player-name"
                        class="mb-2 block font-bold"
                    >
                        Nombre
                    </label>

                    <input
                        id="create-player-name"
                        ref="nameInput"
                        :aria-invalid="Boolean(form.errors.name)"
                        :aria-describedby="
                            form.errors.name
                                ? 'create-player-name-error'
                                : undefined
                        "
                        autocomplete="off"
                        v-model="form.name"
                        type="text"
                        maxlength="255"
                        required
                        placeholder="Juan"
                        class="premium-control min-h-11 w-full rounded-xl px-4 py-3"
                    />

                    <InputError
                        id="create-player-name-error"
                        :message="form.errors.name"
                    />
                </div>

                <div>
                    <PlayerColorPicker v-model="form.color" />
                    <InputError :message="form.errors.color" />
                </div>
                <PlayerContactFields
                    v-model:email="form.contact_email"
                    v-model:phone="form.contact_phone"
                    id-prefix="create-player"
                    :errors="form.errors"
                />

                <button
                    type="submit"
                    :disabled="form.processing || !form.name.trim()"
                    class="premium-primary min-h-11 w-full rounded-xl px-6 py-3 font-bold disabled:cursor-not-allowed disabled:opacity-50"
                >
                    {{ form.processing ? 'Guardando...' : 'Guardar jugador' }}
                </button>
            </form>
        </div>
        <ScrollToTopProgress
            :remember-position="false"
            compact-on-mobile
            hide-near-bottom
        />
    </AppLayout>
</template>
