<script setup lang="ts">
import { meetupTimeLabel } from '@/lib/meetup-public';
import type { MeetupActivity } from '@/types/meetup-public';

defineProps<{
    activities: MeetupActivity[];
}>();
</script>

<template>
    <section
        aria-label="Horario previsto"
        class="vote-premium-panel mt-3 grid gap-2 rounded-2xl border bg-white p-3"
        :class="
            activities.length === 1
                ? 'sm:grid-cols-1'
                : activities.length === 2
                  ? 'sm:grid-cols-2'
                  : 'sm:grid-cols-3'
        "
    >
        <div
            v-for="activity in activities"
            :key="activity.key"
            class="flex min-w-0 items-center gap-2 rounded-xl bg-[#faf8fc] p-2.5"
        >
            <component
                :is="activity.icon"
                class="size-5 shrink-0 text-brand-ink"
                aria-hidden="true"
            />
            <div class="min-w-0">
                <p class="text-xs font-bold">
                    {{ activity.key === 'dinner' ? 'Cena' : activity.label }}
                </p>
                <p class="text-sm font-semibold text-zinc-700">
                    {{ meetupTimeLabel(activity.time) }}
                </p>
            </div>
        </div>
    </section>
</template>
