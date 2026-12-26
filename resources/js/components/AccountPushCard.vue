<script setup lang="ts">
import { BellRing, Check, Share, X } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { ACCOUNT_CHANGED, useAccountPush } from '@/composables/useAccountPush';

const DISMISS_KEY = 'clover-account-push-dismissed';

const { state, busy, failed, accountChanged, enable } = useAccountPush();
const dismissed = ref(true);
const justEnabled = ref(false);

onMounted(() => {
    dismissed.value = localStorage.getItem(DISMISS_KEY) === '1';
});

async function activate() {
    await enable();
    justEnabled.value = state.value === 'on';
}

function dismiss() {
    dismissed.value = true;
    justEnabled.value = false;
    localStorage.setItem(DISMISS_KEY, '1');
}
</script>

<template>
    <section
        v-if="
            !dismissed &&
            (state === 'off' || state === 'ios-install' || justEnabled)
        "
        class="rounded-2xl border border-border bg-card p-4"
        aria-labelledby="account-push-heading"
    >
        <div class="flex items-start gap-3">
            <span
                class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand text-highlight"
                aria-hidden="true"
            >
                <Check v-if="justEnabled" class="size-5" />
                <Share v-else-if="state === 'ios-install'" class="size-5" />
                <BellRing v-else class="size-5" />
            </span>

            <div class="min-w-0 flex-1">
                <h2
                    id="account-push-heading"
                    class="text-base font-black text-foreground"
                >
                    {{
                        justEnabled
                            ? 'Notificaciones activadas'
                            : 'Activar notificaciones en este móvil'
                    }}
                </h2>
                <p
                    class="mt-0.5 text-sm leading-5 text-muted-foreground"
                    role="status"
                >
                    <template v-if="justEnabled">
                        Te avisaremos aquí. Puedes quitarlas cuando quieras en
                        Ajustes.
                    </template>
                    <template v-else-if="state === 'ios-install'">
                        En iPhone, pulsa
                        <span class="font-semibold">Compartir</span> →
                        <span class="font-semibold"
                            >Añadir a pantalla de inicio</span
                        >
                        y abre Clover desde allí.
                    </template>
                    <template v-else>
                        Cuando alguien confirme asistencia o vote en tus
                        sesiones, y cuando avancen las sesiones a las que te
                        invitan.
                    </template>
                </p>
            </div>

            <button
                type="button"
                class="-mt-2 -mr-2 flex size-11 shrink-0 items-center justify-center rounded-xl text-muted-foreground hover:text-foreground"
                :aria-label="justEnabled ? 'Cerrar' : 'Ahora no'"
                @click="dismiss"
            >
                <X class="size-4" aria-hidden="true" />
            </button>
        </div>

        <button
            v-if="state === 'off'"
            type="button"
            class="clover-primary mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 text-sm font-bold text-white transition hover:bg-brand-hover disabled:opacity-60"
            :disabled="busy"
            @click="activate"
        >
            <BellRing class="size-4 text-highlight" aria-hidden="true" />
            {{ busy ? 'Activando…' : 'Activar notificaciones' }}
        </button>
        <p
            v-if="failed"
            class="mt-2 text-sm text-red-700 dark:text-red-300"
            role="alert"
        >
            {{
                accountChanged
                    ? ACCOUNT_CHANGED
                    : 'No se han podido activar. Vuelve a intentarlo en un momento.'
            }}
        </p>
    </section>
</template>
