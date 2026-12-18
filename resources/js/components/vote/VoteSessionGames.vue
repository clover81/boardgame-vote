<script setup lang="ts">
import VoteLinkedSessionGames from '@/components/vote/VoteLinkedSessionGames.vue';
import VoteSessionGameCard from '@/components/vote/VoteSessionGameCard.vue';
import type {
    VoteCandidate,
    VoteLinkedSession,
    VoteResult,
} from '@/types/vote';

defineProps<{
    pollClosed: boolean;
    candidates: VoteCandidate[];
    winnerCandidateId: number | null;
    linkedSession: VoteLinkedSession | null;
    brokenCoverIds: number[];
    resultFor: (candidateId: number) => VoteResult | undefined;
    choiceLabel: (candidateId: number) => string | null;
}>();

const emit = defineEmits<{
    coverError: [candidateId: number];
}>();
</script>

<template>
    <section
        id="session-games"
        tabindex="-1"
        aria-labelledby="session-games-title"
        class="mt-8 scroll-mt-6"
    >
        <div class="mb-5">
            <h2 id="session-games-title" class="text-xl font-black sm:text-2xl">
                Juegos y tutoriales de esta votación
            </h2>

            <p class="mt-2 text-sm text-zinc-600">
                {{
                    pollClosed
                        ? winnerCandidateId !== null
                            ? 'Consulta el juego ganador y todos los propuestos. Puedes volver a este enlace cuando quieras.'
                            : 'Consulta todos los juegos propuestos y sus tutoriales. Puedes volver a este enlace cuando quieras.'
                        : 'Tu voto está guardado. Puedes consultar los juegos y aprender sus reglas sin cambiar tu elección.'
                }}
            </p>
            <a
                v-if="linkedSession?.candidates.length"
                href="#linked-session-games"
                class="mt-3 inline-flex min-h-11 max-w-full items-center gap-2 rounded-xl border border-violet-200 bg-white px-3 py-2 text-sm font-bold text-brand-ink hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                Ver juegos y tutoriales del juego
                {{ linkedSession.session_position }}
                <span aria-hidden="true">↓</span>
            </a>
        </div>

        <div class="grid items-stretch gap-4 sm:grid-cols-2">
            <VoteSessionGameCard
                v-for="candidate in candidates"
                :key="candidate.id"
                :candidate="candidate"
                :winner="candidate.id === winnerCandidateId"
                :top-tie="!!resultFor(candidate.id)?.is_top_tie"
                :my-choice="choiceLabel(candidate.id)"
                :cover-broken="brokenCoverIds.includes(candidate.id)"
                @cover-error="emit('coverError', candidate.id)"
            />
        </div>
        <VoteLinkedSessionGames
            v-if="linkedSession && linkedSession.candidates.length"
            :session="linkedSession"
            :broken-cover-ids="brokenCoverIds"
            @cover-error="emit('coverError', $event)"
        />
    </section>
</template>
