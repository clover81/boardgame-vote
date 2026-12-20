<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    BellOff,
    BellRing,
    CheckCircle2,
    Download,
    EllipsisVertical,
    Share,
    SquarePlus,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import RollingDicesIcon from '@/components/icons/RollingDicesIcon.vue';
import { playerMeepleColor, playerNameColor } from '@/lib/player-colors';
import {
    enablePush,
    isIos,
    isStandalone,
    pushSupported,
} from '@/lib/push-subscription';
import { vSwingCard } from '@/lib/swing-card';

const props = defineProps<{
    player: { name: string; color: string | null };
    organizer: string | null;
    pushPublicKey: string | null;
    urls: { subscribe: string };
}>();

type BeforeInstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

// Hasta comprobar el navegador no se muestra nada, para no parpadear.
const ready = ref(false);
const ios = ref(false);
const standalone = ref(false);
const supported = ref(false);
const installed = ref(false);
const installPrompt = ref<BeforeInstallPromptEvent | null>(null);
const status = ref<'idle' | 'busy' | 'on' | 'denied' | 'used' | 'failed'>(
    'idle',
);

const needsIosInstall = computed(() => ios.value && !standalone.value);
const appReady = computed(() => standalone.value || installed.value);

const onInstallPrompt = (event: Event) => {
    event.preventDefault();
    installPrompt.value = event as BeforeInstallPromptEvent;
};

const onInstalled = () => {
    installed.value = true;
    installPrompt.value = null;
};

onMounted(() => {
    ios.value = isIos();
    standalone.value = isStandalone();
    supported.value = pushSupported();

    if (supported.value && Notification.permission === 'denied') {
        status.value = 'denied';
    }

    window.addEventListener('beforeinstallprompt', onInstallPrompt);
    window.addEventListener('appinstalled', onInstalled);
    ready.value = true;
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeinstallprompt', onInstallPrompt);
    window.removeEventListener('appinstalled', onInstalled);
});

async function install() {
    const prompt = installPrompt.value;
    if (!prompt) return;

    await prompt.prompt();
    const choice = await prompt.userChoice;
    installPrompt.value = null;

    if (choice.outcome === 'accepted') {
        installed.value = true;
    }
}

async function activate() {
    if (!props.pushPublicKey || status.value === 'busy') return;

    status.value = 'busy';

    try {
        const result = await enablePush(
            props.urls.subscribe,
            props.pushPublicKey,
        );
        status.value =
            result === 'on' ? 'on' : result === 'denied' ? 'denied' : 'idle';
    } catch (error) {
        // 404: el enlace ya se usó en otro móvil o se generó uno nuevo.
        status.value = String(error).includes(' 404') ? 'used' : 'failed';
    }
}
</script>

<template>
    <Head title="Tus avisos de Clover" />

    <main
        class="clover-premium min-h-svh overflow-x-clip bg-background text-foreground"
    >
        <div
            class="mx-auto box-border w-full max-w-2xl min-w-0 px-3 pt-3 pb-20 sm:px-6 sm:pt-8"
        >
            <header
                class="relative isolate overflow-hidden rounded-3xl bg-hero-deep text-white shadow-lg"
            >
                <img
                    src="/images/catalog-shelf-comic.webp"
                    alt=""
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 h-full w-full object-cover object-[center_40%]"
                />
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 bg-gradient-to-r from-hero-deep/90 via-hero-mid/35 to-hero-deep/5"
                />
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 bg-gradient-to-t from-hero-deep/95 via-hero-mid/35 to-transparent"
                />

                <div
                    class="relative z-10 flex min-h-44 flex-col justify-between p-5 sm:min-h-64 sm:p-8"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-white/15 text-highlight ring-1 ring-white/25"
                        >
                            <RollingDicesIcon class="size-8" />
                        </span>
                        <div>
                            <p class="font-black">Juegos de mesa</p>
                            <p
                                class="text-xs font-bold tracking-widest text-highlight-ink"
                            >
                                CLOVER
                            </p>
                        </div>
                    </div>

                    <div class="mt-8">
                        <p class="text-sm font-bold text-highlight-ink">
                            Tus avisos en el móvil
                        </p>
                        <h1
                            class="mt-2 text-3xl font-black tracking-tight sm:text-4xl"
                        >
                            ¡No te pierdas ninguna sesión!
                        </h1>
                        <p class="mt-2 text-sm leading-6 text-violet-100">
                            {{
                                organizer
                                    ? `Te avisaremos cuando ${organizer} te invite a una sesión de juegos.`
                                    : 'Te avisaremos cuando te inviten a una sesión de juegos.'
                            }}
                        </p>
                    </div>
                </div>
            </header>

            <section
                v-swing-card
                aria-label="Tu jugador en el grupo"
                class="premium-panel swing-card mt-4 rounded-2xl p-4 pt-3 sm:p-5 sm:pt-4"
            >
                <span aria-hidden="true" class="badge-slot mb-3!"></span>
                <div class="flex min-w-0 items-center gap-4">
                    <div
                        class="premium-pill flex size-14 shrink-0 items-center justify-center rounded-xl"
                    >
                        <MeepleIcon
                            :class="[
                                'size-9',
                                playerMeepleColor(player.name, player.color),
                            ]"
                            aria-hidden="true"
                        />
                    </div>
                    <div class="min-w-0">
                        <p class="premium-metadata text-xs font-semibold">
                            Tu jugador en el grupo
                        </p>
                        <h2
                            class="mt-1 text-xl font-black wrap-anywhere"
                            :class="playerNameColor(player.name, player.color)"
                        >
                            {{ player.name }}
                        </h2>
                    </div>
                </div>
                <p
                    class="premium-metadata mt-3 border-t border-border pt-3 text-sm leading-6"
                >
                    Te llegará un aviso cuando te inviten a una sesión de
                    juegos, se abra la votación, haya resultado o se registre la
                    partida. No necesitas cuenta.
                </p>
            </section>

            <section
                v-if="ready && status !== 'on'"
                class="premium-panel mt-4 rounded-2xl p-4 sm:p-6"
                aria-label="Pasos para activar los avisos"
            >
                <!-- PASO 1: instalar -->
                <div class="flex items-start gap-3">
                    <span
                        class="flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-black"
                        :class="
                            appReady
                                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                                : 'premium-pill'
                        "
                    >
                        <CheckCircle2
                            v-if="appReady"
                            class="size-5"
                            aria-hidden="true"
                        />
                        <template v-else>1</template>
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 class="premium-heading font-black">
                            {{
                                appReady
                                    ? 'Clover ya está instalada'
                                    : 'Instala la app'
                            }}
                        </h2>

                        <template v-if="!appReady">
                            <p
                                v-if="needsIosInstall"
                                class="premium-metadata mt-1 text-sm leading-6"
                            >
                                En el iPhone los avisos solo funcionan con la
                                app instalada. Pulsa
                                <Share
                                    class="inline size-4 align-text-bottom"
                                    aria-label="Compartir"
                                />
                                <strong>Compartir</strong> →
                                <SquarePlus
                                    class="inline size-4 align-text-bottom"
                                    aria-hidden="true"
                                />
                                <strong>Añadir a pantalla de inicio</strong> y
                                abre Clover desde allí para seguir.
                            </p>

                            <template v-else>
                                <p
                                    class="premium-metadata mt-1 text-sm leading-6"
                                >
                                    Así tendrás Clover a mano, como cualquier
                                    otra app.
                                    <template v-if="!installPrompt">
                                        Abre el menú
                                        <EllipsisVertical
                                            class="inline size-4 align-text-bottom"
                                            aria-label="de los tres puntos"
                                        />
                                        del navegador y pulsa
                                        <strong>Instalar aplicación</strong> o
                                        <strong
                                            >Añadir a pantalla de inicio</strong
                                        >.
                                    </template>
                                </p>
                                <button
                                    v-if="installPrompt"
                                    type="button"
                                    class="premium-outline mt-3 inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 text-sm font-bold"
                                    @click="install"
                                >
                                    <Download
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    Instalar Clover
                                </button>
                            </template>
                        </template>
                    </div>
                </div>

                <!-- PASO 2: activar avisos -->
                <div
                    class="mt-5 flex items-start gap-3 border-t border-border pt-5"
                >
                    <span
                        class="premium-pill flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-black"
                    >
                        2
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 class="premium-heading font-black">
                            Activa los avisos
                        </h2>

                        <p
                            v-if="!pushPublicKey"
                            class="premium-metadata mt-1 text-sm leading-6"
                        >
                            Ahora mismo los avisos no están disponibles. Vuelve
                            a intentarlo más tarde.
                        </p>

                        <p
                            v-else-if="needsIosInstall"
                            class="premium-metadata mt-1 text-sm leading-6"
                        >
                            Podrás activarlos al abrir Clover desde la pantalla
                            de inicio.
                        </p>

                        <p
                            v-else-if="!supported"
                            class="premium-metadata mt-1 text-sm leading-6"
                        >
                            Este navegador no permite avisos. Abre el enlace en
                            Chrome (Android) o en Safari (iPhone).
                        </p>

                        <p
                            v-else-if="status === 'denied'"
                            class="mt-1 flex items-start gap-2 text-sm leading-6 text-amber-800 dark:text-amber-300"
                            role="alert"
                        >
                            <BellOff
                                class="mt-1 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            Las notificaciones están bloqueadas para Clover.
                            Actívalas en los ajustes del navegador y vuelve a
                            pulsar el botón.
                        </p>

                        <p
                            v-else-if="status === 'used'"
                            class="mt-1 text-sm leading-6 text-red-700 dark:text-red-400"
                            role="alert"
                        >
                            Este enlace ya se usó en otro móvil o se ha
                            cambiado. Pide uno nuevo a quien te lo mandó.
                        </p>

                        <p
                            v-else
                            class="premium-metadata mt-1 text-sm leading-6"
                        >
                            Pulsa el botón y acepta el permiso de
                            notificaciones. Te enviaremos un aviso de prueba.
                        </p>

                        <button
                            v-if="
                                pushPublicKey &&
                                supported &&
                                !needsIosInstall &&
                                status !== 'used'
                            "
                            type="button"
                            class="premium-primary mt-3 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl px-4 text-sm font-black disabled:opacity-60"
                            :disabled="status === 'busy'"
                            @click="activate"
                        >
                            <BellRing class="size-5" aria-hidden="true" />
                            {{
                                status === 'busy'
                                    ? 'Activando…'
                                    : 'Activar avisos'
                            }}
                        </button>

                        <p
                            v-if="status === 'failed'"
                            class="mt-2 text-sm text-red-700 dark:text-red-400"
                            role="alert"
                        >
                            No se han podido activar. Vuelve a intentarlo en un
                            momento.
                        </p>
                    </div>
                </div>
            </section>

            <section
                v-if="status === 'on'"
                class="premium-panel mt-4 rounded-2xl p-5 text-center sm:p-6"
                role="status"
            >
                <CheckCircle2
                    class="mx-auto size-11 text-emerald-600 dark:text-emerald-400"
                    aria-hidden="true"
                />
                <h2 class="premium-heading mt-3 text-xl font-black">
                    ¡Avisos activados!
                </h2>
                <p class="premium-metadata mt-2 text-sm leading-6">
                    Te hemos enviado un aviso de prueba. A partir de ahora te
                    avisaremos en este móvil cada vez que haya una sesión.
                </p>
                <p
                    v-if="!appReady && !ios"
                    class="premium-metadata mt-3 text-xs leading-5"
                >
                    Consejo: instala Clover desde el menú del navegador para
                    tenerla a mano.
                </p>
            </section>
        </div>
    </main>
</template>
