<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Dices, LinkIcon } from '@lucide/vue';
import { login } from '@/routes';

defineProps<{
    expired?: boolean;
}>();
</script>

<template>
    <Head title="Clover" />
    <main
        class="clover-vote-premium meetup-public flex min-h-screen items-center px-3 py-6 text-zinc-900 sm:px-6"
    >
        <section
            class="vote-premium-panel mx-auto w-full max-w-xl rounded-2xl border bg-white p-6 text-center sm:p-8"
        >
            <Dices class="mx-auto size-11 text-brand-ink" aria-hidden="true" />
            <h1 class="mt-4 text-2xl font-black">
                {{
                    expired
                        ? 'Este enlace ya no funciona'
                        : '¡Hola! Te damos la bienvenida a Clover'
                }}
            </h1>
            <p class="mt-3 text-sm leading-6 text-zinc-600">
                {{
                    expired
                        ? 'Tu organizador ha cambiado tu enlace personal. Abre el último que te haya mandado por WhatsApp, correo o notificación y, si quieres, vuelve a instalar la app desde allí.'
                        : 'Para entrar en tu quedada, abre el enlace personal que te mandó tu organizador por WhatsApp, correo o notificación.'
                }}
            </p>
            <div
                class="mt-5 flex items-start gap-3 rounded-xl bg-violet-50 p-4 text-left text-sm leading-6 text-zinc-700"
            >
                <LinkIcon
                    class="mt-1 size-4 shrink-0 text-brand-ink"
                    aria-hidden="true"
                />
                <p>
                    Consejo: instala la app desde tu enlace personal. Así, al
                    abrirla, irás directo a tu quedada.
                </p>
            </div>
            <Link
                :href="login()"
                class="mt-6 inline-flex min-h-11 items-center justify-center rounded-xl px-4 text-sm font-bold text-brand-ink underline-offset-4 hover:underline"
            >
                Tengo cuenta: iniciar sesión
            </Link>
        </section>
    </main>
</template>
