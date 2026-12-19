<script setup lang="ts">
defineProps<{
    description: string;
}>();
</script>

<template>
    <div class="mt-5 rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900">
        <p class="font-bold text-zinc-900 dark:text-zinc-100">
            Descripción recibida de BGG
        </p>

        <p
            class="mt-2 max-h-48 overflow-y-auto text-sm leading-6 whitespace-pre-line text-zinc-600 dark:text-zinc-300"
        >
            {{ description }}
        </p>

        <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
            La descripción de BGG puede estar en inglés. Tu descripción corta en
            español sigue siendo editable manualmente.
        </p>
    </div>
</template>
