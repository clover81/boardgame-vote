<script setup lang="ts">
import { UsersRound } from '@lucide/vue';
import { ref } from 'vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerMeepleColor } from '@/lib/player-colors';
import { publicPlayerNameColor } from '@/lib/vote-format';
import type { VoteParticipant } from '@/types/vote';

defineProps<{
    participants: VoteParticipant[];
    participant?: VoteParticipant;
    currentParticipantId: number | null;
    hasPreviousVote: boolean;
    needsSecondChoice: boolean;
}>();

const root = ref<HTMLElement | null>(null);

defineExpose({ root });
</script>

<template>
    <section
        ref="root"
        tabindex="-1"
        aria-label="Jugadores de esta votación"
        class="vote-premium-panel mb-4 rounded-xl border bg-white p-3 shadow-sm sm:p-4"
    >
        <p class="text-sm text-zinc-600">
            Votas como
            <strong
                :class="
                    publicPlayerNameColor(
                        participant?.display_name ?? '',
                        participant?.color,
                    )
                "
                class="wrap-anywhere"
                >{{ participant?.display_name }}</strong
            >
        </p>

        <p
            v-if="hasPreviousVote"
            class="mt-1 text-xs font-semibold text-orange-600"
        >
            {{
                needsSecondChoice
                    ? 'Tus votos anteriores siguen guardados hasta que confirmes los cambios.'
                    : 'Tu voto anterior sigue guardado hasta que confirmes los cambios.'
            }}
        </p>

        <p
            v-if="participants.length"
            class="mt-3 text-xs font-bold tracking-wide text-zinc-600 uppercase"
        >
            <UsersRound
                class="mr-1 inline-block size-4 align-[-0.15em] text-brand-ink"
                :stroke-width="2.2"
                aria-hidden="true"
            />
            Jugadores de hoy ({{ participants.length }})
        </p>

        <div v-if="participants.length" class="mt-2 flex flex-wrap gap-1.5">
            <span
                v-for="participant in participants"
                :key="participant.id"
                class="max-w-full rounded-full px-2.5 py-1 text-xs font-semibold break-words text-zinc-700"
                :class="
                    participant.id === currentParticipantId
                        ? 'bg-white ring-2 ring-brand/30'
                        : 'bg-zinc-100'
                "
            >
                <span
                    :class="[
                        'inline-flex max-w-full min-w-0 items-center gap-1.5',
                        publicPlayerNameColor(
                            participant.display_name,
                            participant.color,
                        ),
                    ]"
                >
                    <MeepleIcon
                        :class="[
                            'size-3.5 shrink-0',
                            playerMeepleColor(
                                participant.display_name,
                                participant.color,
                            ),
                        ]"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 wrap-anywhere">{{
                        participant.display_name
                    }}</span>
                </span>
                <span v-if="participant.id === currentParticipantId">
                    (tú)
                </span>
            </span>
        </div>
    </section>
</template>
