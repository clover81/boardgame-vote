<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import { backLink } from '@/lib/back-link';
import AppLayout from '@/layouts/AppLayout.vue';
import InputError from '@/components/InputError.vue';
import PlayerColorPicker from '@/components/PlayerColorPicker.vue';
import PlayerContactFields from '@/components/PlayerContactFields.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';

const props = defineProps<{
    player: {
        id: number;
        name: string;
        color: string | null;
        contact_email: string | null;
        contact_phone: string | null;
        email_unsubscribed: boolean;
        account_email: {
            email: string;
            source: 'account' | 'invitation';
        } | null;
    };
}>();

const form = useForm({
    name: props.player.name,
    // Sin color asignado se deja sin marcar: guardar no debe asignar uno.
    color: props.player.color as string | null,
    // Si tiene cuenta en Clover y aún no hay correo, se propone el de su cuenta.
    contact_email:
        props.player.contact_email ?? props.player.account_email?.email ?? '',
    contact_phone: props.player.contact_phone ?? '',
});

const nameInput = ref<HTMLInputElement | null>(null);

const submit = () => {
    if (form.processing || !form.name.trim()) return;

    form.name = form.name.trim();

    form.patch(`/players/${props.player.id}`, {
        preserveScroll: true,
        onError: async (errors) => {
            await nextTick();
            if (errors.name) nameInput.value?.focus();
        },
    });
};

// Abierta desde la ficha del jugador: vuelve a la ficha.
const currentPage = usePage();
const playerBackLink = computed(() => {
    const ownPage = `/players/${props.player.id}`;
    const back = new URLSearchParams(currentPage.url.split('?')[1] ?? '').get(
        'back',
    );

    return backLink(back === ownPage ? ownPage : '/players');
});
</script>

<template>
    <Head :title="`Editar ${player.name}`" />
    <AppLayout>
        <div
            class="clover-premium players-premium mx-auto w-full max-w-3xl px-4 py-4 sm:px-6 sm:py-6"
        >
            <Link
                data-back-link
                :href="playerBackLink.href"
                class="-my-3 inline-block py-3 text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                ← {{ playerBackLink.label }}
            </Link>
            <h1
                class="premium-heading mt-4 text-2xl font-black tracking-tight sm:text-3xl"
            >
                Editar jugador
            </h1>
            <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                Cambia el nombre, el color o el contacto sin perder sus partidas
                ni sus votaciones.
            </p>

            <form
                class="premium-panel mt-5 space-y-5 rounded-2xl p-4 sm:mt-6 sm:space-y-6 sm:p-7"
                @submit.prevent="submit"
            >
                <div>
                    <label for="edit-player-name" class="mb-2 block font-bold"
                        >Nombre</label
                    >
                    <input
                        id="edit-player-name"
                        ref="nameInput"
                        :aria-invalid="Boolean(form.errors.name)"
                        :aria-describedby="
                            form.errors.name
                                ? 'edit-player-name-error'
                                : undefined
                        "
                        autocomplete="off"
                        v-model="form.name"
                        type="text"
                        maxlength="255"
                        required
                        class="premium-control min-h-11 w-full rounded-xl px-4 py-3"
                    />
                    <InputError
                        id="edit-player-name-error"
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
                    id-prefix="edit-player"
                    :errors="form.errors"
                    :email-unsubscribed="player.email_unsubscribed"
                    :account-email="player.account_email?.email"
                    :account-email-source="player.account_email?.source"
                    :account-email-unsaved="!player.contact_email"
                />
                <button
                    type="submit"
                    :disabled="form.processing || !form.name.trim()"
                    class="premium-primary min-h-11 w-full rounded-xl px-6 py-3 font-bold disabled:cursor-not-allowed disabled:opacity-50"
                >
                    {{ form.processing ? 'Guardando…' : 'Guardar cambios' }}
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
