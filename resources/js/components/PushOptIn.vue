<script setup lang="ts">
import { BellRing, BellOff, CircleHelp, Share, X } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import {
    disablePush,
    enablePush,
    guestPushState,
} from '@/lib/push-subscription';
import type { PushState } from '@/lib/push-subscription';
import { pushDescription } from '@/lib/push-copy';

const props = withDefaults(
    defineProps<{
        publicKey: string;
        url: string;
        /** Qué avisos recibirá, según la fase desde la que se ofrece. */
        description?: string;
    }>(),
    { description: () => pushDescription('attendance') },
);

const DISMISS_KEY = 'clover-push-dismissed';

// Hasta comprobar el navegador no se muestra nada, para no parpadear.
const state = ref<PushState | null>(null);
const busy = ref(false);
const failed = ref(false);
const dismissed = ref(false);

// El permiso del navegador puede ser de otra persona que usó este móvil, o
// seguir vivo solo para la cuenta: el servidor dice si avisa a este invitado.
// Si no responde, no se da por activado.
async function check() {
    state.value = await guestPushState(props.url).catch(
        (): PushState => 'unknown',
    );
}

onMounted(async () => {
    dismissed.value = localStorage.getItem(DISMISS_KEY) === '1';
    await check();
});

async function run(action: () => Promise<PushState>) {
    busy.value = true;
    failed.value = false;

    try {
        state.value = await action();
    } catch {
        failed.value = true;
    } finally {
        busy.value = false;
    }
}

const enable = () => run(() => enablePush(props.url, props.publicKey));
const disable = () => run(() => disablePush(props.url));

function dismiss() {
    dismissed.value = true;
    localStorage.setItem(DISMISS_KEY, '1');
}
</script>

<template>
    <div
        v-if="state === 'on'"
        class="mt-3 flex items-center gap-2 border-t border-violet-100 pt-3 text-sm text-zinc-600"
        role="status"
    >
        <BellRing class="size-4 shrink-0 text-brand" aria-hidden="true" />
        <p class="min-w-0 flex-1">Te avisaremos en este móvil.</p>
        <button
            type="button"
            class="min-h-11 shrink-0 rounded-lg px-2 text-sm font-semibold text-zinc-500 underline-offset-2 hover:underline disabled:opacity-50"
            :disabled="busy"
            @click="disable"
        >
            Desactivar
        </button>
    </div>

    <div
        v-else-if="state === 'off' && !dismissed"
        class="mt-3 rounded-2xl bg-violet-50 p-3"
    >
        <div class="flex items-start gap-3">
            <BellRing
                class="mt-0.5 size-5 shrink-0 text-brand"
                aria-hidden="true"
            />
            <div class="min-w-0 flex-1">
                <p class="text-sm font-bold text-zinc-900">
                    ¿Te avisamos en el móvil?
                </p>
                <p class="mt-0.5 text-sm leading-5 text-zinc-600">
                    {{ description }}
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
            @click="enable"
        >
            <BellRing class="size-4" aria-hidden="true" />
            {{ busy ? 'Activando…' : 'Avisarme en el móvil' }}
        </button>
        <p v-if="failed" class="mt-2 text-sm text-red-700" role="alert">
            No se han podido activar. Vuelve a intentarlo en un momento.
        </p>
    </div>

    <div
        v-else-if="state === 'ios-install' && !dismissed"
        class="mt-3 flex items-start gap-3 rounded-2xl bg-violet-50 p-3 text-sm leading-5 text-zinc-600"
    >
        <Share class="mt-0.5 size-5 shrink-0 text-brand" aria-hidden="true" />
        <p class="min-w-0 flex-1">
            <strong class="text-zinc-900">¿Quieres avisos en el iPhone?</strong>
            Pulsa <span class="font-semibold">Compartir</span> →
            <span class="font-semibold">Añadir a pantalla de inicio</span> y
            abre Clover desde allí.
        </p>
        <button
            type="button"
            class="-mt-1 -mr-1 flex size-11 shrink-0 items-center justify-center rounded-xl text-zinc-400 hover:text-zinc-600"
            aria-label="Ahora no"
            @click="dismiss"
        >
            <X class="size-4" aria-hidden="true" />
        </button>
    </div>

    <div
        v-else-if="state === 'unknown'"
        class="mt-3 flex items-center gap-2 border-t border-violet-100 pt-3 text-sm text-zinc-600"
        role="status"
    >
        <CircleHelp class="size-4 shrink-0 text-zinc-400" aria-hidden="true" />
        <p class="min-w-0 flex-1">
            No hemos podido comprobar los avisos de este móvil.
        </p>
        <button
            type="button"
            class="min-h-11 shrink-0 rounded-lg px-2 text-sm font-semibold text-brand underline-offset-2 hover:underline"
            @click="check"
        >
            Reintentar
        </button>
    </div>

    <p
        v-else-if="state === 'denied' && !dismissed"
        class="mt-3 flex items-start gap-2 text-xs leading-5 text-zinc-500"
    >
        <BellOff class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        Las notificaciones están bloqueadas para Clover. Puedes activarlas en
        los ajustes del navegador.
    </p>
</template>
