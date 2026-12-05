<script setup lang="ts">
import type { TeamResult } from '@/lib/play-results';
import { useId } from 'vue';

withDefaults(defineProps<{ heading?: string }>(), {
    heading: 'Resultado del equipo',
});

const result = defineModel<TeamResult | null>({ required: true });
const group = useId();
const options: Array<{ label: string; value: TeamResult | null }> = [
    { label: 'Hemos ganado', value: 'won' },
    { label: 'Hemos perdido', value: 'lost' },
    { label: 'Sin indicar', value: null },
];
</script>

<template>
    <fieldset
        class="min-w-0 space-y-3 rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-950"
    >
        <legend class="max-w-full px-1 font-bold wrap-anywhere">
            {{ heading }}
        </legend>
        <div class="grid gap-2 sm:grid-cols-3">
            <label
                v-for="option in options"
                :key="option.label"
                class="flex min-h-11 min-w-0 cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-sm font-semibold"
                :class="
                    result === option.value
                        ? 'border-violet-400 bg-violet-50 text-[#5200FF] dark:border-violet-600 dark:bg-violet-950 dark:text-violet-200'
                        : 'border-zinc-200 dark:border-zinc-700'
                "
            >
                <input
                    v-model="result"
                    type="radio"
                    :name="group"
                    :value="option.value"
                    class="size-4 shrink-0 accent-[#5200FF] dark:accent-[#CCFF00]"
                />
                <span class="min-w-0 wrap-anywhere">{{ option.label }}</span>
            </label>
        </div>
    </fieldset>
</template>
