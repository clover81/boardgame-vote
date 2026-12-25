<script setup lang="ts">
import { ref } from 'vue';
import AlertError from '@/components/AlertError.vue';

defineProps<{
    processing: boolean;
    refreshing: boolean;
    canCreate: boolean;
    isSecondGame: boolean;
    createSecondGame: boolean;
    hasErrors: boolean;
    errors: string[];
    connectionError: string;
}>();

const saveError = ref<HTMLDivElement | null>(null);

// Lleva la vista y el foco al aviso de error tras un intento fallido.
const focusError = () => {
    saveError.value?.scrollIntoView({ block: 'center' });
    saveError.value?.focus({ preventScroll: true });
};

defineExpose({ focusError });
</script>

<template>
    <div v-if="hasErrors || connectionError" ref="saveError" tabindex="-1">
        <AlertError
            :title="
                connectionError
                    ? 'No se ha podido confirmar el guardado'
                    : 'No se ha podido crear la votación'
            "
            :errors="[...errors, ...(connectionError ? [connectionError] : [])]"
        />
    </div>

    <button
        type="submit"
        :disabled="processing || refreshing || !canCreate"
        class="premium-primary min-h-12 w-full rounded-2xl px-6 py-4 text-lg font-black disabled:cursor-not-allowed disabled:opacity-40"
    >
        {{
            processing
                ? 'Creando votación...'
                : isSecondGame
                  ? 'Crear segunda partida'
                  : createSecondGame
                    ? 'Continuar a la segunda partida'
                    : 'Crear votación'
        }}
    </button>

    <p class="text-center text-sm text-zinc-500 dark:text-zinc-400">
        {{
            isSecondGame
                ? 'La segunda votación se guardará como borrador, con un enlace de voto propio.'
                : createSecondGame
                  ? 'Se guardará la primera partida como borrador y podrás configurar la segunda.'
                  : 'Se creará como borrador antes de compartirla con el grupo.'
        }}
    </p>
</template>
