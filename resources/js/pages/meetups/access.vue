<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';

const props = defineProps<{ recoverUrl: string }>();
const form = useForm({ credential: '' });
const connectionError = ref('');
onMounted(() => {
    const value = new URLSearchParams(window.location.hash.slice(1)).get(
        'respuesta',
    );
    if (value && /^[a-f0-9]{64}$/.test(value)) {
        form.credential = value;
        window.history.replaceState(
            window.history.state,
            '',
            window.location.pathname + window.location.search,
        );
    }
});
const recover = () => {
    if (!form.credential || form.processing) return;
    connectionError.value = '';
    form.post(props.recoverUrl, {
        preserveState: 'errors',
        onNetworkError: () => {
            connectionError.value =
                'No se ha podido abrir el enlace. Comprueba tu conexión.';
            return false;
        },
    });
};
</script>

<template>
    <Head title="Invitación personal · Clover" />
    <main
        class="clover-vote-premium meetup-public min-h-screen px-3 py-6 text-zinc-900 sm:px-6"
    >
        <section
            class="vote-premium-panel mx-auto max-w-2xl rounded-2xl border bg-white p-5 text-center sm:p-8"
        >
            <KeyRound
                class="mx-auto size-10 text-[#5200FF]"
                aria-hidden="true"
            />
            <h1 class="mt-4 text-2xl font-black">Invitación personal</h1>
            <template v-if="form.credential">
                <p class="mt-3 text-sm leading-6 text-zinc-600">
                    Has abierto un enlace personal anterior. Puedes seguir
                    utilizándolo para consultar tu invitación.
                </p>
                <button
                    type="button"
                    :disabled="form.processing"
                    @click="recover"
                    class="vote-premium-primary mt-4 min-h-12 w-full rounded-xl bg-[#5200FF] px-4 font-bold text-white disabled:opacity-50"
                >
                    {{
                        form.processing ? 'Abriendo...' : 'Abrir mi invitación'
                    }}
                </button>
                <p
                    v-if="form.errors.credential || connectionError"
                    role="alert"
                    class="mt-3 text-sm text-red-700"
                >
                    {{ form.errors.credential || connectionError }}
                </p>
            </template>
            <p v-else class="mt-3 text-sm leading-6 text-zinc-600">
                Ahora cada invitado tiene su propio enlace. Pide al organizador
                que te envíe tu invitación personal por WhatsApp.
            </p>
            <p class="mt-6 text-xs text-zinc-500">
                Clover · Buenos juegos, mejor compañía.
            </p>
        </section>
        <ScrollToTopProgress :remember-position="false" compact-on-mobile />
    </main>
</template>
