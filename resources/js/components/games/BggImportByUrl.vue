<script setup lang="ts">
import { Link as ChainIcon } from '@lucide/vue';

defineProps<{
    busy: boolean;
    importing: boolean;
    error: string;
}>();

const url = defineModel<string>('url', { required: true });

const emit = defineEmits<{
    import: [];
}>();
</script>

<template>
    <div>
        <p class="font-bold text-zinc-900 dark:text-zinc-100">
            <ChainIcon
                class="mr-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                aria-hidden="true"
            />
            O pegar URL / ID
        </p>

        <div class="mt-3 flex gap-2 sm:gap-3">
            <input
                id="bgg-import-url"
                v-model="url"
                type="text"
                aria-label="URL o ID de BoardGameGeek"
                class="premium-control min-h-11 min-w-0 flex-1 rounded-xl px-4 py-3"
                placeholder="URL o ID de BGG"
                @keyup.enter.prevent="emit('import')"
            />

            <button
                type="button"
                :disabled="busy"
                class="premium-outline min-h-11 shrink-0 rounded-xl px-4 py-3 font-bold disabled:opacity-50 sm:px-5"
                @click="emit('import')"
            >
                {{ importing ? 'Importando...' : 'Importar' }}
            </button>
        </div>

        <p
            v-if="error"
            class="mt-3 text-sm font-semibold text-red-700 dark:text-red-400"
        >
            {{ error }}
        </p>
    </div>
</template>
