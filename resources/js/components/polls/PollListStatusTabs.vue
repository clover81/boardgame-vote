<script setup lang="ts">
import type { PollListStatusFilter } from '@/types/poll-list';

defineProps<{
    status: PollListStatusFilter;
    total: number;
    counts: { draft: number; open: number; closed: number };
}>();

const emit = defineEmits<{ select: [status: PollListStatusFilter] }>();
</script>

<template>
    <div
        class="poll-list-tabs mt-4 flex flex-wrap gap-1.5 rounded-2xl p-1.5 sm:mt-6"
    >
        <button
            type="button"
            :aria-pressed="status === 'all'"
            class="poll-list-status flex min-h-14 min-w-fit flex-1 basis-0 flex-col items-center justify-center gap-0.5 rounded-xl px-1 py-2 text-xs font-bold whitespace-nowrap transition-colors duration-200 hover:ring-2 hover:ring-violet-300/70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:min-h-11 sm:flex-none sm:basis-auto sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm dark:hover:ring-violet-500/60"
            :class="
                status === 'all'
                    ? 'bg-brand text-white'
                    : 'bg-zinc-100 dark:bg-zinc-900'
            "
            @click="emit('select', 'all')"
        >
            Todas
            <span class="poll-list-count">{{ total }}</span>
        </button>

        <button
            type="button"
            :aria-pressed="status === 'draft'"
            class="poll-list-status flex min-h-14 min-w-fit flex-1 basis-0 flex-col items-center justify-center gap-0.5 rounded-xl px-1 py-2 text-xs font-bold whitespace-nowrap transition-colors duration-200 hover:ring-2 hover:ring-violet-300/70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:min-h-11 sm:flex-none sm:basis-auto sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm dark:hover:ring-violet-500/60"
            :class="
                status === 'draft'
                    ? 'bg-brand text-white'
                    : 'bg-zinc-100 dark:bg-zinc-900'
            "
            @click="emit('select', 'draft')"
        >
            Borradores
            <span class="poll-list-count">{{ counts.draft }}</span>
        </button>

        <button
            type="button"
            :aria-pressed="status === 'open'"
            class="poll-list-status flex min-h-14 min-w-fit flex-1 basis-0 flex-col items-center justify-center gap-0.5 rounded-xl px-1 py-2 text-xs font-bold whitespace-nowrap transition-colors duration-200 hover:ring-2 hover:ring-violet-300/70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:min-h-11 sm:flex-none sm:basis-auto sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm dark:hover:ring-violet-500/60"
            :class="
                status === 'open'
                    ? 'bg-highlight text-black'
                    : 'bg-zinc-100 dark:bg-zinc-900'
            "
            @click="emit('select', 'open')"
        >
            Abiertas
            <span class="poll-list-count">{{ counts.open }}</span>
        </button>

        <button
            type="button"
            :aria-pressed="status === 'closed'"
            class="poll-list-status flex min-h-14 min-w-fit flex-1 basis-0 flex-col items-center justify-center gap-0.5 rounded-xl px-1 py-2 text-xs font-bold whitespace-nowrap transition-colors duration-200 hover:ring-2 hover:ring-violet-300/70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:min-h-11 sm:flex-none sm:basis-auto sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm dark:hover:ring-violet-500/60"
            :class="
                status === 'closed'
                    ? 'bg-brand text-white'
                    : 'bg-zinc-100 dark:bg-zinc-900'
            "
            @click="emit('select', 'closed')"
        >
            Cerradas
            <span class="poll-list-count">{{ counts.closed }}</span>
        </button>
    </div>
</template>
