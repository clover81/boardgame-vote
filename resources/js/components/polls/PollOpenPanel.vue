<script setup lang="ts">
import { ref } from 'vue';
import PollDeadlineControl from '@/components/PollDeadlineControl.vue';
import PollVoteLinks from '@/components/polls/PollVoteLinks.vue';
import PollVoteProgress from '@/components/polls/PollVoteProgress.vue';
import type { PollShow } from '@/types/poll';

defineProps<{
    poll: PollShow;
    refreshing: boolean;
    refreshFailed: boolean;
    lastUpdated: number;
    now: number;
    canClose: boolean;
    closing: boolean;
}>();

const emit = defineEmits<{ refresh: []; close: [] }>();

const voteLinks = ref<InstanceType<typeof PollVoteLinks> | null>(null);
const closeButton = ref<HTMLButtonElement | null>(null);

defineExpose({
    focusVoteLinks: () => voteLinks.value?.focusHeading(),
    closeButton,
});
</script>

<template>
    <div
        class="rounded-2xl border-2 border-highlight bg-white p-5 dark:bg-zinc-950"
    >
        <PollVoteProgress
            :voted="poll.voted_participants_count"
            :total="poll.participants_count"
            :refreshing="refreshing"
            :failed="refreshFailed"
            :last-updated="lastUpdated"
            :now="now"
            @refresh="emit('refresh')"
        />

        <!-- ENLACES INDIVIDUALES -->

        <PollVoteLinks
            ref="voteLinks"
            :participants="poll.participants"
            :poll-token="poll.token"
            :poll-name="poll.name"
        />

        <!-- PLAZO -->
        <PollDeadlineControl
            :poll-id="poll.id"
            :deadline="poll.voting_deadline"
            :deadline-label="poll.voting_deadline_label"
            :deadline-passed="poll.voting_deadline_passed"
        />

        <!-- CERRAR -->

        <button
            ref="closeButton"
            type="button"
            :disabled="!canClose || closing"
            class="mt-4 w-full rounded-xl border border-red-200 px-5 py-3 font-bold text-red-600 transition enabled:hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-red-900 dark:enabled:hover:bg-red-950/30"
            @click="emit('close')"
        >
            Cerrar votación
        </button>
        <div
            v-if="!canClose"
            class="mt-2 text-sm text-zinc-600 dark:text-zinc-400"
        >
            <p>Podrás cerrarla cuando haya al menos un voto completo.</p>
        </div>
    </div>
</template>
