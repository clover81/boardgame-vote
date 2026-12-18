<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';

import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerMeepleColor, playerNameColor } from '@/lib/player-colors';
import type { PollParticipant } from '@/types/poll';

const props = defineProps<{
    participants: PollParticipant[];
    /** Borrador: se puede retirar a jugadores de la votación. */
    canRemove: boolean;
    removeUrlFor: (participantId: number) => string;
}>();

const emit = defineEmits<{ error: [] }>();

const heading = ref<HTMLHeadingElement | null>(null);
const management = ref<HTMLDetailsElement | null>(null);

defineExpose({
    /** Abre «Gestionar jugadores del borrador» y lleva el foco allí. */
    openManagement: () => {
        if (!management.value) return;

        management.value.open = true;
        management.value.querySelector('summary')?.focus();
    },
});

const toRemove = ref<PollParticipant | null>(null);
const removing = ref(false);
const confirmation = ref<HTMLElement | null>(null);

const selectToRemove = async (participant: PollParticipant) => {
    toRemove.value = participant;
    await nextTick();
    confirmation.value?.focus();
};

const cancelRemoval = async () => {
    const participantId = toRemove.value?.id;
    toRemove.value = null;
    await nextTick();
    document
        .getElementById(`remove-draft-participant-${participantId}`)
        ?.focus();
};

const removeParticipant = () => {
    const participant = toRemove.value;
    if (!participant || removing.value || !props.canRemove) return;

    removing.value = true;
    router.delete(props.removeUrlFor(participant.id), {
        preserveScroll: true,
        onSuccess: async () => {
            toRemove.value = null;
            await nextTick();
            heading.value?.focus();
        },
        onError: () => emit('error'),
        onFinish: () => {
            removing.value = false;
        },
    });
};
</script>

<template>
    <section class="mt-10">
        <h2
            ref="heading"
            tabindex="-1"
            class="premium-heading scroll-mt-20 text-xl font-bold"
        >
            Jugadores
        </h2>

        <div v-if="participants.length" class="mt-4 flex flex-wrap gap-2">
            <span
                v-for="participant in participants"
                :key="participant.id"
                class="rounded-xl border px-4 py-2 font-medium"
                :class="
                    participant.has_voted
                        ? 'border-green-300 bg-green-50 text-green-800 dark:border-green-900 dark:bg-green-950/30 dark:text-green-300'
                        : 'border-zinc-200 text-zinc-600 dark:border-zinc-800 dark:text-zinc-300'
                "
            >
                <span
                    :class="[
                        'inline-flex min-w-0 items-center gap-1.5',
                        playerNameColor(
                            participant.display_name,
                            participant.color,
                        ),
                    ]"
                >
                    <MeepleIcon
                        :class="[
                            'size-4 shrink-0',
                            playerMeepleColor(
                                participant.display_name,
                                participant.color,
                            ),
                        ]"
                    />
                    <span class="min-w-0 wrap-anywhere">{{
                        participant.display_name
                    }}</span>
                </span>

                <span v-if="participant.has_voted" class="ml-2 font-bold">
                    ✓ Votado
                </span>
            </span>
        </div>

        <details
            v-if="canRemove"
            ref="management"
            class="premium-panel mt-3 rounded-xl px-3 text-sm"
        >
            <summary class="min-h-11 cursor-pointer py-3 font-semibold">
                Gestionar jugadores del borrador
            </summary>
            <ul class="space-y-2 pb-3">
                <li v-for="participant in participants" :key="participant.id">
                    <button
                        type="button"
                        :disabled="removing"
                        class="premium-outline min-h-11 max-w-full rounded-lg px-3 text-left font-semibold wrap-anywhere disabled:opacity-50"
                        :id="`remove-draft-participant-${participant.id}`"
                        @click="selectToRemove(participant)"
                    >
                        Quitar a {{ participant.display_name }}
                    </button>
                </li>
            </ul>
            <div
                v-if="toRemove"
                ref="confirmation"
                tabindex="-1"
                class="space-y-2 border-t border-red-200 py-3 dark:border-red-900"
            >
                <p class="font-semibold wrap-anywhere">
                    ¿Retirar a {{ toRemove.display_name }} de esta votación?
                </p>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="premium-outline min-h-11 rounded-lg px-3 font-semibold"
                        :disabled="removing"
                        @click="cancelRemoval"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        class="min-h-11 rounded-lg bg-red-700 px-3 font-semibold text-white disabled:opacity-50"
                        :disabled="removing"
                        @click="removeParticipant"
                    >
                        Confirmar retirada
                    </button>
                </div>
            </div>
        </details>
    </section>
</template>
