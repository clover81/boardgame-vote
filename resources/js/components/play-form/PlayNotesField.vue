<script setup lang="ts">
import InputError from '@/components/InputError.vue';

const notes = defineModel<string>({ required: true });

defineProps<{
    inputId: string;
    placeholder: string;
    error?: string;
}>();
</script>

<template>
    <section class="premium-panel rounded-2xl p-4 sm:p-6">
        <label :for="inputId" class="font-bold">Notas</label>

        <textarea
            :id="inputId"
            v-model="notes"
            rows="4"
            class="premium-control mt-3 w-full min-w-0 rounded-xl px-3 py-3"
            :placeholder="placeholder"
        />

        <InputError :message="error" />
    </section>
</template>
