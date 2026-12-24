<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import {
    BellRing,
    ChevronDown,
    Link as LinkIcon,
    Mail,
    Smartphone,
    Copy,
    Link2,
    Share2,
    ShieldCheck,
} from '@lucide/vue';

export interface PlayerAlerts {
    enabled: boolean;
    devices: number;
    guest_devices: number;
    account: boolean;
    pending: boolean;
    email: 'active' | 'unsubscribed' | 'disabled' | 'none';
    url: string | null;
}

const props = defineProps<{
    player: {
        id: number;
        name: string;
        is_active: boolean;
    };
    alerts: PlayerAlerts;
}>();

const form = useForm({});
const confirmRemove = ref(false);
const copied = ref(false);

watch(
    () => props.alerts.url,
    () => {
        copied.value = false;
    },
);

const devicesLabel = computed(() =>
    props.alerts.devices === 1
        ? 'Avisos activos en 1 móvil'
        : `Avisos activos en ${props.alerts.devices} móviles`,
);

// Resumen de cómo le llegan los avisos: así se ve a quién hay que mandar
// el enlace de cada sesión por WhatsApp.
const hasPush = computed(
    () => props.alerts.enabled && props.alerts.devices > 0,
);
const hasEmail = computed(() => props.alerts.email === 'active');

const channel = computed(() => {
    if (hasPush.value && hasEmail.value) {
        return {
            tone: 'ok',
            title: 'Móvil + correo de respaldo',
            hint: 'Le llega una notificación al móvil y, si falla, el correo.',
        };
    }

    if (hasPush.value) {
        return {
            tone: 'ok',
            title: 'Solo móvil',
            hint:
                props.alerts.email === 'unsubscribed'
                    ? 'Se dio de baja de los correos: si falla la notificación, no le llegará nada.'
                    : 'Añade su correo en la ficha para tener respaldo si falla la notificación.',
        };
    }

    if (hasEmail.value) {
        return {
            tone: 'mid',
            title: 'Solo correo',
            hint: props.alerts.account
                ? 'Para que le llegue al móvil, que active los avisos desde Inicio en su cuenta de Clover.'
                : 'Comparte el enlace de avisos para que también le llegue al móvil.',
        };
    }

    return {
        tone: 'none',
        title: 'Solo enlace',
        hint: props.alerts.account
            ? 'No le llega ningún aviso. Que active los avisos desde Inicio en su cuenta de Clover, o mándale el enlace de cada sesión por WhatsApp.'
            : props.alerts.email === 'unsubscribed'
              ? 'Se dio de baja de los correos. Mándale el enlace de cada sesión por WhatsApp o comparte el enlace de avisos.'
              : 'No le llega ningún aviso. Mándale el enlace de cada sesión por WhatsApp o comparte el enlace de avisos.',
    };
});

const generate = () => {
    if (form.processing) return;

    form.post(`/players/${props.player.id}/alerts-link`, {
        preserveScroll: true,
    });
};

const removeDevices = () => {
    if (form.processing) return;

    form.delete(`/players/${props.player.id}/alerts-devices`, {
        preserveScroll: true,
        onSuccess: () => {
            confirmRemove.value = false;
        },
    });
};

const copyLink = async () => {
    if (!props.alerts.url) return;

    try {
        await navigator.clipboard.writeText(props.alerts.url);
        copied.value = true;
    } catch {
        copied.value = false;
    }
};

const whatsappUrl = computed(() => {
    const url = props.alerts.url;
    if (!url) return '';

    const message = [
        `¡Hola, ${props.player.name}!`,
        '',
        'Instala Clover y activa los avisos: te llegará una notificación cuando te invite a una sesión de juegos, se abra la votación o haya resultado.',
        '',
        'Tu enlace de avisos:',
        url,
        '',
        'Es personal y sirve para un solo móvil.',
    ].join('\n');

    return `https://wa.me/?text=${encodeURIComponent(message)}`;
});

// Plegado con su estado a la vista; abierto si hay un enlace recién creado.
const open = ref(!!props.alerts.url);
watch(
    () => props.alerts.url,
    (url) => {
        if (url) open.value = true;
    },
);
const bodyId = `player-alerts-${props.player.id}`;
</script>

<template>
    <section
        class="premium-panel mt-5 min-w-0 rounded-2xl p-4 sm:p-6"
        aria-label="Avisos en el móvil"
    >
        <h2>
            <button
                type="button"
                class="flex w-full items-center gap-3 rounded-xl text-left"
                :aria-expanded="open"
                :aria-controls="bodyId"
                @click="open = !open"
            >
                <span
                    class="premium-pill flex size-11 shrink-0 items-center justify-center rounded-xl"
                >
                    <BellRing class="size-6" aria-hidden="true" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="premium-heading block text-lg font-black">
                        Avisos en el móvil
                    </span>
                    <span class="premium-metadata block text-sm font-medium">
                        {{ channel.title }}
                    </span>
                </span>
                <ChevronDown
                    class="size-5 shrink-0 transition-transform motion-reduce:transition-none"
                    :class="open ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </button>
        </h2>

        <div v-show="open" :id="bodyId">
            <p class="premium-metadata mt-3 text-sm leading-5">
                {{ player.name }} recibirá una notificación cuando le invites a
                una sesión de juegos, se abra la votación, haya resultado o se
                registre la partida.{{
                    alerts.account ? '' : ' No necesita cuenta.'
                }}
            </p>
            <div class="premium-divider mt-4 border-t pt-4">
                <div
                    class="rounded-xl border p-3"
                    :class="{
                        'border-emerald-200 bg-emerald-50 dark:border-emerald-900 dark:bg-emerald-950/40':
                            channel.tone === 'ok',
                        'border-sky-200 bg-sky-50 dark:border-sky-900 dark:bg-sky-950/40':
                            channel.tone === 'mid',
                        'border-amber-200 bg-amber-50 dark:border-amber-900 dark:bg-amber-950/40':
                            channel.tone === 'none',
                    }"
                    role="status"
                >
                    <p
                        class="premium-metadata text-xs font-bold tracking-wide uppercase"
                    >
                        Cómo le llegan los avisos
                    </p>
                    <p class="premium-heading mt-1 text-base font-black">
                        {{ channel.title }}
                    </p>
                    <ul class="mt-2 flex flex-wrap gap-2 text-xs font-semibold">
                        <li
                            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1"
                            :class="
                                hasPush
                                    ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/60 dark:text-emerald-100'
                                    : 'bg-zinc-100 text-zinc-500 dark:bg-white/10 dark:text-zinc-400'
                            "
                        >
                            <Smartphone class="size-3.5" aria-hidden="true" />
                            {{
                                hasPush
                                    ? devicesLabel
                                    : 'Sin avisos en el móvil'
                            }}
                        </li>
                        <li
                            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1"
                            :class="
                                hasEmail
                                    ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900/60 dark:text-emerald-100'
                                    : 'bg-zinc-100 text-zinc-500 dark:bg-white/10 dark:text-zinc-400'
                            "
                        >
                            <Mail class="size-3.5" aria-hidden="true" />
                            {{
                                {
                                    active: 'Correo activo',
                                    unsubscribed: 'Baja de correos',
                                    disabled: 'Correos desactivados',
                                    none: 'Sin correo',
                                }[alerts.email]
                            }}
                        </li>
                        <li
                            class="inline-flex items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-1 text-zinc-600 dark:bg-white/10 dark:text-zinc-300"
                        >
                            <LinkIcon class="size-3.5" aria-hidden="true" />
                            Enlace por WhatsApp
                        </li>
                    </ul>
                    <p class="premium-metadata mt-2 text-sm leading-5">
                        {{ channel.hint }}
                    </p>
                </div>

                <p
                    v-if="!alerts.enabled"
                    class="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
                >
                    Los avisos en el móvil no están activados en el servidor.
                </p>

                <p
                    v-else-if="!player.is_active"
                    class="premium-metadata mt-3 text-sm"
                >
                    Activa este jugador para compartirle el enlace de avisos.
                </p>

                <p
                    v-else-if="alerts.account"
                    class="premium-metadata mt-3 text-sm leading-5"
                >
                    Tiene cuenta en Clover: los avisos se activan o desactivan
                    desde su cuenta, en Inicio o en Ajustes. No hace falta
                    enlace de avisos.
                </p>

                <template v-else>
                    <p
                        v-if="alerts.pending && !alerts.url"
                        class="premium-metadata mt-2 text-xs leading-5"
                    >
                        Hay un enlace de avisos sin usar. Si generas otro, el
                        anterior dejará de funcionar.
                    </p>

                    <button
                        type="button"
                        :disabled="form.processing"
                        class="premium-primary mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-4 py-3 text-sm font-bold disabled:opacity-50 sm:w-auto"
                        @click="generate"
                    >
                        <Link2 class="size-4" aria-hidden="true" />
                        {{
                            form.processing
                                ? 'Generando...'
                                : alerts.pending || alerts.devices > 0
                                  ? 'Generar enlace nuevo'
                                  : 'Compartir enlace de avisos'
                        }}
                    </button>

                    <div
                        v-if="alerts.url"
                        class="premium-card mt-4 space-y-3 rounded-xl p-3 sm:p-4"
                    >
                        <p
                            class="premium-heading flex items-center gap-2 text-sm font-bold"
                        >
                            <ShieldCheck class="size-5 shrink-0" />
                            Enlace de avisos preparado
                        </p>

                        <p class="premium-metadata text-xs leading-5">
                            Sirve para un solo móvil: deja de funcionar cuando
                            {{ player.name }} activa los avisos. Si cambia de
                            móvil, genera otro.
                        </p>

                        <input
                            readonly
                            aria-label="Enlace de avisos"
                            :value="alerts.url"
                            class="premium-control min-h-11 w-full rounded-lg border px-3 text-xs"
                            @focus="
                                ($event.target as HTMLInputElement).select()
                            "
                        />

                        <div class="grid gap-2 sm:grid-cols-2">
                            <button
                                type="button"
                                class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold"
                                @click="copyLink"
                            >
                                <Copy class="size-4" aria-hidden="true" />
                                {{
                                    copied ? 'Enlace copiado' : 'Copiar enlace'
                                }}
                            </button>

                            <a
                                :href="whatsappUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="flex min-h-11 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-3 text-sm font-bold text-white"
                            >
                                <Share2 class="size-4" aria-hidden="true" />
                                WhatsApp
                            </a>
                        </div>
                    </div>
                </template>

                <button
                    v-if="alerts.guest_devices > 0 && !confirmRemove"
                    type="button"
                    :disabled="form.processing"
                    class="mt-3 block min-h-11 text-sm font-semibold text-red-700 hover:underline dark:text-red-400"
                    @click="confirmRemove = true"
                >
                    Quitar avisos de sus móviles
                </button>

                <div
                    v-if="confirmRemove"
                    class="mt-4 space-y-3 rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/40"
                >
                    <p class="text-sm font-bold text-red-900 dark:text-red-200">
                        ¿Quitar los avisos?
                    </p>
                    <p class="text-sm text-red-800 dark:text-red-300">
                        Dejarán de llegarle notificaciones. Para volver a
                        activarlas tendrás que mandarle un enlace nuevo.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="min-h-11 rounded-xl bg-red-700 px-4 text-sm font-bold text-white disabled:opacity-50"
                            :disabled="form.processing"
                            @click="removeDevices"
                        >
                            Quitar avisos
                        </button>
                        <button
                            type="button"
                            class="premium-outline min-h-11 rounded-xl px-4 text-sm font-bold"
                            :disabled="form.processing"
                            @click="confirmRemove = false"
                        >
                            Cancelar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
