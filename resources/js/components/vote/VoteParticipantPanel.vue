<script setup lang="ts">
import { UsersRound } from '@lucide/vue';
import { computed, ref } from 'vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerMeepleColor } from '@/lib/player-colors';
import { publicPlayerNameColor } from '@/lib/vote-format';
import type { VoteParticipant } from '@/types/vote';

const props = defineProps<{
    participants: VoteParticipant[];
    participant?: VoteParticipant;
    currentParticipantId: number | null;
    hasPreviousVote: boolean;
    needsSecondChoice: boolean;
}>();

const others = computed(() =>
    props.participants.filter(
        (player) => player.id !== props.currentParticipantId,
    ),
);

const root = ref<HTMLElement | null>(null);

defineExpose({ root });
</script>

<template>
    <!-- Una sola línea que se parte si hace falta: quién vota y con quién.
         Siguen a la vista todos los nombres. -->
    <section
        ref="root"
        tabindex="-1"
        aria-label="Jugadores de esta votación"
        class="vote-premium-panel mb-4 rounded-xl border bg-white px-3 py-2.5 shadow-sm sm:p-4"
    >
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1.5 text-sm">
            <p class="text-zinc-600">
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

            <template v-if="others.length">
                <span class="inline-flex items-center gap-1 text-zinc-600">
                    <UsersRound
                        class="size-4 shrink-0 text-brand-ink"
                        :stroke-width="2.2"
                        aria-hidden="true"
                    />
                    con
                    <span class="sr-only"
                        >({{ participants.length }} jugadores hoy)</span
                    >
                </span>
                <span
                    v-for="other in others"
                    :key="other.id"
                    class="inline-flex max-w-full min-w-0 items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-semibold"
                    :class="
                        publicPlayerNameColor(other.display_name, other.color)
                    "
                >
                    <MeepleIcon
                        :class="[
                            'size-3.5 shrink-0',
                            playerMeepleColor(other.display_name, other.color),
                        ]"
                        aria-hidden="true"
                    />
                    <span class="min-w-0 wrap-anywhere">{{
                        other.display_name
                    }}</span>
                </span>
            </template>
        </div>

        <p
            v-if="hasPreviousVote"
            class="mt-1.5 text-xs font-semibold text-orange-600"
        >
            {{
                needsSecondChoice
                    ? 'Tus votos anteriores siguen guardados hasta que confirmes los cambios.'
                    : 'Tu voto anterior sigue guardado hasta que confirmes los cambios.'
            }}
        </p>
    </section>
</template>
