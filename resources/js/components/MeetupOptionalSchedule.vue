<script setup lang="ts">
import { computed } from 'vue';
import { X } from '@lucide/vue';

const value = defineModel<string>({ required: true });

const props = withDefaults(
    defineProps<{
        label: string;
        type: 'time' | 'datetime-local';
        emptyLabel: string;
        clearLabel: string;
        enabled?: boolean;
        /** Hora a la derecha del título, en la misma fila si cabe. */
        inline?: boolean;
    }>(),
    { enabled: true, inline: false },
);

// Native time controls may render an empty field on Android.
// Keep an explicit, visible summary independent of the browser widget.
const displayValue = computed(() => {
    if (!value.value) return props.emptyLabel;
    if (props.type === 'time') return `${value.value.slice(0, 5)} h`;

    const [date, time] = value.value.split('T');
    if (!date || !time) return value.value;
    const [year, month, day] = date.split('-');
    return `${day}/${month}/${year} · ${time.slice(0, 5)} h`;
});
</script>

<template>
    <div
        v-if="inline"
        class="flex min-w-0 flex-wrap items-center justify-between gap-x-2 gap-y-1"
    >
        <div class="min-w-0 flex-[1_1_8rem]">
            <slot name="heading" />
            <p
                v-if="enabled"
                class="premium-metadata -mt-2 mb-1 ml-[1.625rem] text-xs font-semibold"
                aria-live="polite"
            >
                {{ displayValue }}
            </p>
        </div>
        <div
            v-if="enabled"
            class="flex min-w-0 items-center gap-1.5"
            :class="value ? 'flex-[0_0_10.25rem]' : 'flex-[0_0_7.25rem]'"
        >
            <input
                v-model="value"
                :type="type"
                :aria-label="label"
                class="premium-control block min-h-11 w-full min-w-0 flex-1 rounded-xl px-2 py-2 text-sm"
            />
            <button
                v-if="value"
                type="button"
                :aria-label="clearLabel"
                :title="clearLabel"
                class="premium-outline flex size-11 shrink-0 items-center justify-center rounded-xl"
                @click="value = ''"
            >
                <X class="size-4" aria-hidden="true" />
            </button>
        </div>
    </div>
    <div v-else class="min-w-0 space-y-1">
        <div
            class="flex min-w-0 flex-wrap items-center justify-between gap-x-2 gap-y-0.5"
        >
            <slot name="heading" />
            <p
                v-if="enabled"
                class="premium-metadata text-xs font-semibold"
                aria-live="polite"
            >
                {{ displayValue }}
            </p>
        </div>
        <div v-if="enabled" class="flex min-w-0 items-center gap-1.5">
            <input
                v-model="value"
                :type="type"
                :aria-label="label"
                class="premium-control block min-h-11 w-full min-w-0 flex-1 rounded-xl px-2 py-2 text-sm sm:px-3"
            />
            <button
                v-if="value"
                type="button"
                :aria-label="clearLabel"
                :title="clearLabel"
                class="premium-outline flex size-11 shrink-0 items-center justify-center rounded-xl"
                @click="value = ''"
            >
                <X class="size-4" aria-hidden="true" />
            </button>
        </div>
    </div>
</template>
