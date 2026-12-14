<script setup lang="ts">
import GameModeIcons from '@/components/GameModeIcons.vue';
import { backLink } from '@/lib/back-link';
import PollDeadlineControl from '@/components/PollDeadlineControl.vue';
import { getPollBackPath } from '@/lib/poll-return';
import { gameSearchTerms, matchesGameName } from '@/lib/search-text';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import { playerNameColor, playerMeepleColor } from '@/lib/player-colors';
import {
    getSecondPreferenceTieBreak,
    pendingTieBreakMessage,
} from '@/lib/poll-tiebreak';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import {
    BuildingComplexPlus,
    LibraryBig,
    Link as ChainIcon,
    CalendarHeart,
    UsersRound,
    HourglassCog,
    BrainCog,
    NotebookPen,
    Share2,
    Trophy,
    Copy,
    Check,
    ChevronRight,
    ExternalLink,
    RotateCcw,
} from '@lucide/vue';

import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import PlayTeamResultBadge from '@/components/PlayTeamResultBadge.vue';
import type { TeamResult } from '@/lib/play-results';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

/*
|--------------------------------------------------------------------------
| Tipos
|--------------------------------------------------------------------------
*/

interface Participant {
    id: number;
    display_name: string;
    vote_token: string | null;
    color: string | null;
    has_voted: boolean;
}

interface Expansion {
    id: number;
    name: string;
}

interface Collection {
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
    game_mode: string;

    short_description: string | null;

    ideal_player_counts: number[];
}

interface Candidate {
    id: number;
    note: string | null;

    /*
     * Expansión prevista para esta
     * votación concreta.
     */
    expansion: Expansion | null;

    game: Game;
}

interface AvailableGame {
    min_players: number;
    max_players: number;
    id: number;
    name: string;
    image_url: string | null;
    in_poll_collections: boolean;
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

interface RegisteredPlayPlayer {
    id: number;
    name: string;
    is_winner: boolean;
}

interface RegisteredPlay {
    id: number;
    played_at: string;
    team_result: TeamResult | null;
    game: {
        id: number;
        name: string;
    };
    expansion: {
        id: number;
        name: string;
    } | null;
    players: RegisteredPlayPlayer[];
}

interface RegisteredPlayDetails extends RegisteredPlay {
    id: number;
    played_at: string;
    game: {
        id: number;
        name: string;
        image_url: string | null;
    };
    expansion: {
        id: number;
        name: string;
    } | null;
    was_candidate: boolean;
    was_winner: boolean;
}

interface Poll {
    id: number;
    name: string;
    token: string;

    status: 'draft' | 'open' | 'closed';
    voting_deadline: string | null;
    voting_deadline_label: string | null;
    voting_deadline_passed: boolean;

    has_clear_winner: boolean;
    can_create_tie_break: boolean;
    can_draw_tie_break: boolean;
    tie_break_outcome: {
        poll_id: number;
        status: 'draft' | 'open' | 'closed';
        has_counted_votes: boolean;
        winner: {
            game_id: number;
            game_name: string;
            votes: number;
            method: 'votes' | 'draw';
        } | null;
    } | null;
    tie_break_poll: {
        id: number;
        status: 'draft' | 'open' | 'closed';
    } | null;
    original_poll: {
        id: number;
        name: string;
    } | null;
    single_choice: boolean;
    ranking_slots: number | null;
    scoring_version: number;

    session_position: 1 | 2 | null;
    planned_second_game: boolean;
    can_add_second_game: boolean;
    meetup_id: number | null;
    game_suggestions: Record<number, string[]>;
    prepare_second_meetup_game_url: string | null;
    addable_meetup_guests: { id: number; display_name: string }[];
    meetup_guest_addition_error: string | null;
    opening_candidate_error: string | null;
    opening_meetup_error: string | null;
    opening_incompatible_candidate_ids: number[];
    addition_incompatible_candidate_ids: number[];
    meetup_attendance: {
        confirmed_not_in_poll: string[];
        poll_not_confirmed: string[];
    } | null;
    linked_poll: {
        id: number;
        name: string;
        status: 'draft' | 'open' | 'closed';
    } | null;
    redo?: { block_reason: string | null; requires_word: boolean } | null;

    participants_count: number;
    voted_participants_count: number;
    required_votes: number;
    candidate_count: number;
    required_vote_count: number;

    participants: Participant[];
    candidates: Candidate[];
    collections: Collection[];
    plays: RegisteredPlay[];
    registered_play: RegisteredPlayDetails | null;
}

const props = defineProps<{
    poll: Poll;
    results: Result[];
    availableGames: AvailableGame[];
    canAddCandidates: boolean;
    canRemoveCandidates: boolean;
    canRemoveParticipants: boolean;
    canChangeVotingMode: boolean;
    sharedResultsUrl: string | null;
}>();

const formatPlayedDate = (date: string): string => {
    return new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${date}T12:00:00`));
};

const page = usePage();
const pollQuery = computed(
    () => new URLSearchParams(page.url.split('?')[1]?.split('#')[0]),
);
const fromHistory = computed(() => pollQuery.value.get('from') === 'history');
const fromMeetup = computed(
    () =>
        props.poll.meetup_id !== null &&
        pollQuery.value.get('from') === 'meetup',
);
const meetupPreparationUrl = computed(
    () =>
        `/meetups/${props.poll.meetup_id}?focus=preparar-juegos#preparar-juegos`,
);

const backToPolls = computed(() => {
    const back = pollQuery.value.get('back');

    return getPollBackPath(back) ?? '/polls';
});

const pollBackLink = computed(() =>
    backLink(
        fromMeetup.value
            ? meetupPreparationUrl.value
            : fromHistory.value
              ? '/plays'
              : backToPolls.value,
    ),
);

const withPollReturn = (path: string) => {
    const params = new URLSearchParams();

    if (fromMeetup.value) params.set('from', 'meetup');
    if (backToPolls.value !== '/polls') params.set('back', backToPolls.value);

    return params.size
        ? `${path}${path.includes('?') ? '&' : '?'}${params}`
        : path;
};

const pollNavigationUrl = (id: number): string =>
    withPollReturn(`/polls/${id}${fromHistory.value ? '?from=history' : ''}`);

const changingVotingMode = ref(false);

const maximumRankingSlots = computed(() =>
    Math.max(1, Math.min(3, props.poll.candidates.length - 1)),
);

const selectedRankingSlots = ref<number>(props.poll.required_vote_count || 1);

// Al navegar entre juegos vinculados, actualizar el selector.
watch(
    () => [
        props.poll.id,
        props.poll.required_vote_count,
        props.poll.candidates.length,
    ],
    () => {
        selectedRankingSlots.value = props.poll.required_vote_count || 1;
    },
);

const refreshingVotes = ref(false);

const refreshVotes = () => {
    if (refreshingVotes.value) return;
    refreshingVotes.value = true;

    router.reload({
        onFinish: () => {
            refreshingVotes.value = false;
        },
    });
};

const attendanceRefreshResult = ref<'updated' | 'failed' | null>(null);

const refreshAttendance = () => {
    if (refreshingVotes.value || addingCandidateId.value !== null) return;

    attendanceRefreshResult.value = null;
    refreshingVotes.value = true;

    router.reload({
        onSuccess: () => {
            attendanceRefreshResult.value = 'updated';
        },
        onNetworkError: () => {
            attendanceRefreshResult.value = 'failed';
            return false;
        },
        onFinish: () => {
            refreshingVotes.value = false;
        },
    });
};

const changeVotingMode = () => {
    if (changingVotingMode.value) return;

    router.patch(
        withPollReturn(`/polls/${props.poll.id}/voting-mode`),
        { ranking_slots: selectedRankingSlots.value },
        {
            preserveScroll: true,
            onStart: () => {
                changingVotingMode.value = true;
            },
            onFinish: () => {
                changingVotingMode.value = false;
            },
        },
    );
};

const copiedParticipantId = ref<number | null>(null);
const manualParticipantLink = ref<{
    participantId: number;
    url: string;
} | null>(null);
const participantLinkPending = ref(false);

const participantVotePath = (voteToken: string) =>
    `/vote/${props.poll.token}/${voteToken}`;

const participantVoteUrl = (voteToken: string) =>
    new URL(`/vota/${voteToken}`, window.location.origin).href;

const useParticipantLink = async (participant: Participant, share = false) => {
    if (!participant.vote_token || participantLinkPending.value) return;

    const url = participantVoteUrl(participant.vote_token);
    participantLinkPending.value = true;

    try {
        if (share && navigator.share) {
            try {
                await navigator.share({ title: props.poll.name, url });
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

const secondPreferenceTieBreak = computed(() =>
    getSecondPreferenceTieBreak(props.results, props.poll.scoring_version),
);

const finalTieBreakWinner = computed(
    () => props.poll.tie_break_outcome?.winner ?? null,
);

// Cerrada con empate y sin ganador todavía (ni desempate ni sorteo).
const unresolvedTie = computed(
    () =>
        props.poll.status === 'closed' &&
        !props.poll.has_clear_winner &&
        !finalTieBreakWinner.value,
);

const resultGameName = (gameName: string, expansion: Expansion | null) =>
    expansion ? `${gameName} + ${expansion.name}` : gameName;

const resultShareMessage = ref('');
const manualResultText = ref<string | null>(null);
const resultTextArea = ref<HTMLTextAreaElement | null>(null);
const resultLink = computed(() =>
    props.sharedResultsUrl && typeof window !== 'undefined'
        ? new URL(props.sharedResultsUrl, window.location.origin).href
        : null,
);
const resultText = computed(() => {
    const results = props.results.filter((result) => result.points > 0);
    const winner = results.find((result) => result.is_winner);
    const finalWinner = finalTieBreakWinner.value;
    const tied = results.filter((result) => result.is_top_tie);
    const candidateName = (result: Result) =>
        resultGameName(result.game.name, resultExpansion(result.candidate_id));

    const score = (points: number, compact = false) => {
        const unit =
            props.poll.single_choice || props.poll.ranking_slots === 1
                ? points === 1
                    ? 'voto'
                    : 'votos'
                : points === 1
                  ? 'punto'
                  : compact
                    ? 'pts'
                    : 'puntos';

        return `${points}\u00A0${unit}`;
    };

    if (!results.length) return 'La votación terminó sin votos.';

    const sessionLabel = props.poll.session_position
        ? `Juego ${props.poll.session_position}/2`
        : null;

    const cleanName = sessionLabel
        ? props.poll.name.replace(/\s*[·–—-]\s*Juego\s*[12]\s*$/i, '').trim()
        : props.poll.name.trim();

    const lines = [`🎲 *${cleanName}*`];
    if (sessionLabel) lines.push(sessionLabel);
    lines.push('');

    if (winner) {
        lines.push(`🏆 *${candidateName(winner)}* · ${score(winner.points)}`);
        if (secondPreferenceTieBreak.value) {
            const tie = secondPreferenceTieBreak.value;
            lines.push(
                `🥈 Desempate por segundas opciones: ${tie.winnerSecondVotes} frente a ${tie.nextBestSecondVotes}.`,
            );
        }
    } else if (finalWinner) {
        const expansion =
            props.poll.candidates.find(
                (candidate) => candidate.game.id === finalWinner.game_id,
            )?.expansion ?? null;
        const winnerName = resultGameName(finalWinner.game_name, expansion);
        const unit = finalWinner.votes === 1 ? 'voto' : 'votos';
        if (finalWinner.method === 'draw') {
            lines.push(
                `🎲 *${winnerName}* es el ganador definitivo por sorteo, tras un nuevo empate en el desempate (${finalWinner.votes} ${unit}).`,
            );
        } else {
            lines.push(
                `🏆 *${winnerName}* gana el desempate con *${finalWinner.votes} ${unit}*.`,
            );
        }
        if (tied.length > 1) {
            const names = tied.map(candidateName).join(' y ');
            lines.push(`🤝 Empate en la votación original: ${names}.`);
        }
    } else if (tied.length > 1) {
        const names = tied.map(candidateName).join(' y ');
        lines.push(`🤝 *Empate con ${score(tied[0].points)}:* ${names}`);
        if (props.poll.tie_break_outcome) {
            lines.push(pendingTieBreakMessage(props.poll.tie_break_outcome));
        }
    }

    for (const result of results) {
        if (result === winner || result.is_top_tie) continue;
        lines.push(
            `${result.rank}.º\u00A0·\u00A0${score(result.points, true)} — ${candidateName(result)}`,
        );
    }

    if (resultLink.value) {
        lines.push(
            '',
            '🎬 Resultados y tutoriales en este enlace:',
            resultLink.value,
            '¡Échales un vistazo antes de la partida!',
        );
    }

    return lines.join('\n');
});

const sharingResults = ref(false);
const loadingResultCover = ref(false);
const resultCover = ref<File | null>(null);

watch(
    () => props.poll.status === 'closed' && props.results.length > 0,
    async (shareable, _, onCleanup) => {
        if (
            !shareable ||
            typeof navigator === 'undefined' ||
            !navigator.share ||
            !navigator.canShare
        )
            return;

        // Prepare the file ahead of the click so the native share keeps user activation.
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 5000);
        onCleanup(() => controller.abort());

        loadingResultCover.value = true;
        try {
            const response = await fetch('/images/catalog-shelf-comic.webp', {
                signal: controller.signal,
            });
            if (!response.ok) return;

            const image = await response.blob();
            if (image.type === 'image/webp' && image.size) {
                resultCover.value = new File([image], 'Clover.webp', {
                    type: image.type,
                });
            }
        } catch {
            // Text sharing is still available if the image cannot be loaded.
        } finally {
            clearTimeout(timeout);
            loadingResultCover.value = false;
        }
    },
    { immediate: true },
);

const copyResult = async (
    text: string,
    label: 'Resultado' | 'Enlace de resultados',
) => {
    manualResultText.value = null;
    resultShareMessage.value = '';

    try {
        await navigator.clipboard.writeText(text);
        resultShareMessage.value = `${label} copiado.`;
    } catch {
        manualResultText.value = text;
        resultShareMessage.value = `Puedes copiar el ${label.toLocaleLowerCase('es')} manualmente.`;
        await nextTick();
        resultTextArea.value?.focus();
    }
};

const copyResultLink = () => {
    if (resultLink.value && !sharingResults.value) {
        void copyResult(resultLink.value, 'Enlace de resultados');
    }
};

const shareResults = async () => {
    if (sharingResults.value || loadingResultCover.value) return;

    sharingResults.value = true;
    try {
        resultShareMessage.value = '';
        manualResultText.value = null;

        if (navigator.share) {
            try {
                const text = resultText.value;
                const files = resultCover.value ? [resultCover.value] : [];
                await navigator.share(
                    files.length && navigator.canShare?.({ files, text })
                        ? { files, text }
                        : { text },
                );
                return;
            } catch (error) {
                if (
                    error instanceof DOMException &&
                    error.name === 'AbortError'
                )
                    return;
            }
        }

        await copyResult(resultText.value, 'Resultado');
    } finally {
        sharingResults.value = false;
    }
};

const hasCandidateSuggestions = computed(() =>
    props.availableGames.some(
        (game) => props.poll.game_suggestions[game.id]?.length,
    ),
);
const openSuggestedCandidates =
    props.canAddCandidates &&
    fromMeetup.value &&
    props.poll.status === 'draft' &&
    pollQuery.value.get('propuestas') === '1';
const addCandidateOpen = ref(openSuggestedCandidates);
const addCandidateButton = ref<HTMLButtonElement | null>(null);
const candidatesHeading = ref<HTMLHeadingElement | null>(null);
const candidateReview = ref<'opening' | 'addition' | null>(null);

const candidateReviewIds = computed(() => {
    if (candidateReview.value === 'opening')
        return props.poll.opening_incompatible_candidate_ids;
    if (candidateReview.value === 'addition')
        return props.poll.addition_incompatible_candidate_ids;

    return [];
});
const visibleCandidates = computed(() =>
    candidateReviewIds.value.length
        ? props.poll.candidates.filter((candidate) =>
              candidateReviewIds.value.includes(candidate.id),
          )
        : props.poll.candidates,
);

watch(candidateReviewIds, (ids) => {
    if (ids.length === 0) candidateReview.value = null;
});

const reviewCandidates = async (review: 'opening' | 'addition' | null) => {
    if (review !== null) addCandidateOpen.value = false;

    candidateReview.value = review;
    await nextTick();
    candidatesHeading.value?.scrollIntoView({ block: 'start' });
    candidatesHeading.value?.focus({ preventScroll: true });
};
const candidateQuery = ref('');
const candidateSearchContext = ref<'current' | 'expanded' | null>(null);
const suggestedCandidatesOnly = ref(openSuggestedCandidates);
const candidateSearchLabel = ref<HTMLLabelElement | null>(null);
const expandedGroupSize = computed(() => props.poll.participants_count + 1);

const candidateSearchLabelText = computed(() => {
    const currentSize = props.poll.participants_count;
    if (candidateSearchContext.value === 'expanded') {
        return `Juegos para ${currentSize} y ${expandedGroupSize.value} jugadores`;
    }
    if (candidateSearchContext.value === 'current') {
        return `Juegos para ${currentSize} jugadores`;
    }
    return 'Buscar un juego de las colecciones de esta votación';
});

const toggleCandidateSearch = () => {
    candidateSearchContext.value = null;
    addCandidateOpen.value = !addCandidateOpen.value;
};

const findAlternative = async (group: 'current' | 'expanded') => {
    candidateQuery.value = '';
    candidateSearchContext.value = group;
    addCandidateOpen.value = true;
    await nextTick();
    candidateSearchLabel.value?.focus();
};
const addingCandidateId = ref<number | null>(null);
const candidateSearchTerms = computed(() =>
    gameSearchTerms(candidateQuery.value),
);
const hasCandidateSearch = computed(
    () => candidateSearchTerms.value.length > 0,
);
const canSearchCandidates = computed(() => {
    const terms = candidateSearchTerms.value;
    if (!hasCandidateSearch.value) {
        return (
            suggestedCandidatesOnly.value ||
            candidateSearchContext.value !== null
        );
    }

    return terms.join('').length >= 2 || /^\p{N}$/u.test(terms[0]);
});

const matchingCandidateGames = computed(() => {
    if (!canSearchCandidates.value) return [];

    return props.availableGames.filter((game) => {
        if (
            suggestedCandidatesOnly.value &&
            !props.poll.game_suggestions[game.id]?.length
        )
            return false;
        if (
            candidateSearchContext.value === 'expanded' &&
            (game.min_players > props.poll.participants_count ||
                game.max_players < expandedGroupSize.value)
        )
            return false;

        return matchesGameName(game.name, candidateSearchTerms.value);
    });
});
const candidatePageSize = 12;
const candidateLimit = ref(candidatePageSize);
const candidateResults = ref<HTMLElement | null>(null);
const visibleCandidateGames = computed(() =>
    matchingCandidateGames.value.slice(0, candidateLimit.value),
);
const remainingCandidates = computed(
    () =>
        matchingCandidateGames.value.length -
        visibleCandidateGames.value.length,
);

watch(
    [candidateSearchTerms, suggestedCandidatesOnly, candidateSearchContext],
    () => {
        candidateLimit.value = candidatePageSize;
    },
);

const showMoreCandidates = async () => {
    const nextGame = matchingCandidateGames.value[candidateLimit.value];
    if (!nextGame) return;

    candidateLimit.value += candidatePageSize;
    await nextTick();
    candidateResults.value
        ?.querySelector<HTMLButtonElement>(
            `[data-candidate-id="${nextGame.id}"]`,
        )
        ?.focus();
};

const candidateError = computed(() => {
    const errors = page.props.errors as Record<string, string>;
    return errors.game_id ?? null;
});

const candidateErrorAlert = ref<HTMLParagraphElement | null>(null);

const addCandidate = (gameId: number) => {
    if (
        !props.canAddCandidates ||
        addingCandidateId.value !== null ||
        refreshingVotes.value
    )
        return;

    router.post(
        withPollReturn(`/polls/${props.poll.id}/candidates`),
        { game_id: gameId },
        {
            preserveScroll: true,
            onStart: () => {
                addingCandidateId.value = gameId;
            },
            onSuccess: async () => {
                if (suggestedCandidatesOnly.value && props.canAddCandidates) {
                    await nextTick();
                    candidateSearchLabel.value?.focus();
                    return;
                }

                candidateQuery.value = '';
                candidateSearchContext.value = null;
                addCandidateOpen.value = false;

                await nextTick();
                (addCandidateButton.value ?? candidatesHeading.value)?.focus();
            },
            onError: async () => {
                if (!props.canAddCandidates) addCandidateOpen.value = false;

                await nextTick();
                candidateErrorAlert.value?.focus();
            },
            onFinish: () => {
                addingCandidateId.value = null;
            },
        },
    );
};

const removingCandidate = ref(false);
const removeDraftCandidate = (candidateId: number) => {
    if (!props.canRemoveCandidates || removingCandidate.value) return;

    removingCandidate.value = true;
    router.delete(
        withPollReturn(`/polls/${props.poll.id}/candidates/${candidateId}`),
        {
            preserveScroll: true,
            onSuccess: () => nextTick(() => candidatesHeading.value?.focus()),
            onError: () => nextTick(() => candidateErrorAlert.value?.focus()),
            onFinish: () => {
                removingCandidate.value = false;
            },
        },
    );
};

// Si BGG no sirve una imagen, mostramos la alternativa sin iconos rotos.
const failedGameImageIds = ref<number[]>([]);

const markGameImageFailed = (gameId: number) => {
    if (!failedGameImageIds.value.includes(gameId)) {
        failedGameImageIds.value.push(gameId);
    }
};

const pollError = computed(() => {
    const errors = page.props.errors as Record<string, string>;
    return errors.poll ?? errors.play ?? errors.ranking_slots ?? null;
});

const resultExpansion = (candidateId: number): Expansion | null => {
    return (
        props.poll.candidates.find((candidate) => candidate.id === candidateId)
            ?.expansion ?? null
    );
};

const pendingParticipants = computed(() => {
    return props.poll.participants.filter(
        (participant) => !participant.has_voted,
    );
});

const votePercentage = computed(() => {
    if (props.poll.participants_count === 0) {
        return 0;
    }

    return Math.round(
        (props.poll.voted_participants_count / props.poll.participants_count) *
            100,
    );
});

const missingPlayers = computed(() =>
    Math.max(0, 2 - props.poll.participants.length),
);
const missingCandidate = computed(() => props.poll.candidates.length === 0);
const canOpenPoll = computed(
    () =>
        missingPlayers.value === 0 &&
        !missingCandidate.value &&
        !props.poll.opening_candidate_error &&
        !props.poll.opening_meetup_error &&
        !props.poll.voting_deadline_passed,
);

/*
|--------------------------------------------------------------------------
| Abrir votación
|--------------------------------------------------------------------------
*/

const openingPoll = ref(false);
const participantLinksHeading = ref<HTMLElement | null>(null);
const pollErrorAlert = ref<HTMLElement | null>(null);
const participantsHeading = ref<HTMLHeadingElement | null>(null);
const attendanceDifferences = ref<HTMLDetailsElement | null>(null);
const participantsManagement = ref<HTMLDetailsElement | null>(null);

const showDisclosure = (disclosure: HTMLDetailsElement | null) => {
    if (!disclosure) return;

    disclosure.open = true;
    disclosure.querySelector('summary')?.focus();
};
const participantToRemove = ref<Participant | null>(null);
const removingParticipant = ref(false);
const removalConfirmation = ref<HTMLElement | null>(null);

const selectParticipantToRemove = async (participant: Participant) => {
    participantToRemove.value = participant;
    await nextTick();
    removalConfirmation.value?.focus();
};

const cancelParticipantRemoval = async () => {
    const participantId = participantToRemove.value?.id;
    participantToRemove.value = null;
    await nextTick();
    document
        .getElementById(`remove-draft-participant-${participantId}`)
        ?.focus();
};

const removeDraftParticipant = () => {
    const participant = participantToRemove.value;
    if (
        !participant ||
        removingParticipant.value ||
        !props.canRemoveParticipants
    )
        return;

    removingParticipant.value = true;
    router.delete(
        withPollReturn(
            `/polls/${props.poll.id}/participants/${participant.id}`,
        ),
        {
            preserveScroll: true,
            onSuccess: async () => {
                participantToRemove.value = null;
                await nextTick();
                participantsHeading.value?.focus();
            },
            onError: () => nextTick(() => pollErrorAlert.value?.focus()),
            onFinish: () => {
                removingParticipant.value = false;
            },
        },
    );
};
const addingGuest = ref(false);

const addConfirmedGuest = (invitationId: number) => {
    if (addingGuest.value) return;

    addingGuest.value = true;
    router.post(
        withPollReturn(
            `/polls/${props.poll.id}/confirmed-guests/${invitationId}`,
        ),
        {},
        {
            preserveScroll: true,
            onError: () => nextTick(() => pollErrorAlert.value?.focus()),
            onFinish: () => {
                addingGuest.value = false;
            },
        },
    );
};

const openPoll = () => {
    if (openingPoll.value || !canOpenPoll.value) {
        return;
    }

    router.patch(
        withPollReturn(`/polls/${props.poll.id}/open`),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                openingPoll.value = true;
            },
            onSuccess: () =>
                nextTick(() => participantLinksHeading.value?.focus()),
            onError: () => nextTick(() => pollErrorAlert.value?.focus()),
            onFinish: () => {
                openingPoll.value = false;
            },
        },
    );
};

/*
|--------------------------------------------------------------------------
| Cerrar votación
|--------------------------------------------------------------------------
*/

const creatingTieBreak = ref(false);

const createTieBreak = () => {
    if (creatingTieBreak.value || !props.poll.can_create_tie_break) return;

    router.post(
        withPollReturn(`/polls/${props.poll.id}/tie-break`),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                creatingTieBreak.value = true;
            },
            onFinish: () => {
                creatingTieBreak.value = false;
            },
        },
    );
};

const drawDialogOpen = ref(false);
const drawingTieBreak = ref(false);
const drawTieBreakError = ref('');

const confirmTieBreakDraw = () => {
    if (drawingTieBreak.value || !props.poll.can_draw_tie_break) return;

    router.post(
        withPollReturn(`/polls/${props.poll.id}/tie-break/draw`),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                drawingTieBreak.value = true;
                drawTieBreakError.value = '';
            },
            onError: (errors) => {
                drawTieBreakError.value =
                    errors.poll ?? 'No se ha podido realizar el sorteo.';
            },
            onSuccess: () => {
                drawDialogOpen.value = false;
            },
            onFinish: () => {
                drawingTieBreak.value = false;
            },
        },
    );
};

const canClosePoll = computed(
    () =>
        props.poll.status === 'open' && props.poll.voted_participants_count > 0,
);

const closePollDialogOpen = ref(false);
const closingPoll = ref(false);
const closePollError = ref('');
const closePollButton = ref<HTMLButtonElement | null>(null);
const resultsHeading = ref<HTMLElement | null>(null);

watch(
    () => props.poll.status,
    (status) => {
        if (status !== 'open') closePollDialogOpen.value = false;
    },
);

const restoreClosePollFocus = (event: Event) => {
    const target = resultsHeading.value ?? closePollButton.value;
    if (!target) return;

    event.preventDefault();
    target.focus();
};

const closePoll = () => {
    if (closingPoll.value || !canClosePoll.value) {
        return;
    }

    closePollError.value = '';
    closePollDialogOpen.value = true;
    refreshVotes();
};

const confirmClosePoll = () => {
    if (closingPoll.value || refreshingVotes.value || !canClosePoll.value) {
        return;
    }

    router.patch(
        withPollReturn(`/polls/${props.poll.id}/close`),
        {},
        {
            preserveScroll: true,

            onStart: () => {
                closePollError.value = '';
                closingPoll.value = true;
            },

            onError: (errors) => {
                closePollError.value =
                    errors.poll ?? 'No se ha podido cerrar la votación.';
            },

            onSuccess: () => {
                closePollDialogOpen.value = false;
            },

            onFinish: () => {
                closingPoll.value = false;
            },
        },
    );
};

/*
|--------------------------------------------------------------------------
| Estado
|--------------------------------------------------------------------------
*/

const pollDisplayName = computed(() =>
    props.poll.linked_poll && props.poll.session_position
        ? props.poll.name.replace(/\s*·\s*Juego\s*[12]$/u, '')
        : props.poll.name,
);

const sessionStatusLabel = (item: { status: Poll['status'] }): string =>
    item.status === 'open'
        ? 'Votación abierta'
        : item.status === 'closed'
          ? 'Votación cerrada'
          : 'En preparación';

const statusDotClass = (status: Poll['status']): string =>
    status === 'open'
        ? 'bg-emerald-500'
        : status === 'closed'
          ? 'bg-violet-500'
          : 'bg-zinc-400';

const redoConfirmation = ref('');
const redoingPoll = ref(false);
const canRedoPoll = computed(
    () =>
        !!props.poll.redo &&
        props.poll.redo.block_reason === null &&
        !redoingPoll.value &&
        (!props.poll.redo.requires_word ||
            redoConfirmation.value === 'ELIMINAR'),
);

const redoPoll = () => {
    if (!canRedoPoll.value) return;

    redoingPoll.value = true;
    router.delete(`/polls/${props.poll.id}`, {
        data: {
            redo: true,
            ...(props.poll.redo?.requires_word
                ? { confirmation: redoConfirmation.value }
                : {}),
        },
        onFinish: () => {
            redoingPoll.value = false;
        },
    });
};

const statusLabel = (status: Poll['status']): string => {
    if (status === 'draft') {
        return 'Borrador';
    }

    if (status === 'open') {
        return 'Abierta';
    }

    return 'Cerrada';
};

/*
|--------------------------------------------------------------------------
| Tipo
|--------------------------------------------------------------------------
*/

const modeLabel = (mode: string): string => {
    if (mode === 'competitive') {
        return 'Competitivo';
    }

    if (mode === 'cooperative') {
        return 'Cooperativo';
    }

    if (mode === 'semi_cooperative') {
        return 'Semicooperativo';
    }

    return mode;
};
</script>

<template>
    <Head :title="poll.name" />

    <AppLayout>
        <div
            class="clover-premium polls-premium @container/poll mx-auto w-full max-w-6xl px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
        >
            <!-- VOLVER -->

            <div class="flex flex-wrap items-center gap-x-5">
                <Link
                    data-back-link
                    :href="pollBackLink.href"
                    class="-my-3 inline-block py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    ← {{ pollBackLink.label }}
                </Link>
                <Link
                    v-if="poll.meetup_id && !fromMeetup"
                    data-back-link
                    :href="meetupPreparationUrl"
                    class="-my-3 inline-flex items-center gap-1.5 py-3 text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    <CalendarHeart class="size-4" aria-hidden="true" />
                    Ver la quedada
                </Link>
            </div>

            <!-- ================================================== -->

            <div v-if="poll.meetup_id && poll.status === 'draft'" class="mt-3">
                <div class="flex flex-wrap gap-2">
                    <button
                        v-if="poll.status === 'draft'"
                        type="button"
                        :disabled="
                            refreshingVotes || addingCandidateId !== null
                        "
                        class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold disabled:opacity-50"
                        @click="refreshAttendance"
                    >
                        {{
                            refreshingVotes
                                ? 'Actualizando…'
                                : 'Actualizar asistencia y propuestas'
                        }}
                    </button>
                </div>
                <p
                    v-if="attendanceRefreshResult === 'updated'"
                    role="status"
                    class="mt-2 text-sm text-emerald-700 dark:text-emerald-300"
                >
                    Asistencia y propuestas actualizadas.
                </p>
                <p
                    v-else-if="attendanceRefreshResult === 'failed'"
                    role="alert"
                    class="mt-2 text-sm text-red-700 dark:text-red-300"
                >
                    No se han podido actualizar la asistencia y las propuestas.
                    Vuelve a intentarlo.
                </p>
            </div>

            <div v-if="poll.original_poll" class="mt-3">
                <Link
                    data-back-link
                    :href="pollNavigationUrl(poll.original_poll.id)"
                    class="inline-flex min-h-11 items-center text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
                >
                    ← Volver a la votación original:
                    {{ poll.original_poll.name }}
                </Link>
            </div>

            <!-- CABECERA                                           -->
            <!-- ================================================== -->

            <div
                class="mt-5 grid items-start gap-5 @min-[50rem]/poll:grid-cols-[minmax(0,1fr)_24rem]"
            >
                <div class="min-w-0">
                    <h1
                        class="premium-heading text-2xl font-black tracking-tight wrap-anywhere sm:text-3xl"
                    >
                        {{ pollDisplayName }}
                    </h1>

                    <nav
                        v-if="poll.linked_poll && poll.session_position"
                        aria-label="Juegos de la quedada"
                        class="mt-4"
                    >
                        <div
                            class="grid grid-cols-2 gap-1 rounded-2xl bg-zinc-100 p-1 dark:bg-zinc-900"
                        >
                            <template v-for="slot in [1, 2]" :key="slot">
                                <div
                                    v-if="slot === poll.session_position"
                                    aria-current="page"
                                    class="min-w-0 rounded-xl bg-white px-3 py-2.5 shadow-sm ring-1 ring-violet-200 dark:bg-zinc-800 dark:ring-violet-800"
                                >
                                    <p
                                        class="text-base font-black text-brand-ink dark:text-highlight-ink"
                                    >
                                        Juego&nbsp;{{ slot }}
                                    </p>
                                    <p
                                        class="mt-0.5 flex items-center gap-1.5 text-sm font-semibold text-zinc-700 dark:text-zinc-200"
                                    >
                                        <span
                                            aria-hidden="true"
                                            class="size-2 shrink-0 rounded-full"
                                            :class="statusDotClass(poll.status)"
                                        />
                                        {{ sessionStatusLabel(poll) }}
                                    </p>
                                </div>
                                <Link
                                    v-else
                                    :href="
                                        pollNavigationUrl(poll.linked_poll.id)
                                    "
                                    class="min-w-0 rounded-xl px-3 py-2.5 transition hover:bg-white/70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:hover:bg-zinc-800/60"
                                >
                                    <p
                                        class="flex items-center justify-between gap-1 text-base font-bold text-zinc-700 dark:text-zinc-200"
                                    >
                                        <span>Juego&nbsp;{{ slot }}</span>
                                        <ChevronRight
                                            class="size-4 shrink-0 text-zinc-400"
                                            aria-hidden="true"
                                        />
                                    </p>
                                    <p
                                        class="mt-0.5 flex items-center gap-1.5 text-sm text-zinc-600 dark:text-zinc-400"
                                    >
                                        <span
                                            aria-hidden="true"
                                            class="size-2 shrink-0 rounded-full"
                                            :class="
                                                statusDotClass(
                                                    poll.linked_poll.status,
                                                )
                                            "
                                        />
                                        {{
                                            sessionStatusLabel(poll.linked_poll)
                                        }}
                                    </p>
                                </Link>
                            </template>
                        </div>
                        <p
                            class="mt-2 text-sm text-zinc-600 dark:text-zinc-400"
                        >
                            Cada juego tiene su propia votación.
                        </p>
                    </nav>

                    <section
                        v-if="
                            !poll.linked_poll &&
                            (poll.session_position ||
                                poll.can_add_second_game ||
                                poll.planned_second_game)
                        "
                        aria-label="Información de la sesión"
                        class="mt-4 rounded-2xl border border-violet-200 bg-violet-50 p-4 dark:border-violet-900 dark:bg-violet-950/20"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <p
                                class="text-sm font-black text-brand-ink dark:text-highlight-ink"
                            >
                                {{
                                    poll.session_position ||
                                    poll.planned_second_game
                                        ? `Juego ${poll.session_position ?? 1} de 2`
                                        : 'Votación individual'
                                }}
                            </p>

                            <span
                                v-if="
                                    poll.prepare_second_meetup_game_url ||
                                    (poll.planned_second_game &&
                                        poll.can_add_second_game)
                                "
                                class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                            >
                                Juego 2 pendiente
                            </span>
                        </div>

                        <Link
                            v-if="poll.prepare_second_meetup_game_url"
                            :href="poll.prepare_second_meetup_game_url"
                            class="premium-primary mt-3 inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2.5 text-center text-sm font-bold"
                        >
                            Preparar segunda votación
                        </Link>

                        <template v-else-if="poll.can_add_second_game">
                            <p
                                class="mt-2 text-sm leading-6 text-zinc-700 dark:text-zinc-300"
                            >
                                {{
                                    poll.planned_second_game
                                        ? 'El primer juego está preparado. Falta configurar la segunda votación.'
                                        : 'Puedes añadir una segunda votación independiente antes de abrir esta.'
                                }}
                            </p>

                            <p
                                v-if="poll.planned_second_game"
                                class="mt-2 text-sm font-semibold text-amber-800 dark:text-amber-200"
                            >
                                Prepara el segundo juego antes de abrir el
                                primero. Después de abrirlo, ya no podrás
                                añadirlo.
                            </p>

                            <Link
                                :href="
                                    withPollReturn(
                                        `/polls/create?parent_poll_id=${poll.id}`,
                                    )
                                "
                                class="mt-3 inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2.5 text-sm font-black transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                :class="
                                    poll.planned_second_game
                                        ? 'bg-highlight text-black hover:brightness-95'
                                        : 'border border-violet-300 bg-white text-brand-ink hover:bg-violet-100 dark:border-violet-700 dark:bg-zinc-900 dark:text-violet-200 dark:hover:bg-violet-950'
                                "
                            >
                                {{
                                    poll.planned_second_game
                                        ? 'Preparar juego 2'
                                        : 'Añadir un segundo juego'
                                }}
                            </Link>
                        </template>

                        <p
                            v-else-if="poll.planned_second_game"
                            class="mt-2 text-sm leading-6 text-zinc-600 dark:text-zinc-300"
                        >
                            El segundo juego quedó sin configurar. Esta votación
                            ya no está en borrador, por lo que no se puede
                            añadir una segunda votación a la sesión.
                        </p>
                    </section>

                    <div class="mt-3 flex flex-wrap gap-3">
                        <!-- ESTADO: con dos juegos ya lo muestra el selector. -->

                        <span
                            v-if="!(poll.linked_poll && poll.session_position)"
                            class="rounded-full px-3 py-1 text-sm font-semibold"
                            :class="{
                                'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300':
                                    poll.status === 'draft',

                                'bg-highlight text-black':
                                    poll.status === 'open',

                                'bg-purple-100 text-purple-700 dark:bg-purple-950 dark:text-purple-300':
                                    poll.status === 'closed',
                            }"
                        >
                            {{ statusLabel(poll.status) }}
                        </span>

                        <span
                            class="rounded-full bg-zinc-100 px-3 py-1 text-sm font-semibold whitespace-nowrap text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                        >
                            <UsersRound
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-violet-600 dark:text-violet-300"
                                :stroke-width="2.2"
                                role="img"
                                aria-label="Jugadores"
                            />
                            {{ poll.participants.length }}
                            jugadores
                        </span>

                        <span
                            class="rounded-full bg-zinc-100 px-3 py-1 text-sm font-semibold whitespace-nowrap text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                        >
                            <PlayingCardsFanIcon
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                aria-hidden="true"
                            />
                            {{ poll.candidates.length }}
                            juegos
                        </span>
                        <span
                            v-if="poll.status !== 'closed'"
                            class="rounded-full bg-violet-100 px-3 py-1 text-sm font-semibold text-violet-800 dark:bg-violet-950 dark:text-violet-200"
                        >
                            {{
                                poll.required_vote_count === 3
                                    ? 'Votas 1.ª, 2.ª y 3.ª opción'
                                    : poll.required_vote_count === 1
                                      ? 'Un voto por persona'
                                      : 'Votas 1.ª y 2.ª opción'
                            }}
                        </span>
                    </div>

                    <div
                        v-if="canChangeVotingMode"
                        class="mt-4 flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 sm:flex-row sm:items-end dark:border-zinc-800 dark:bg-zinc-950"
                    >
                        <div class="min-w-0 flex-1">
                            <label
                                for="poll-ranking-mode"
                                class="block text-sm font-bold text-zinc-900 dark:text-zinc-100"
                            >
                                Preferencias por jugador
                            </label>
                            <p
                                class="mt-1 text-xs text-zinc-600 dark:text-zinc-400"
                            >
                                Puedes cambiar la puntuación mientras nadie haya
                                votado.
                            </p>
                            <select
                                id="poll-ranking-mode"
                                v-model.number="selectedRankingSlots"
                                class="mt-2 min-h-11 w-full rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm font-semibold text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                            >
                                <option
                                    v-for="slots in maximumRankingSlots"
                                    :key="slots"
                                    :value="slots"
                                >
                                    {{
                                        slots === 1
                                            ? '1 preferencia · 1 punto'
                                            : slots === 2
                                              ? '2 preferencias · 2 y 1 puntos'
                                              : '3 preferencias · 3, 2 y 1 puntos'
                                    }}
                                </option>
                            </select>
                        </div>

                        <button
                            type="button"
                            :disabled="
                                changingVotingMode ||
                                selectedRankingSlots ===
                                    poll.required_vote_count
                            "
                            class="min-h-11 rounded-xl bg-brand px-5 py-2.5 text-sm font-bold text-white transition hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-40"
                            @click="changeVotingMode"
                        >
                            {{
                                changingVotingMode
                                    ? 'Guardando…'
                                    : 'Guardar puntuación'
                            }}
                        </button>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <span
                            class="text-sm font-semibold text-zinc-500 dark:text-zinc-400"
                        >
                            <LibraryBig
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-violet-600 dark:text-violet-300"
                                :stroke-width="2"
                                aria-hidden="true"
                            />
                            Colecciones:
                        </span>

                        <template v-if="poll.collections.length">
                            <span
                                v-for="collection in poll.collections"
                                :key="collection.id"
                                class="premium-pill max-w-full rounded-full px-3 py-1 text-sm font-semibold wrap-anywhere"
                            >
                                {{ collection.name }}
                            </span>
                        </template>

                        <span
                            v-else
                            class="text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            Sin colección registrada
                        </span>
                    </div>
                </div>

                <!-- ================================================== -->
                <!-- ACCIONES PRINCIPALES                               -->
                <!-- ================================================== -->

                <div class="min-w-0">
                    <details
                        v-if="
                            poll.meetup_id &&
                            poll.meetup_attendance &&
                            (poll.meetup_attendance.confirmed_not_in_poll
                                .length ||
                                poll.meetup_attendance.poll_not_confirmed
                                    .length)
                        "
                        ref="attendanceDifferences"
                        class="mb-3 rounded-xl border border-amber-200 bg-amber-50 px-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200"
                    >
                        <summary
                            class="min-h-11 cursor-pointer py-3 font-semibold"
                        >
                            Revisar diferencias de asistencia
                        </summary>
                        <div class="space-y-2 pb-3 leading-5">
                            <div
                                v-if="
                                    poll.addable_meetup_guests.length &&
                                    !poll.meetup_guest_addition_error
                                "
                            >
                                <p class="font-bold">
                                    Confirmados fuera de la votación
                                </p>
                                <ul class="mt-1 space-y-1">
                                    <li
                                        v-for="guest in poll.addable_meetup_guests"
                                        :key="guest.id"
                                    >
                                        <button
                                            type="button"
                                            :disabled="addingGuest"
                                            class="premium-outline min-h-11 max-w-full rounded-lg px-3 text-left font-semibold wrap-anywhere disabled:opacity-50"
                                            @click="addConfirmedGuest(guest.id)"
                                        >
                                            Añadir a {{ guest.display_name }}
                                        </button>
                                    </li>
                                </ul>
                            </div>
                            <p
                                v-else-if="
                                    poll.meetup_attendance.confirmed_not_in_poll
                                        .length
                                "
                                class="wrap-anywhere"
                            >
                                <strong
                                    >Confirmados fuera de la votación:</strong
                                >
                                {{
                                    poll.meetup_attendance.confirmed_not_in_poll.join(
                                        ', ',
                                    )
                                }}.
                            </p>
                            <template v-if="poll.meetup_guest_addition_error">
                                <p class="font-semibold wrap-anywhere">
                                    {{ poll.meetup_guest_addition_error }}
                                </p>
                                <div class="flex flex-wrap gap-x-4">
                                    <button
                                        v-if="canAddCandidates"
                                        type="button"
                                        class="min-h-11 font-semibold underline underline-offset-2"
                                        @click="findAlternative('expanded')"
                                    >
                                        Buscar otro juego
                                    </button>
                                    <button
                                        v-if="canRemoveCandidates"
                                        type="button"
                                        class="min-h-11 text-left font-semibold underline underline-offset-2"
                                        @click="reviewCandidates('addition')"
                                    >
                                        Revisar juegos candidatos
                                    </button>
                                </div>
                            </template>
                            <div
                                v-if="
                                    poll.meetup_attendance.poll_not_confirmed
                                        .length
                                "
                            >
                                <p class="wrap-anywhere">
                                    <strong
                                        >En la votación sin confirmación
                                        disponible:</strong
                                    >
                                    {{
                                        poll.meetup_attendance.poll_not_confirmed.join(
                                            ', ',
                                        )
                                    }}.
                                </p>
                                <button
                                    v-if="canRemoveParticipants"
                                    type="button"
                                    class="min-h-11 text-left font-semibold underline underline-offset-2"
                                    @click="
                                        showDisclosure(participantsManagement)
                                    "
                                >
                                    Gestionar jugadores
                                </button>
                            </div>
                            <p>
                                La votación conserva los participantes que
                                seleccionaste.
                            </p>
                            <Link
                                :href="`/meetups/${poll.meetup_id}#asistencia`"
                                class="inline-flex min-h-11 items-center font-semibold underline underline-offset-2"
                            >
                                Ir a asistencia
                            </Link>
                        </div>
                    </details>

                    <!-- BORRADOR -->

                    <div
                        v-if="poll.status === 'draft'"
                        class="premium-panel rounded-2xl p-4 sm:p-5"
                    >
                        <p
                            class="text-xs font-black tracking-wide text-zinc-400 uppercase"
                        >
                            Siguiente paso
                        </p>

                        <h2
                            class="mt-1 text-lg font-black text-zinc-900 dark:text-zinc-100"
                        >
                            Abrir la votación
                        </h2>

                        <p
                            class="mt-2 text-sm leading-6 text-zinc-500 dark:text-zinc-400"
                        >
                            Abre la votación para poder compartir el enlace
                            personal de cada jugador.
                        </p>

                        <PollDeadlineControl
                            :poll-id="poll.id"
                            :deadline="poll.voting_deadline"
                            :deadline-label="poll.voting_deadline_label"
                            :deadline-passed="poll.voting_deadline_passed"
                            draft
                        />

                        <button
                            type="button"
                            :disabled="!canOpenPoll || openingPoll"
                            class="mt-5 w-full rounded-xl bg-brand px-5 py-3 font-black text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-40"
                            @click="openPoll"
                        >
                            {{ openingPoll ? 'Abriendo…' : 'Abrir votación' }}
                        </button>

                        <ul
                            v-if="!canOpenPoll"
                            class="mt-3 space-y-1 text-sm font-semibold text-orange-800 dark:text-orange-300"
                        >
                            <li v-if="missingPlayers">
                                <p>
                                    {{
                                        missingPlayers === 1
                                            ? 'Falta 1 jugador.'
                                            : 'Faltan 2 jugadores.'
                                    }}
                                </p>
                                <button
                                    v-if="poll.addable_meetup_guests.length"
                                    type="button"
                                    class="min-h-11 text-left underline underline-offset-2"
                                    @click="
                                        showDisclosure(attendanceDifferences)
                                    "
                                >
                                    Revisar confirmados
                                </button>
                            </li>
                            <li v-if="missingCandidate">
                                Falta añadir un juego.
                            </li>
                            <li
                                v-if="poll.opening_meetup_error"
                                class="wrap-anywhere"
                            >
                                <p>{{ poll.opening_meetup_error }}</p>
                                <Link
                                    v-if="poll.meetup_id"
                                    :href="`/meetups/${poll.meetup_id}`"
                                    class="inline-flex min-h-11 items-center underline underline-offset-2"
                                >
                                    Ir a la quedada
                                </Link>
                            </li>
                            <li
                                v-if="poll.opening_candidate_error"
                                class="wrap-anywhere"
                            >
                                <p>{{ poll.opening_candidate_error }}</p>
                                <div class="flex flex-wrap gap-x-4">
                                    <button
                                        v-if="canAddCandidates"
                                        type="button"
                                        class="min-h-11 text-left underline underline-offset-2"
                                        @click="findAlternative('current')"
                                    >
                                        Buscar juego para
                                        {{ poll.participants_count }} jugadores
                                    </button>
                                    <button
                                        type="button"
                                        class="min-h-11 text-left underline underline-offset-2"
                                        @click="reviewCandidates('opening')"
                                    >
                                        Revisar juegos candidatos
                                    </button>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <!-- ABIERTA -->

                    <div
                        v-if="poll.status === 'open'"
                        class="rounded-2xl border-2 border-highlight bg-white p-5 dark:bg-zinc-950"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h2
                                    class="mt-1 text-lg font-black text-zinc-900 dark:text-zinc-100"
                                >
                                    Votos recibidos
                                </h2>
                            </div>

                            <p
                                class="text-2xl font-black text-brand-ink dark:text-highlight-ink"
                            >
                                {{ votePercentage }}%
                            </p>
                        </div>

                        <!-- PROGRESO -->

                        <div
                            role="progressbar"
                            aria-label="Votos recibidos"
                            :aria-valuenow="votePercentage"
                            :aria-valuetext="`${poll.voted_participants_count} de ${poll.participants_count} han votado`"
                            class="mt-4 h-3 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"
                        >
                            <div
                                class="h-full rounded-full bg-brand motion-safe:transition-[width] dark:bg-highlight"
                                :style="{
                                    width: `${votePercentage}%`,
                                }"
                            />
                        </div>

                        <p
                            aria-live="polite"
                            aria-atomic="true"
                            class="mt-2 text-sm font-semibold text-zinc-600 dark:text-zinc-300"
                        >
                            {{ poll.voted_participants_count }}&nbsp;de
                            {{ poll.participants_count }}&nbsp;han votado
                        </p>

                        <button
                            type="button"
                            :disabled="refreshingVotes"
                            class="mt-2 min-h-11 rounded-xl border border-violet-300 px-3 text-sm font-semibold text-brand-ink hover:bg-violet-50 disabled:opacity-50 dark:border-violet-700 dark:text-violet-200 dark:hover:bg-violet-950"
                            @click="refreshVotes"
                        >
                            {{
                                refreshingVotes
                                    ? 'Actualizando…'
                                    : 'Actualizar votos'
                            }}
                        </button>

                        <div role="status">
                            <p
                                v-if="
                                    poll.participants_count > 0 &&
                                    poll.voted_participants_count ===
                                        poll.participants_count
                                "
                                class="mt-3 text-sm font-semibold text-violet-800 dark:text-violet-200"
                            >
                                Todos han votado. Ya puedes cerrar la votación
                                para ver los resultados.
                            </p>
                        </div>

                        <!-- ENLACES INDIVIDUALES -->

                        <div
                            class="mt-5 rounded-2xl border border-zinc-200 p-3 sm:p-4 dark:border-zinc-800"
                        >
                            <h3
                                ref="participantLinksHeading"
                                tabindex="-1"
                                class="scroll-mt-6 font-bold"
                            >
                                Enlaces individuales para votar
                            </h3>

                            <p
                                class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                            >
                                Envía a cada jugador únicamente su enlace.
                            </p>

                            <div class="mt-4 space-y-3">
                                <!-- Una fila por jugador (buena forma): nombre y
                                     estado a la izquierda, sus acciones a la derecha. -->
                                <div
                                    v-for="participant in poll.participants"
                                    :key="participant.id"
                                    class="@container/vote-link rounded-xl bg-zinc-50 px-3 py-2 dark:bg-zinc-900"
                                >
                                    <div
                                        class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1.5"
                                    >
                                        <div
                                            class="min-w-0 flex-1 basis-[4.5rem]"
                                        >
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
                                                {{
                                                    participant.has_voted
                                                        ? 'Votado'
                                                        : 'Pendiente'
                                                }}
                                            </p>
                                        </div>

                                        <div
                                            v-if="participant.vote_token"
                                            class="flex shrink-0 items-center gap-0.5"
                                        >
                                            <button
                                                type="button"
                                                class="inline-flex size-11 items-center justify-center rounded-xl text-brand-ink hover:bg-brand/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50 dark:text-highlight-ink dark:hover:bg-highlight/10"
                                                :disabled="
                                                    participantLinkPending
                                                "
                                                :title="
                                                    copiedParticipantId ===
                                                    participant.id
                                                        ? 'Copiado'
                                                        : 'Copiar enlace'
                                                "
                                                :aria-label="
                                                    copiedParticipantId ===
                                                    participant.id
                                                        ? `Copiado: enlace de ${participant.display_name}`
                                                        : `Copiar enlace de ${participant.display_name}`
                                                "
                                                @click="
                                                    useParticipantLink(
                                                        participant,
                                                    )
                                                "
                                            >
                                                <Check
                                                    v-if="
                                                        copiedParticipantId ===
                                                        participant.id
                                                    "
                                                    class="size-5"
                                                    aria-hidden="true"
                                                />
                                                <Copy
                                                    v-else
                                                    class="size-5"
                                                    aria-hidden="true"
                                                />
                                            </button>
                                            <a
                                                :href="
                                                    participantVotePath(
                                                        participant.vote_token,
                                                    )
                                                "
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                title="Abrir enlace"
                                                class="inline-flex size-11 items-center justify-center rounded-xl text-brand-ink hover:bg-brand/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-highlight-ink dark:hover:bg-highlight/10"
                                                :aria-label="`Abrir enlace de ${participant.display_name} (nueva pestaña)`"
                                            >
                                                <ExternalLink
                                                    class="size-5"
                                                    aria-hidden="true"
                                                />
                                            </a>
                                            <button
                                                type="button"
                                                class="inline-flex min-h-11 min-w-11 items-center justify-center gap-1.5 rounded-xl bg-brand px-3 text-sm font-semibold whitespace-nowrap text-white hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
                                                :disabled="
                                                    participantLinkPending
                                                "
                                                :aria-label="`Compartir enlace de ${participant.display_name}`"
                                                @click="
                                                    useParticipantLink(
                                                        participant,
                                                        true,
                                                    )
                                                "
                                            >
                                                <Share2
                                                    class="size-4 shrink-0"
                                                    aria-hidden="true"
                                                />
                                                <!-- En el móvil, solo el icono: así el nombre cabe en la fila. -->
                                                <span
                                                    class="hidden @min-[22rem]/vote-link:inline"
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
                                            v-if="
                                                copiedParticipantId ===
                                                participant.id
                                            "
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
                                            No se pudo copiar automáticamente.
                                            Puedes copiar el enlace desde este
                                            campo.
                                        </span>
                                    </p>
                                    <input
                                        v-if="
                                            manualParticipantLink?.participantId ===
                                            participant.id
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

                        <!-- PLAZO -->
                        <PollDeadlineControl
                            :poll-id="poll.id"
                            :deadline="poll.voting_deadline"
                            :deadline-label="poll.voting_deadline_label"
                            :deadline-passed="poll.voting_deadline_passed"
                        />

                        <!-- CERRAR -->

                        <button
                            ref="closePollButton"
                            type="button"
                            :disabled="!canClosePoll || closingPoll"
                            class="mt-4 w-full rounded-xl border border-red-200 px-5 py-3 font-bold text-red-600 transition enabled:hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-red-900 dark:enabled:hover:bg-red-950/30"
                            @click="closePoll"
                        >
                            Cerrar votación
                        </button>
                        <div
                            v-if="!canClosePoll"
                            class="mt-2 text-sm text-zinc-600 dark:text-zinc-400"
                        >
                            <p>
                                Podrás cerrarla cuando haya al menos un voto
                                completo.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div
                v-if="pollError"
                ref="pollErrorAlert"
                role="alert"
                tabindex="-1"
                class="mt-5 rounded-2xl border border-red-200 bg-red-50 p-4 text-red-700 dark:border-red-900 dark:bg-red-950/20 dark:text-red-300"
            >
                <p class="font-bold">No se ha podido realizar la acción</p>

                <p class="mt-1 text-sm">
                    {{ pollError }}
                </p>
            </div>

            <!-- Con la votación cerrada, lo primero es el resultado. -->
            <!-- ================================================== -->
            <!-- RESULTADOS                                         -->
            <!-- ================================================== -->

            <section v-if="poll.status === 'closed'" class="mt-8 sm:mt-10">
                <div class="mb-6">
                    <p class="font-semibold text-brand-ink">RESULTADOS</p>

                    <h2
                        class="mt-1 text-2xl font-bold text-zinc-900 dark:text-zinc-100"
                        ref="resultsHeading"
                        tabindex="-1"
                    >
                        Clasificación final
                    </h2>

                    <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                        <template v-if="poll.required_vote_count === 3">
                            Primera opción: 3 puntos. Segunda: 2. Tercera: 1. En
                            caso de empate se comparan las primeras y después
                            las segundas opciones.
                        </template>
                        <template
                            v-else-if="
                                poll.single_choice || poll.ranking_slots === 1
                            "
                        >
                            Un voto por persona.
                        </template>
                        <template v-else>
                            Primera opción: 2 puntos. Segunda opción: 1 punto.
                            En caso de empate se priorizan las primeras
                            opciones.
                        </template>
                    </p>
                </div>

                <!-- Con un empate sin resolver, primero el aviso y sus botones:
                     compartir un empate antes de resolverlo no sirve de mucho. -->
                <div class="flex flex-col">
                    <div
                        v-if="results.length"
                        class="mb-5"
                        :class="{ 'order-last': unresolvedTie }"
                    >
                        <div class="grid gap-2 sm:flex sm:flex-wrap">
                            <button
                                type="button"
                                class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold disabled:opacity-60 sm:w-auto"
                                :class="
                                    unresolvedTie
                                        ? 'premium-outline'
                                        : 'premium-primary'
                                "
                                :disabled="sharingResults || loadingResultCover"
                                @click="shareResults"
                            >
                                <Share2
                                    class="size-4 shrink-0"
                                    :stroke-width="2.2"
                                    aria-hidden="true"
                                />
                                <span>{{
                                    loadingResultCover
                                        ? 'Preparando imagen…'
                                        : sharingResults
                                          ? 'Compartiendo…'
                                          : 'Compartir resultado'
                                }}</span>
                            </button>
                            <button
                                v-if="resultLink"
                                type="button"
                                class="premium-outline inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold disabled:opacity-60"
                                :disabled="sharingResults"
                                @click="copyResultLink"
                            >
                                <Copy
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                Copiar enlace de resultados
                            </button>
                        </div>
                        <p
                            class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
                        >
                            El mensaje incluye la clasificación y un enlace a
                            los tutoriales.
                        </p>
                        <p
                            role="status"
                            class="text-sm text-zinc-600 dark:text-zinc-300"
                        >
                            {{ resultShareMessage }}
                        </p>
                        <textarea
                            v-if="manualResultText !== null"
                            ref="resultTextArea"
                            :value="manualResultText"
                            aria-label="Texto para copiar"
                            class="mt-2 w-full rounded-xl border border-zinc-300 p-3 text-sm dark:border-zinc-700"
                            rows="5"
                            readonly
                            @focus="
                                ($event.target as HTMLTextAreaElement).select()
                            "
                        />
                    </div>

                    <div
                        v-if="results.length && poll.status === 'closed'"
                        class="mb-5"
                    >
                        <div
                            v-if="poll.has_clear_winner"
                            class="rounded-2xl border border-lime-200 bg-[#F7FAED] p-5 text-zinc-900 shadow-sm dark:border-lime-900 dark:bg-lime-950/30 dark:text-zinc-100"
                        >
                            <p
                                class="inline-flex items-center gap-2 rounded-full border border-lime-300 bg-lime-100 px-3 py-1.5 text-xs font-black text-lime-950 uppercase dark:border-lime-700 dark:bg-lime-900/60 dark:text-lime-100"
                            >
                                <Trophy
                                    class="size-4 shrink-0"
                                    :stroke-width="2.2"
                                    aria-hidden="true"
                                />
                                Ganador
                            </p>

                            <p class="mt-3 text-xl font-black break-words">
                                {{ results[0].game.name }}
                            </p>
                            <p
                                v-if="secondPreferenceTieBreak"
                                class="mt-2 text-sm font-semibold text-lime-900 dark:text-lime-200"
                            >
                                Desempate resuelto por más segundas opciones ({{
                                    secondPreferenceTieBreak.winnerSecondVotes
                                }}
                                frente a
                                {{
                                    secondPreferenceTieBreak.nextBestSecondVotes
                                }}).
                            </p>
                        </div>

                        <div
                            v-else-if="finalTieBreakWinner"
                            class="rounded-2xl border border-lime-200 bg-[#F7FAED] p-5 text-zinc-900 dark:border-lime-900 dark:bg-lime-950/30 dark:text-zinc-100"
                        >
                            <p class="font-black">
                                🏆 Ganador definitivo tras desempate
                            </p>
                            <p class="mt-2 text-xl font-black break-words">
                                {{ finalTieBreakWinner.game_name }}
                            </p>
                            <p class="mt-2 text-sm">
                                <template
                                    v-if="finalTieBreakWinner.method === 'draw'"
                                >
                                    Ganador elegido por sorteo tras persistir el
                                    empate ({{ finalTieBreakWinner.votes }}
                                    votos).
                                </template>
                                <template v-else>
                                    Ganó la ronda adicional con
                                    {{ finalTieBreakWinner.votes }}
                                    {{
                                        finalTieBreakWinner.votes === 1
                                            ? 'voto'
                                            : 'votos'
                                    }}.
                                </template>
                                La clasificación original se conserva.
                            </p>
                            <Link
                                v-if="poll.tie_break_poll"
                                :href="
                                    pollNavigationUrl(poll.tie_break_poll.id)
                                "
                                class="mt-3 inline-flex min-h-11 items-center text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                            >
                                Ver resultados del desempate
                            </Link>
                        </div>

                        <div
                            v-else
                            class="rounded-2xl bg-orange-100 p-5 text-orange-900 dark:bg-orange-950/30 dark:text-orange-200"
                        >
                            <p class="font-black">
                                🤝 Empate en primera posición
                            </p>

                            <p class="mt-2 text-sm font-bold break-words">
                                {{
                                    results
                                        .filter((result) => result.is_top_tie)
                                        .map((result) => result.game.name)
                                        .join(' · ')
                                }}
                            </p>

                            <p class="mt-1 text-sm">
                                {{
                                    poll.single_choice ||
                                    poll.ranking_slots === 1
                                        ? 'Hay varios juegos con el mismo número de votos.'
                                        : 'Hay varios juegos con los mismos puntos y el mismo número de primeras y segundas opciones.'
                                }}
                            </p>

                            <p
                                v-if="poll.tie_break_outcome"
                                class="mt-3 text-sm font-semibold"
                            >
                                {{
                                    pendingTieBreakMessage(
                                        poll.tie_break_outcome,
                                    )
                                }}
                            </p>

                            <div v-if="poll.can_create_tie_break" class="mt-4">
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-4 py-3 text-sm font-bold text-white transition-colors hover:bg-brand-hover disabled:opacity-60 sm:w-auto"
                                    :disabled="creatingTieBreak"
                                    @click="createTieBreak"
                                >
                                    {{
                                        creatingTieBreak
                                            ? 'Preparando desempate…'
                                            : 'Crear votación de desempate'
                                    }}
                                </button>
                                <p class="mt-2 text-xs">
                                    Solo participarán los juegos empatados. Los
                                    votos originales se conservarán.
                                </p>
                            </div>

                            <Link
                                v-else-if="poll.tie_break_poll"
                                :href="
                                    pollNavigationUrl(poll.tie_break_poll.id)
                                "
                                class="mt-4 inline-flex min-h-11 items-center rounded-xl bg-brand px-4 py-3 text-sm font-bold text-white hover:bg-brand-hover"
                            >
                                Ver desempate ({{
                                    statusLabel(poll.tie_break_poll.status)
                                }})
                            </Link>

                            <div v-if="poll.can_draw_tie_break" class="mt-4">
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-4 py-3 text-sm font-bold text-white hover:bg-brand-hover sm:w-auto"
                                    @click="drawDialogOpen = true"
                                >
                                    Sortear ganador definitivo
                                </button>
                                <p class="mt-2 text-xs">
                                    El sorteo será entre los juegos empatados en
                                    primer lugar.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="results.length" class="space-y-4">
                    <article
                        v-for="result in results"
                        :key="result.candidate_id"
                        class="poll-premium-card group flex flex-col gap-4 rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-violet-500/30 hover:border-violet-400 hover:shadow-lg hover:shadow-violet-500/10 motion-safe:hover:-translate-y-0.5 max-sm:grid max-sm:grid-cols-[2.5rem_4rem_minmax(0,1fr)] max-sm:items-center max-sm:gap-3 max-sm:p-3 sm:flex-row sm:items-center dark:border-zinc-800 dark:bg-zinc-950 dark:hover:border-violet-500"
                    >
                        <!-- POSICIÓN -->

                        <div
                            class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full text-xl font-black max-sm:h-10 max-sm:w-10 max-sm:text-base"
                            :class="{
                                'bg-highlight text-black': result.is_winner,

                                'bg-orange-100 text-orange-800':
                                    result.is_top_tie,

                                'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200':
                                    !result.is_winner && !result.is_top_tie,
                            }"
                        >
                            <span v-if="result.is_winner"> 🥇 </span>

                            <span v-else-if="result.is_top_tie"> 🤝 </span>

                            <span v-else>
                                {{ result.rank }}
                            </span>
                        </div>

                        <!-- PORTADA -->

                        <div
                            class="premium-cover h-24 w-24 shrink-0 overflow-hidden rounded-xl max-sm:h-20 max-sm:w-16"
                        >
                            <img
                                v-if="
                                    result.game.image_url &&
                                    !failedGameImageIds.includes(result.game.id)
                                "
                                :src="result.game.image_url"
                                :alt="result.game.name"
                                class="h-full w-full object-contain p-1 transition-transform duration-300 motion-safe:group-hover:scale-[1.04]"
                                loading="lazy"
                                @error="markGameImageFailed(result.game.id)"
                            />

                            <div
                                v-else
                                class="flex h-full flex-col items-center justify-center gap-1 text-xs text-zinc-500 dark:text-zinc-400"
                            >
                                <span aria-hidden="true"
                                    ><PlayingCardsFanIcon
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                        aria-hidden="true"
                                /></span>
                                <span>Sin portada</span>
                            </div>
                        </div>

                        <!-- INFO -->

                        <div class="flex-1 max-sm:min-w-0">
                            <h3
                                class="text-lg font-bold max-sm:text-base max-sm:leading-snug"
                            >
                                <Link
                                    :href="`/games/${result.game.id}?poll_return=${encodeURIComponent(page.url)}`"
                                    class="rounded text-zinc-900 transition-colors hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 dark:hover:text-violet-300"
                                >
                                    {{ result.game.name }}
                                </Link>
                            </h3>

                            <p
                                v-if="resultExpansion(result.candidate_id)"
                                class="mt-1 text-sm font-semibold text-brand-ink dark:text-violet-300"
                            >
                                <BuildingComplexPlus
                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                    :stroke-width="2"
                                    aria-hidden="true"
                                />
                                {{ resultExpansion(result.candidate_id)?.name }}
                            </p>

                            <p
                                v-if="!poll.single_choice"
                                class="mt-2 text-sm text-zinc-500 max-sm:mt-1 max-sm:text-xs dark:text-zinc-400"
                            >
                                🥇
                                {{ result.first_votes }}
                                primeras · 🥈
                                {{ result.second_votes }}
                                segundas
                                <template v-if="poll.required_vote_count === 3">
                                    · 🥉 {{ result.third_votes }} terceras
                                </template>
                            </p>

                            <!-- En móvil, los puntos acompañan al título en vez de ocupar otra fila. -->
                            <p
                                class="mt-1 flex items-baseline gap-1.5 sm:hidden"
                            >
                                <span
                                    class="text-xl font-black text-brand-ink dark:text-highlight-ink"
                                    >{{ result.points }}</span
                                >
                                <span
                                    class="text-xs font-semibold text-zinc-500 dark:text-zinc-400"
                                    >{{
                                        poll.single_choice ||
                                        poll.ranking_slots === 1
                                            ? result.points === 1
                                                ? 'voto'
                                                : 'votos'
                                            : 'puntos'
                                    }}</span
                                >
                            </p>
                        </div>

                        <!-- PUNTOS -->

                        <div class="max-sm:hidden sm:text-right">
                            <p
                                class="text-3xl font-black text-brand-ink dark:text-highlight-ink"
                            >
                                {{ result.points }}
                            </p>

                            <p
                                class="text-xs font-semibold text-zinc-500 dark:text-zinc-400"
                            >
                                {{
                                    poll.single_choice ||
                                    poll.ranking_slots === 1
                                        ? result.points === 1
                                            ? 'voto'
                                            : 'votos'
                                        : 'puntos'
                                }}
                            </p>
                        </div>
                    </article>
                </div>

                <p
                    v-else
                    class="mt-5 rounded-2xl border border-dashed border-zinc-300 p-6 text-center text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                >
                    No hay votos registrados.
                </p>

                <!-- PARTIDAS REALMENTE JUGADAS -->

                <div
                    v-if="poll.plays.length"
                    class="premium-panel mt-6 rounded-2xl p-4 sm:p-5"
                >
                    <p
                        class="text-sm font-bold tracking-wide text-brand-ink uppercase"
                    >
                        <PlayingCardsFanIcon
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                            aria-hidden="true"
                        />
                        {{
                            poll.plays.length === 1
                                ? 'Partida registrada'
                                : 'Partidas registradas'
                        }}
                    </p>

                    <div class="mt-4 space-y-3">
                        <div
                            v-for="play in poll.plays"
                            :key="play.id"
                            class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-900"
                        >
                            <Link
                                :href="`/games/${play.game.id}?poll_return=${encodeURIComponent(page.url)}`"
                                class="font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                            >
                                {{ play.game.name }} →
                            </Link>

                            <p
                                v-if="play.expansion"
                                class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                            >
                                <BuildingComplexPlus
                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                    :stroke-width="2"
                                    aria-hidden="true"
                                />
                                {{ play.expansion.name }}
                            </p>

                            <p
                                class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                            >
                                <CalendarHeart
                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-lime-700 dark:text-highlight-ink"
                                    :stroke-width="2.2"
                                    aria-hidden="true"
                                />
                                {{ formatPlayedDate(play.played_at) }}
                            </p>

                            <p
                                v-if="play.players.length"
                                class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                            >
                                <UsersRound
                                    class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                                    :stroke-width="2.2"
                                    role="img"
                                    aria-label="Jugadores"
                                />
                                {{
                                    play.players
                                        .map((player) => player.name)
                                        .join(', ')
                                }}
                            </p>

                            <div v-if="play.team_result" class="mt-2">
                                <PlayTeamResultBadge
                                    :result="play.team_result"
                                />
                            </div>
                            <p
                                v-else-if="
                                    play.players.some(
                                        (player) => player.is_winner,
                                    )
                                "
                                class="mt-2 inline-flex flex-wrap items-center gap-1.5 text-sm font-semibold text-amber-700 dark:text-amber-300"
                            >
                                <Trophy
                                    class="h-4 w-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{
                                    play.players.filter(
                                        (player) => player.is_winner,
                                    ).length > 1
                                        ? 'Ganaron:'
                                        : 'Ganó:'
                                }}
                                {{
                                    play.players
                                        .filter((player) => player.is_winner)
                                        .map((player) => player.name)
                                        .join(', ')
                                }}
                            </p>

                            <Link
                                :href="
                                    fromMeetup
                                        ? `/plays/${play.id}/edit?from=meetup`
                                        : `/plays/${play.id}/edit?from=poll&back=${encodeURIComponent(fromHistory ? '/plays' : backToPolls)}`
                                "
                                class="mt-3 inline-block text-sm font-semibold text-brand-ink hover:underline dark:text-highlight-ink"
                            >
                                <span
                                    class="inline-flex items-center justify-center gap-1.5"
                                    ><PencilSparklesIcon
                                        class="h-4 w-4 shrink-0 text-violet-500 dark:text-highlight-ink"
                                    />Editar registro</span
                                >
                            </Link>
                        </div>
                    </div>
                </div>

                <!-- TODAVÍA NO REGISTRADA -->

                <div v-else-if="poll.original_poll" class="mt-8">
                    <Link
                        :href="pollNavigationUrl(poll.original_poll.id)"
                        class="inline-flex min-h-11 items-center rounded-xl bg-brand px-5 py-2.5 font-bold text-white hover:bg-brand-hover"
                    >
                        Volver a la votación original para registrar la partida
                    </Link>
                </div>

                <div v-else class="mt-8">
                    <Link
                        :href="
                            withPollReturn(`/polls/${poll.id}/register-play`)
                        "
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand px-5 py-2.5 font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        <PlayingCardsFanIcon
                            class="size-5 shrink-0 text-highlight-ink"
                            aria-hidden="true"
                        />
                        Registrar partida
                    </Link>
                </div>
            </section>

            <!-- ================================================== -->
            <!-- PARTICIPANTES                                      -->
            <!-- ================================================== -->

            <section v-if="poll.status !== 'open'" class="mt-10">
                <h2
                    ref="participantsHeading"
                    tabindex="-1"
                    class="premium-heading scroll-mt-20 text-xl font-bold"
                >
                    Jugadores
                </h2>

                <div
                    v-if="poll.participants.length"
                    class="mt-4 flex flex-wrap gap-2"
                >
                    <span
                        v-for="participant in poll.participants"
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

                        <span
                            v-if="participant.has_voted"
                            class="ml-2 font-bold"
                        >
                            ✓ Votado
                        </span>
                    </span>
                </div>

                <details
                    v-if="canRemoveParticipants"
                    ref="participantsManagement"
                    class="premium-panel mt-3 rounded-xl px-3 text-sm"
                >
                    <summary class="min-h-11 cursor-pointer py-3 font-semibold">
                        Gestionar jugadores del borrador
                    </summary>
                    <ul class="space-y-2 pb-3">
                        <li
                            v-for="participant in poll.participants"
                            :key="participant.id"
                        >
                            <button
                                type="button"
                                :disabled="removingParticipant"
                                class="premium-outline min-h-11 max-w-full rounded-lg px-3 text-left font-semibold wrap-anywhere disabled:opacity-50"
                                :id="`remove-draft-participant-${participant.id}`"
                                @click="selectParticipantToRemove(participant)"
                            >
                                Quitar a {{ participant.display_name }}
                            </button>
                        </li>
                    </ul>
                    <div
                        v-if="participantToRemove"
                        ref="removalConfirmation"
                        tabindex="-1"
                        class="space-y-2 border-t border-red-200 py-3 dark:border-red-900"
                    >
                        <p class="font-semibold wrap-anywhere">
                            ¿Retirar a {{ participantToRemove.display_name }} de
                            esta votación?
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="premium-outline min-h-11 rounded-lg px-3 font-semibold"
                                :disabled="removingParticipant"
                                @click="cancelParticipantRemoval"
                            >
                                Cancelar
                            </button>
                            <button
                                type="button"
                                class="min-h-11 rounded-lg bg-red-700 px-3 font-semibold text-white disabled:opacity-50"
                                :disabled="removingParticipant"
                                @click="removeDraftParticipant"
                            >
                                Confirmar retirada
                            </button>
                        </div>
                    </div>
                </details>
            </section>

            <!-- ================================================== -->
            <!-- CANDIDATOS                                         -->
            <!-- ================================================== -->

            <section class="mt-10">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2
                        id="candidatos"
                        ref="candidatesHeading"
                        tabindex="-1"
                        class="premium-heading scroll-mt-20 text-xl font-bold"
                    >
                        {{
                            candidateReview
                                ? 'Juegos incompatibles'
                                : 'Juegos candidatos'
                        }}
                    </h2>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-if="candidateReview"
                            type="button"
                            class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                            @click="reviewCandidates(null)"
                        >
                            Ver todos los juegos
                        </button>
                        <button
                            v-if="canAddCandidates"
                            ref="addCandidateButton"
                            type="button"
                            class="rounded-xl border border-brand px-4 py-2 text-sm font-bold text-brand-ink transition hover:bg-violet-50 dark:border-highlight dark:text-highlight-ink dark:hover:bg-zinc-900"
                            :aria-expanded="addCandidateOpen"
                            @click="toggleCandidateSearch"
                        >
                            {{ addCandidateOpen ? 'Cerrar' : '+ Añadir juego' }}
                        </button>
                    </div>
                </div>

                <p
                    v-if="
                        canAddCandidates &&
                        (poll.meetup_guest_addition_error ||
                            poll.opening_candidate_error) &&
                        poll.candidates.length === 1
                    "
                    class="premium-metadata mt-2 text-sm"
                >
                    Añade otro juego antes de quitar el último candidato.
                </p>
                <p
                    v-if="candidateError"
                    ref="candidateErrorAlert"
                    tabindex="-1"
                    class="mt-2 text-sm font-semibold text-red-600 dark:text-red-300"
                    role="alert"
                >
                    {{ candidateError }}
                </p>

                <div
                    v-if="canAddCandidates && addCandidateOpen"
                    class="mt-4 rounded-2xl border border-violet-300 bg-violet-50/60 p-4 dark:border-violet-900 dark:bg-violet-950/20"
                >
                    <label
                        ref="candidateSearchLabel"
                        for="candidate-search"
                        tabindex="-1"
                        class="block scroll-mt-20 text-sm font-bold"
                    >
                        {{ candidateSearchLabelText }}
                    </label>
                    <button
                        v-if="candidateSearchContext === 'expanded'"
                        type="button"
                        class="min-h-11 text-sm font-semibold text-brand-ink underline underline-offset-2 dark:text-highlight-ink"
                        @click="candidateSearchContext = null"
                    >
                        Quitar filtro de jugadores
                    </button>
                    <input
                        id="candidate-search"
                        v-model="candidateQuery"
                        type="search"
                        autocomplete="off"
                        placeholder="Escribe el nombre del juego…"
                        class="mt-2 w-full rounded-xl border border-zinc-300 bg-white px-3 py-3 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                    />
                    <label
                        v-if="
                            hasCandidateSuggestions ||
                            openSuggestedCandidates ||
                            suggestedCandidatesOnly
                        "
                        class="mt-1 inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm font-bold"
                    >
                        <input
                            v-model="suggestedCandidatesOnly"
                            type="checkbox"
                            class="size-4 accent-brand"
                        />
                        Solo juegos sugeridos
                    </label>
                    <div
                        ref="candidateResults"
                        class="mt-3 max-h-56 space-y-2 overflow-y-auto sm:max-h-80"
                    >
                        <p
                            v-if="!canSearchCandidates"
                            class="text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            Escribe dos caracteres o un número para buscar un
                            juego.
                        </p>
                        <div
                            v-for="game in visibleCandidateGames"
                            :key="game.id"
                            class="flex items-center justify-between gap-3 rounded-xl bg-white p-2 dark:bg-zinc-900"
                        >
                            <div class="min-w-0 text-sm font-semibold">
                                <span class="wrap-anywhere">{{
                                    game.name
                                }}</span>
                                <p
                                    v-if="
                                        poll.game_suggestions[game.id]?.length
                                    "
                                    class="mt-1 text-xs wrap-anywhere text-violet-800 dark:text-violet-200"
                                >
                                    Propuesto por
                                    {{
                                        poll.game_suggestions[game.id].join(
                                            ', ',
                                        )
                                    }}
                                </p>
                                <p
                                    v-if="!game.in_poll_collections"
                                    class="mt-1 text-xs text-zinc-600 dark:text-zinc-400"
                                >
                                    Al añadirlo se incluirá también su
                                    colección.
                                </p>
                            </div>
                            <button
                                type="button"
                                :disabled="
                                    addingCandidateId !== null ||
                                    refreshingVotes
                                "
                                class="shrink-0 rounded-lg bg-brand px-3 py-2 text-xs font-bold text-white disabled:opacity-50"
                                :aria-label="`Añadir ${game.name}`"
                                :data-candidate-id="game.id"
                                @click="addCandidate(game.id)"
                            >
                                {{
                                    addingCandidateId === game.id
                                        ? 'Añadiendo…'
                                        : 'Añadir'
                                }}
                            </button>
                        </div>
                        <p
                            v-if="
                                canSearchCandidates &&
                                !matchingCandidateGames.length
                            "
                            class="text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            <template
                                v-if="
                                    suggestedCandidatesOnly &&
                                    !hasCandidateSearch
                                "
                            >
                                No quedan propuestas para añadir con los
                                jugadores actuales.
                            </template>
                            <template
                                v-else-if="
                                    candidateSearchContext &&
                                    !hasCandidateSearch
                                "
                            >
                                No hay más juegos compatibles en las colecciones
                                de esta votación.
                            </template>
                            <template v-else
                                >No hay juegos disponibles con esa
                                búsqueda.</template
                            >
                        </p>
                    </div>
                    <button
                        v-if="remainingCandidates > 0"
                        type="button"
                        :disabled="
                            refreshingVotes || addingCandidateId !== null
                        "
                        class="premium-outline mt-3 min-h-11 rounded-xl px-3 text-sm font-bold disabled:opacity-50"
                        @click="showMoreCandidates"
                    >
                        Mostrar más juegos ({{ remainingCandidates }})
                    </button>
                    <p class="mt-3 text-xs text-zinc-600 dark:text-zinc-400">
                        ¿Todavía no tienes el juego en tu colección?
                        <a
                            href="/games/create"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-bold text-brand-ink underline dark:text-highlight-ink"
                        >
                            Añadir juego a la colección
                        </a>
                        Después recarga esta votación para incluirlo, si
                        pertenece a sus colecciones.
                    </p>
                </div>
                <p
                    v-else-if="poll.status === 'open' && !canAddCandidates"
                    class="mt-2 text-sm text-zinc-500 dark:text-zinc-400"
                >
                    Ya hay votos recibidos. Para respetar las elecciones, no se
                    pueden añadir más candidatos.
                </p>

                <div
                    v-if="poll.candidates.length"
                    class="mt-4 grid gap-3 @min-[32rem]/poll:mt-5 @min-[32rem]/poll:grid-cols-2 @min-[32rem]/poll:gap-5 @min-[50rem]/poll:grid-cols-3"
                >
                    <article
                        v-for="candidate in visibleCandidates"
                        :key="candidate.id"
                        class="poll-premium-card group relative flex cursor-pointer overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-violet-500/30 hover:border-violet-400 hover:shadow-lg hover:shadow-violet-500/10 motion-safe:hover:-translate-y-0.5 @min-[32rem]/poll:block dark:border-zinc-800 dark:bg-zinc-950 dark:hover:border-violet-500"
                    >
                        <a
                            :href="`/games/${candidate.game.id}/edit?poll_return=${encodeURIComponent(page.url)}`"
                            target="_blank"
                            rel="noopener noreferrer"
                            :aria-label="`Editar ${candidate.game.name} en otra pestaña`"
                            class="absolute inset-0 z-10 rounded-2xl focus-visible:outline-2 focus-visible:outline-offset-[-3px] focus-visible:outline-brand"
                        />
                        <!-- PORTADA -->

                        <div
                            v-if="
                                candidate.game.image_url &&
                                !failedGameImageIds.includes(candidate.game.id)
                            "
                            class="premium-cover relative m-3 mr-0 flex aspect-[4/5] w-20 shrink-0 items-center justify-center self-start rounded-xl p-1 @min-[32rem]/poll:m-0 @min-[32rem]/poll:aspect-[4/3] @min-[32rem]/poll:w-auto @min-[32rem]/poll:rounded-none @min-[32rem]/poll:p-3"
                        >
                            <img
                                :src="candidate.game.image_url"
                                :alt="candidate.game.name"
                                class="h-full w-full object-contain transition-transform duration-300 motion-safe:group-hover:scale-[1.03]"
                                loading="lazy"
                                @error="markGameImageFailed(candidate.game.id)"
                            />
                        </div>

                        <div
                            v-else
                            class="premium-cover premium-metadata m-3 mr-0 flex aspect-[4/5] w-20 shrink-0 flex-col items-center justify-center gap-2 self-start rounded-xl @min-[32rem]/poll:m-0 @min-[32rem]/poll:aspect-[4/3] @min-[32rem]/poll:w-auto @min-[32rem]/poll:rounded-none"
                        >
                            <span class="text-3xl" aria-hidden="true"
                                ><PlayingCardsFanIcon
                                    class="inline-block size-6 shrink-0 align-[-0.14em] text-violet-600 @min-[32rem]/poll:mr-1 @min-[32rem]/poll:size-8 dark:text-violet-300"
                                    aria-hidden="true"
                            /></span>
                            <span
                                class="sr-only text-sm font-medium @min-[32rem]/poll:not-sr-only"
                                >Sin portada</span
                            >
                        </div>

                        <div class="min-w-0 flex-1 p-3 @min-[32rem]/poll:p-5">
                            <h3
                                class="premium-heading text-lg leading-snug font-bold @min-[32rem]/poll:text-xl"
                            >
                                {{ candidate.game.name }}
                            </h3>
                            <p
                                v-if="
                                    poll.game_suggestions[candidate.game.id]
                                        ?.length
                                "
                                class="mt-1 text-xs font-semibold wrap-anywhere text-violet-800 dark:text-violet-200"
                            >
                                Propuesto por
                                {{
                                    poll.game_suggestions[
                                        candidate.game.id
                                    ].join(', ')
                                }}
                            </p>

                            <p
                                v-if="
                                    poll.opening_incompatible_candidate_ids.includes(
                                        candidate.id,
                                    )
                                "
                                class="mt-2 text-sm font-semibold text-amber-800 dark:text-amber-200"
                            >
                                Aforo incompatible con el grupo actual
                            </p>
                            <p
                                v-else-if="
                                    poll.addition_incompatible_candidate_ids.includes(
                                        candidate.id,
                                    )
                                "
                                class="mt-2 text-sm font-semibold text-amber-800 dark:text-amber-200"
                            >
                                Aforo incompatible si añades un jugador
                            </p>

                            <!-- IDEALES -->

                            <div
                                v-if="candidate.game.ideal_player_counts.length"
                                class="mt-2 flex flex-wrap gap-1.5 @min-[32rem]/poll:mt-3 @min-[32rem]/poll:gap-2"
                            >
                                <span
                                    v-for="number in candidate.game
                                        .ideal_player_counts"
                                    :key="number"
                                    class="rounded-full bg-highlight px-3 py-1 text-xs font-bold text-black"
                                >
                                    Ideal a
                                    {{ number }}
                                </span>
                            </div>

                            <!-- DATOS -->

                            <div
                                class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-sm text-zinc-500 @min-[32rem]/poll:mt-4 @min-[32rem]/poll:block @min-[32rem]/poll:space-y-2 dark:text-zinc-400"
                            >
                                <p>
                                    <UsersRound
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                                        :stroke-width="2.2"
                                        role="img"
                                        aria-label="Jugadores"
                                    />
                                    {{ candidate.game.min_players }}–{{
                                        candidate.game.max_players
                                    }}
                                    jugadores
                                </p>

                                <p v-if="candidate.game.min_playtime !== null">
                                    <HourglassCog
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#1D4ED8] dark:text-highlight-ink"
                                        :stroke-width="2.2"
                                        role="img"
                                        aria-label="Duración"
                                    />
                                    {{
                                        candidate.game.max_playtime !== null &&
                                        candidate.game.max_playtime !==
                                            candidate.game.min_playtime
                                            ? `${candidate.game.min_playtime}–${candidate.game.max_playtime}`
                                            : candidate.game.min_playtime
                                    }}
                                    min
                                </p>

                                <p v-if="candidate.game.complexity !== null">
                                    <BrainCog
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-[#BE185D] dark:text-[#F9A8D4]"
                                        :stroke-width="2.2"
                                        role="img"
                                        aria-label="Complejidad"
                                    />
                                    {{ candidate.game.complexity }}
                                    / 5
                                </p>

                                <p>
                                    <GameModeIcons
                                        :modes="[candidate.game.game_mode]"
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em]"
                                    />
                                    {{ modeLabel(candidate.game.game_mode) }}
                                </p>
                            </div>

                            <!-- ================================== -->
                            <!-- EXPANSIÓN PREVISTA                 -->
                            <!-- ================================== -->

                            <div
                                v-if="candidate.expansion"
                                class="mt-5 rounded-xl border border-violet-200 bg-violet-50 p-4 dark:border-violet-900 dark:bg-violet-950/30"
                            >
                                <p
                                    class="text-sm font-bold text-brand-ink dark:text-violet-300"
                                >
                                    <BuildingComplexPlus
                                        class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                                        :stroke-width="2"
                                        aria-hidden="true"
                                    />
                                    Expansión prevista
                                </p>

                                <p
                                    class="mt-1 font-semibold text-zinc-800 dark:text-zinc-100"
                                >
                                    {{ candidate.expansion.name }}
                                </p>
                            </div>

                            <!-- NOTA -->

                            <div
                                v-if="candidate.note"
                                class="mt-4 rounded-xl bg-zinc-100 p-4 text-sm dark:bg-zinc-900"
                            >
                                <p class="flex items-center gap-2 font-bold">
                                    <NotebookPen
                                        class="size-5 shrink-0 text-highlight-ink"
                                        aria-hidden="true"
                                    />
                                    <span>Para esta partida</span>
                                </p>

                                <p
                                    class="mt-1 text-zinc-600 dark:text-zinc-300"
                                >
                                    {{ candidate.note }}
                                </p>
                            </div>

                            <details
                                v-if="canRemoveCandidates"
                                class="relative z-20 mt-4 cursor-default rounded-lg border border-red-200 px-3 text-sm text-red-700 dark:border-red-900 dark:text-red-300"
                            >
                                <summary
                                    :aria-label="`Quitar ${candidate.game.name} del borrador`"
                                    class="min-h-11 cursor-pointer py-3 font-semibold"
                                >
                                    Quitar del borrador
                                </summary>
                                <p class="pb-2">
                                    Se retirará de los candidatos de esta
                                    votación.
                                </p>
                                <button
                                    type="button"
                                    :disabled="removingCandidate"
                                    class="mb-3 min-h-11 rounded-lg bg-red-700 px-3 font-semibold text-white disabled:opacity-50"
                                    @click="removeDraftCandidate(candidate.id)"
                                >
                                    Confirmar retirada
                                </button>
                            </details>
                        </div>
                    </article>
                </div>
            </section>

            <details
                v-if="poll.redo"
                class="mt-8 rounded-2xl border border-zinc-200 px-4 dark:border-zinc-800"
            >
                <summary
                    class="premium-metadata min-h-11 cursor-pointer py-3 text-sm font-semibold"
                >
                    Otras opciones
                </summary>
                <div class="space-y-3 pb-4">
                    <p
                        v-if="poll.redo.block_reason"
                        class="text-sm text-zinc-600 dark:text-zinc-400"
                    >
                        <span class="font-bold">No se puede rehacer:</span>
                        {{ poll.redo.block_reason }}
                    </p>
                    <template v-else>
                        <p
                            class="text-sm leading-6 text-zinc-700 dark:text-zinc-300"
                        >
                            Rehacer borra esta votación, con sus juegos y votos,
                            y te lleva a la quedada para prepararla de nuevo. La
                            quedada y sus invitados no cambian.
                        </p>
                        <label
                            v-if="poll.redo.requires_word"
                            class="block text-sm font-semibold"
                        >
                            Escribe ELIMINAR para confirmar.
                            <input
                                v-model="redoConfirmation"
                                type="text"
                                autocomplete="off"
                                autocapitalize="characters"
                                spellcheck="false"
                                placeholder="ELIMINAR"
                                :disabled="redoingPoll"
                                class="mt-2 min-h-12 w-full rounded-xl border border-input bg-background px-3 text-base focus-visible:ring-2 focus-visible:ring-red-500"
                            />
                        </label>
                        <button
                            type="button"
                            :disabled="!canRedoPoll"
                            class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-red-300 px-3 text-sm font-bold text-red-700 hover:bg-red-50 disabled:opacity-50 sm:w-auto dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950/40"
                            @click="redoPoll"
                        >
                            <RotateCcw class="size-4" aria-hidden="true" />
                            {{ redoingPoll ? 'Borrando…' : 'Rehacer votación' }}
                        </button>
                    </template>
                </div>
            </details>

            <ScrollToTopProgress
                :remember-position="false"
                :hide-on-mobile="addCandidateOpen"
                compact-on-mobile
            />
        </div>
        <Dialog v-model:open="closePollDialogOpen">
            <DialogContent
                class="sm:max-w-md"
                @close-auto-focus="restoreClosePollFocus"
            >
                <DialogHeader>
                    <div
                        class="mx-auto mb-1 flex h-14 w-14 items-center justify-center rounded-2xl bg-purple-100 text-2xl sm:mx-0 sm:mb-3 dark:bg-purple-950"
                        aria-hidden="true"
                    >
                        🗳️
                    </div>

                    <DialogTitle class="text-xl font-black">
                        ¿Cerrar la votación?
                    </DialogTitle>

                    <DialogDescription class="pt-2 text-sm leading-6">
                        Confirma que quieres finalizar la votación y mostrar sus
                        resultados.
                    </DialogDescription>
                </DialogHeader>

                <p
                    v-if="refreshingVotes"
                    role="status"
                    class="text-sm font-semibold text-zinc-600 dark:text-zinc-300"
                >
                    Comprobando los votos recibidos…
                </p>

                <!-- TODAVÍA QUEDAN PERSONAS POR VOTAR -->
                <div
                    v-else-if="pendingParticipants.length > 0"
                    class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                >
                    <p class="font-bold">⚠️ Hay votos pendientes</p>

                    <p class="mt-2">
                        Todavía
                        {{
                            pendingParticipants.length === 1
                                ? 'falta 1 persona'
                                : `faltan ${pendingParticipants.length} personas`
                        }}
                        por votar.
                    </p>

                    <p class="mt-2">
                        Si cierras ahora la votación, esas personas ya no podrán
                        participar.
                    </p>
                </div>

                <!-- TODOS HAN VOTADO -->
                <div
                    v-else
                    class="rounded-xl border border-purple-200 bg-purple-50 p-4 text-sm leading-6 text-purple-900 dark:border-purple-900 dark:bg-purple-950/40 dark:text-purple-200"
                >
                    <p class="font-bold">✓ ¡Todos han votado!</p>

                    <p class="mt-2">
                        Puedes cerrar la votación para conocer los resultados.
                    </p>
                </div>

                <p
                    v-if="closePollError"
                    role="alert"
                    class="text-sm font-semibold text-red-700 dark:text-red-300"
                >
                    {{ closePollError }}
                </p>

                <DialogFooter class="mt-3 gap-2 sm:gap-3">
                    <button
                        type="button"
                        :disabled="closingPoll"
                        class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold transition hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        @click="closePollDialogOpen = false"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        :disabled="
                            !canClosePoll || closingPoll || refreshingVotes
                        "
                        class="rounded-xl bg-brand px-5 py-3 font-bold text-white transition hover:bg-brand-hover disabled:cursor-not-allowed disabled:opacity-50"
                        @click="confirmClosePoll"
                    >
                        {{ closingPoll ? 'Cerrando...' : 'Cerrar votación' }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="drawDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="text-xl font-black">
                        ¿Sortear el ganador definitivo?
                    </DialogTitle>
                    <DialogDescription class="pt-2 text-sm leading-6">
                        La ronda de desempate sigue empatada. Se elegirá
                        aleatoriamente uno de los juegos empatados en primera
                        posición y el resultado quedará registrado. No podrás
                        repetir el sorteo desde la aplicación.
                    </DialogDescription>
                </DialogHeader>

                <p
                    v-if="drawTieBreakError"
                    role="alert"
                    class="text-sm font-semibold text-red-700 dark:text-red-300"
                >
                    {{ drawTieBreakError }}
                </p>

                <DialogFooter class="mt-3 gap-2 sm:gap-3">
                    <button
                        type="button"
                        :disabled="drawingTieBreak"
                        class="min-h-11 rounded-xl border border-zinc-300 px-5 py-3 font-semibold dark:border-zinc-700"
                        @click="drawDialogOpen = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        :disabled="drawingTieBreak"
                        class="min-h-11 rounded-xl bg-brand px-5 py-3 font-bold text-white disabled:opacity-50"
                        @click="confirmTieBreakDraw"
                    >
                        {{
                            drawingTieBreak
                                ? 'Realizando sorteo…'
                                : 'Confirmar sorteo'
                        }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
