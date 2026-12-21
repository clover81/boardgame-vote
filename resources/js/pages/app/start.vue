<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { BellRing, CalendarX2, LinkIcon, RotateCw } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { checkWithTimeout } from '@/lib/app-start';
import { resumeFromPush } from '@/lib/push-subscription';
import { login } from '@/routes';

const props = defineProps<{
    expired?: boolean;
    alertsLinkUsed?: boolean;
    // La invitación ya no existe: le quitaron de la sesión o se borró.
    removed?: { organizer: string | null; meetup: string | null };
}>();

// Mientras se comprueba si este móvil tiene avisos activos, mostramos la marca.
// Si le han quitado de la sesión no se le lleva a otra: se le explica aquí.
const checking = ref(!props.removed);
const subscribedAs = ref<string | null>(null);
// La comprobación no respondió (red cortada o a medias): no sabemos si hay sesión.
const unreachable = ref(false);

const check = async () => {
    checking.value = true;
    unreachable.value = false;

    const result = await checkWithTimeout((signal) => resumeFromPush(signal));

    if (result.status === 'unreachable') {
        unreachable.value = true;
        checking.value = false;

        return;
    }

    if (result.value?.url) {
        window.location.replace(result.value.url);

        return;
    }

    if (result.value?.subscribed) {
        subscribedAs.value = result.value.name ?? '';
    }

    checking.value = false;
};

onMounted(() => {
    if (!props.removed) {
        void check();
    }
});
</script>

<template>
    <Head title="Clover" />
    <main
        class="clover-vote-premium meetup-public flex min-h-screen items-center px-3 py-6 text-zinc-900 sm:px-6"
    >
        <div v-if="checking" role="status" class="mx-auto text-center">
            <AppLogoIcon loading class="size-24 rounded-3xl" />
            <span class="sr-only">Abriendo Clover…</span>
        </div>
        <section
            v-else
            class="vote-premium-panel mx-auto w-full max-w-xl rounded-2xl border bg-white p-6 text-center sm:p-8"
        >
            <template v-if="removed">
                <CalendarX2
                    class="mx-auto size-11 text-brand-ink"
                    aria-hidden="true"
                />
                <h1 class="mt-4 text-2xl font-black">
                    Ya no tienes invitación a esta sesión
                </h1>
                <p class="mt-3 text-sm leading-6 text-zinc-600">
                    <template v-if="removed.meetup">
                        La sesión «{{ removed.meetup }}» ha sido modificada.
                    </template>
                    <template v-else>La sesión ha sido modificada.</template>
                    Habla con
                    {{ removed.organizer ?? 'quien te invitó' }}
                    si tienes alguna duda.
                </p>
                <p class="mt-3 text-sm leading-6 text-zinc-600">
                    Cuando te inviten a otra sesión, te llegará un enlace nuevo.
                </p>
                <Link
                    :href="login()"
                    class="mt-6 inline-flex min-h-11 items-center justify-center rounded-xl px-4 text-sm font-bold text-brand-ink underline-offset-4 hover:underline"
                >
                    Tengo cuenta: iniciar sesión
                </Link>
            </template>

            <template v-else-if="subscribedAs !== null">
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
                    hay ninguna sesión; te avisaremos en cuanto haya una y desde
                    aquí entrarás directo.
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
                <AppLogoIcon class="mx-auto size-14 rounded-2xl" />
                <h1 class="mt-4 text-2xl font-black">
                    {{
                        unreachable
                            ? '¡Hola! Te damos la bienvenida a Clover'
                            : alertsLinkUsed
                              ? 'Este enlace de avisos ya se usó'
                              : expired
                                ? 'Este enlace ya no funciona'
                                : '¡Hola! Te damos la bienvenida a Clover'
                    }}
                </h1>
                <template v-if="unreachable">
                    <p class="mt-3 text-sm leading-6 text-zinc-600">
                        No hemos podido comprobar si tienes una sesión
                        pendiente: parece que la conexión va lenta o se ha
                        cortado.
                    </p>
                    <button
                        type="button"
                        class="mt-5 inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand px-5 text-base font-bold text-white shadow-sm transition-colors hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:w-auto"
                        @click="check"
                    >
                        <RotateCw class="size-5" aria-hidden="true" />
                        Reintentar
                    </button>
                </template>
                <p v-else class="mt-3 text-sm leading-6 text-zinc-600">
                    {{
                        alertsLinkUsed
                            ? 'Sirve para un solo móvil y ya se activó en otro, o tu organizador te ha mandado uno nuevo. Si has cambiado de móvil, pídele otro enlace.'
                            : expired
                              ? 'Tu organizador ha cambiado tu enlace personal. Abre el último que te haya mandado por WhatsApp, correo o notificación y, si quieres, vuelve a instalar la app desde allí.'
                              : 'Para entrar en tu sesión, abre el enlace personal que te mandó tu organizador por WhatsApp, correo o notificación.'
                    }}
                </p>
                <div
                    v-if="!alertsLinkUsed && !unreachable"
                    class="mt-5 flex items-start gap-3 rounded-xl bg-violet-50 p-4 text-left text-sm leading-6 text-zinc-700"
                >
                    <LinkIcon
                        class="mt-1 size-4 shrink-0 text-brand-ink"
                        aria-hidden="true"
                    />
                    <p>
                        Consejo: instala la app desde tu enlace personal. Así,
                        al abrirla, irás directo a tu sesión.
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
