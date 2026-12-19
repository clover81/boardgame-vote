<script setup lang="ts">
import { computed } from 'vue';
import { Clock } from '@lucide/vue';
import type {
    MeetupActivity,
    MeetupActivityOption,
    MeetupAnswer,
    MeetupInvitation,
} from '@/types/meetups';

const props = defineProps<{
    activities: MeetupActivityOption[];
    invitations: MeetupInvitation[];
}>();

const pending = computed(
    () =>
        props.invitations.filter((invitation) => !invitation.responded_at)
            .length,
);

const count = (activity: MeetupActivity, answer: MeetupAnswer) =>
    props.invitations.filter((invitation) => invitation[activity] === answer)
        .length;
</script>

<template>
    <section
        class="mt-3 grid gap-2 sm:gap-3"
        :class="
            activities.length === 2
                ? 'grid-cols-3'
                : activities.length === 3
                  ? 'grid-cols-2 lg:grid-cols-4'
                  : 'grid-cols-2'
        "
        aria-label="Resumen de asistencia"
    >
        <div
            v-for="activity in activities"
            :key="activity.key"
            class="premium-card min-w-0 rounded-2xl p-2.5 max-[359px]:p-2 sm:p-4"
        >
            <div class="flex items-center justify-between gap-2">
                <span class="premium-heading text-3xl font-black tabular-nums">
                    {{ count(activity.key, 'yes') }}
                </span>
                <component
                    :is="activity.icon"
                    class="premium-metadata size-5"
                    aria-hidden="true"
                />
            </div>
            <p
                class="premium-heading mt-1 text-xs leading-tight font-bold break-words sm:text-sm"
                :title="`${activity.label}: confirmados`"
            >
                <span class="sm:hidden">{{ activity.shortLabel }}</span>
                <span class="hidden sm:inline">{{ activity.label }}</span>
                <span class="sr-only"> confirmados</span>
            </p>
            <div
                class="premium-metadata mt-1 flex flex-wrap gap-x-2 gap-y-0.5 text-xs tabular-nums"
            >
                <span class="whitespace-nowrap"
                    >{{ count(activity.key, 'maybe') }} quizás</span
                >
                <span class="whitespace-nowrap"
                    >{{ count(activity.key, 'no') }} no</span
                >
            </div>
        </div>

        <div
            class="premium-card min-w-0 rounded-2xl p-2.5 max-[359px]:p-2 sm:p-4"
        >
            <div class="flex items-center justify-between">
                <span class="premium-heading text-3xl font-black">{{
                    pending
                }}</span>
                <Clock class="premium-metadata size-5" aria-hidden="true" />
            </div>
            <p
                class="premium-heading mt-1 text-xs leading-tight font-bold break-words sm:text-sm"
            >
                <span class="sm:hidden">Pendientes</span>
                <span class="hidden sm:inline">Sin responder</span>
            </p>
            <p class="premium-metadata mt-1 text-xs tabular-nums">
                {{ invitations.length - pending }}/{{ invitations.length }}
                respondidos
            </p>
        </div>
    </section>
</template>
