<script setup lang="ts">
import { Heart } from '@lucide/vue';

// Botón de la ficha. El texto ya dice el estado («Me apetece jugar» o
// «En mi lista»), así que no se marca además como pulsado.
defineProps<{ saved: boolean }>();

const emit = defineEmits<{ toggle: [] }>();
</script>

<template>
    <button
        type="button"
        class="inline-flex min-h-11 max-w-full items-center gap-2 rounded-xl border px-4 py-2 text-sm font-bold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-reduce:transition-none"
        :class="
            saved
                ? 'border-brand bg-brand text-white hover:bg-brand-hover'
                : 'border-brand/40 bg-white text-brand-ink hover:bg-brand/5'
        "
        @click="emit('toggle')"
    >
        <Heart
            class="size-5 shrink-0"
            :class="{ 'fill-current': saved }"
            :stroke-width="2.4"
            aria-hidden="true"
        />
        {{ saved ? 'En mi lista' : 'Me apetece jugar' }}
    </button>
</template>
