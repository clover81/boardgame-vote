<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { BellOff, CircleCheck, MailQuestion } from '@lucide/vue';

const props = defineProps<{
    playerName: string;
    status: 'subscribed' | 'unsubscribed' | 'stale';
    confirmUrl: string;
}>();

const form = useForm({});

const confirm = () => {
    if (form.processing) return;
    form.post(props.confirmUrl, { preserveScroll: true });
};
</script>

<template>
    <Head title="Avisos por correo · Clover" />
    <main
        class="clover-vote-premium meetup-public min-h-screen px-3 py-6 text-zinc-900 sm:px-6"
    >
        <section
            class="vote-premium-panel mx-auto max-w-xl rounded-2xl border bg-white p-5 text-center sm:p-8"
            aria-live="polite"
        >
            <template v-if="status === 'subscribed'">
                <BellOff
                    class="mx-auto size-10 text-brand-ink"
                    aria-hidden="true"
                />
                <h1 class="mt-4 text-2xl font-black">
                    ¿Dejar de recibir avisos?
                </h1>
                <p class="mt-3 text-sm leading-6 text-zinc-600">
                    Hola, {{ playerName }}. Ya no te llegarán correos cuando una
                    quedada cambie de fase. Tu enlace personal seguirá
                    funcionando igual.
                </p>
                <button
                    type="button"
                    :disabled="form.processing"
                    class="vote-premium-primary mt-5 min-h-12 w-full rounded-xl bg-brand px-4 font-bold text-white disabled:opacity-50"
                    @click="confirm"
                >
                    {{
                        form.processing
                            ? 'Guardando…'
                            : 'Sí, no quiero más avisos'
                    }}
                </button>
            </template>

            <template v-else-if="status === 'unsubscribed'">
                <CircleCheck
                    class="mx-auto size-10 text-emerald-700"
                    aria-hidden="true"
                />
                <h1 class="mt-4 text-2xl font-black">
                    Listo, {{ playerName }}
                </h1>
                <p class="mt-3 text-sm leading-6 text-zinc-600">
                    No te enviaremos más avisos por correo. Si cambias de idea,
                    pide al organizador que vuelva a guardar tu correo.
                </p>
            </template>

            <template v-else>
                <MailQuestion
                    class="mx-auto size-10 text-zinc-500"
                    aria-hidden="true"
                />
                <h1 class="mt-4 text-2xl font-black">Este enlace ya no vale</h1>
                <p class="mt-3 text-sm leading-6 text-zinc-600">
                    Era para otra dirección de correo. Usa el enlace del último
                    aviso que hayas recibido.
                </p>
            </template>

            <p class="mt-6 text-xs text-zinc-500">
                Clover · Buenos juegos, mejor compañía.
            </p>
        </section>
    </main>
</template>
