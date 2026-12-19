<script setup lang="ts">
import { Copy } from '@lucide/vue';
import { ref } from 'vue';

const props = defineProps<{
    link: string;
}>();

const showPersonalLink = ref(false);
const copyMessage = ref('');

const copyPersonalLink = async () => {
    try {
        await navigator.clipboard.writeText(props.link);
        copyMessage.value = 'Enlace personal copiado.';
    } catch {
        showPersonalLink.value = true;
        copyMessage.value = 'Copia manualmente el enlace.';
    }
};
</script>

<template>
    <details class="vote-premium-panel mt-3 rounded-xl border bg-white p-3">
        <summary
            class="min-h-11 cursor-pointer py-3 text-sm font-bold text-brand-ink"
        >
            Guardar o recuperar mi enlace personal
        </summary>
        <p class="mt-1 text-xs leading-5 text-zinc-600">
            Te permitirá recuperar tu respuesta desde otro dispositivo. No lo
            compartas con otras personas.
        </p>

        <button
            type="button"
            class="vote-premium-outline mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-violet-200 px-3 text-sm font-bold text-brand-ink"
            @click="copyPersonalLink"
        >
            <Copy class="size-4" aria-hidden="true" />
            Copiar enlace personal
        </button>

        <button
            type="button"
            class="mt-2 min-h-11 w-full text-sm font-bold text-violet-700 underline"
            @click="showPersonalLink = !showPersonalLink"
        >
            {{ showPersonalLink ? 'Ocultar enlace' : 'Mostrar enlace' }}
        </button>

        <input
            v-if="showPersonalLink"
            :value="link"
            readonly
            aria-label="Enlace personal de recuperación"
            class="mt-2 min-h-11 w-full min-w-0 rounded-lg border border-zinc-300 px-3 py-2 text-base"
            @focus="($event.target as HTMLInputElement).select()"
        />

        <p role="status" class="mt-1 text-xs text-zinc-600">
            {{ copyMessage }}
        </p>
    </details>
</template>
