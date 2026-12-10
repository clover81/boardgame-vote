<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { ChartNoAxesColumn, X } from '@lucide/vue';

const props = defineProps<{ url: string }>();

const DISMISS_KEY = 'clover-account-cta-dismissed';
const dismissed = ref(true);
const busy = ref(false);

onMounted(() => {
    try {
        dismissed.value = localStorage.getItem(DISMISS_KEY) === '1';
    } catch {
        dismissed.value = false;
    }
});

const dismiss = () => {
    dismissed.value = true;
    try {
        localStorage.setItem(DISMISS_KEY, '1');
    } catch {
        // Sin almacenamiento: se ocultará solo en esta visita.
    }
};

const start = () => {
    if (busy.value) return;
    router.post(
        props.url,
        {},
        {
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );
};
</script>

<template>
    <div v-if="!dismissed" class="mt-3 rounded-2xl bg-violet-50 p-3">
        <div class="flex items-start gap-3">
            <ChartNoAxesColumn
                class="mt-0.5 size-5 shrink-0 text-brand"
                aria-hidden="true"
            />
            <div class="min-w-0 flex-1">
                <p class="text-sm font-bold text-zinc-900">
                    ¿Quieres ver tus estadísticas?
                </p>
                <p class="mt-0.5 text-sm leading-5 text-zinc-600">
                    Crea tu cuenta en Clover y consulta tus partidas y las del
                    grupo cuando quieras.
                </p>
            </div>
            <button
                type="button"
                class="-mt-1 -mr-1 flex size-11 shrink-0 items-center justify-center rounded-xl text-zinc-400 hover:text-zinc-600"
                aria-label="Ahora no"
                @click="dismiss"
            >
                <X class="size-4" aria-hidden="true" />
            </button>
        </div>
        <button
            type="button"
            class="mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 text-sm font-black text-white disabled:opacity-60"
            :disabled="busy"
            @click="start"
        >
            {{ busy ? 'Preparando…' : 'Crear mi cuenta' }}
        </button>
    </div>
</template>
