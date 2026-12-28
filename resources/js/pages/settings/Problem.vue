<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CircleCheck, LifeBuoy, RotateCcw } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';

type Report = {
    id: number;
    message: string;
    page: string | null;
    user_agent: string | null;
    reporter: string;
    created_at: string;
    resolved: boolean;
};

const props = defineProps<{
    // Página desde la que se abrió el aviso, si es de la app.
    page: string | null;
    // Solo para el administrador: avisos recibidos.
    reports: Report[] | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Avisar de un problema', href: '/settings/problema' },
        ],
    },
});

const form = useForm({
    message: '',
    page: props.page,
});

const sent = ref(false);

const submit = () => {
    if (form.processing || !form.message.trim()) return;

    form.post('/settings/problema', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('message');
            sent.value = true;
        },
    });
};

const pending = computed(
    () => props.reports?.filter((report) => !report.resolved).length ?? 0,
);

const dateLabel = (iso: string) =>
    new Intl.DateTimeFormat('es-ES', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(iso));

const resolving = ref<number | null>(null);
const toggleResolved = (report: Report) => {
    if (resolving.value !== null) return;

    router.patch(
        `/settings/problema/${report.id}`,
        {},
        {
            preserveScroll: true,
            onStart: () => (resolving.value = report.id),
            onFinish: () => (resolving.value = null),
        },
    );
};
</script>

<template>
    <Head title="Avisar de un problema" />

    <div class="clover-premium min-w-0 space-y-6">
        <Heading
            variant="small"
            title="Avisar de un problema"
            description="¿Algo no funciona o no se entiende? Cuéntalo y llegará a quien mantiene Clover."
        />

        <form
            class="premium-panel min-w-0 space-y-4 rounded-2xl p-4 sm:p-6"
            data-problem-report-form
            @submit.prevent="submit"
        >
            <div>
                <label
                    for="problem-message"
                    class="premium-heading text-lg font-black"
                >
                    ¿Qué ha pasado?
                </label>
                <p class="premium-metadata mt-1 text-sm leading-6">
                    Qué intentabas hacer y qué ha salido distinto. Con eso
                    basta.
                </p>
                <textarea
                    id="problem-message"
                    v-model="form.message"
                    rows="5"
                    maxlength="2000"
                    :disabled="form.processing"
                    :aria-invalid="form.errors.message ? 'true' : undefined"
                    aria-describedby="problem-page"
                    class="premium-control mt-3 w-full min-w-0 rounded-xl px-3 py-3"
                    placeholder="Ej: al guardar la partida me sale un error…"
                    @input="sent = false"
                />
                <InputError :message="form.errors.message" />
            </div>

            <p id="problem-page" class="premium-metadata text-sm wrap-anywhere">
                <template v-if="form.page">
                    Se enviará también la página desde la que avisas:
                    <span class="font-semibold">{{ form.page }}</span>
                </template>
                <template v-else>
                    Se enviará también el tipo de móvil o navegador.
                </template>
            </p>

            <div class="flex flex-wrap items-center gap-3">
                <Button
                    type="submit"
                    :disabled="form.processing || !form.message.trim()"
                >
                    <LifeBuoy class="size-4" aria-hidden="true" />
                    Enviar aviso
                </Button>
                <p
                    v-if="sent"
                    role="status"
                    class="flex items-center gap-1.5 text-sm font-semibold text-emerald-700 dark:text-emerald-400"
                >
                    <CircleCheck class="size-4" aria-hidden="true" />
                    Recibido. ¡Gracias!
                </p>
            </div>
        </form>

        <section
            v-if="reports"
            class="premium-panel min-w-0 space-y-4 rounded-2xl p-4 sm:p-6"
            data-problem-reports
        >
            <div>
                <h2 class="premium-heading text-lg font-black">
                    Avisos recibidos
                </h2>
                <p class="premium-metadata mt-1 text-sm">
                    {{
                        pending === 0
                            ? 'No hay avisos pendientes.'
                            : pending === 1
                              ? '1 pendiente de revisar.'
                              : `${pending} pendientes de revisar.`
                    }}
                </p>
            </div>

            <ul v-if="reports.length" class="space-y-3">
                <li
                    v-for="report in reports"
                    :key="report.id"
                    class="min-w-0 rounded-xl border p-3"
                    :class="
                        report.resolved
                            ? 'border-zinc-200 opacity-70 dark:border-zinc-800'
                            : 'border-violet-200 dark:border-violet-900'
                    "
                    :data-problem-report="report.id"
                    :data-resolved="report.resolved ? 'true' : 'false'"
                >
                    <p class="premium-metadata text-xs">
                        <span class="font-bold">{{ report.reporter }}</span>
                        · {{ dateLabel(report.created_at) }}
                    </p>
                    <p class="mt-1 text-sm wrap-anywhere whitespace-pre-line">
                        {{ report.message }}
                    </p>
                    <p
                        v-if="report.page"
                        class="premium-metadata mt-1 text-xs wrap-anywhere"
                    >
                        Página:
                        <!-- Con un trozo oculto ({token}, …) no es una dirección real. -->
                        <a
                            v-if="!/[{…]/.test(report.page)"
                            :href="report.page"
                            class="font-semibold underline underline-offset-2"
                            >{{ report.page }}</a
                        >
                        <span v-else class="font-semibold">{{
                            report.page
                        }}</span>
                    </p>
                    <p
                        v-if="report.user_agent"
                        class="premium-metadata mt-1 text-xs wrap-anywhere"
                    >
                        {{ report.user_agent }}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="mt-2"
                        :disabled="resolving !== null"
                        @click="toggleResolved(report)"
                    >
                        <component
                            :is="report.resolved ? RotateCcw : CircleCheck"
                            class="size-4"
                            aria-hidden="true"
                        />
                        {{
                            report.resolved
                                ? 'Marcar como pendiente'
                                : 'Marcar como resuelto'
                        }}
                    </Button>
                </li>
            </ul>
        </section>
    </div>
</template>
