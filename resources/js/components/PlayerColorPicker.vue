<script setup lang="ts">
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { meepleColorFor, playerColorOptions } from '@/lib/player-colors';

const props = defineProps<{ modelValue: string | null }>();
const emit = defineEmits<{
    (event: 'update:modelValue', color: string): void;
}>();
</script>

<template>
    <fieldset>
        <legend class="mb-1 text-sm font-bold">Color del jugador</legend>
        <p class="mb-3 text-xs text-zinc-500 dark:text-zinc-400">
            Identificarás a cada participante por su meeple y su color.
            <template v-if="props.modelValue === null">
                Todavía no tiene ninguno: elige uno si quieres.
            </template>
        </p>
        <div
            class="grid grid-cols-[repeat(auto-fill,minmax(max(3.75rem,calc((100%-1.125rem)/4-1px)),1fr))] gap-1.5 sm:grid-cols-8 sm:gap-2"
        >
            <label
                v-for="option in playerColorOptions"
                :key="option.id"
                class="relative flex min-h-16 min-w-0 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border bg-white px-1 py-2 text-center transition focus-within:ring-2 focus-within:ring-brand/50 hover:border-brand/60 dark:bg-zinc-900"
                :class="
                    props.modelValue === option.id
                        ? 'border-brand bg-brand/5 ring-2 ring-brand/30 dark:bg-brand/15'
                        : 'border-zinc-300 dark:border-zinc-700'
                "
            >
                <input
                    type="radio"
                    name="player-color"
                    class="sr-only"
                    :value="option.id"
                    :checked="props.modelValue === option.id"
                    @change="emit('update:modelValue', option.id)"
                />
                <MeepleIcon
                    class="size-6 shrink-0"
                    :class="meepleColorFor(option.id)"
                    aria-hidden="true"
                />
                <span
                    class="max-w-full min-w-0 text-[0.625rem] leading-tight font-semibold min-[360px]:text-[0.6875rem] sm:text-xs"
                    >{{ option.label }}</span
                >
                <span
                    v-if="props.modelValue === option.id"
                    class="absolute top-1 right-1.5 text-xs font-bold text-brand-ink dark:text-highlight-ink"
                    aria-hidden="true"
                    >✓</span
                >
            </label>
        </div>
    </fieldset>
</template>
