<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { MailCheck } from '@lucide/vue';
import { ref } from 'vue';
import { send } from '@/routes/verification';

defineProps<{ email: string }>();

const sending = ref(false);
const sent = ref(false);
const failed = ref(false);

function resend() {
    if (sending.value) return;
    sending.value = true;
    failed.value = false;

    router.post(
        send.url(),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                sent.value = true;
            },
            onError: () => {
                failed.value = true;
            },
            onFinish: () => {
                sending.value = false;
            },
        },
    );
}
</script>

<template>
    <section
        class="rounded-2xl border border-amber-300/70 bg-amber-50 p-4 dark:border-amber-400/30 dark:bg-amber-500/10"
        aria-labelledby="email-verification-heading"
    >
        <div class="flex items-start gap-3">
            <span
                class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-amber-500 text-white"
                aria-hidden="true"
            >
                <MailCheck class="size-5" />
            </span>
            <div class="min-w-0 flex-1">
                <h2
                    id="email-verification-heading"
                    class="text-base font-black text-foreground"
                >
                    Confirma tu correo
                </h2>
                <p class="mt-0.5 text-sm leading-5 text-muted-foreground">
                    Para ver las estadísticas del grupo, abre el correo que te
                    enviamos a
                    <span class="font-semibold wrap-anywhere text-foreground">{{
                        email
                    }}</span>
                    y pulsa el enlace. Mira también en spam.
                </p>
            </div>
        </div>

        <button
            type="button"
            class="mt-3 flex min-h-11 w-full items-center justify-center rounded-xl bg-amber-600 px-4 text-sm font-black text-white transition hover:bg-amber-700 disabled:opacity-60"
            :disabled="sending || sent"
            @click="resend"
        >
            {{
                sending
                    ? 'Enviando…'
                    : sent
                      ? 'Correo reenviado'
                      : 'Reenviar correo'
            }}
        </button>
        <p
            v-if="sent"
            class="mt-2 text-sm leading-5 text-foreground"
            role="status"
        >
            Te lo hemos vuelto a enviar. Si el correo no es el tuyo, cámbialo en
            Ajustes › Perfil.
        </p>
        <p
            v-if="failed"
            class="mt-2 text-sm text-red-700 dark:text-red-300"
            role="alert"
        >
            No se ha podido reenviar. Espera un minuto y vuelve a intentarlo.
        </p>
    </section>
</template>
