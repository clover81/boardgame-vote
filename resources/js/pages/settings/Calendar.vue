<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    CalendarSync,
    CircleCheck,
    Copy,
    ExternalLink,
    RefreshCw,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    // Enlace secreto al que se suscribe el calendario, si ya existe.
    feedUrl: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Sesiones en tu calendario',
                href: '/settings/calendario',
            },
        ],
    },
});

// Los calendarios se suscriben con webcal://; Google, con su propio enlace.
const webcalUrl = computed(() =>
    props.feedUrl ? props.feedUrl.replace(/^https?:\/\//, 'webcal://') : null,
);
const googleUrl = computed(() =>
    webcalUrl.value
        ? `https://calendar.google.com/calendar/r?cid=${encodeURIComponent(webcalUrl.value)}`
        : null,
);

const copied = ref(false);
const showLink = ref(false);
const copy = async () => {
    if (!props.feedUrl) return;

    try {
        await navigator.clipboard.writeText(props.feedUrl);
        copied.value = true;
    } catch {
        showLink.value = true;
    }
};

const busy = ref(false);
const options = {
    preserveScroll: true,
    onStart: () => (busy.value = true),
    onFinish: () => {
        busy.value = false;
        copied.value = false;
    },
};

const create = () => router.post('/settings/calendario', {}, options);

const rotate = () => {
    if (
        window.confirm(
            '¿Cambiar el enlace? El anterior dejará de funcionar y tendrás que volver a suscribirte.',
        )
    )
        router.post('/settings/calendario', {}, options);
};

const disable = () => {
    if (
        window.confirm(
            '¿Desactivar el enlace? Tu calendario dejará de recibir las sesiones.',
        )
    )
        router.delete('/settings/calendario', options);
};
</script>

<template>
    <Head title="Sesiones en tu calendario" />

    <div class="clover-premium min-w-0 space-y-6">
        <Heading
            variant="small"
            title="Sesiones en tu calendario"
            description="Suscríbete una vez y tus sesiones de juegos aparecerán solas en tu calendario, con sus cambios de hora y cancelaciones."
        />

        <section
            class="premium-panel min-w-0 space-y-4 rounded-2xl p-4 sm:p-6"
            data-calendar-feed
            :data-active="feedUrl ? 'true' : 'false'"
        >
            <div>
                <h2 class="premium-heading text-lg font-black">Qué aparece</h2>
                <ul
                    class="premium-metadata mt-2 list-disc space-y-1 pl-5 text-sm leading-6"
                >
                    <li>Las sesiones que organizas.</li>
                    <li>
                        Las sesiones a las que te invitan, salvo si has dicho
                        que no vas.
                    </li>
                    <li>
                        Las canceladas desaparecen solas. Los calendarios se
                        actualizan cada pocas horas, no al instante.
                    </li>
                </ul>
            </div>

            <template v-if="feedUrl">
                <div class="grid gap-2 sm:grid-cols-2">
                    <a
                        :href="googleUrl ?? undefined"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="premium-primary inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-bold"
                    >
                        <ExternalLink class="size-4" aria-hidden="true" />
                        Añadir a Google Calendar
                    </a>
                    <a
                        :href="webcalUrl ?? undefined"
                        class="premium-outline inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-bold"
                    >
                        <CalendarSync class="size-4" aria-hidden="true" />
                        iPhone, Mac u Outlook
                    </a>
                </div>

                <div class="space-y-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="w-full sm:w-auto"
                        @click="copy"
                    >
                        <Copy class="size-4" aria-hidden="true" />
                        Copiar el enlace
                    </Button>
                    <p
                        v-if="copied"
                        role="status"
                        class="flex items-center gap-1.5 text-sm font-semibold text-emerald-700 dark:text-emerald-400"
                    >
                        <CircleCheck class="size-4" aria-hidden="true" />
                        Copiado.
                    </p>
                    <p
                        v-if="showLink"
                        class="premium-control rounded-xl px-3 py-2 font-mono text-xs break-all select-all"
                        data-calendar-feed-url
                    >
                        {{ feedUrl }}
                    </p>
                    <p class="premium-metadata text-xs leading-5">
                        Si el botón de Google no funciona en el móvil, abre
                        Google Calendar en un ordenador: «Otros calendarios» →
                        «+» → «Desde URL», y pega el enlace.
                    </p>
                </div>

                <div
                    class="space-y-2 border-t border-zinc-200 pt-4 dark:border-zinc-800"
                >
                    <p class="premium-metadata text-xs leading-5">
                        El enlace es personal: quien lo tenga verá tus sesiones.
                        Si lo has compartido sin querer, cámbialo.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="busy"
                            @click="rotate"
                        >
                            <RefreshCw class="size-4" aria-hidden="true" />
                            Cambiar el enlace
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="busy"
                            @click="disable"
                        >
                            <Trash2 class="size-4" aria-hidden="true" />
                            Desactivar
                        </Button>
                    </div>
                </div>
            </template>

            <Button v-else type="button" :disabled="busy" @click="create">
                <CalendarSync class="size-4" aria-hidden="true" />
                Crear mi enlace de calendario
            </Button>
        </section>
    </div>
</template>
