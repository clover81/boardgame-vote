<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { BellRing, Dices, LinkIcon } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { resumeFromPush } from '@/lib/push-subscription';
import { login } from '@/routes';

defineProps<{
    expired?: boolean;
    alertsLinkUsed?: boolean;
}>();

// Mientras se comprueba si este móvil tiene avisos activos no se muestra nada.
const checking = ref(true);
const subscribedAs = ref<string | null>(null);

onMounted(async () => {
    try {
        const result = await resumeFromPush();

        if (result?.url) {
            window.location.replace(result.url);

            return;
        }

        if (result?.subscribed) {
            subscribedAs.value = result.name ?? '';
        }
    } catch {
        // Sin conexión o sin permiso: se muestra la bienvenida normal.
    }

    checking.value = false;
});
</script>

<template>
    <Head title="Clover" />
    <main
        class="clover-vote-premium meetup-public flex min-h-screen items-center px-3 py-6 text-zinc-900 sm:px-6"
    >
        <section
            v-if="!checking"
            class="vote-premium-panel mx-auto w-full max-w-xl rounded-2xl border bg-white p-6 text-center sm:p-8"
        >
            <template v-if="subscribedAs !== null">
                <BellRing
                    class="mx-auto size-11 text-brand-ink"
                    aria-hidden="true"
                />
                <h1 class="mt-4 text-2xl font-black">
                    {{
                        subscribedAs
                            ? `¡Todo listo, ${subscribedAs}!`
                            : '¡Todo listo!'
                    }}
                </h1>
                <p class="mt-3 text-sm leading-6 text-zinc-600">
                    Tienes los avisos activados en este móvil. Ahora mismo no
                    hay ninguna quedada; te avisaremos en cuanto haya una y
                    desde aquí entrarás directo.
                </p>
                <!-- Quien también organiza no debe quedarse aquí atascado. -->
                <Link
                    :href="login()"
                    class="mt-6 inline-flex min-h-11 items-center justify-center rounded-xl px-4 text-sm font-bold text-brand-ink underline-offset-4 hover:underline"
                >
                    Tengo cuenta: iniciar sesión
                </Link>
            </template>

            <template v-else>
                <Dices
                    class="mx-auto size-11 text-brand-ink"
                    aria-hidden="true"
                />
                <h1 class="mt-4 text-2xl font-black">
                    {{
                        alertsLinkUsed
                            ? 'Este enlace de avisos ya se usó'
                            : expired
                              ? 'Este enlace ya no funciona'
                              : '¡Hola! Te damos la bienvenida a Clover'
                    }}
                </h1>
                <p class="mt-3 text-sm leading-6 text-zinc-600">
                    {{
                        alertsLinkUsed
                            ? 'Sirve para un solo móvil y ya se activó en otro, o tu organizador te ha mandado uno nuevo. Si has cambiado de móvil, pídele otro enlace.'
                            : expired
                              ? 'Tu organizador ha cambiado tu enlace personal. Abre el último que te haya mandado por WhatsApp, correo o notificación y, si quieres, vuelve a instalar la app desde allí.'
                              : 'Para entrar en tu quedada, abre el enlace personal que te mandó tu organizador por WhatsApp, correo o notificación.'
                    }}
                </p>
                <div
                    v-if="!alertsLinkUsed"
                    class="mt-5 flex items-start gap-3 rounded-xl bg-violet-50 p-4 text-left text-sm leading-6 text-zinc-700"
                >
                    <LinkIcon
                        class="mt-1 size-4 shrink-0 text-brand-ink"
                        aria-hidden="true"
                    />
                    <p>
                        Consejo: instala la app desde tu enlace personal. Así,
                        al abrirla, irás directo a tu quedada.
                    </p>
                </div>
                <Link
                    :href="login()"
                    class="mt-6 inline-flex min-h-11 items-center justify-center rounded-xl px-4 text-sm font-bold text-brand-ink underline-offset-4 hover:underline"
                >
                    Tengo cuenta: iniciar sesión
                </Link>
            </template>
        </section>
    </main>
</template>
