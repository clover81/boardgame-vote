<script setup lang="ts">
import { catalogHero, heroSizes } from '@/lib/hero-images';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    UserPlus,
    ShieldCheck,
    Mail,
    AlertCircle,
    CheckCircle2,
    LogIn,
    UsersRound,
    BellRing,
} from '@lucide/vue';
import { computed, ref } from 'vue';

import AppLogoIcon from '@/components/AppLogoIcon.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import InterfacePalettePicker from '@/components/InterfacePalettePicker.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { useLogoutData } from '@/composables/useLogoutData';

import { playerNameColor, playerMeepleColor } from '@/lib/player-colors';
import {
    enablePush,
    isIos,
    isStandalone,
    pushSupported,
} from '@/lib/push-subscription';
import { vSwingCard } from '@/lib/swing-card';

type Palette = 'original' | 'calm-blue';

const props = defineProps<{
    invitation: {
        player_name: string;
        player_color: string | null;
        share_statistics: boolean;
        expires_at: string;
        email_hint: string;
    };
    account: {
        name: string;
        matches_email: boolean;
        verified: boolean;
        linked_elsewhere: boolean;
    } | null;
    available: boolean;
    passwordRules: string;
    urls: {
        register: string;
        login: string;
        verify: string;
        accept: string;
    };
    push?: { public_key: string; url: string } | null;
}>();

const showRegistration = computed(() => props.available && !props.account);

// Activar avisos antes de vincular: así ya le llegan las sesiones al móvil.
type JoinPushState = 'idle' | 'busy' | 'on' | 'denied' | 'ios' | 'failed';
const pushState = ref<JoinPushState>('idle');

async function enableAlerts() {
    if (!props.push) {
        return;
    }

    if (isIos() && !isStandalone()) {
        pushState.value = 'ios';

        return;
    }

    if (!pushSupported()) {
        pushState.value = 'failed';

        return;
    }

    pushState.value = 'busy';

    try {
        const result = await enablePush(props.push.url, props.push.public_key);
        pushState.value =
            result === 'on' ? 'on' : result === 'denied' ? 'denied' : 'idle';
    } catch {
        pushState.value = 'failed';
    }
}

const logoutData = useLogoutData();

const page = usePage<{
    flash?: {
        success?: string | null;
        error?: string | null;
    };
}>();

const form = useForm({
    name: props.invitation.player_name,
    email: '',
    password: '',
    password_confirmation: '',
    ui_palette: 'calm-blue' as Palette,
});

const acceptForm = useForm({
    invitation: '',
});

const register = () => {
    if (form.processing) return;

    form.post(props.urls.register, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('password', 'password_confirmation');
        },
    });
};

const accept = () => {
    if (acceptForm.processing) return;

    acceptForm.post(props.urls.accept);
};
</script>

<template>
    <Head title="Tu invitación a Clover" />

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
                    :src="catalogHero.src"
                    :srcset="catalogHero.srcset"
                    :sizes="heroSizes"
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
                        <AppLogoIcon
                            class="size-11 rounded-xl ring-1 ring-white/15"
                        />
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
                            Tu invitación personal
                        </p>

                        <h1
                            class="mt-2 text-3xl font-black tracking-tight sm:text-4xl"
                        >
                            ¡Únete a nuestro grupo!
                        </h1>

                        <p class="mt-2 text-sm leading-6 text-violet-100">
                            Más juegos. Más momentos juntos.
                        </p>
                    </div>
                </div>
            </header>

            <section
                v-swing-card="!showRegistration"
                aria-label="Tu jugador en el grupo"
                class="premium-panel swing-card mt-4 rounded-2xl p-4 pt-3 sm:p-5 sm:pt-4"
            >
                <span
                    v-if="!showRegistration"
                    aria-hidden="true"
                    class="badge-slot mb-3!"
                ></span>

                <div class="flex min-w-0 items-center gap-4">
                    <div
                        class="premium-pill flex size-14 shrink-0 items-center justify-center rounded-xl"
                    >
                        <MeepleIcon
                            :class="[
                                'size-9',
                                playerMeepleColor(
                                    invitation.player_name,
                                    invitation.player_color,
                                ),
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
                            :class="
                                playerNameColor(
                                    invitation.player_name,
                                    invitation.player_color,
                                )
                            "
                        >
                            {{ invitation.player_name }}
                        </h2>
                    </div>
                </div>

                <p
                    v-if="invitation.share_statistics"
                    class="premium-metadata mt-3 flex items-start gap-2 border-t border-border pt-3 text-sm leading-6"
                >
                    <UsersRound
                        class="premium-heading mt-0.5 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <span>
                        Con tu cuenta verás nuestras partidas, tus estadísticas
                        personales y los juegos que más jugamos.
                    </span>
                </p>
            </section>

            <section
                v-swing-card="showRegistration"
                :aria-label="
                    showRegistration ? 'Formulario de registro' : undefined
                "
                class="premium-panel swing-card mt-4 rounded-2xl p-4 sm:p-6"
            >
                <!-- En el registro, el formulario es la única tarjeta que se balancea. -->
                <span
                    v-if="showRegistration"
                    aria-hidden="true"
                    class="badge-slot"
                ></span>

                <div v-if="!available" class="space-y-3" role="alert">
                    <AlertCircle class="size-8 text-amber-600" />

                    <h2 class="text-xl font-black">Invitación no disponible</h2>

                    <p class="premium-metadata text-sm">
                        Este jugador ya tiene una cuenta vinculada. Contacta con
                        quien te ha enviado la invitación.
                    </p>
                </div>

                <template v-else-if="!account">
                    <div class="mb-5">
                        <h2
                            class="premium-heading flex items-center gap-2 text-xl font-black"
                        >
                            <UserPlus class="size-6" />
                            Crea tu cuenta
                        </h2>

                        <p class="premium-metadata mt-2 text-sm">
                            Utiliza el correo electrónico que has facilitado a
                            quien te ha invitado.
                        </p>
                    </div>

                    <form class="space-y-4" @submit.prevent="register">
                        <div class="space-y-2">
                            <label for="name" class="block text-sm font-bold">
                                Tu nombre
                            </label>

                            <input
                                id="name"
                                v-model="form.name"
                                autocomplete="name"
                                required
                                maxlength="255"
                                class="premium-control min-h-12 w-full rounded-xl border px-3 text-base"
                            />

                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="space-y-2">
                            <label for="email" class="block text-sm font-bold">
                                Correo electrónico
                            </label>

                            <input
                                id="email"
                                v-model="form.email"
                                type="email"
                                autocomplete="email"
                                placeholder="tu@email.com"
                                required
                                maxlength="255"
                                class="premium-control min-h-12 w-full rounded-xl border px-3 text-base"
                            />

                            <p class="text-xs leading-5 text-zinc-600">
                                Usa el correo de tu invitación:
                                <strong>{{ invitation.email_hint }}</strong>
                            </p>

                            <InputError :message="form.errors.email" />
                        </div>

                        <div class="space-y-2">
                            <label
                                for="password"
                                class="block text-sm font-bold"
                            >
                                Contraseña
                            </label>

                            <PasswordInput
                                id="password"
                                v-model="form.password"
                                name="password"
                                required
                                autocomplete="new-password"
                                :passwordrules="passwordRules"
                                class="premium-control min-h-12 rounded-xl"
                            />

                            <InputError :message="form.errors.password" />
                        </div>

                        <div class="space-y-2">
                            <label
                                for="password_confirmation"
                                class="block text-sm font-bold"
                            >
                                Confirmar contraseña
                            </label>

                            <PasswordInput
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                name="password_confirmation"
                                required
                                autocomplete="new-password"
                                :passwordrules="passwordRules"
                                class="premium-control min-h-12 rounded-xl"
                            />

                            <InputError
                                :message="form.errors.password_confirmation"
                            />
                        </div>

                        <div class="premium-divider border-t pt-5">
                            <InterfacePalettePicker
                                v-model="form.ui_palette"
                                :disabled="form.processing"
                            />

                            <InputError :message="form.errors.ui_palette" />

                            <p class="premium-metadata mt-3 text-xs leading-5">
                                Puedes cambiar de interfaz cuando quieras desde
                                Ajustes, sin perder tus datos.
                            </p>
                        </div>

                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="premium-primary min-h-12 w-full rounded-xl px-4 py-3 font-bold disabled:opacity-50"
                        >
                            {{
                                form.processing
                                    ? 'Creando cuenta...'
                                    : 'Crear mi cuenta'
                            }}
                        </button>
                    </form>

                    <div class="premium-divider mt-5 border-t pt-4 text-center">
                        <p class="premium-metadata text-sm">
                            ¿Ya tienes cuenta?
                        </p>

                        <a
                            :href="urls.login"
                            class="premium-outline mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-4 text-sm font-bold"
                        >
                            <LogIn class="size-4" />
                            Iniciar sesión
                        </a>
                    </div>
                </template>

                <template v-else>
                    <div class="space-y-4">
                        <p class="premium-metadata text-sm">
                            Has iniciado sesión como
                            <strong>{{ account.name }}</strong>.
                        </p>

                        <template v-if="!account.matches_email">
                            <AlertCircle class="size-8 text-amber-600" />

                            <h2 class="text-xl font-black">
                                Esta invitación es para otra cuenta
                            </h2>

                            <p class="premium-metadata text-sm leading-6">
                                Cierra sesión y vuelve a abrir tu enlace con el
                                correo correcto.
                            </p>
                        </template>

                        <template v-else-if="account.linked_elsewhere">
                            <AlertCircle class="size-8 text-amber-600" />

                            <h2 class="text-xl font-black">
                                Ya tienes un jugador vinculado
                            </h2>

                            <p class="premium-metadata text-sm leading-6">
                                Contacta con el organizador para revisar tu
                                vinculación actual.
                            </p>
                        </template>

                        <template v-else-if="!account.verified">
                            <Mail class="premium-heading size-9" />

                            <h2 class="premium-heading text-xl font-black">
                                Verifica tu correo
                            </h2>

                            <p class="premium-metadata text-sm leading-6">
                                Abre el mensaje de verificación que has
                                recibido. Después podrás aceptar tu invitación.
                            </p>

                            <a
                                :href="urls.verify"
                                class="premium-primary flex min-h-12 items-center justify-center gap-2 rounded-xl px-4 text-sm font-bold"
                            >
                                <Mail class="size-5" />
                                Verificar o reenviar correo
                            </a>

                            <p class="premium-metadata text-xs leading-5">
                                Si abres el correo en otro navegador, vuelve a
                                pulsar tu invitación original después de
                                verificarte.
                            </p>
                        </template>

                        <template v-else>
                            <CheckCircle2
                                class="size-9 text-emerald-600 dark:text-emerald-400"
                            />

                            <h2 class="premium-heading text-xl font-black">
                                ¡Todo preparado!
                            </h2>

                            <p class="premium-metadata text-sm leading-6">
                                Vincula tu cuenta con el jugador
                                <strong>{{ invitation.player_name }}</strong>
                                para conservar tu identidad en el grupo.
                            </p>

                            <div
                                v-if="push"
                                class="rounded-2xl bg-violet-50 p-3 text-left dark:bg-white/5"
                            >
                                <p
                                    v-if="pushState === 'on'"
                                    class="flex items-center gap-2 text-sm font-bold text-emerald-700 dark:text-emerald-400"
                                    role="status"
                                >
                                    <BellRing
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    Avisos activados en este móvil
                                </p>
                                <template v-else>
                                    <p
                                        class="premium-heading text-sm font-bold"
                                    >
                                        ¿Te avisamos en el móvil?
                                    </p>
                                    <p
                                        class="premium-metadata mt-0.5 text-sm leading-5"
                                    >
                                        Te llegará una notificación cada vez que
                                        te inviten a una sesión de juegos.
                                    </p>
                                    <button
                                        type="button"
                                        :disabled="pushState === 'busy'"
                                        class="mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-violet-200 bg-white px-4 text-sm font-bold text-brand-ink disabled:opacity-60 dark:border-white/15 dark:bg-white/10 dark:text-white"
                                        @click="enableAlerts"
                                    >
                                        <BellRing
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        {{
                                            pushState === 'busy'
                                                ? 'Activando…'
                                                : 'Activar avisos'
                                        }}
                                    </button>
                                    <p
                                        v-if="pushState === 'ios'"
                                        class="premium-metadata mt-2 text-xs leading-5"
                                    >
                                        En iPhone primero pulsa Compartir →
                                        Añadir a pantalla de inicio y abre
                                        Clover desde allí.
                                    </p>
                                    <p
                                        v-else-if="pushState === 'denied'"
                                        class="mt-2 text-xs leading-5 text-red-700 dark:text-red-400"
                                    >
                                        Las notificaciones están bloqueadas.
                                        Actívalas en los ajustes del navegador.
                                    </p>
                                    <p
                                        v-else-if="pushState === 'failed'"
                                        class="mt-2 text-xs leading-5 text-red-700 dark:text-red-400"
                                    >
                                        No se han podido activar en este
                                        navegador. Prueba con Chrome.
                                    </p>
                                </template>
                            </div>

                            <InputError
                                :message="acceptForm.errors.invitation"
                            />

                            <button
                                type="button"
                                :disabled="acceptForm.processing"
                                class="premium-primary min-h-12 w-full rounded-xl px-4 py-3 font-bold disabled:opacity-50"
                                @click="accept"
                            >
                                {{
                                    acceptForm.processing
                                        ? 'Vinculando...'
                                        : 'Aceptar invitación'
                                }}
                            </button>
                        </template>

                        <Link
                            href="/logout"
                            method="post"
                            :data="logoutData"
                            as="button"
                            class="premium-metadata min-h-11 text-sm font-semibold hover:underline"
                        >
                            Cerrar sesión
                        </Link>
                    </div>
                </template>

                <p
                    v-if="page.props.flash?.error"
                    role="alert"
                    class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                >
                    {{ page.props.flash.error }}
                </p>
            </section>

            <footer class="premium-metadata mt-5 text-center text-xs leading-6">
                <ShieldCheck class="mr-1 inline size-4" />
                Invitación personal y segura.

                <p>Clover · Buenos juegos, mejor compañía.</p>
            </footer>
        </div>

        <ScrollToTopProgress :remember-position="false" compact-on-mobile />
    </main>
</template>
