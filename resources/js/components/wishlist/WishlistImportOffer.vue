<script setup lang="ts">
import { Heart } from '@lucide/vue';

// Ofrece pasar a la cuenta los juegos guardados en este dispositivo antes de
// iniciar sesión. Nunca se hace sin preguntar.
defineProps<{
    count: number;
    busy: boolean;
    message: string;
    progress?: string;
}>();

const emit = defineEmits<{ accept: []; postpone: [] }>();
</script>

<template>
    <section
        class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-2xl border border-brand/25 bg-brand/5 p-3 sm:p-4"
        aria-labelledby="wishlist-import-title"
    >
        <Heart
            class="size-5 shrink-0 fill-current text-brand-ink"
            aria-hidden="true"
        />
        <div class="min-w-0 flex-1 basis-56">
            <h2 id="wishlist-import-title" class="text-sm font-black">
                Tienes {{ count }}
                {{ count === 1 ? 'juego guardado' : 'juegos guardados' }} en
                este dispositivo
            </h2>
            <p class="mt-0.5 text-sm text-zinc-600">
                ¿Quieres añadir{{ count === 1 ? 'lo' : 'los' }} a «Me apetece
                jugar» en tu cuenta?
            </p>
            <p
                v-if="message"
                class="mt-1 text-sm font-semibold text-zinc-700"
                role="status"
            >
                {{ message }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button
                type="button"
                class="min-h-11 rounded-xl bg-brand px-4 text-sm font-bold text-white disabled:opacity-60"
                :disabled="busy"
                @click="emit('accept')"
            >
                {{ busy ? progress || 'Añadiendo…' : 'Añadir a mi cuenta' }}
            </button>
            <button
                type="button"
                class="min-h-11 rounded-xl px-3 text-sm font-bold text-brand-ink hover:underline disabled:opacity-60"
                :disabled="busy"
                @click="emit('postpone')"
            >
                Ahora no
            </button>
        </div>
    </section>
</template>
