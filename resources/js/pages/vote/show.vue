<script setup lang="ts">
import GameModeIcons from '@/components/GameModeIcons.vue';
import { playerMeepleColor, playerNameColor } from '@/lib/player-colors';
import {
    drawFinalists,
    getSecondPreferenceTieBreak,
    pendingTieBreakMessage,
} from '@/lib/poll-tiebreak';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import {
    BuildingComplexPlus,
    LibraryBig,
    Link as ChainIcon,
    UsersRound,
    HourglassCog,
    BrainCog,
    NotebookPen,
    Trophy,
    CalendarHeart,
    Medal,
    CircleStar,
    SquareStar,
    Clock,
    LoaderCircle,
    AlarmClock,
} from '@lucide/vue';

import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

import { Head, router, useForm } from '@inertiajs/vue3';

import AlertError from '@/components/AlertError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import VoteCelebration from '@/components/VoteCelebration.vue';
import VoteProgressDock from '@/components/VoteProgressDock.vue';
import AccountHomeLink from '@/components/AccountHomeLink.vue';
import { pushDescription } from '@/lib/push-copy';
import PushOptIn from '@/components/PushOptIn.vue';
import MeetupJourney from '@/components/MeetupJourney.vue';
import type { MeetupJourney as Journey } from '@/types/meetup-journey';
import { normalizeSearchText } from '@/lib/search-text';

/*
|--------------------------------------------------------------------------
| Tipos
|--------------------------------------------------------------------------
*/

interface Vote {
    candidate_id: number;
    position: number;
}

interface Participant {
    id: number;
    display_name: string;
    color: string | null;
    votes: Vote[];
}

interface Expansion {
    id: number;
    name: string;
}

interface Game {
    id: number;
    name: string;
    image_url: string | null;

    min_players: number;
    max_players: number;

    min_playtime: number | null;
    max_playtime: number | null;

    complexity: string | number | null;

    game_mode: string | null;
    game_modes: string[];

    short_description: string | null;

    bgg_url: string | null;
    youtube_url: string | null;

    ideal_player_counts: number[];
}

interface CandidateHistoryParticipant {
    participant_id: number;
    display_name: string;

    play_count: number;

    tracked: boolean;
}

interface CandidateHistory {
    total_plays: number;

    last_played_at: string | null;

    participants: CandidateHistoryParticipant[];
}

interface Candidate {
    id: number;
    note: string | null;

    expansion: Expansion | null;

    game: Game;

    history: CandidateHistory;
}

interface Result {
    candidate_id: number;

    game: {
        id: number;
        name: string;
        image_url: string | null;
    };

    first_votes: number;
    second_votes: number;
    third_votes: number;

    points: number;

    rank: number;

    is_winner: boolean;
    is_top_tie: boolean;
}

interface Poll {
    id: number;
    name: string;
    token: string;
    session_position: 1 | 2 | null;

    status: 'draft' | 'open' | 'closed';
    voting_deadline_label?: string | null;

    has_clear_winner: boolean;
    tie_break_outcome: {
        poll_id: number;
        status: 'draft' | 'open' | 'closed';
        has_counted_votes: boolean;
        draw_game_ids: number[];
        winner: {
            game_id: number;
            game_name: string;
            votes: number;
            method: 'votes' | 'draw';
        } | null;
    } | null;
    single_choice: boolean;
    ranking_slots: number | null;
    scoring_version: number;
    required_vote_count: number;

    participants: Participant[];
    candidates: Candidate[];
}

interface LinkedSession {
    name: string;
    status: 'open' | 'closed';
    is_tied: boolean;
    session_position: 1 | 2;
    candidates: Array<{
        id: number;
        is_winner: boolean;
        note: string | null;
        expansion_name: string | null;
        game: Pick<
            Game,
            | 'name'
            | 'image_url'
            | 'min_players'
            | 'max_players'
            | 'min_playtime'
            | 'max_playtime'
            | 'short_description'
            | 'youtube_url'
            | 'bgg_url'
        >;
    }>;
}

const props = defineProps<{
    poll: Poll;
    results: Result[];
    linkedSession: LinkedSession | null;
    currentParticipantId: number | null;
    voteToken: string | null;
    /** Recorrido de la quedada cuando se vota desde su enlace personal. */
    journey?: Journey | null;
    /** Dirección de voto propia del enlace de la quedada. */
    voteUrl?: string | null;
}>();

// La votación pública usa siempre fondo claro, aunque la aplicación esté en modo oscuro.
// Evitamos que las variantes dark: conviertan los nombres de colores en tonos pálidos.
const publicPlayerNameColor = (
    name: string,
    savedColor?: string | null,
): string =>
    playerNameColor(name, savedColor)
        .split(/\s+/)
        .filter((className) => !className.startsWith('dark:'))
        .join(' ');

const colorForParticipant = (id: number): string | null =>
    props.poll.participants.find((participant) => participant.id === id)
        ?.color ?? null;

const resultExpansion = (candidateId: number): Expansion | null => {
    return (
        props.poll.candidates.find((candidate) => candidate.id === candidateId)
            ?.expansion ?? null
    );
};

/*
|--------------------------------------------------------------------------
| Participante
|--------------------------------------------------------------------------
*/

const selectedParticipantId = ref(props.currentParticipantId);

const selectedParticipant = computed(() =>
    props.poll.participants.find(
        (participant) => participant.id === selectedParticipantId.value,
    ),
);

const voteSaved = ref(false);
const voteConnectionError = ref('');
const voteError = ref<HTMLElement | null>(null);
const pageVoteError = ref<HTMLElement | null>(null);
const voteConfirmation = ref<HTMLElement | null>(null);
const savedVotePanel = ref<HTMLElement | null>(null);
const voteEditor = ref<HTMLElement | null>(null);
const confirmationPanel = ref<HTMLElement | null>(null);

const candidateSearch = ref('');
const candidateSort = ref<'name' | 'name_desc'>('name');
const lastSelectedCandidateId = ref<number | null>(null);

const goToConfirmation = () => {
    const panel = confirmationPanel.value;
    if (!panel) return;

    panel.focus({ preventScroll: true });
    panel.scrollIntoView({
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ? 'auto'
            : 'smooth',
        block: 'center',
    });
};

const focusVoteRegion = async (
    focusTarget: () => HTMLElement | null,
    scrollTarget: () => HTMLElement | null,
) => {
    await nextTick();

    focusTarget()?.focus({ preventScroll: true });

    scrollTarget()?.scrollIntoView({
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ? 'auto'
            : 'smooth',
        block: 'start',
    });
};

const editVote = async () => {
    if (checkingResults.value) return;

    resultStatus.value = 'idle';
    candidateSearch.value = '';
    lastSelectedCandidateId.value = null;
    voteSaved.value = false;
    await focusVoteRegion(
        () => voteEditor.value,
        () => voteEditor.value,
    );
};

const candidateSearchInput = ref<HTMLInputElement | null>(null);

const clearCandidateSearch = (event: MouseEvent) => {
    candidateSearch.value = '';

    if (event.detail === 0) candidateSearchInput.value?.focus();
};

const visibleCandidates = computed(() => {
    const terms = normalizeSearchText(candidateSearch.value)
        .split(' ')
        .filter(Boolean);

    return props.poll.candidates
        .filter(({ game }) => {
            const name = normalizeSearchText(game.name);
            return terms.every((term) => name.includes(term));
        })
        .sort((a, b) => {
            const comparison = a.game.name.localeCompare(b.game.name, 'es', {
                sensitivity: 'base',
            });

            return (
                (candidateSort.value === 'name_desc'
                    ? -comparison
                    : comparison) || a.id - b.id
            );
        });
});

const brokenCoverIds = ref<number[]>([]);
const markCoverAsBroken = (candidateId: number) => {
    if (!brokenCoverIds.value.includes(candidateId)) {
        brokenCoverIds.value.push(candidateId);
    }
};

const voteOptionLabel = (candidateId: number | null): string | null => {
    const candidate = props.poll.candidates.find(
        (option) => option.id === candidateId,
    );
    if (!candidate) return null;

    return candidate.expansion
        ? `${candidate.game.name} + ${candidate.expansion.name}`
        : candidate.game.name;
};

const selectedFirstLabel = computed(() =>
    voteOptionLabel(form.first_candidate_id),
);
const selectedSecondLabel = computed(() =>
    voteOptionLabel(form.second_candidate_id),
);
const selectedThirdLabel = computed(() =>
    voteOptionLabel(form.third_candidate_id),
);

const hasPreviousVote = computed(() => {
    return (
        requiredVoteCount.value > 0 &&
        (selectedParticipant.value?.votes.length ?? 0) >=
            requiredVoteCount.value
    );
});

/*
|--------------------------------------------------------------------------
| Formulario
|--------------------------------------------------------------------------
*/

const storedVote = (): Record<number, number> =>
    Object.fromEntries(
        (selectedParticipant.value?.votes ?? []).map((vote) => [
            vote.position,
            vote.candidate_id,
        ]),
    );

const reloadVote = () => window.location.reload();

const form = useForm({
    original_vote: storedVote(),
    participant_id: null as number | null,

    first_candidate_id: null as number | null,

    second_candidate_id: null as number | null,

    third_candidate_id: null as number | null,
});

const requiredVoteCount = computed(() => props.poll.required_vote_count);
const needsSecondChoice = computed(() => requiredVoteCount.value >= 2);
const needsThirdChoice = computed(() => requiredVoteCount.value === 3);

const closedBeforeConfirmation = computed(
    () => props.poll.status === 'closed' && form.hasErrors,
);

const preferencePointsLabel = (position: 1 | 2 | 3): string => {
    const points =
        props.poll.ranking_slots !== null
            ? Math.max(0, props.poll.ranking_slots - position + 1)
            : props.poll.single_choice
              ? 1
              : position === 1
                ? 2
                : position === 2
                  ? 1
                  : 0;

    return `${points} ${points === 1 ? 'punto' : 'puntos'}`;
};

watch(requiredVoteCount, (count) => {
    if (count < 2) form.second_candidate_id = null;
    if (count < 3) form.third_candidate_id = null;
});

const selectedIds = computed(() => [
    form.first_candidate_id,
    ...(needsSecondChoice.value ? [form.second_candidate_id] : []),
    ...(needsThirdChoice.value ? [form.third_candidate_id] : []),
]);

const selectedVoteCount = computed(
    () => selectedIds.value.filter((id) => id !== null).length,
);

const canSubmit = computed(
    () =>
        form.participant_id !== null &&
        selectedIds.value.length === requiredVoteCount.value &&
        selectedIds.value.every((id) => id !== null) &&
        new Set(selectedIds.value).size === selectedIds.value.length,
);

const showSearchConfirmation = computed(
    () =>
        canSubmit.value &&
        candidateSearch.value.trim() !== '' &&
        !visibleCandidates.value.some(
            (candidate) => candidate.id === lastSelectedCandidateId.value,
        ),
);

const voteButtonLabel = computed(() => {
    if (form.processing) return 'Guardando...';
    if (canSubmit.value) {
        return needsSecondChoice.value ? 'Confirmar votos' : 'Confirmar voto';
    }
    if (form.first_candidate_id === null) {
        return needsSecondChoice.value
            ? 'Elige tu 1.ª opción'
            : 'Elige un juego';
    }
    if (needsSecondChoice.value && form.second_candidate_id === null) {
        return 'Elige tu 2.ª opción';
    }
    if (needsThirdChoice.value && form.third_candidate_id === null) {
        return 'Elige tu 3.ª opción';
    }
    return 'Revisa tus elecciones';
});

/*
|--------------------------------------------------------------------------
| Progreso flotante del voto
|--------------------------------------------------------------------------
| En listas largas el botón de confirmar queda al final. Mientras no se vea,
| un aviso fijo abajo recuerda cuántas opciones faltan y lleva a confirmar.
*/

const confirmationInView = ref(false);
let confirmationObserver: IntersectionObserver | null = null;

watch(confirmationPanel, (panel) => {
    confirmationObserver?.disconnect();
    confirmationObserver = null;
    confirmationInView.value = false;

    if (!panel || typeof IntersectionObserver === 'undefined') return;

    confirmationObserver = new IntersectionObserver(([entry]) => {
        confirmationInView.value = entry?.isIntersecting ?? false;
    });
    confirmationObserver.observe(panel);
});

onBeforeUnmount(() => confirmationObserver?.disconnect());

const showVoteDock = computed(
    () =>
        confirmationPanel.value !== null &&
        !confirmationInView.value &&
        selectedVoteCount.value > 0 &&
        !form.processing,
);

const voteDockHint = computed(() =>
    canSubmit.value ? '¡Listo!' : voteButtonLabel.value,
);

/*
|--------------------------------------------------------------------------
| Recuperar voto anterior
|--------------------------------------------------------------------------
*/

watch(
    selectedParticipantId,
    () => {
        voteSaved.value = false;

        form.original_vote = storedVote();
        form.participant_id = selectedParticipantId.value;

        form.first_candidate_id = null;

        form.second_candidate_id = null;

        form.third_candidate_id = null;

        const participant = selectedParticipant.value;

        if (!participant) {
            return;
        }

        for (const vote of participant.votes) {
            if (vote.position === 1) {
                form.first_candidate_id = vote.candidate_id;
            }

            if (vote.position === 2) {
                form.second_candidate_id = vote.candidate_id;
            }

            if (vote.position === 3) {
                form.third_candidate_id = vote.candidate_id;
            }
        }

        // Al recargar, la confirmación depende de los votos guardados,
        // no de un estado temporal del navegador.
        voteSaved.value = Array.from(
            { length: requiredVoteCount.value },
            (_, index) => index + 1,
        ).every((position) =>
            participant.votes.some((vote) => vote.position === position),
        );

        /*
         * Si solo existe un candidato,
         * lo seleccionamos directamente.
         */
        if (!form.first_candidate_id && props.poll.candidates.length === 1) {
            form.first_candidate_id = props.poll.candidates[0].id;
        }
    },
    { immediate: true },
);

/*
|--------------------------------------------------------------------------
| Primera opción
|--------------------------------------------------------------------------
*/

const preferenceFields = [
    'first_candidate_id',
    'second_candidate_id',
    'third_candidate_id',
] as const;

const selectPreference = (position: 1 | 2 | 3, candidateId: number) => {
    if (form.processing) return;

    const field = preferenceFields[position - 1];

    if (form[field] === candidateId) {
        // Desmarcar una preferencia no borra las demás.
        form[field] = null;
    } else {
        const previousField = preferenceFields.find(
            (otherField) => form[otherField] === candidateId,
        );
        if (previousField !== undefined) {
            form[previousField] = form[field];
        }

        form[field] = candidateId;
    }

    lastSelectedCandidateId.value = candidateId;
};

const selectFirst = (id: number) => selectPreference(1, id);
const selectSecond = (id: number) => selectPreference(2, id);
const selectThird = (id: number) => selectPreference(3, id);

/*
|--------------------------------------------------------------------------
| Enviar
|--------------------------------------------------------------------------
*/

const restoreSavedVote = () => {
    form.original_vote = storedVote();
    const savedVotes = selectedParticipant.value?.votes ?? [];

    form.first_candidate_id =
        savedVotes.find((vote) => vote.position === 1)?.candidate_id ?? null;
    form.second_candidate_id =
        savedVotes.find((vote) => vote.position === 2)?.candidate_id ?? null;
    form.third_candidate_id =
        savedVotes.find((vote) => vote.position === 3)?.candidate_id ?? null;
    form.clearErrors();
    voteConnectionError.value = '';
    voteSaved.value = true;
};

const cancelVoteEdit = async () => {
    restoreSavedVote();
    await focusVoteRegion(
        () => voteConfirmation.value,
        () => savedVotePanel.value,
    );
};

const checkingResults = ref(false);
const resultStatus = ref<'idle' | 'open' | 'error'>('idle');
const resultsHeading = ref<HTMLElement | null>(null);

const refreshVoteStatus = () => {
    if (props.poll.status === 'draft') {
        window.location.reload();
        return;
    }

    if (
        props.poll.status !== 'open' ||
        !voteSaved.value ||
        checkingResults.value
    ) {
        return;
    }

    checkingResults.value = true;
    resultStatus.value = 'idle';

    router.reload({
        only: ['poll', 'results', 'linkedSession', 'journey'],

        onSuccess: async () => {
            await nextTick();

            if (props.poll.status === 'closed') {
                resultsHeading.value?.focus({ preventScroll: true });
                resultsHeading.value?.scrollIntoView({
                    behavior: 'instant',
                    block: 'start',
                });
                return;
            }

            restoreSavedVote();
            resultStatus.value = 'open';
        },

        onError: () => {
            resultStatus.value = 'error';
        },

        onNetworkError: () => {
            resultStatus.value = 'error';
            return false;
        },

        onHttpException: () => {
            resultStatus.value = 'error';
            return false;
        },

        onCancel: () => {
            resultStatus.value = 'error';
        },

        onFinish: () => {
            checkingResults.value = false;
        },
    });
};

const submit = () => {
    if (!props.voteToken || form.processing || !canSubmit.value) {
        return;
    }

    voteConnectionError.value = '';

    form.transform((data) => ({
        ...data,
        single_choice: props.poll.single_choice,
        ranking_slots: requiredVoteCount.value,
    })).post(props.voteUrl ?? `/vote/${props.poll.token}/${props.voteToken}`, {
        preserveScroll: true,
        onError: async () => {
            await nextTick();
            const error = voteError.value ?? pageVoteError.value;
            error?.focus();
        },

        onNetworkError: () => {
            voteConnectionError.value =
                'No hemos podido confirmar el guardado. Comprueba tu conexión y vuelve a intentarlo.';
            void nextTick(() => voteError.value?.focus());
            return false;
        },

        onSuccess: async () => {
            await nextTick();
            form.original_vote = storedVote();
            voteSaved.value = true;
            await focusVoteRegion(
                () => voteConfirmation.value,
                () => savedVotePanel.value,
            );
        },
    });
};

/*
|--------------------------------------------------------------------------
| Tipo
|--------------------------------------------------------------------------
*/

const gameModesFor = (game: Game): string[] =>
    game.game_modes.length
        ? game.game_modes
        : game.game_mode
          ? [game.game_mode]
          : [game.max_players === 1 ? 'solo' : 'unclassified'];

const gameModeLabel = (game: Game): string => {
    const labels: Record<string, string> = {
        competitive: 'Competitivo',
        cooperative: 'Cooperativo',
        semi_cooperative: 'Semicooperativo',
        solo: 'Solitario',
        unclassified: 'Sin clasificar',
    };

    return gameModesFor(game)
        .map((mode) => labels[mode] ?? mode)
        .join(' · ');
};

/*
|--------------------------------------------------------------------------
| Fecha
|--------------------------------------------------------------------------
*/

const formatDate = (date: string | null): string => {
    if (!date) {
        return '';
    }

    return new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${date}T12:00:00`));
};
const formatPlayerRange = ({
    min_players: min,
    max_players: max,
}: Pick<Game, 'min_players' | 'max_players'>): string =>
    min === max ? String(min) : `${min}–${max}`;

const formatPlaytime = ({
    min_playtime: min,
    max_playtime: max,
}: Pick<Game, 'min_playtime' | 'max_playtime'>): string => {
    if (min && max && min !== max) return `${min}–${max} min`;
    return `${min || max} min`;
};

// Admitir únicamente enlaces web externos válidos.
const externalUrl = (url: string | null): string | undefined => {
    if (!url) return undefined;

    try {
        const parsed = new URL(url);

        return ['http:', 'https:'].includes(parsed.protocol)
            ? parsed.href
            : undefined;
    } catch {
        return undefined;
    }
};

const hasRecordedVotes = computed(() =>
    props.results.some((result) => result.points > 0),
);

const finalists = computed(() =>
    drawFinalists(props.results, props.poll.tie_break_outcome?.draw_game_ids),
);

const finalTieBreakWinner = computed(
    () => props.poll.tie_break_outcome?.winner ?? null,
);

const winningResult = computed(() =>
    props.results.find((result) => result.is_winner),
);
const featuredWinnerName = computed(
    () =>
        winningResult.value?.game.name ?? finalTieBreakWinner.value?.game_name,
);

const sessionWinnerCandidateId = computed(() => {
    if (props.poll.status !== 'closed') return null;
    if (winningResult.value) return winningResult.value.candidate_id;

    const winningGameId = finalTieBreakWinner.value?.game_id;
    const tieBreakCandidate = props.poll.candidates.find(
        (candidate) => candidate.game.id === winningGameId,
    );

    return tieBreakCandidate?.id ?? null;
});

// Los juegos siguen accesibles después de votar y al cerrar la sesión.
const sessionCandidates = computed(() => {
    const ranks = new Map(
        props.results.map((result) => [result.candidate_id, result.rank]),
    );

    return [...props.poll.candidates].sort((a, b) => {
        if (props.poll.status === 'closed') {
            const winner = sessionWinnerCandidateId.value;
            const winnerOrder =
                Number(b.id === winner) - Number(a.id === winner);
            if (winnerOrder !== 0) return winnerOrder;

            const aRank = ranks.get(a.id) ?? Number.MAX_SAFE_INTEGER;
            const bRank = ranks.get(b.id) ?? Number.MAX_SAFE_INTEGER;
            if (aRank !== bRank) return aRank - bRank;
        }

        return a.game.name.localeCompare(b.game.name, 'es', {
            sensitivity: 'base',
        });
    });
});

const sessionResult = (candidateId: number): Result | undefined =>
    props.results.find((result) => result.candidate_id === candidateId);

const secondPreferenceTieBreak = computed(() =>
    getSecondPreferenceTieBreak(props.results, props.poll.scoring_version),
);

const winningCandidate = computed(() =>
    props.poll.candidates.find(
        (candidate) => candidate.id === sessionWinnerCandidateId.value,
    ),
);
const winningGame = computed(() => winningCandidate.value?.game);

const resultUnit = (points: number): string =>
    props.poll.single_choice || props.poll.ranking_slots === 1
        ? points === 1
            ? 'voto'
            : 'votos'
        : points === 1
          ? 'punto'
          : 'puntos';

// Si no hay tutorial guardado, enlazamos a una búsqueda de YouTube,
// identificada claramente como búsqueda, nunca como vídeo verificado.
const tutorialUrl = (game: Pick<Game, 'name' | 'youtube_url'>): string =>
    externalUrl(game.youtube_url) ??
    `https://www.youtube.com/results?search_query=${encodeURIComponent(
        `tutorial juego de mesa ${game.name} español`,
    )}`;

const myChoiceLabel = (candidateId: number): string | null => {
    const position = selectedParticipant.value?.votes.find(
        (vote) => vote.candidate_id === candidateId,
    )?.position;

    if (position === 1) {
        return needsSecondChoice.value ? 'Tu primera opción' : '✓ Tu voto';
    }
    if (position === 2) return 'Tu segunda opción';
    if (position === 3) return 'Tu tercera opción';

    return null;
};
</script>

<template>
    <Head :title="poll.name" />

    <main class="clover-vote-premium min-h-screen text-zinc-900">
        <!-- ===================================================== -->
        <!-- CABECERA                                              -->
        <!-- ===================================================== -->

        <!-- CABECERA FOTOGRÁFICA CLOVER -->
        <div class="mx-auto max-w-5xl px-4 pt-4 sm:pt-6">
            <AccountHomeLink :url="journey?.account_home_url" />

            <header
                class="relative isolate overflow-hidden rounded-3xl bg-hero-deep text-white shadow-lg ring-1 shadow-hero-deep/15 ring-violet-950/10 sm:rounded-[28px]"
            >
                <!-- Fotografía de la estantería de votaciones. -->
                <img
                    src="/images/vote-shelf-comic.webp"
                    alt=""
                    aria-hidden="true"
                    width="2000"
                    height="924"
                    loading="eager"
                    decoding="async"
                    class="pointer-events-none absolute inset-0 h-full w-full object-cover object-[center_40%] brightness-[1.12] saturate-[1.34] sm:object-[center_41%]"
                />

                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 bg-gradient-to-t from-hero-deep/95 via-hero-mid/65 to-hero-deep/10 sm:from-hero-mid/75 sm:via-hero-mid/10 sm:to-transparent"
                ></div>
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute inset-0 hidden bg-gradient-to-r from-hero-deep/90 via-hero-mid/35 to-hero-deep/5 sm:block"
                ></div>

                <div
                    class="relative z-10 px-4 pt-4 pb-5 sm:flex sm:min-h-[230px] sm:flex-col sm:justify-between sm:gap-5 sm:px-7 sm:py-6 lg:min-h-[250px] lg:px-9 lg:py-7"
                >
                    <!-- Identidad Clover -->
                    <div
                        class="inline-flex w-fit max-w-full items-center gap-2.5 rounded-xl bg-hero-deep/85 pr-3 sm:bg-transparent sm:pr-0"
                    >
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-highlight ring-1 ring-white/25 sm:size-11"
                            aria-hidden="true"
                        >
                            <CalendarHeart
                                v-if="journey"
                                class="size-5 sm:size-6"
                                :stroke-width="2.2"
                            />
                            <Trophy
                                v-else
                                class="size-5 sm:size-6"
                                :stroke-width="2.2"
                            />
                        </span>

                        <div class="min-w-0 drop-shadow-sm">
                            <p
                                class="text-sm leading-tight font-black tracking-tight sm:text-base"
                            >
                                {{
                                    journey
                                        ? 'Quedadas · Clover'
                                        : 'Juegos de mesa'
                                }}
                            </p>
                            <p class="text-xs font-medium text-zinc-200">
                                {{ journey ? 'Invitación personal' : 'Clover' }}
                            </p>
                        </div>
                    </div>

                    <!-- Información de la votación -->
                    <div class="mt-9 min-w-0 sm:mt-0 sm:max-w-[66%]">
                        <div
                            v-if="poll.session_position !== null"
                            class="mb-2.5 flex flex-wrap items-center gap-x-2.5 gap-y-1.5"
                        >
                            <span
                                class="inline-flex rounded-full border border-white/40 bg-hero-mid/80 px-3 py-1 text-xs font-bold text-white"
                            >
                                Juego {{ poll.session_position }} de 2
                            </span>

                            <span
                                v-if="poll.status !== 'closed'"
                                class="text-xs font-medium text-zinc-100 sm:text-sm"
                            >
                                Cada juego se vota por separado
                            </span>
                        </div>

                        <p
                            v-if="journey?.guest_name"
                            class="mb-1 text-lg font-bold wrap-anywhere text-highlight-ink drop-shadow-[0_2px_8px_rgba(0,0,0,0.6)]"
                        >
                            ¡Hola, {{ journey.guest_name }}!
                        </p>

                        <h1
                            class="border-l-[3px] border-highlight pl-3 text-[clamp(1.65rem,4.8vw,2.75rem)] leading-[1.06] font-black tracking-tight text-balance wrap-anywhere text-white drop-shadow-[0_2px_10px_rgba(0,0,0,0.7)] sm:pl-4"
                        >
                            {{ poll.name.replace(/ (\d+)$/, '\u00a0$1') }}
                        </h1>

                        <p
                            class="mt-2 pl-[15px] text-sm/5 font-medium text-zinc-100 sm:pl-[19px] sm:text-base/6"
                        >
                            <template
                                v-if="poll.status === 'open' && voteSaved"
                            >
                                {{
                                    needsSecondChoice
                                        ? 'Tus preferencias ya están guardadas.'
                                        : 'Tu voto ya está guardado.'
                                }}
                            </template>

                            <template v-else-if="poll.status === 'open'">
                                {{
                                    needsThirdChoice
                                        ? 'Elige tres juegos distintos: 3, 2 y 1 puntos.'
                                        : needsSecondChoice
                                          ? 'Elige tu primera y segunda opción.'
                                          : poll.candidates.length > 1
                                            ? 'Elige un juego y confirma tu voto.'
                                            : 'Confirma tu voto para este juego.'
                                }}
                            </template>

                            <template v-else-if="poll.status === 'draft'">
                                La votación aún no está abierta. Vuelve a este
                                enlace cuando empiece.
                            </template>

                            <template v-else>
                                La votación ha terminado.
                            </template>
                        </p>
                        <p
                            v-if="poll.voting_deadline_label"
                            class="mt-2 ml-[15px] inline-flex items-center gap-1.5 rounded-full bg-black/45 px-3 py-1 text-xs font-bold text-white sm:ml-[19px] sm:text-sm"
                        >
                            <AlarmClock class="size-4" aria-hidden="true" />
                            Se cierra {{ poll.voting_deadline_label }}
                        </p>
                    </div>
                </div>
            </header>

            <!-- El aviso de notificaciones va debajo de lo principal: de
                 «¡Voto guardado!» al votar y del ganador en el resultado. -->
            <MeetupJourney
                v-if="journey"
                :journey="journey"
                :hide-push="poll.status !== 'draft'"
                class="mt-3"
            />
        </div>

        <div class="mx-auto max-w-5xl px-4 pt-6 pb-24 sm:pt-8">
            <div
                v-if="form.hasErrors && (poll.status !== 'open' || voteSaved)"
                ref="pageVoteError"
                tabindex="-1"
                class="mb-6"
                :class="{ 'mx-auto max-w-3xl': closedBeforeConfirmation }"
            >
                <AlertError
                    :title="
                        closedBeforeConfirmation
                            ? 'La votación se ha cerrado'
                            : 'No hemos podido guardar tu voto'
                    "
                    :errors="
                        closedBeforeConfirmation
                            ? [
                                  hasPreviousVote
                                      ? 'Se mantiene el voto que ya habías confirmado.'
                                      : 'Tu voto no llegó a guardarse.',
                              ]
                            : Object.values(form.errors)
                    "
                />
            </div>

            <!-- ================================================= -->
            <!-- RESULTADOS                                        -->
            <!-- ================================================= -->

            <button
                v-if="poll.status === 'draft'"
                type="button"
                class="vote-premium-primary inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-4 py-2.5 text-sm font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:w-auto"
                @click="refreshVoteStatus"
            >
                Actualizar estado
            </button>

            <section v-if="poll.status === 'closed'" class="mx-auto max-w-3xl">
                <h2
                    ref="resultsHeading"
                    tabindex="-1"
                    class="scroll-mt-6 text-2xl font-bold sm:text-3xl"
                >
                    Resultado de la votación
                </h2>
                <VoteCelebration
                    v-if="featuredWinnerName"
                    :key="poll.id + ':' + currentParticipantId"
                    :poll-id="poll.id"
                    :participant-id="currentParticipantId"
                />

                <a
                    v-if="!featuredWinnerName"
                    href="#session-games"
                    class="mt-4 inline-flex min-h-11 items-center gap-2 rounded-xl border border-violet-200 bg-white px-4 py-2.5 text-sm font-bold text-brand-ink shadow-sm hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    <YoutubeLogoIcon
                        class="size-5 shrink-0"
                        aria-hidden="true"
                    />
                    Ver juegos y tutoriales
                </a>

                <div v-if="hasRecordedVotes" class="mt-2 text-sm text-zinc-600">
                    <ul
                        v-if="needsSecondChoice"
                        aria-label="Puntuación por preferencia"
                        class="flex flex-wrap gap-2"
                    >
                        <li class="rounded-lg bg-zinc-100 px-2.5 py-1">
                            1.ª opción ·
                            <span class="font-semibold whitespace-nowrap">{{
                                preferencePointsLabel(1)
                            }}</span>
                        </li>
                        <li class="rounded-lg bg-zinc-100 px-2.5 py-1">
                            2.ª opción ·
                            <span class="font-semibold whitespace-nowrap">{{
                                preferencePointsLabel(2)
                            }}</span>
                        </li>
                        <li
                            v-if="needsThirdChoice"
                            class="rounded-lg bg-zinc-100 px-2.5 py-1"
                        >
                            3.ª opción ·
                            <span class="font-semibold whitespace-nowrap">{{
                                preferencePointsLabel(3)
                            }}</span>
                        </li>
                    </ul>
                    <p v-else>
                        <template
                            v-if="
                                poll.single_choice || poll.ranking_slots === 1
                            "
                            >Un voto por persona.</template
                        >
                        <template v-else>
                            Cada voto vale
                            <span class="font-semibold whitespace-nowrap">{{
                                preferencePointsLabel(1)
                            }}</span
                            >.
                        </template>
                    </p>
                </div>

                <div
                    v-if="hasRecordedVotes || featuredWinnerName"
                    class="mt-5 mb-5"
                >
                    <div
                        v-if="featuredWinnerName"
                        class="overflow-hidden rounded-2xl border border-lime-200 bg-[#F7FAED] p-4 text-zinc-900 shadow-sm sm:p-5"
                    >
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full bg-highlight px-3 py-1.5 text-xs font-black text-zinc-950"
                        >
                            <Trophy
                                class="size-4 shrink-0 text-brand-ink"
                                :stroke-width="2.2"
                                aria-hidden="true"
                            />
                            {{
                                winningResult
                                    ? 'Juego ganador'
                                    : 'Ganador definitivo'
                            }}
                        </span>

                        <div
                            class="mt-4 flex min-w-0 items-start gap-4 sm:gap-5"
                        >
                            <img
                                v-if="
                                    winningCandidate &&
                                    winningGame?.image_url &&
                                    !brokenCoverIds.includes(
                                        winningCandidate.id,
                                    )
                                "
                                :src="winningGame.image_url"
                                :alt="`Portada de ${winningGame.name}`"
                                loading="lazy"
                                class="h-28 w-20 shrink-0 rounded-lg border border-zinc-200/70 object-contain shadow-sm sm:h-36 sm:w-28"
                                @error="
                                    winningCandidate &&
                                    markCoverAsBroken(winningCandidate.id)
                                "
                            />
                            <div
                                v-else
                                class="flex h-28 w-20 shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-100 sm:h-36 sm:w-28"
                                role="img"
                                :aria-label="`Sin portada de ${featuredWinnerName}`"
                            >
                                <PlayingCardsFanIcon
                                    class="size-8 text-violet-700"
                                    aria-hidden="true"
                                />
                            </div>

                            <div class="min-w-0 flex-1">
                                <h3
                                    class="text-xl leading-snug font-black break-words sm:text-2xl"
                                >
                                    {{ featuredWinnerName }}
                                </h3>
                                <p
                                    v-if="winningCandidate?.expansion"
                                    class="mt-1 text-sm font-semibold wrap-anywhere text-brand-ink"
                                >
                                    Con expansión ·
                                    {{ winningCandidate.expansion.name }}
                                </p>
                                <p
                                    v-if="winningResult"
                                    class="mt-2 text-sm font-bold text-zinc-700"
                                >
                                    {{ winningResult.points }}
                                    {{ resultUnit(winningResult.points) }}
                                </p>
                                <p
                                    v-else-if="finalTieBreakWinner"
                                    class="mt-2 text-sm font-bold text-zinc-700"
                                >
                                    <template
                                        v-if="
                                            finalTieBreakWinner.method ===
                                            'draw'
                                        "
                                    >
                                        Sorteo tras empatar a
                                        {{ finalTieBreakWinner.votes }}
                                        {{
                                            finalTieBreakWinner.votes === 1
                                                ? 'voto'
                                                : 'votos'
                                        }}
                                        en la ronda de desempate.
                                    </template>
                                    <template v-else>
                                        Ganó la ronda de desempate con
                                        {{ finalTieBreakWinner.votes }}
                                        {{
                                            finalTieBreakWinner.votes === 1
                                                ? 'voto'
                                                : 'votos'
                                        }}.
                                    </template>
                                </p>
                                <p
                                    v-if="
                                        winningResult &&
                                        secondPreferenceTieBreak
                                    "
                                    class="mt-2 text-sm font-bold text-lime-900"
                                >
                                    Desempate resuelto por más segundas opciones
                                    ({{
                                        secondPreferenceTieBreak.winnerSecondVotes
                                    }}
                                    frente a
                                    {{
                                        secondPreferenceTieBreak.nextBestSecondVotes
                                    }}).
                                </p>

                                <div
                                    v-if="winningGame"
                                    class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-xs font-medium text-zinc-600 sm:text-sm"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5"
                                    >
                                        <UsersRound
                                            class="size-4 text-brand-ink"
                                            aria-hidden="true"
                                        />
                                        {{ formatPlayerRange(winningGame) }}
                                        {{
                                            winningGame.max_players === 1
                                                ? 'jugador'
                                                : 'jugadores'
                                        }}
                                    </span>
                                    <span
                                        v-if="
                                            winningGame.min_playtime ||
                                            winningGame.max_playtime
                                        "
                                        class="inline-flex items-center gap-1.5"
                                    >
                                        <HourglassCog
                                            class="size-4 text-blue-700"
                                            aria-hidden="true"
                                        />
                                        {{ formatPlaytime(winningGame) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <p
                            v-if="winningGame?.short_description"
                            class="mt-4 line-clamp-3 text-sm leading-relaxed text-zinc-700 sm:text-base"
                        >
                            {{ winningGame.short_description }}
                        </p>

                        <div
                            class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center"
                        >
                            <a
                                v-if="winningGame"
                                :href="tutorialUrl(winningGame)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="vote-premium-primary inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-brand px-4 py-3 text-center text-sm font-bold text-white shadow-sm transition-colors hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                            >
                                <YoutubeLogoIcon
                                    class="size-5 shrink-0"
                                    aria-hidden="true"
                                />
                                {{
                                    externalUrl(winningGame.youtube_url)
                                        ? 'Ver tutorial del ganador'
                                        : 'Buscar tutorial del ganador'
                                }}
                            </a>

                            <a
                                href="#session-games"
                                class="inline-flex min-h-11 items-center justify-center rounded-xl px-3 py-2 text-center text-sm font-bold text-brand-ink underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                            >
                                Ver todos los juegos
                                <span class="ml-2" aria-hidden="true">↓</span>
                            </a>
                        </div>
                    </div>

                    <div
                        v-else
                        class="rounded-2xl bg-orange-100 p-5 text-orange-900"
                    >
                        <p class="font-black">
                            <CircleStar
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em]"
                                :stroke-width="2.2"
                                aria-hidden="true"
                            />
                            Empate en primera posición
                        </p>

                        <p v-if="finalists" class="mt-2 font-bold break-words">
                            Finalistas del sorteo · {{ finalists }}
                        </p>

                        <p v-else class="mt-2 text-sm font-bold break-words">
                            {{
                                results
                                    .filter((result) => result.is_top_tie)
                                    .map((result) => result.game.name)
                                    .join(' · ')
                            }}
                        </p>

                        <p v-if="!finalists" class="mt-1 text-sm">
                            {{
                                poll.single_choice || poll.ranking_slots === 1
                                    ? 'Hay varios juegos con el mismo número de votos.'
                                    : 'Hay varios juegos con los mismos puntos y el mismo número de primeras y segundas opciones.'
                            }}
                        </p>

                        <p
                            v-if="poll.tie_break_outcome"
                            class="mt-3 text-sm font-semibold"
                        >
                            {{ pendingTieBreakMessage(poll.tie_break_outcome) }}
                        </p>
                    </div>
                </div>

                <PushOptIn
                    v-if="journey?.push"
                    :public-key="journey.push.public_key"
                    :url="journey.push.url"
                    :description="pushDescription('result')"
                />

                <details
                    v-if="hasRecordedVotes"
                    :open="results.length <= 4"
                    class="group/classification mt-7"
                >
                    <summary
                        class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-white px-4 py-3 font-bold text-brand-ink shadow-sm hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand [&::-webkit-details-marker]:hidden"
                    >
                        <span class="inline-flex min-w-0 items-center gap-2">
                            <Medal
                                class="size-5 shrink-0"
                                :stroke-width="2"
                                aria-hidden="true"
                            />
                            <span v-if="finalTieBreakWinner && !winningResult"
                                >Clasificación original</span
                            >
                            <span v-else
                                >Clasificación<span class="hidden sm:inline">
                                    completa</span
                                ></span
                            >
                            <span
                                class="shrink-0 rounded-md bg-violet-50 px-1.5 text-xs"
                            >
                                {{ results.length
                                }}<span class="sr-only">
                                    {{
                                        results.length === 1
                                            ? 'juego'
                                            : 'juegos'
                                    }}</span
                                >
                            </span>
                        </span>
                        <span
                            aria-hidden="true"
                            class="shrink-0 text-xl transition-transform group-open/classification:rotate-180"
                            >⌄</span
                        >
                    </summary>
                    <div class="mt-4 space-y-4">
                        <article
                            v-for="result in results"
                            :key="result.candidate_id"
                            class="group flex min-w-0 items-center gap-2 rounded-2xl border border-zinc-200 bg-white p-3 shadow-sm transition-[border-color,box-shadow,transform] duration-200 hover:border-violet-400 hover:shadow-[0_12px_30px_rgba(82,0,255,0.10)] motion-safe:hover:-translate-y-0.5 sm:gap-4 sm:p-5"
                        >
                            <!-- POSICIÓN -->

                            <div
                                class="flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-black sm:size-14 sm:text-xl"
                                :class="{
                                    'bg-highlight text-black': result.is_winner,

                                    'bg-orange-100 text-orange-800':
                                        result.is_top_tie,

                                    'bg-zinc-100 text-zinc-700':
                                        !result.is_winner && !result.is_top_tie,
                                }"
                            >
                                <span v-if="result.is_winner">
                                    <span class="sr-only"
                                        >Primera posición, ganador</span
                                    >
                                    <Medal
                                        class="inline-block size-4 text-brand-ink"
                                        :stroke-width="2"
                                        aria-hidden="true"
                                    />
                                </span>

                                <span v-else-if="result.is_top_tie">
                                    <span class="sr-only"
                                        >Empate en primera posición</span
                                    >
                                    <CircleStar
                                        class="inline-block size-4 text-brand-ink"
                                        :stroke-width="2"
                                        aria-hidden="true"
                                    />
                                </span>

                                <span v-else>
                                    <span class="sr-only">Posición </span>
                                    {{ result.rank }}
                                </span>
                            </div>

                            <!-- PORTADA -->

                            <img
                                v-if="
                                    result.game.image_url &&
                                    !brokenCoverIds.includes(
                                        result.candidate_id,
                                    )
                                "
                                :src="result.game.image_url"
                                :alt="`Portada de ${result.game.name}`"
                                loading="lazy"
                                class="h-14 w-10 shrink-0 rounded-lg bg-zinc-100 object-contain transition-transform duration-300 motion-safe:group-hover:scale-[1.04] sm:h-20 sm:w-16"
                                @error="markCoverAsBroken(result.candidate_id)"
                            />
                            <div
                                v-else
                                class="flex h-14 w-10 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-lg sm:h-20 sm:w-16"
                                role="img"
                                :aria-label="`Sin portada de ${result.game.name}`"
                            >
                                <PlayingCardsFanIcon
                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-700"
                                    aria-hidden="true"
                                />
                            </div>

                            <!-- INFO -->

                            <div class="min-w-0 flex-1">
                                <h3
                                    class="text-base leading-snug font-bold wrap-anywhere sm:text-lg"
                                >
                                    {{ result.game.name }}
                                </h3>

                                <p
                                    v-if="resultExpansion(result.candidate_id)"
                                    class="mt-1 text-sm font-bold text-brand-ink"
                                >
                                    <BuildingComplexPlus
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong"
                                        :stroke-width="2"
                                        aria-hidden="true"
                                    />
                                    {{
                                        resultExpansion(result.candidate_id)
                                            ?.name
                                    }}
                                </p>

                                <p
                                    v-if="needsSecondChoice"
                                    class="mt-1 flex flex-wrap gap-x-2 gap-y-1 text-xs text-zinc-600 sm:text-sm"
                                >
                                    <span class="whitespace-nowrap"
                                        >{{ result.first_votes }}
                                        {{
                                            result.first_votes === 1
                                                ? 'primera'
                                                : 'primeras'
                                        }}</span
                                    >
                                    <span class="whitespace-nowrap"
                                        >{{ result.second_votes }}
                                        {{
                                            result.second_votes === 1
                                                ? 'segunda'
                                                : 'segundas'
                                        }}</span
                                    >
                                    <span
                                        v-if="needsThirdChoice"
                                        class="whitespace-nowrap"
                                        >{{ result.third_votes }}
                                        {{
                                            result.third_votes === 1
                                                ? 'tercera'
                                                : 'terceras'
                                        }}</span
                                    >
                                </p>
                            </div>

                            <!-- PUNTOS -->

                            <div class="shrink-0 text-right">
                                <p
                                    class="text-xl font-black text-brand-ink sm:text-3xl"
                                >
                                    {{ result.points }}
                                </p>

                                <p class="text-xs text-zinc-500">
                                    {{ resultUnit(result.points) }}
                                </p>
                            </div>
                        </article>
                    </div>
                </details>

                <div
                    v-else
                    class="mt-7 rounded-2xl border border-dashed p-6 text-center text-zinc-500"
                >
                    No hay votos registrados.
                </div>
            </section>

            <section
                v-if="
                    poll.status === 'open' && voteSaved && selectedParticipant
                "
                ref="savedVotePanel"
                class="mx-auto max-w-3xl scroll-mt-6 rounded-3xl border border-lime-200 bg-white p-5 text-center shadow-sm sm:p-6"
            >
                <div
                    class="mx-auto flex h-14 w-14 items-center justify-center rounded-full border border-lime-200 bg-lime-100"
                >
                    <span
                        class="text-3xl font-bold text-brand-ink"
                        aria-hidden="true"
                    >
                        ✓
                    </span>
                </div>

                <h2
                    ref="voteConfirmation"
                    tabindex="-1"
                    class="mt-5 text-2xl font-black"
                >
                    ¡Voto guardado!
                </h2>

                <p class="mt-2 wrap-anywhere text-zinc-500">
                    Gracias,
                    <strong> {{ selectedParticipant.display_name }} </strong>.
                </p>

                <p class="mt-3 text-sm text-zinc-600">
                    {{
                        needsSecondChoice
                            ? 'Tus preferencias están guardadas. Puedes modificarlas mientras la votación siga abierta.'
                            : 'Tu voto está guardado. Puedes modificarlo mientras la votación siga abierta.'
                    }}
                </p>

                <div v-if="journey?.push" class="text-left">
                    <PushOptIn
                        :public-key="journey.push.public_key"
                        :url="journey.push.url"
                        :description="pushDescription('voting')"
                    />
                </div>

                <!-- En una quedada su enlace ya es el de la invitación. -->
                <p
                    v-if="!journey"
                    class="mt-4 rounded-xl bg-violet-50 px-3 py-2.5 text-sm text-violet-900"
                >
                    Guarda esta página en favoritos para consultar los juegos y
                    sus tutoriales cuando se cierre la votación. Este enlace es
                    personal: no lo compartas.
                </p>

                <div
                    class="mt-6 grid gap-3 text-left"
                    :class="
                        needsThirdChoice
                            ? 'sm:grid-cols-3'
                            : needsSecondChoice
                              ? 'sm:grid-cols-2'
                              : ''
                    "
                >
                    <div class="rounded-2xl bg-lime-50 p-4">
                        <p class="text-xs font-black text-zinc-500 uppercase">
                            {{
                                needsSecondChoice ? 'Primera opción' : 'Mi voto'
                            }}
                            · {{ preferencePointsLabel(1) }}
                        </p>

                        <p class="mt-1 min-w-0 font-black wrap-anywhere">
                            {{ selectedFirstLabel }}
                        </p>
                    </div>

                    <div
                        v-if="needsSecondChoice"
                        class="rounded-2xl bg-orange-50 p-4"
                    >
                        <p class="text-xs font-black text-zinc-500 uppercase">
                            Segunda opción · {{ preferencePointsLabel(2) }}
                        </p>

                        <p class="mt-1 min-w-0 font-black wrap-anywhere">
                            {{ selectedSecondLabel }}
                        </p>
                    </div>

                    <div
                        v-if="needsThirdChoice"
                        class="rounded-2xl bg-sky-50 p-4"
                    >
                        <p class="text-xs font-black text-zinc-500 uppercase">
                            Tercera opción · {{ preferencePointsLabel(3) }}
                        </p>
                        <p class="mt-1 min-w-0 font-black wrap-anywhere">
                            {{ selectedThirdLabel }}
                        </p>
                    </div>
                </div>

                <div class="mt-6 grid gap-3">
                    <!-- En una quedada, la página cambia sola de fase y llega
                         la notificación: no hace falta comprobarlo a mano. -->
                    <button
                        v-if="!journey"
                        type="button"
                        class="vote-premium-primary flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 py-3 text-center font-bold text-white hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-wait disabled:opacity-70"
                        :disabled="checkingResults"
                        :aria-busy="checkingResults"
                        @click="refreshVoteStatus"
                    >
                        <LoaderCircle
                            v-if="checkingResults"
                            class="size-5 shrink-0 motion-safe:animate-spin"
                            aria-hidden="true"
                        />
                        <Trophy
                            v-else
                            class="size-5 shrink-0"
                            aria-hidden="true"
                        />
                        {{
                            checkingResults
                                ? 'Consultando resultados…'
                                : 'Consultar resultados'
                        }}
                    </button>

                    <div role="status" aria-live="polite" aria-atomic="true">
                        <div
                            v-if="resultStatus === 'open'"
                            class="flex items-start gap-3 rounded-xl border border-orange-200 bg-orange-50 p-4 text-left text-orange-900"
                        >
                            <Clock
                                class="mt-0.5 size-5 shrink-0"
                                aria-hidden="true"
                            />
                            <div>
                                <p class="text-sm font-bold">
                                    La votación sigue abierta
                                </p>
                                <p class="mt-1 text-sm leading-relaxed">
                                    Tus votos están guardados. Podrás consultar
                                    los resultados cuando se cierre la votación.
                                </p>
                            </div>
                        </div>

                        <div
                            v-else-if="resultStatus === 'error'"
                            class="rounded-xl border border-red-200 bg-red-50 p-4 text-left text-sm text-red-800"
                        >
                            <p class="font-bold">
                                No hemos podido consultar los resultados
                            </p>
                            <p class="mt-1 leading-relaxed">
                                Comprueba tu conexión y vuelve a intentarlo. Tus
                                votos no se han modificado.
                            </p>
                        </div>
                    </div>

                    <a
                        href="#session-games"
                        class="vote-premium-outline flex min-h-12 items-center justify-center gap-2 rounded-xl border border-violet-200 bg-white px-4 py-3 text-center font-bold text-brand-ink hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        <YoutubeLogoIcon
                            class="size-5 shrink-0"
                            aria-hidden="true"
                        />
                        Ver juegos y tutoriales
                    </a>

                    <button
                        type="button"
                        class="vote-premium-outline rounded-xl border border-zinc-300 px-4 py-3 font-bold transition-[border-color,color,box-shadow] duration-200 hover:border-violet-500 hover:text-brand-ink focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:outline-none"
                        :disabled="checkingResults"
                        @click="editVote"
                    >
                        {{
                            needsSecondChoice
                                ? 'Modificar mis votos'
                                : 'Modificar mi voto'
                        }}
                    </button>
                </div>
            </section>

            <!-- ================================================= -->
            <!-- CONSULTAR JUEGOS DESPUÉS DE VOTAR O CERRAR        -->
            <!-- ================================================= -->

            <section
                v-if="poll.status === 'closed' || voteSaved"
                id="session-games"
                tabindex="-1"
                aria-labelledby="session-games-title"
                class="mt-8 scroll-mt-6"
            >
                <div class="mb-5">
                    <h2
                        id="session-games-title"
                        class="text-xl font-black sm:text-2xl"
                    >
                        Juegos y tutoriales de esta votación
                    </h2>

                    <p class="mt-2 text-sm text-zinc-600">
                        {{
                            poll.status === 'closed'
                                ? sessionWinnerCandidateId !== null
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
                    <article
                        v-for="candidate in sessionCandidates"
                        :key="candidate.id"
                        class="flex min-w-0 flex-col rounded-2xl border-2 bg-white p-4 shadow-sm"
                        :class="
                            candidate.id === sessionWinnerCandidateId
                                ? 'border-[#9BCB00] ring-1 ring-highlight'
                                : 'border-zinc-200'
                        "
                    >
                        <div class="flex min-w-0 items-start gap-3">
                            <div
                                class="flex h-28 w-20 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 p-1"
                            >
                                <img
                                    v-if="
                                        candidate.game.image_url &&
                                        !brokenCoverIds.includes(candidate.id)
                                    "
                                    :src="candidate.game.image_url"
                                    :alt="`Portada de ${candidate.game.name}`"
                                    loading="lazy"
                                    class="h-full w-full object-contain"
                                    @error="markCoverAsBroken(candidate.id)"
                                />
                                <PlayingCardsFanIcon
                                    v-else
                                    class="size-7 text-violet-700"
                                    aria-label="Juego sin portada"
                                />
                            </div>

                            <div class="min-w-0 flex-1">
                                <p
                                    v-if="
                                        candidate.id ===
                                        sessionWinnerCandidateId
                                    "
                                    class="mb-2 inline-flex max-w-full items-center gap-1.5 rounded-full bg-highlight px-2.5 py-1 text-xs font-black text-zinc-950"
                                >
                                    <Trophy
                                        class="size-4 shrink-0 text-brand-ink"
                                        :stroke-width="2.2"
                                        aria-hidden="true"
                                    />
                                    Juego ganador
                                </p>
                                <p
                                    v-else-if="
                                        sessionResult(candidate.id)?.is_top_tie
                                    "
                                    class="mb-1 text-xs font-bold text-orange-800"
                                >
                                    <CircleStar
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em]"
                                        :stroke-width="2.2"
                                        aria-hidden="true"
                                    />
                                    Empate en primera posición
                                </p>

                                <p
                                    v-if="myChoiceLabel(candidate.id)"
                                    class="mb-1 text-xs font-bold text-brand-ink"
                                >
                                    <SquareStar
                                        class="mr-1 inline-block size-4 align-[-0.15em]"
                                        :stroke-width="2"
                                        aria-hidden="true"
                                    />
                                    {{ myChoiceLabel(candidate.id) }}
                                </p>

                                <h3
                                    class="leading-snug font-black break-words text-zinc-900"
                                >
                                    {{ candidate.game.name }}
                                </h3>

                                <div
                                    class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-zinc-600"
                                >
                                    <span
                                        class="inline-flex items-center gap-1"
                                    >
                                        <UsersRound
                                            class="size-3.5 text-brand-ink"
                                            aria-hidden="true"
                                        />
                                        {{ formatPlayerRange(candidate.game) }}
                                    </span>
                                    <span
                                        v-if="
                                            candidate.game.min_playtime ||
                                            candidate.game.max_playtime
                                        "
                                        class="inline-flex items-center gap-1"
                                    >
                                        <HourglassCog
                                            class="size-3.5 text-blue-700"
                                            aria-hidden="true"
                                        />
                                        {{ formatPlaytime(candidate.game) }}
                                    </span>
                                </div>

                                <p
                                    v-if="candidate.expansion"
                                    class="mt-1 text-xs font-semibold text-brand-ink"
                                >
                                    Con expansión:
                                    {{ candidate.expansion.name }}
                                </p>

                                <p
                                    v-if="candidate.note"
                                    class="mt-2 text-xs break-words whitespace-pre-line text-zinc-600"
                                >
                                    {{ candidate.note }}
                                </p>
                            </div>
                        </div>

                        <p
                            v-if="candidate.game.short_description"
                            class="mt-3 line-clamp-3 text-sm leading-relaxed text-zinc-600"
                        >
                            {{ candidate.game.short_description }}
                        </p>

                        <div
                            class="mt-auto flex flex-wrap items-stretch gap-2 pt-4"
                        >
                            <a
                                :href="tutorialUrl(candidate.game)"
                                :aria-label="`${externalUrl(candidate.game.youtube_url) ? 'Ver tutorial' : 'Buscar tutorial'} de ${candidate.game.name}`"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="vote-premium-primary inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-brand px-3 py-2.5 text-center text-sm font-bold text-white hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                            >
                                <YoutubeLogoIcon
                                    class="size-5 shrink-0"
                                    aria-hidden="true"
                                />
                                {{
                                    externalUrl(candidate.game.youtube_url)
                                        ? 'Ver tutorial'
                                        : 'Buscar tutorial'
                                }}
                            </a>

                            <a
                                v-if="externalUrl(candidate.game.bgg_url)"
                                :href="externalUrl(candidate.game.bgg_url)"
                                :aria-label="`Ver BGG de ${candidate.game.name}`"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="vote-premium-outline inline-flex min-h-11 items-center justify-center gap-1 rounded-xl border border-zinc-300 px-3 text-sm font-bold text-brand-ink hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                            >
                                BGG
                                <ChainIcon
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                            </a>
                        </div>
                    </article>
                </div>
                <div
                    v-if="linkedSession && linkedSession.candidates.length"
                    class="mt-9 border-t border-zinc-200 pt-7"
                >
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <p
                            class="text-xs font-bold tracking-wide text-brand-ink uppercase"
                        >
                            Juego {{ linkedSession.session_position }} de 2
                        </p>
                        <span class="text-xs font-semibold text-zinc-600">
                            {{
                                linkedSession.status === 'open'
                                    ? 'Votación abierta'
                                    : 'Votación cerrada'
                            }}
                        </span>
                    </div>
                    <h3
                        id="linked-session-games"
                        tabindex="-1"
                        class="mt-1 scroll-mt-6 text-xl font-black wrap-anywhere"
                    >
                        {{ linkedSession.name }}
                    </h3>
                    <p class="mt-2 mb-4 text-sm text-zinc-600">
                        Juegos y tutoriales de la otra votación de esta sesión.
                        Puedes consultarlos sin modificar ningún voto.
                    </p>

                    <p
                        v-if="linkedSession.is_tied"
                        class="mb-4 rounded-xl bg-orange-100 px-3 py-2 text-sm font-semibold text-orange-900"
                    >
                        Empate en primera posición. Aún no hay ganador.
                    </p>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <article
                            v-for="candidate in linkedSession.candidates"
                            :key="candidate.id"
                            class="flex min-w-0 flex-col rounded-2xl border bg-white p-3 shadow-sm"
                            :class="
                                candidate.is_winner
                                    ? 'border-[#9BCB00] ring-1 ring-highlight'
                                    : 'border-zinc-200'
                            "
                        >
                            <div class="flex min-w-0 items-start gap-3">
                                <div
                                    class="flex h-24 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100"
                                >
                                    <img
                                        v-if="
                                            candidate.game.image_url &&
                                            !brokenCoverIds.includes(
                                                candidate.id,
                                            )
                                        "
                                        :src="candidate.game.image_url"
                                        :alt="`Portada de ${candidate.game.name}`"
                                        loading="lazy"
                                        class="h-full w-full object-contain"
                                        @error="markCoverAsBroken(candidate.id)"
                                    />
                                    <PlayingCardsFanIcon
                                        v-else
                                        class="size-6 text-violet-700"
                                        aria-label="Juego sin portada"
                                    />
                                </div>

                                <div class="min-w-0 flex-1">
                                    <p
                                        v-if="candidate.is_winner"
                                        class="mb-2 inline-flex max-w-full items-center gap-1.5 rounded-full bg-highlight px-2.5 py-1 text-xs font-black text-zinc-950"
                                    >
                                        <Trophy
                                            class="size-4 shrink-0 text-brand-ink"
                                            :stroke-width="2.2"
                                            aria-hidden="true"
                                        />
                                        Ganador
                                    </p>
                                    <h4
                                        class="leading-snug font-black break-words"
                                    >
                                        {{ candidate.game.name }}
                                    </h4>
                                    <div
                                        class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-zinc-600"
                                    >
                                        <span
                                            class="inline-flex items-center gap-1"
                                        >
                                            <UsersRound
                                                class="size-3.5 text-brand-ink"
                                                aria-hidden="true"
                                            />
                                            {{
                                                formatPlayerRange(
                                                    candidate.game,
                                                )
                                            }}
                                        </span>
                                        <span
                                            v-if="
                                                candidate.game.min_playtime ||
                                                candidate.game.max_playtime
                                            "
                                            class="inline-flex items-center gap-1"
                                        >
                                            <HourglassCog
                                                class="size-3.5 text-blue-700"
                                                aria-hidden="true"
                                            />
                                            {{ formatPlaytime(candidate.game) }}
                                        </span>
                                    </div>
                                    <p
                                        v-if="candidate.expansion_name"
                                        class="mt-1 text-xs font-semibold text-brand-ink"
                                    >
                                        Con expansión:
                                        {{ candidate.expansion_name }}
                                    </p>
                                    <p
                                        v-if="candidate.note"
                                        class="mt-2 text-xs break-words whitespace-pre-line text-zinc-600"
                                    >
                                        {{ candidate.note }}
                                    </p>
                                </div>
                            </div>

                            <p
                                v-if="candidate.game.short_description"
                                class="mt-3 line-clamp-3 text-sm text-zinc-600"
                            >
                                {{ candidate.game.short_description }}
                            </p>

                            <div
                                class="mt-auto flex flex-wrap items-stretch gap-2 pt-4"
                            >
                                <a
                                    :href="tutorialUrl(candidate.game)"
                                    :aria-label="`${externalUrl(candidate.game.youtube_url) ? 'Ver tutorial' : 'Buscar tutorial'} de ${candidate.game.name}`"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="vote-premium-primary inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-brand px-3 py-2.5 text-center text-sm font-bold text-white hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                >
                                    <YoutubeLogoIcon
                                        class="size-5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {{
                                        externalUrl(candidate.game.youtube_url)
                                            ? 'Ver tutorial'
                                            : 'Buscar tutorial'
                                    }}
                                </a>
                                <a
                                    v-if="externalUrl(candidate.game.bgg_url)"
                                    :href="externalUrl(candidate.game.bgg_url)"
                                    :aria-label="`Ver BGG de ${candidate.game.name}`"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="vote-premium-outline inline-flex min-h-11 items-center justify-center gap-1 rounded-xl border border-zinc-300 px-3 text-sm font-bold text-brand-ink hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                >
                                    BGG
                                    <ChainIcon
                                        class="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                </a>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <!-- ================================================= -->
            <!-- VOTACIÓN                                          -->
            <!-- ================================================= -->

            <template v-if="poll.status === 'open' && !voteSaved">
                <!-- PARTICIPANTE -->

                <!-- Los participantes son comunes a todos los candidatos.
                     Su historial individual sigue en el desplegable de cada juego. -->
                <section
                    ref="voteEditor"
                    tabindex="-1"
                    aria-label="Jugadores de esta votación"
                    class="vote-premium-panel mb-4 rounded-xl border bg-white p-3 shadow-sm sm:p-4"
                >
                    <p class="text-sm text-zinc-600">
                        Votas como
                        <strong
                            :class="
                                publicPlayerNameColor(
                                    selectedParticipant?.display_name ?? '',
                                    selectedParticipant?.color,
                                )
                            "
                            class="wrap-anywhere"
                            >{{ selectedParticipant?.display_name }}</strong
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
                        v-if="poll.participants.length"
                        class="mt-3 text-xs font-bold tracking-wide text-zinc-600 uppercase"
                    >
                        <UsersRound
                            class="mr-1 inline-block size-4 align-[-0.15em] text-brand-ink"
                            :stroke-width="2.2"
                            aria-hidden="true"
                        />
                        Jugadores de hoy ({{ poll.participants.length }})
                    </p>

                    <div
                        v-if="poll.participants.length"
                        class="mt-2 flex flex-wrap gap-1.5"
                    >
                        <span
                            v-for="participant in poll.participants"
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
                            <span
                                v-if="participant.id === currentParticipantId"
                            >
                                (tú)
                            </span>
                        </span>
                    </div>
                </section>

                <!-- JUEGOS -->

                <div
                    v-if="poll.candidates.length >= 8"
                    class="vote-premium-panel mb-4 rounded-xl border bg-white p-3 sm:p-4"
                >
                    <label for="vote-candidate-search" class="text-sm font-bold"
                        >Buscar juego</label
                    >
                    <input
                        id="vote-candidate-search"
                        ref="candidateSearchInput"
                        v-model="candidateSearch"
                        type="search"
                        class="mt-2 w-full rounded-xl border border-zinc-300 px-3 py-2.5 focus-visible:outline-2 focus-visible:outline-brand"
                        placeholder="Nombre del juego…"
                    />
                    <p role="status" class="mt-2 text-sm text-zinc-600">
                        {{
                            !visibleCandidates.length
                                ? 'No hay juegos que coincidan con la búsqueda'
                                : visibleCandidates.length === 1
                                  ? '1 juego encontrado'
                                  : `${visibleCandidates.length} juegos encontrados`
                        }}
                    </p>
                    <button
                        v-if="!visibleCandidates.length"
                        type="button"
                        class="mt-2 min-h-11 rounded-lg px-2 text-sm font-bold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-brand"
                        @click="clearCandidateSearch"
                    >
                        Mostrar todos los juegos
                    </button>
                    <button
                        v-if="showSearchConfirmation"
                        type="button"
                        aria-controls="vote-confirmation"
                        class="mt-2 inline-flex min-h-11 items-center gap-2 rounded-xl border border-violet-200 bg-violet-50 px-3 py-2 text-sm font-bold text-brand-ink hover:bg-violet-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                        @click="goToConfirmation"
                    >
                        Ver resumen y confirmar
                        <span aria-hidden="true">↓</span>
                    </button>
                </div>

                <div
                    v-if="poll.candidates.length > 1"
                    class="mb-4 flex items-center justify-end gap-2"
                >
                    <label
                        for="vote-candidate-sort"
                        class="text-sm font-semibold text-zinc-700"
                    >
                        Ordenar:
                    </label>
                    <select
                        id="vote-candidate-sort"
                        v-model="candidateSort"
                        class="min-h-11 rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm font-semibold text-zinc-900 focus-visible:outline-2 focus-visible:outline-brand"
                    >
                        <option value="name">Nombre (A–Z)</option>
                        <option value="name_desc">Nombre (Z–A)</option>
                    </select>
                </div>

                <div class="grid items-stretch gap-4 lg:grid-cols-2">
                    <article
                        v-for="candidate in visibleCandidates"
                        :key="candidate.id"
                        class="group flex min-w-0 flex-col overflow-hidden rounded-2xl border-2 bg-white shadow-sm transition-[border-color,box-shadow,transform] duration-200 hover:shadow-[0_12px_30px_rgba(82,0,255,0.12)] motion-safe:hover:-translate-y-0.5"
                        :class="{
                            'border-[#7aa600] ring-2 ring-highlight/70':
                                form.first_candidate_id === candidate.id,
                            'border-[#FF6B00] ring-2 ring-[#FF6B00]/30':
                                form.second_candidate_id === candidate.id,
                            'border-sky-500 ring-2 ring-sky-200':
                                form.third_candidate_id === candidate.id,
                            'border-zinc-200 hover:border-violet-400 hover:ring-2 hover:ring-violet-500/15':
                                form.first_candidate_id !== candidate.id &&
                                form.second_candidate_id !== candidate.id &&
                                form.third_candidate_id !== candidate.id,
                        }"
                    >
                        <!-- Una portada pequeña y completa, también en móvil. -->
                        <div
                            class="flex min-w-0 gap-3 p-3 sm:gap-4 sm:p-4 lg:min-h-[14.25rem]"
                        >
                            <div
                                class="flex h-32 w-24 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-zinc-100 p-1.5 shadow-inner sm:h-44 sm:w-32"
                            >
                                <img
                                    v-if="
                                        candidate.game.image_url &&
                                        !brokenCoverIds.includes(candidate.id)
                                    "
                                    :src="candidate.game.image_url"
                                    :alt="`Portada de ${candidate.game.name}`"
                                    loading="lazy"
                                    class="h-full w-full object-contain transition-transform duration-300 motion-safe:group-hover:scale-[1.04]"
                                    @error="markCoverAsBroken(candidate.id)"
                                />
                                <span
                                    v-else
                                    class="text-center text-xs text-zinc-600"
                                    ><PlayingCardsFanIcon
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-700"
                                        aria-hidden="true"
                                    />
                                    Sin portada</span
                                >
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="mb-2 min-h-7">
                                    <span
                                        v-if="
                                            form.first_candidate_id ===
                                            candidate.id
                                        "
                                        class="inline-block rounded-full bg-highlight px-2.5 py-1 text-xs font-black text-black"
                                    >
                                        {{
                                            needsSecondChoice
                                                ? 'Primera opción'
                                                : 'Mi voto'
                                        }}
                                    </span>
                                    <span
                                        v-else-if="
                                            form.second_candidate_id ===
                                            candidate.id
                                        "
                                        class="inline-block rounded-full bg-orange-100 px-2.5 py-1 text-xs font-black text-orange-900"
                                    >
                                        Segunda opción
                                    </span>
                                    <span
                                        v-else-if="
                                            form.third_candidate_id ===
                                            candidate.id
                                        "
                                        class="inline-block rounded-full bg-sky-100 px-2.5 py-1 text-xs font-black text-sky-900"
                                    >
                                        Tercera opción
                                    </span>
                                </div>

                                <h2
                                    class="text-lg leading-snug font-black break-words sm:text-xl lg:min-h-[3.5rem]"
                                >
                                    {{ candidate.game.name }}
                                </h2>

                                <div
                                    class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-zinc-600 sm:text-sm"
                                >
                                    <span
                                        ><UsersRound
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong"
                                            :stroke-width="2.2"
                                            role="img"
                                            aria-label="Jugadores"
                                        />
                                        {{
                                            formatPlayerRange(candidate.game)
                                        }}</span
                                    >
                                    <span
                                        v-if="
                                            candidate.game.min_playtime ||
                                            candidate.game.max_playtime
                                        "
                                    >
                                        <HourglassCog
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#1D4ED8]"
                                            :stroke-width="2.2"
                                            role="img"
                                            aria-label="Duración"
                                        />
                                        {{ formatPlaytime(candidate.game) }}
                                    </span>
                                    <span
                                        v-if="
                                            candidate.game.complexity !== null
                                        "
                                        class="inline-flex items-center gap-1 whitespace-nowrap"
                                        title="Complejidad sobre 5"
                                    >
                                        <BrainCog
                                            class="size-4 shrink-0 text-pink-600"
                                            :stroke-width="2"
                                            aria-hidden="true"
                                        />
                                        <span class="sr-only"
                                            >Complejidad:
                                        </span>
                                        <span
                                            >{{
                                                candidate.game.complexity
                                            }}/5</span
                                        >
                                    </span>
                                    <span
                                        ><GameModeIcons
                                            :modes="
                                                gameModesFor(candidate.game)
                                            "
                                            tone="deep"
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em]"
                                        />
                                        {{
                                            gameModeLabel(candidate.game)
                                        }}</span
                                    >
                                </div>

                                <div
                                    v-if="
                                        candidate.game.ideal_player_counts
                                            .length
                                    "
                                    class="mt-2 flex flex-wrap gap-1.5"
                                >
                                    <span
                                        v-for="number in candidate.game
                                            .ideal_player_counts"
                                        :key="number"
                                        class="rounded-full bg-lime-100 px-2 py-1 text-xs font-semibold text-lime-900"
                                    >
                                        Ideal a {{ number }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- La expansión prevista es información, no un candidato independiente. -->
                        <p
                            v-if="candidate.expansion"
                            class="mx-3 mb-3 rounded-lg bg-violet-50 px-3 py-2 text-sm text-violet-900 sm:mx-4"
                        >
                            <BuildingComplexPlus
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong"
                                :stroke-width="2"
                                aria-hidden="true"
                            />
                            Con expansión:
                            <strong>{{ candidate.expansion.name }}</strong>
                        </p>

                        <div
                            v-if="candidate.note"
                            class="mx-3 mb-3 rounded-xl border border-violet-100 bg-violet-50/60 p-3 text-sm sm:mx-4"
                        >
                            <p
                                class="mb-1 flex items-center gap-1.5 font-bold text-zinc-900"
                            >
                                <NotebookPen
                                    class="size-4 shrink-0 text-brand-ink"
                                    aria-hidden="true"
                                />
                                Para esta partida
                            </p>
                            <p
                                class="break-words whitespace-pre-line text-zinc-700"
                            >
                                {{ candidate.note }}
                            </p>
                        </div>

                        <!-- Los botones quedan antes de las secciones secundarias. -->
                        <div
                            class="grid gap-2 px-3 pb-3 sm:px-4"
                            :class="
                                needsThirdChoice
                                    ? 'grid-cols-3'
                                    : needsSecondChoice
                                      ? 'grid-cols-2'
                                      : 'grid-cols-1'
                            "
                        >
                            <button
                                type="button"
                                :disabled="form.processing"
                                :aria-pressed="
                                    form.first_candidate_id === candidate.id
                                "
                                class="min-h-14 rounded-xl border-2 px-2 py-3 text-center text-sm font-bold transition-[background-color,border-color,box-shadow,transform] duration-200 focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:outline-none enabled:hover:shadow-sm disabled:cursor-wait disabled:opacity-75 motion-safe:enabled:hover:-translate-y-0.5 motion-safe:enabled:active:scale-[0.98] sm:text-base"
                                :class="
                                    form.first_candidate_id === candidate.id
                                        ? 'border-[#9bcb00] bg-highlight text-black'
                                        : 'border-zinc-200 bg-white text-zinc-900 enabled:hover:border-[#9bcb00] enabled:hover:bg-lime-50'
                                "
                                @click="selectFirst(candidate.id)"
                            >
                                <span
                                    class="block text-xs leading-tight font-bold sm:text-sm"
                                >
                                    {{
                                        needsSecondChoice
                                            ? '1.ª opción'
                                            : 'Mi voto'
                                    }}
                                    <span class="sr-only"
                                        >para {{ candidate.game.name }}</span
                                    >
                                </span>
                                <span
                                    class="mt-1 block text-[11px] leading-tight font-semibold opacity-80 sm:text-xs"
                                >
                                    {{ preferencePointsLabel(1) }}
                                </span>
                            </button>
                            <button
                                v-if="needsSecondChoice"
                                type="button"
                                :disabled="form.processing"
                                :aria-pressed="
                                    form.second_candidate_id === candidate.id
                                "
                                class="min-h-14 rounded-xl border-2 px-2 py-3 text-center text-sm font-bold transition-[background-color,border-color,box-shadow,transform] duration-200 focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:outline-none enabled:hover:shadow-sm disabled:cursor-wait disabled:opacity-75 motion-safe:enabled:hover:-translate-y-0.5 motion-safe:enabled:active:scale-[0.98] sm:text-base"
                                :class="
                                    form.second_candidate_id === candidate.id
                                        ? 'border-[#FF6B00] bg-orange-100 text-orange-950'
                                        : 'border-zinc-200 bg-white text-zinc-900 enabled:hover:border-orange-400 enabled:hover:bg-orange-50'
                                "
                                @click="selectSecond(candidate.id)"
                            >
                                <span
                                    class="block text-xs leading-tight font-bold sm:text-sm"
                                >
                                    2.ª opción
                                    <span class="sr-only"
                                        >para {{ candidate.game.name }}</span
                                    >
                                </span>
                                <span
                                    class="mt-1 block text-[11px] leading-tight font-semibold opacity-80 sm:text-xs"
                                >
                                    {{ preferencePointsLabel(2) }}
                                </span>
                            </button>
                            <button
                                v-if="needsThirdChoice"
                                type="button"
                                :disabled="form.processing"
                                :aria-pressed="
                                    form.third_candidate_id === candidate.id
                                "
                                class="min-h-14 rounded-xl border-2 px-1 py-3 text-center text-xs font-bold transition hover:shadow-sm focus-visible:ring-2 focus-visible:ring-sky-500 focus-visible:ring-offset-2 focus-visible:outline-none disabled:opacity-75 sm:text-sm"
                                :class="
                                    form.third_candidate_id === candidate.id
                                        ? 'border-sky-500 bg-sky-100 text-sky-950'
                                        : 'border-zinc-200 bg-white text-zinc-900 hover:border-sky-400 hover:bg-sky-50'
                                "
                                @click="selectThird(candidate.id)"
                            >
                                <span
                                    class="block text-xs leading-tight font-bold sm:text-sm"
                                >
                                    3.ª opción
                                    <span class="sr-only"
                                        >para {{ candidate.game.name }}</span
                                    >
                                </span>
                                <span
                                    class="mt-1 block text-[11px] leading-tight font-semibold opacity-80 sm:text-xs"
                                >
                                    {{ preferencePointsLabel(3) }}
                                </span>
                            </button>
                        </div>

                        <div
                            v-if="
                                poll.candidates.length >= 4 &&
                                canSubmit &&
                                lastSelectedCandidateId === candidate.id
                            "
                            class="px-3 pb-3 sm:px-4"
                        >
                            <button
                                type="button"
                                aria-controls="vote-confirmation"
                                class="flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-violet-200 bg-violet-50 px-3 py-2.5 text-sm font-bold text-brand-ink transition hover:bg-violet-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                @click="goToConfirmation"
                            >
                                Ver resumen y confirmar
                                <span aria-hidden="true">↓</span>
                            </button>
                        </div>

                        <!-- La descripción, el historial y los enlaces siguen disponibles. -->
                        <details
                            class="group border-t border-zinc-200 bg-zinc-50/70"
                        >
                            <summary
                                class="flex cursor-pointer list-none items-center justify-between px-4 py-3 text-sm font-semibold text-brand-ink [&::-webkit-details-marker]:hidden"
                            >
                                Ver descripción e historial
                                <span class="sr-only"
                                    >de {{ candidate.game.name }}</span
                                >
                                <span
                                    aria-hidden="true"
                                    class="ml-2 transition-transform group-open:rotate-180"
                                    >⌄</span
                                >
                            </summary>
                            <div
                                class="space-y-3 border-t border-zinc-200 px-4 py-4 text-sm"
                            >
                                <p
                                    v-if="candidate.game.short_description"
                                    class="leading-relaxed whitespace-pre-line text-zinc-700"
                                >
                                    {{ candidate.game.short_description }}
                                </p>
                                <p v-else class="text-zinc-500">
                                    Este juego no tiene descripción breve.
                                </p>

                                <div class="rounded-xl bg-white p-3">
                                    <p class="font-bold">
                                        <LibraryBig
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-violet-600"
                                            :stroke-width="2"
                                            aria-hidden="true"
                                        />
                                        Historial registrado
                                    </p>
                                    <p class="mt-1 text-zinc-600">
                                        {{ candidate.history.total_plays }}
                                        {{
                                            candidate.history.total_plays === 1
                                                ? 'partida registrada'
                                                : 'partidas registradas'
                                        }}
                                        <template
                                            v-if="
                                                candidate.history.last_played_at
                                            "
                                        >
                                            · Última:
                                            {{
                                                formatDate(
                                                    candidate.history
                                                        .last_played_at,
                                                )
                                            }}
                                        </template>
                                    </p>
                                    <div
                                        class="mt-3 space-y-1.5 border-t border-zinc-100 pt-3"
                                    >
                                        <div
                                            v-for="participant in candidate
                                                .history.participants"
                                            :key="participant.participant_id"
                                            class="flex items-start justify-between gap-2"
                                        >
                                            <span
                                                :class="[
                                                    'flex min-w-0 items-center gap-1.5',
                                                    publicPlayerNameColor(
                                                        participant.display_name,
                                                        colorForParticipant(
                                                            participant.participant_id,
                                                        ),
                                                    ),
                                                ]"
                                            >
                                                <MeepleIcon
                                                    :class="[
                                                        'h-3.5 w-3.5 shrink-0',
                                                        playerMeepleColor(
                                                            participant.display_name,
                                                            colorForParticipant(
                                                                participant.participant_id,
                                                            ),
                                                        ),
                                                    ]"
                                                    aria-hidden="true"
                                                />
                                                <span
                                                    class="min-w-0 wrap-anywhere"
                                                    >{{
                                                        participant.display_name
                                                    }}</span
                                                >
                                            </span>
                                            <span
                                                class="shrink-0 text-zinc-500"
                                            >
                                                {{
                                                    !participant.tracked
                                                        ? 'Sin historial'
                                                        : participant.play_count ===
                                                            0
                                                          ? 'Nunca'
                                                          : `${participant.play_count} ${participant.play_count === 1 ? 'partida' : 'partidas'}`
                                                }}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div
                                    v-if="
                                        externalUrl(candidate.game.bgg_url) ||
                                        externalUrl(candidate.game.youtube_url)
                                    "
                                    class="flex flex-wrap gap-4"
                                >
                                    <a
                                        v-if="
                                            externalUrl(candidate.game.bgg_url)
                                        "
                                        :href="
                                            externalUrl(candidate.game.bgg_url)
                                        "
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="font-bold text-brand-ink underline-offset-2 hover:underline"
                                        >BGG
                                        <ChainIcon
                                            class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                                            aria-hidden="true"
                                    /></a>
                                    <a
                                        v-if="
                                            externalUrl(
                                                candidate.game.youtube_url,
                                            )
                                        "
                                        :href="
                                            externalUrl(
                                                candidate.game.youtube_url,
                                            )
                                        "
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center justify-center gap-1.5 font-bold text-brand-ink underline-offset-2 hover:underline"
                                        ><YoutubeLogoIcon
                                            class="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        Tutorial</a
                                    >
                                </div>
                            </div>
                        </details>
                    </article>
                </div>

                <!-- CONFIRMAR -->

                <div
                    id="vote-confirmation"
                    ref="confirmationPanel"
                    tabindex="-1"
                    role="region"
                    aria-label="Resumen y confirmación del voto"
                    class="mx-auto mt-6 max-w-3xl rounded-2xl border border-zinc-200 bg-white p-3 shadow-sm sm:p-4"
                >
                    <div
                        class="mb-3 grid min-w-0 gap-2 text-xs sm:text-sm"
                        :class="
                            needsThirdChoice
                                ? 'sm:grid-cols-3'
                                : needsSecondChoice
                                  ? 'sm:grid-cols-2'
                                  : 'grid-cols-1'
                        "
                    >
                        <p
                            class="min-w-0 rounded-xl bg-lime-100 px-3 py-2.5 font-medium wrap-anywhere"
                            :title="selectedFirstLabel ?? ''"
                        >
                            <template v-if="selectedFirstLabel">
                                {{
                                    needsSecondChoice
                                        ? 'Primera opción'
                                        : 'Mi voto'
                                }}
                                ({{ preferencePointsLabel(1) }}):
                                {{ selectedFirstLabel }}
                            </template>
                            <template v-else>
                                {{
                                    needsSecondChoice
                                        ? 'Elige primera opción'
                                        : 'Elige un juego'
                                }}
                            </template>
                        </p>
                        <p
                            v-if="needsSecondChoice"
                            class="min-w-0 rounded-xl bg-orange-100 px-3 py-2.5 font-medium wrap-anywhere"
                            :title="selectedSecondLabel ?? ''"
                        >
                            <template v-if="selectedSecondLabel">
                                Segunda opción ({{ preferencePointsLabel(2) }}):
                                {{ selectedSecondLabel }}
                            </template>
                            <template v-else> Elige segunda opción </template>
                        </p>
                        <p
                            v-if="needsThirdChoice"
                            class="min-w-0 rounded-xl bg-sky-100 px-3 py-2.5 font-medium wrap-anywhere"
                            :title="selectedThirdLabel ?? ''"
                        >
                            <template v-if="selectedThirdLabel">
                                Tercera opción ({{ preferencePointsLabel(3) }}):
                                {{ selectedThirdLabel }}
                            </template>
                            <template v-else> Elige tercera opción </template>
                        </p>
                    </div>

                    <div
                        v-if="form.hasErrors || voteConnectionError"
                        ref="voteError"
                        tabindex="-1"
                        class="mb-3"
                    >
                        <AlertError
                            title="No hemos podido guardar tu voto"
                            :errors="
                                voteConnectionError
                                    ? [voteConnectionError]
                                    : Object.values(form.errors)
                            "
                        />
                        <button
                            v-if="form.errors.original_vote"
                            type="button"
                            class="mt-2 min-h-11 font-bold text-brand-ink"
                            @click="reloadVote"
                        >
                            Descartar mi edición y ver el voto actual
                        </button>
                    </div>

                    <p role="status" class="sr-only">
                        {{ form.processing ? 'Guardando el voto…' : '' }}
                    </p>

                    <button
                        type="button"
                        :disabled="!canSubmit || form.processing"
                        class="vote-premium-primary w-full rounded-xl bg-brand px-4 py-3 text-base font-black text-white transition-[background-color,box-shadow,transform] duration-200 hover:bg-brand-hover hover:shadow-lg hover:shadow-violet-500/20 focus-visible:ring-4 focus-visible:ring-brand/40 focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-zinc-100 disabled:text-zinc-700 disabled:shadow-none disabled:hover:bg-zinc-100 motion-safe:active:scale-[0.99] sm:py-3.5"
                        @click="submit"
                    >
                        <span class="sm:hidden">
                            {{ voteButtonLabel }}
                            <span
                                v-if="!form.processing"
                                class="ml-1 opacity-75"
                            >
                                ({{ selectedVoteCount }}/{{
                                    requiredVoteCount
                                }})
                            </span>
                        </span>
                        <span class="hidden sm:inline">
                            {{
                                form.processing
                                    ? 'Guardando...'
                                    : voteButtonLabel === 'Confirmar votos'
                                      ? 'Confirmar mis votos'
                                      : voteButtonLabel === 'Confirmar voto'
                                        ? 'Confirmar mi voto'
                                        : voteButtonLabel
                            }}
                        </span>
                    </button>
                    <button
                        v-if="hasPreviousVote"
                        type="button"
                        :disabled="form.processing"
                        class="mt-2 w-full rounded-xl px-4 py-2 text-sm font-semibold text-brand-ink hover:underline disabled:opacity-50"
                        @click="cancelVoteEdit"
                    >
                        Cancelar cambios
                    </button>
                </div>
            </template>
        </div>
        <ScrollToTopProgress
            :remember-position="false"
            :hide-near-bottom="poll.status === 'open' && !voteSaved"
            :hide-on-mobile="showVoteDock"
            compact-on-mobile
        />
        <VoteProgressDock
            :visible="showVoteDock"
            :selected="selectedVoteCount"
            :required="requiredVoteCount"
            :complete="canSubmit"
            :hint="voteDockHint"
            @review="goToConfirmation"
        />
    </main>
</template>
