<script setup lang="ts">
import { BellOff, BellRing } from '@lucide/vue';
import { computed } from 'vue';
import { ACCOUNT_CHANGED, useAccountPush } from '@/composables/useAccountPush';

const {
    publicKey,
    state,
    busy,
    failed,
    accountChanged,
    enable,
    disable,
    test,
    testing,
    testResult,
} = useAccountPush();

const on = computed(() => state.value === 'on');

function toggle() {
    if (busy.value) return;

    void (on.value ? disable() : enable());
}
</script>

<template>
    <section
        v-if="publicKey"
        class="space-y-3 border-t pt-6"
        aria-labelledby="account-push-settings-heading"
    >
        <div class="flex items-start gap-4">
            <div class="min-w-0 flex-1">
                <h2
                    id="account-push-settings-heading"
                    class="text-base font-medium text-foreground"
                >
                    Notificaciones en este móvil
                </h2>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    Respuestas y votos de tus sesiones, y avisos de las sesiones
                    a las que te invitan. Si no llegan, te escribimos por
                    correo.
                </p>
            </div>

            <!-- Zona táctil de 44 px alrededor del interruptor. -->
            <button
                v-if="state === 'on' || state === 'off'"
                type="button"
                role="switch"
                :aria-checked="on"
                aria-labelledby="account-push-settings-heading"
                class="-mt-1 -mr-1 flex size-11 w-14 shrink-0 items-center justify-center rounded-full disabled:opacity-60"
                :disabled="busy"
                @click="toggle"
            >
                <span
                    class="relative inline-flex h-7 w-12 items-center rounded-full transition-colors"
                    :class="on ? 'bg-brand' : 'bg-zinc-300 dark:bg-zinc-600'"
                    aria-hidden="true"
                >
                    <span
                        class="inline-block size-5 rounded-full bg-white shadow transition-transform"
                        :class="on ? 'translate-x-6' : 'translate-x-1'"
                    />
                </span>
            </button>
        </div>

        <p
            v-if="state === 'on'"
            class="flex items-center gap-2 text-sm font-semibold text-foreground"
            role="status"
        >
            <BellRing
                class="size-4 shrink-0 text-brand dark:text-highlight"
                aria-hidden="true"
            />
            Activadas en este móvil.
        </p>
        <div v-if="state === 'on'" class="space-y-2">
            <button
                type="button"
                class="min-h-11 w-full rounded-xl border border-border bg-background px-4 text-sm font-bold text-foreground hover:bg-muted disabled:opacity-60"
                :disabled="testing"
                @click="test"
            >
                {{ testing ? 'Enviando…' : 'Enviar notificación de prueba' }}
            </button>
            <p
                v-if="testResult === 'sent'"
                class="text-sm leading-5 text-emerald-800 dark:text-emerald-300"
                role="status"
            >
                Enviada. Si no la ves en unos segundos, revisa que Clover tenga
                permiso de notificaciones en los ajustes del móvil.
            </p>
            <p
                v-else-if="testResult"
                class="text-sm leading-5 text-red-700 dark:text-red-300"
                role="alert"
            >
                {{ testResult }}
            </p>
        </div>
        <p
            v-else-if="state === 'denied'"
            class="flex items-start gap-2 text-sm leading-5 text-muted-foreground"
        >
            <BellOff class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            Las notificaciones están bloqueadas para Clover. Actívalas en los
            ajustes del navegador y vuelve aquí.
        </p>
        <p
            v-else-if="state === 'ios-install'"
            class="text-sm leading-5 text-muted-foreground"
        >
            En iPhone, pulsa <span class="font-semibold">Compartir</span> →
            <span class="font-semibold">Añadir a pantalla de inicio</span> y
            abre Clover desde allí para activarlas.
        </p>
        <p
            v-else-if="state === 'unsupported'"
            class="text-sm leading-5 text-muted-foreground"
        >
            Este navegador no admite notificaciones.
        </p>
        <p
            v-if="failed"
            class="text-sm text-red-700 dark:text-red-300"
            role="alert"
        >
            {{
                accountChanged
                    ? ACCOUNT_CHANGED
                    : 'No se ha podido cambiar. Vuelve a intentarlo en un momento.'
            }}
        </p>
    </section>
</template>
