<script setup lang="ts">
import { Check, Copy, ExternalLink, Share2 } from '@lucide/vue';
import { nextTick, ref } from 'vue';

import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerMeepleColor, playerNameColor } from '@/lib/player-colors';
import type { PollParticipant } from '@/types/poll';

const props = defineProps<{
    participants: PollParticipant[];
    pollToken: string;
    /** Título del mensaje al compartir desde el móvil. */
    pollName: string;
}>();

const heading = ref<HTMLElement | null>(null);

defineExpose({
    /** Tras abrir la votación, el foco va a los enlaces que hay que enviar. */
    focusHeading: () => heading.value?.focus(),
});

const copiedParticipantId = ref<number | null>(null);
const manualParticipantLink = ref<{
    participantId: number;
    url: string;
} | null>(null);
const participantLinkPending = ref(false);

const participantVotePath = (voteToken: string) =>
    `/vote/${props.pollToken}/${voteToken}`;

const participantVoteUrl = (voteToken: string) =>
    new URL(`/vota/${voteToken}`, window.location.origin).href;

const useParticipantLink = async (
    participant: PollParticipant,
    share = false,
) => {
    if (!participant.vote_token || participantLinkPending.value) return;

    const url = participantVoteUrl(participant.vote_token);
    participantLinkPending.value = true;

    try {
        if (share && navigator.share) {
            try {
                await navigator.share({ title: props.pollName, url });
                return;
            } catch (error) {
                if (
                    error instanceof DOMException &&
                    error.name === 'AbortError'
                )
                    return;
            }
        }

        copiedParticipantId.value = null;
        manualParticipantLink.value = null;

        await navigator.clipboard.writeText(url);
        copiedParticipantId.value = participant.id;
    } catch {
        manualParticipantLink.value = { participantId: participant.id, url };
        await nextTick();

        const input = document.getElementById(
            `manual-vote-link-${participant.id}`,
        );
        if (input instanceof HTMLInputElement) {
            input.focus();
            input.select();
        }
    } finally {
        participantLinkPending.value = false;
    }
};
</script>

<template>
    <div
        class="mt-5 rounded-2xl border border-zinc-200 p-3 sm:p-4 dark:border-zinc-800"
    >
        <h3 ref="heading" tabindex="-1" class="scroll-mt-6 font-bold">
            Enlaces individuales para votar
        </h3>

        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            Envía a cada jugador únicamente su enlace.
        </p>

        <div class="mt-4 space-y-3">
            <!-- Una fila por jugador (buena forma): nombre y
                 estado a la izquierda, sus acciones a la derecha. -->
            <div
                v-for="participant in participants"
                :key="participant.id"
                class="@container/vote-link rounded-xl bg-zinc-50 px-3 py-2 dark:bg-zinc-900"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1.5"
                >
                    <div class="min-w-0 flex-1 basis-[4.5rem]">
                        <p
                            :class="[
                                'flex min-w-0 items-center gap-1.5 font-semibold break-words',
                                playerNameColor(
                                    participant.display_name,
                                    participant.color,
                                ),
                            ]"
                        >
                            <MeepleIcon
                                :class="[
                                    'h-3.5 w-3.5 shrink-0',
                                    playerMeepleColor(
                                        participant.display_name,
                                        participant.color,
                                    ),
                                ]"
                            />{{ participant.display_name }}
                        </p>
                        <p
                            class="mt-0.5 flex items-center gap-1 text-xs font-semibold"
                            :class="
                                participant.has_voted
                                    ? 'text-green-700 dark:text-green-300'
                                    : 'text-orange-700 dark:text-orange-300'
                            "
                        >
                            <span
                                class="size-1.5 rounded-full bg-current"
                                aria-hidden="true"
                            ></span>
                            {{ participant.has_voted ? 'Votado' : 'Pendiente' }}
                        </p>
                    </div>

                    <div
                        v-if="participant.vote_token"
                        class="flex shrink-0 items-center gap-0.5"
                    >
                        <button
                            type="button"
                            class="inline-flex size-11 items-center justify-center rounded-xl text-brand-ink hover:bg-brand/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50 dark:text-highlight-ink dark:hover:bg-highlight/10"
                            :disabled="participantLinkPending"
                            :title="
                                copiedParticipantId === participant.id
                                    ? 'Copiado'
                                    : 'Copiar enlace'
                            "
                            :aria-label="
                                copiedParticipantId === participant.id
                                    ? `Copiado: enlace de ${participant.display_name}`
                                    : `Copiar enlace de ${participant.display_name}`
                            "
                            @click="useParticipantLink(participant)"
                        >
                            <Check
                                v-if="copiedParticipantId === participant.id"
                                class="size-5"
                                aria-hidden="true"
                            />
                            <Copy v-else class="size-5" aria-hidden="true" />
                        </button>
                        <a
                            :href="participantVotePath(participant.vote_token)"
                            target="_blank"
                            rel="noopener noreferrer"
                            title="Abrir enlace"
                            class="inline-flex size-11 items-center justify-center rounded-xl text-brand-ink hover:bg-brand/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-highlight-ink dark:hover:bg-highlight/10"
                            :aria-label="`Abrir enlace de ${participant.display_name} (nueva pestaña)`"
                        >
                            <ExternalLink class="size-5" aria-hidden="true" />
                        </a>
                        <button
                            type="button"
                            class="inline-flex min-h-11 min-w-11 items-center justify-center gap-1.5 rounded-xl bg-brand px-3 text-sm font-semibold whitespace-nowrap text-white hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
                            :disabled="participantLinkPending"
                            :aria-label="`Compartir enlace de ${participant.display_name}`"
                            @click="useParticipantLink(participant, true)"
                        >
                            <Share2
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <!-- En el móvil, solo el icono: así el nombre cabe en la fila. -->
                            <span class="hidden @min-[22rem]/vote-link:inline"
                                >Compartir</span
                            >
                        </button>
                    </div>
                </div>
                <p
                    :id="`vote-link-status-${participant.id}`"
                    class="text-sm text-zinc-600 dark:text-zinc-400"
                    role="status"
                >
                    <span
                        v-if="copiedParticipantId === participant.id"
                        class="sr-only"
                        >Enlace copiado.</span
                    >
                    <span
                        v-else-if="
                            manualParticipantLink?.participantId ===
                            participant.id
                        "
                        class="mt-2 block"
                    >
                        No se pudo copiar automáticamente. Puedes copiar el
                        enlace desde este campo.
                    </span>
                </p>
                <input
                    v-if="
                        manualParticipantLink?.participantId === participant.id
                    "
                    :id="`manual-vote-link-${participant.id}`"
                    :value="manualParticipantLink.url"
                    :aria-label="`Enlace de votación de ${participant.display_name}`"
                    :aria-describedby="`vote-link-status-${participant.id}`"
                    type="text"
                    readonly
                    class="mt-2 min-h-11 w-full min-w-0 rounded-xl border border-zinc-300 bg-white px-3 py-2 text-base text-zinc-900 focus-visible:outline-2 focus-visible:outline-brand sm:text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                />
            </div>
        </div>
    </div>
</template>
