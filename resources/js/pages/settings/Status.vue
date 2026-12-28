<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    CircleCheck,
    CircleX,
    RefreshCw,
    Trash2,
    TriangleAlert,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';

type CheckState = 'ok' | 'warning' | 'error';

type Check = {
    key: string;
    title: string;
    state: CheckState;
    summary: string;
    detail: string | null;
};

type FailedJob = {
    id: number | string;
    job: string;
    queue: string;
    error: string;
    failed_at: string;
};

const props = defineProps<{
    status: {
        checked_at: string;
        overall: CheckState;
        checks: Check[];
        failed: { total: number; recent: FailedJob[] };
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Estado de la app', href: '/settings/estado' }],
    },
});

const overallLabel = computed(
    () =>
        ({
            ok: 'Todo funciona',
            warning: 'Hay algo que revisar',
            error: 'Hay algo que no funciona',
        })[props.status.overall],
);

const stateLabel: Record<CheckState, string> = {
    ok: 'Bien',
    warning: 'Revisar',
    error: 'Falla',
};

const dateLabel = (iso: string) =>
    new Intl.DateTimeFormat('es-ES', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(iso));

const refreshing = ref(false);
const refresh = () => {
    if (refreshing.value) return;

    router.reload({
        only: ['status'],
        onStart: () => (refreshing.value = true),
        onFinish: () => (refreshing.value = false),
    });
};

const flushing = ref(false);
const flushFailed = () => {
    if (flushing.value) return;
    if (
        !window.confirm(
            '¿Vaciar la lista de envíos fallidos? No se reintentan; solo se borra la lista.',
        )
    )
        return;

    router.delete('/settings/estado/fallos', {
        preserveScroll: true,
        onStart: () => (flushing.value = true),
        onFinish: () => (flushing.value = false),
    });
};
</script>

<template>
    <Head title="Estado de la app" />

    <div class="clover-premium min-w-0 space-y-6">
        <Heading
            variant="small"
            title="Estado de la app"
            description="Si funciona lo que trabaja en segundo plano: correos, avisos al móvil, recordatorios y cierre de votaciones. Si algo deja de funcionar, te avisamos por correo."
        />

        <section
            class="premium-panel min-w-0 space-y-4 rounded-2xl p-4 sm:p-6"
            data-app-status
            :data-overall="status.overall"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2
                        class="premium-heading flex items-center gap-2 text-lg font-black"
                    >
                        <CircleCheck
                            v-if="status.overall === 'ok'"
                            class="size-5 shrink-0 text-emerald-600 dark:text-emerald-400"
                            aria-hidden="true"
                        />
                        <TriangleAlert
                            v-else-if="status.overall === 'warning'"
                            class="size-5 shrink-0 text-amber-600 dark:text-amber-400"
                            aria-hidden="true"
                        />
                        <CircleX
                            v-else
                            class="size-5 shrink-0 text-red-600 dark:text-red-400"
                            aria-hidden="true"
                        />
                        {{ overallLabel }}
                    </h2>
                    <p class="premium-metadata mt-1 text-sm">
                        Comprobado el {{ dateLabel(status.checked_at) }}
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="refreshing"
                    @click="refresh"
                >
                    <RefreshCw
                        class="size-4"
                        :class="refreshing ? 'animate-spin' : ''"
                        aria-hidden="true"
                    />
                    Volver a comprobar
                </Button>
            </div>

            <ul class="divide-y divide-zinc-200 dark:divide-zinc-800">
                <li
                    v-for="check in status.checks"
                    :key="check.key"
                    class="flex min-w-0 gap-3 py-3 first:pt-0 last:pb-0"
                    :data-status-check="check.key"
                    :data-state="check.state"
                >
                    <CircleCheck
                        v-if="check.state === 'ok'"
                        class="mt-0.5 size-5 shrink-0 text-emerald-600 dark:text-emerald-400"
                        aria-hidden="true"
                    />
                    <TriangleAlert
                        v-else-if="check.state === 'warning'"
                        class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-400"
                        aria-hidden="true"
                    />
                    <CircleX
                        v-else
                        class="mt-0.5 size-5 shrink-0 text-red-600 dark:text-red-400"
                        aria-hidden="true"
                    />
                    <div class="min-w-0">
                        <p class="text-sm font-bold">
                            {{ check.title }}
                            <span class="sr-only">
                                : {{ stateLabel[check.state] }}</span
                            >
                        </p>
                        <p class="mt-0.5 text-sm wrap-anywhere">
                            {{ check.summary }}
                        </p>
                        <p
                            v-if="check.detail"
                            class="premium-metadata mt-0.5 text-xs"
                        >
                            {{ check.detail }}
                        </p>
                    </div>
                </li>
            </ul>
        </section>

        <section
            v-if="status.failed.total > 0"
            class="premium-panel min-w-0 space-y-4 rounded-2xl p-4 sm:p-6"
            data-failed-jobs
        >
            <div>
                <h2 class="premium-heading text-lg font-black">
                    Últimos envíos fallidos
                </h2>
                <p class="premium-metadata mt-1 text-sm">
                    Cuando lo hayas revisado, vacía la lista para ver solo los
                    nuevos.
                </p>
            </div>

            <ul class="space-y-3">
                <li
                    v-for="job in status.failed.recent"
                    :key="job.id"
                    class="min-w-0 rounded-xl border border-zinc-200 p-3 dark:border-zinc-800"
                    data-failed-job
                >
                    <p class="premium-metadata text-xs">
                        <span class="font-bold">{{ job.job }}</span>
                        · {{ dateLabel(job.failed_at) }}
                    </p>
                    <p
                        class="mt-1 font-mono text-xs wrap-anywhere text-red-700 dark:text-red-300"
                    >
                        {{ job.error || 'Sin motivo registrado.' }}
                    </p>
                </li>
            </ul>

            <Button
                type="button"
                variant="outline"
                :disabled="flushing"
                @click="flushFailed"
            >
                <Trash2 class="size-4" aria-hidden="true" />
                Vaciar la lista
            </Button>
        </section>
    </div>
</template>
