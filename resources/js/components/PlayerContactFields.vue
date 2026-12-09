<script setup lang="ts">
import { Mail, MessageCircle } from '@lucide/vue';
import InputError from '@/components/InputError.vue';

defineProps<{
    idPrefix: string;
    errors: { contact_email?: string; contact_phone?: string };
    emailUnsubscribed?: boolean;
}>();

const email = defineModel<string>('email', { required: true });
const phone = defineModel<string>('phone', { required: true });
</script>

<template>
    <fieldset class="min-w-0 space-y-4">
        <legend class="font-bold">
            Contacto
            <span class="font-normal text-zinc-500 dark:text-zinc-400"
                >(opcional)</span
            >
        </legend>
        <p class="-mt-2 text-sm text-zinc-600 dark:text-zinc-400">
            Solo lo ves tú. Con correo le llegan solos los avisos de cada fase
            de la quedada; con teléfono puedes escribirle por WhatsApp con el
            mensaje ya preparado.
        </p>

        <div>
            <label
                :for="`${idPrefix}-email`"
                class="mb-2 flex items-center gap-2 text-sm font-bold"
            >
                <Mail class="size-4" aria-hidden="true" />
                Correo para avisos
            </label>
            <input
                :id="`${idPrefix}-email`"
                v-model="email"
                type="email"
                inputmode="email"
                autocomplete="off"
                maxlength="255"
                placeholder="nombre@correo.com"
                :aria-invalid="Boolean(errors.contact_email)"
                :aria-describedby="
                    errors.contact_email
                        ? `${idPrefix}-email-error`
                        : emailUnsubscribed
                          ? `${idPrefix}-email-unsubscribed`
                          : undefined
                "
                class="premium-control min-h-11 w-full rounded-xl px-4 py-3"
            />
            <p
                v-if="emailUnsubscribed"
                :id="`${idPrefix}-email-unsubscribed`"
                class="mt-2 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200"
            >
                Se dio de baja de los avisos por correo. Solo volverá a
                recibirlos si cambias la dirección.
            </p>
            <InputError
                :id="`${idPrefix}-email-error`"
                :message="errors.contact_email"
            />
        </div>

        <div>
            <label
                :for="`${idPrefix}-phone`"
                class="mb-2 flex items-center gap-2 text-sm font-bold"
            >
                <MessageCircle class="size-4" aria-hidden="true" />
                Teléfono (WhatsApp)
            </label>
            <input
                :id="`${idPrefix}-phone`"
                v-model="phone"
                type="tel"
                inputmode="tel"
                autocomplete="off"
                maxlength="32"
                placeholder="600 111 222"
                :aria-invalid="Boolean(errors.contact_phone)"
                :aria-describedby="`${idPrefix}-phone-hint${errors.contact_phone ? ` ${idPrefix}-phone-error` : ''}`"
                class="premium-control min-h-11 w-full rounded-xl px-4 py-3"
            />
            <p
                :id="`${idPrefix}-phone-hint`"
                class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400"
            >
                Si no es un número español, añade el prefijo (+351…).
            </p>
            <InputError
                :id="`${idPrefix}-phone-error`"
                :message="errors.contact_phone"
            />
        </div>
    </fieldset>
</template>
