<script setup lang="ts">
import PhotoHero from '@/components/PhotoHero.vue';
import { Vote } from '@lucide/vue';
import { useListFilters } from '@/composables/useListFilters';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { CalendarHeart, CalendarPlus, ChevronRight } from '@lucide/vue';
import { Trash2, UsersRound } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { computed, nextTick, ref } from 'vue';

import { Head, Link, router, usePage } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import InvitedMeetups from '@/components/InvitedMeetups.vue';
import type { InvitedMeetup } from '@/components/InvitedMeetups.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import RollingDicesIcon from '@/components/icons/RollingDicesIcon.vue';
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

interface Collection {
    id: number;
    name: string;

    is_default?: boolean;
}

type PollStatus = 'draft' | 'open' | 'closed';

interface Poll {
    id: number;
    name: string;
    token: string;

    status: PollStatus;
    session_position: 1 | 2 | null;
    can_prepare_second_game: boolean;
    prepare_second_meetup_game_url: string | null;
    linked_poll_id: number | null;
    linked_poll_status: PollStatus | null;
    tie_break_for_poll_id: number | null;

    participants_count: number;
    candidates_count: number;
    has_registered_play: boolean;
    votes_count: number;
    delete_block_reason: string | null;

    collections?: Collection[];

    created_at: string | null;
    meetup_date: string | null;
    meetup: { id: number; name: string } | null;
}

interface PollGroup {
    key: string;
    /** single: votación suelta; session: dos juegos sin quedada. */
    kind: 'meetup' | 'session' | 'single';
    title: string;
    meetupId: number | null;
    /** Fecha lista para formatDate. */
    date: string | null;
    polls: Poll[];
    pendingSecondGameUrl: string | null;
}

interface Filters {
    collection_id: number | null;

    status: PollStatus | '';

    search: string;
}

const props = withDefaults(
    defineProps<{
        polls: Poll[];

        collections?: Collection[];

        filters?: Filters;

        invitedVotes?: InvitedMeetup[];

        guestOnly?: boolean;
    }>(),
    {
        guestOnly: false,
        collections: () => [],
        invitedVotes: () => [],
        filters: () => ({ collection_id: null, status: '', search: '' }),
    },
);

const page = usePage();

const pollPositionContext = computed(() =>
    JSON.stringify({
        user: page.props.auth.user?.id,
        search: props.filters.search,
        collection: props.filters.collection_id,
        status: props.filters.status,
    }),
);

type StatusFilter = 'all' | PollStatus;

const statusFilter = ref<StatusFilter>(props.filters.status || 'all');

const statusCounts = computed(() => {
    const counts = { draft: 0, open: 0, closed: 0 };
    for (const poll of props.polls) counts[poll.status]++;

    return counts;
});

const filteredCount = computed(() =>
    statusFilter.value === 'all'
        ? props.polls.length
        : statusCounts.value[statusFilter.value],
);

/*
| Una tarjeta por quedada con sus juegos dentro; las votaciones sueltas
| siguen con su propia tarjeta. Un filtro de estado enseña la quedada
| entera si alguno de sus juegos coincide.
*/
const pollOrder = (poll: Poll, all: Poll[]): number => {
    if (poll.tie_break_for_poll_id !== null) {
        const original = all.find(
            (item) => item.id === poll.tie_break_for_poll_id,
        );

        return (original?.session_position ?? 1) * 2 + 1;
    }

    return (poll.session_position ?? 1) * 2;
};

const withoutGameSuffix = (name: string): string =>
    name.replace(/\s*·\s*Juego\s*[12]$/u, '');

const allPollGroups = computed<PollGroup[]>(() => {
    const groups: PollGroup[] = [];
    const byKey = new Map<string, PollGroup>();
    const byId = new Map(props.polls.map((poll) => [poll.id, poll]));

    const groupKey = (poll: Poll, depth = 0): string => {
        if (poll.meetup !== null) return `meetup-${poll.meetup.id}`;

        if (poll.tie_break_for_poll_id !== null && depth < 3) {
            const original = byId.get(poll.tie_break_for_poll_id);

            if (original) {
                const key = groupKey(original, depth + 1);

                if (!key.startsWith('poll-')) return key;
            }
        }

        if (poll.linked_poll_id !== null && poll.session_position === 2) {
            return `session-${poll.linked_poll_id}`;
        }

        if (poll.linked_poll_id !== null && poll.session_position === 1) {
            return `session-${poll.id}`;
        }

        return `poll-${poll.id}`;
    };

    for (const poll of props.polls) {
        const key = groupKey(poll);
        let group = byKey.get(key);

        if (!group) {
            const kind = key.startsWith('meetup-')
                ? 'meetup'
                : key.startsWith('session-')
                  ? 'session'
                  : 'single';

            group = {
                key,
                kind,
                title:
                    kind === 'meetup'
                        ? (poll.meetup?.name ?? poll.name)
                        : withoutGameSuffix(poll.name),
                meetupId: poll.meetup?.id ?? null,
                date: null,
                polls: [],
                pendingSecondGameUrl: null,
            };
            byKey.set(key, group);
            groups.push(group);
        }

        group.polls.push(poll);
        group.date ??= poll.meetup_date
            ? `${poll.meetup_date}T12:00:00`
            : poll.created_at;
        group.pendingSecondGameUrl ??= poll.prepare_second_meetup_game_url;

        // Una sesión toma el nombre de su primer juego.
        if (
            group.kind === 'session' &&
            poll.session_position === 1 &&
            poll.tie_break_for_poll_id === null
        ) {
            group.title = withoutGameSuffix(poll.name);
        }
    }

    for (const group of groups) {
        group.polls.sort(
            (a, b) => pollOrder(a, group.polls) - pollOrder(b, group.polls),
        );
    }

    return groups;
});

const pollGroups = computed(() => {
    if (statusFilter.value === 'all') return allPollGroups.value;

    return allPollGroups.value.filter((group) =>
        group.polls.some((poll) => poll.status === statusFilter.value),
    );
});

const gameLabel = (poll: Poll, group: PollGroup): string => {
    if (poll.tie_break_for_poll_id !== null) {
        const original = group.polls.find(
            (item) => item.id === poll.tie_break_for_poll_id,
        );

        return original?.session_position
            ? `Desempate del juego ${original.session_position}`
            : 'Desempate';
    }

    return poll.session_position
        ? `Juego ${poll.session_position}`
        : 'Votación';
};

const primaryActionLabel = (poll: Poll): string =>
    poll.status === 'closed'
        ? 'Ver resultados'
        : poll.status === 'open'
          ? 'Gestionar votos'
          : 'Ver votación';

const canRegisterPlay = (poll: Poll): boolean =>
    poll.status === 'closed' &&
    !poll.has_registered_play &&
    poll.tie_break_for_poll_id === null;

const hasNoPolls = computed(
    () =>
        props.polls.length === 0 &&
        !props.filters.collection_id &&
        !props.filters.search.trim(),
);

/*
|--------------------------------------------------------------------------
| Filtros
|--------------------------------------------------------------------------
*/

const search = ref(props.filters.search ?? '');

const collectionId = ref<number | null>(props.filters.collection_id);

/*
|--------------------------------------------------------------------------
| Aplicar filtros
|--------------------------------------------------------------------------
*/

const hasActiveFilters = computed(() =>
    Boolean(
        search.value.trim() ||
        collectionId.value ||
        statusFilter.value !== 'all',
    ),
);

const currentFilters = computed(() => ({
    search: search.value.trim() || undefined,
    collection_id: collectionId.value || undefined,
    status: statusFilter.value === 'all' ? undefined : statusFilter.value,
}));

const pollListUrl = computed(() => {
    const filters = new URLSearchParams();

    for (const [key, value] of Object.entries(currentFilters.value)) {
        if (value !== undefined) filters.set(key, String(value));
    }

    return filters.size ? `/polls?${filters}` : '/polls';
});

const withPollListReturn = (path: string) =>
    pollListUrl.value === '/polls'
        ? path
        : `${path}${path.includes('?') ? '&' : '?'}back=${encodeURIComponent(pollListUrl.value)}`;

const pollCardReturnKey = () => `poll-card-return:${page.props.auth.user?.id}`;
const rememberPoll = (event: MouseEvent, pollId: number) =>
    rememberListCard(pollCardReturnKey(), pollListUrl.value, event, pollId);
const restorePoll = () =>
    restoreListCard(pollCardReturnKey(), pollListUrl.value, 'poll-card-link-');

const {
    filterStatus,
    applyFilters,
    scheduleFilters,
    flushScheduledFilters,
    cancelScheduledFilters,
} = useListFilters('/polls', () => currentFilters.value);

const scheduleSearch = (event: Event) => {
    if (event instanceof InputEvent && event.isComposing) return;

    if (search.value.trim() === '') {
        applyFilters();
    } else {
        scheduleFilters(350);
    }
};

const selectStatus = (status: StatusFilter) => {
    if (statusFilter.value === status) return;

    statusFilter.value = status;
    applyFilters();
};

const pollListHeadingHero = ref<InstanceType<typeof PhotoHero> | null>(null);
const pollListHeading = computed(
    () => pollListHeadingHero.value?.heading ?? null,
);

const clearFilters = async () => {
    search.value = '';
    collectionId.value = null;
    statusFilter.value = 'all';
    applyFilters();

    await nextTick();
    pollListHeading.value?.focus({ preventScroll: true });
};

/*
|--------------------------------------------------------------------------
| Estado
|--------------------------------------------------------------------------
*/

const statusLabel = (status: PollStatus): string => {
    if (status === 'draft') {
        return 'Borrador';
    }

    if (status === 'open') {
        return 'Abierta';
    }

    return 'Cerrada';
};

const linkedPollStatusLabel = (poll: Poll): string | null =>
    poll.linked_poll_status ? statusLabel(poll.linked_poll_status) : null;

/*
|--------------------------------------------------------------------------
| Fecha
|--------------------------------------------------------------------------
*/

const pollDateFormatter = new Intl.DateTimeFormat('es-ES', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

const formatDate = (date: string | null): string =>
    date ? pollDateFormatter.format(new Date(date)) : 'Sin fecha';

const pollToDelete = ref<Poll | null>(null);
const deleteDialogOpen = ref(false);
const deletingPollId = ref<number | null>(null);
const deletionConfirmation = ref('');

const requiresDeletionWord = computed(
    () =>
        pollToDelete.value !== null &&
        (pollToDelete.value.status !== 'draft' ||
            pollToDelete.value.votes_count > 0),
);

const canConfirmDeletion = computed(
    () =>
        pollToDelete.value !== null &&
        pollToDelete.value.delete_block_reason === null &&
        deletingPollId.value === null &&
        (!requiresDeletionWord.value ||
            deletionConfirmation.value === 'ELIMINAR'),
);

/** Acciones además de la principal; si no hay ninguna, la principal ocupa toda la fila. */
const secondaryActionCount = (poll: Poll): number =>
    [
        poll.can_prepare_second_game || poll.prepare_second_meetup_game_url,
        poll.tie_break_for_poll_id !== null,
        poll.linked_poll_id,
        poll.status === 'closed' &&
            !poll.has_registered_play &&
            poll.tie_break_for_poll_id === null,
    ].filter(Boolean).length;

const requestPollDeletion = (poll: Poll) => {
    if (deletingPollId.value !== null) {
        return;
    }

    if (poll.delete_block_reason !== null) {
        toast.info('No se puede eliminar todavía', {
            description: poll.delete_block_reason,
        });

        return;
    }

    pollToDelete.value = poll;
    deletionConfirmation.value = '';
    deleteDialogOpen.value = true;
};

const confirmPollDeletion = () => {
    const poll = pollToDelete.value;
    if (!poll || !canConfirmDeletion.value) return;

    cancelScheduledFilters();
    deletingPollId.value = poll.id;

    const filters = new URLSearchParams();

    for (const [key, value] of Object.entries(currentFilters.value)) {
        if (value !== undefined) {
            filters.set(key, String(value));
        }
    }

    const url = filters.size
        ? `/polls/${poll.id}?${filters.toString()}`
        : `/polls/${poll.id}`;

    router.delete(url, {
        data: requiresDeletionWord.value
            ? { confirmation: deletionConfirmation.value }
            : {},
        preserveScroll: true,
        onSuccess: (page) => {
            const remaining = page.props.polls;

            if (
                Array.isArray(remaining) &&
                !remaining.some((item) => item.id === poll.id)
            ) {
                deleteDialogOpen.value = false;
                pollToDelete.value = null;
                deletionConfirmation.value = '';
            }
        },
        onFinish: () => {
            deletingPollId.value = null;
        },
    });
};
</script>

<template>
    <Head title="Votaciones" />

    <AppLayout>
        <div
            class="clover-premium polls-premium poll-list-premium mx-auto w-full max-w-7xl px-4 py-4 sm:px-6 sm:py-6"
        >
            <!-- ================================================== -->
            <!-- CABECERA                                           -->
            <!-- ================================================== -->

            <PhotoHero
                ref="pollListHeadingHero"
                :title="guestOnly ? 'Votaciones' : 'Mis votaciones'"
                :subtitle="
                    guestOnly
                        ? 'Tus votaciones abiertas.'
                        : 'Elegid a qué jugar en cada quedada.'
                "
                kicker="Votaciones · Clover"
                :icon="Vote"
            />

            <div
                class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <Link
                    v-if="!guestOnly"
                    @start="cancelScheduledFilters"
                    :href="withPollListReturn('/polls/create')"
                    class="premium-primary poll-premium-new inline-flex min-h-11 w-full items-center justify-center gap-2.5 rounded-xl px-4 py-2 font-bold motion-safe:hover:-translate-y-0.5 sm:min-h-12 sm:w-auto"
                >
                    <RollingDicesIcon
                        class="poll-list-dice size-7 shrink-0"
                        aria-hidden="true"
                    />
                    <span>Nueva votación</span>
                </Link>
            </div>

            <InvitedMeetups
                class="mt-4 sm:mt-6"
                :meetups="invitedVotes"
                title="Tus votaciones abiertas"
                hint="Votaciones de quedadas a las que te han invitado."
                heading-id="invited-votes-heading"
            />

            <!-- Amigo que no organiza: solo sus votaciones abiertas. -->
            <template v-if="guestOnly">
                <p
                    v-if="!invitedVotes.length"
                    class="mt-4 rounded-2xl border border-border bg-card p-4 text-center text-sm text-muted-foreground"
                >
                    Cuando te inviten a votar, aparecerá aquí.
                </p>
                <p
                    class="mt-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-2xl border border-dashed border-border px-4 py-3 text-sm text-muted-foreground"
                >
                    <span>¿Quieres organizar tú una quedada?</span>
                    <Link
                        href="/meetups/create"
                        class="-my-2 inline-flex min-h-11 items-center gap-1.5 font-bold text-brand-ink dark:text-highlight-ink"
                    >
                        <CalendarPlus class="size-4" aria-hidden="true" />
                        Organizar
                    </Link>
                </p>
            </template>

            <template v-else>
                <div
                    class="poll-list-tabs mt-4 grid grid-cols-4 gap-1.5 rounded-2xl p-1.5 sm:mt-6 sm:flex sm:flex-wrap"
                >
                    <button
                        type="button"
                        :aria-pressed="statusFilter === 'all'"
                        class="poll-list-status flex min-h-14 min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl px-1 py-2 text-xs font-bold whitespace-nowrap transition-colors duration-200 hover:ring-2 hover:ring-violet-300/70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:min-h-11 sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm dark:hover:ring-violet-500/60"
                        :class="
                            statusFilter === 'all'
                                ? 'bg-brand text-white'
                                : 'bg-zinc-100 dark:bg-zinc-900'
                        "
                        @click="selectStatus('all')"
                    >
                        Todas
                        <span class="poll-list-count">{{ polls.length }}</span>
                    </button>

                    <button
                        type="button"
                        :aria-pressed="statusFilter === 'draft'"
                        class="poll-list-status flex min-h-14 min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl px-1 py-2 text-xs font-bold whitespace-nowrap transition-colors duration-200 hover:ring-2 hover:ring-violet-300/70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:min-h-11 sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm dark:hover:ring-violet-500/60"
                        :class="
                            statusFilter === 'draft'
                                ? 'bg-brand text-white'
                                : 'bg-zinc-100 dark:bg-zinc-900'
                        "
                        @click="selectStatus('draft')"
                    >
                        Borradores
                        <span class="poll-list-count">{{
                            statusCounts.draft
                        }}</span>
                    </button>

                    <button
                        type="button"
                        :aria-pressed="statusFilter === 'open'"
                        class="poll-list-status flex min-h-14 min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl px-1 py-2 text-xs font-bold whitespace-nowrap transition-colors duration-200 hover:ring-2 hover:ring-violet-300/70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:min-h-11 sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm dark:hover:ring-violet-500/60"
                        :class="
                            statusFilter === 'open'
                                ? 'bg-highlight text-black'
                                : 'bg-zinc-100 dark:bg-zinc-900'
                        "
                        @click="selectStatus('open')"
                    >
                        Abiertas
                        <span class="poll-list-count">{{
                            statusCounts.open
                        }}</span>
                    </button>

                    <button
                        type="button"
                        :aria-pressed="statusFilter === 'closed'"
                        class="poll-list-status flex min-h-14 min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl px-1 py-2 text-xs font-bold whitespace-nowrap transition-colors duration-200 hover:ring-2 hover:ring-violet-300/70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:min-h-11 sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm dark:hover:ring-violet-500/60"
                        :class="
                            statusFilter === 'closed'
                                ? 'bg-brand text-white'
                                : 'bg-zinc-100 dark:bg-zinc-900'
                        "
                        @click="selectStatus('closed')"
                    >
                        Cerradas
                        <span class="poll-list-count">{{
                            statusCounts.closed
                        }}</span>
                    </button>
                </div>

                <!-- ================================================== -->
                <!-- FILTROS                                            -->
                <!-- ================================================== -->

                <section
                    class="premium-panel mt-3 rounded-2xl p-3 sm:mt-4 sm:p-5"
                >
                    <div class="grid gap-2 sm:gap-3 md:grid-cols-2">
                        <!-- BUSCAR -->

                        <div>
                            <label
                                for="poll-search"
                                class="text-sm font-bold text-zinc-800 max-sm:sr-only dark:text-zinc-200"
                            >
                                Buscar
                            </label>

                            <input
                                id="poll-search"
                                v-model="search"
                                type="search"
                                class="premium-control min-h-11 w-full rounded-xl px-3 py-2.5 sm:mt-1"
                                placeholder="Buscar votación…"
                                @input="scheduleSearch"
                                @keydown.enter="
                                    !$event.isComposing &&
                                    flushScheduledFilters()
                                "
                            />
                        </div>

                        <!-- COLECCIÓN -->

                        <div>
                            <label
                                for="poll-collection"
                                class="text-sm font-bold text-zinc-800 max-sm:sr-only dark:text-zinc-200"
                            >
                                Colección
                            </label>

                            <select
                                id="poll-collection"
                                @change="applyFilters"
                                v-model="collectionId"
                                class="premium-control min-h-11 w-full rounded-xl px-3 py-2.5 sm:mt-1"
                            >
                                <option :value="null">
                                    Todas las colecciones
                                </option>

                                <option
                                    v-for="collection in collections"
                                    :key="collection.id"
                                    :value="collection.id"
                                >
                                    {{ collection.name }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <div
                        class="premium-divider mt-2 flex min-h-8 items-center justify-between border-t pt-2 sm:mt-3"
                    >
                        <p
                            role="status"
                            class="text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            <template v-if="filterStatus === 'pending'">
                                Actualizando votaciones…
                            </template>
                            <template v-else-if="filterStatus === 'idle'">
                                {{ filteredCount }}
                                {{
                                    filteredCount === 1
                                        ? 'votación'
                                        : 'votaciones'
                                }}
                            </template>
                        </p>

                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            class="text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
                            @click="clearFilters"
                        >
                            Limpiar filtros
                        </button>
                    </div>
                    <div
                        v-if="filterStatus === 'failed'"
                        class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1"
                    >
                        <p
                            role="alert"
                            class="text-sm text-red-700 dark:text-red-300"
                        >
                            No se han podido actualizar las votaciones.
                            <template v-if="filteredCount">
                                Sigues viendo los resultados anteriores.
                            </template>
                        </p>
                        <button
                            type="button"
                            class="premium-outline min-h-11 rounded-xl px-3 text-sm font-bold"
                            @click="applyFilters"
                        >
                            Reintentar
                        </button>
                    </div>
                </section>

                <!-- ================================================== -->
                <!-- VOTACIONES                                         -->
                <!-- ================================================== -->

                <div
                    v-if="pollGroups.length"
                    class="mt-4 space-y-3 sm:mt-6 sm:space-y-4"
                >
                    <template v-for="group in pollGroups" :key="group.key">
                        <article
                            v-if="group.kind !== 'single'"
                            class="poll-premium-card rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-5 dark:border-zinc-800 dark:bg-zinc-950"
                        >
                            <header
                                class="flex items-start justify-between gap-3"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="premium-metadata flex items-center gap-1.5 text-xs font-semibold sm:text-sm"
                                    >
                                        <CalendarHeart
                                            class="size-4 shrink-0 text-violet-600 dark:text-[#BBA6FF]"
                                            :stroke-width="2.2"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            group.kind === 'meetup'
                                                ? 'Quedada'
                                                : 'Sesión de dos juegos'
                                        }}</span>
                                        <span
                                            v-if="group.date"
                                            aria-hidden="true"
                                            >·</span
                                        >
                                        <span
                                            v-if="group.date"
                                            class="whitespace-nowrap"
                                            >{{ formatDate(group.date) }}</span
                                        >
                                    </p>
                                    <h2
                                        class="premium-heading mt-1 text-lg font-black tracking-tight break-words sm:text-xl"
                                    >
                                        {{ group.title }}
                                    </h2>
                                </div>
                                <Link
                                    v-if="group.meetupId !== null"
                                    @start="cancelScheduledFilters"
                                    :href="`/meetups/${group.meetupId}`"
                                    class="-mt-1 -mr-1 inline-flex min-h-11 shrink-0 items-center gap-0.5 rounded-xl px-2 text-sm font-bold text-brand-ink hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-highlight-ink dark:hover:bg-violet-950/40"
                                >
                                    Ver quedada
                                    <ChevronRight
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </header>

                            <ul class="mt-3 space-y-2">
                                <li
                                    v-for="poll in group.polls"
                                    :key="poll.id"
                                    class="rounded-xl border border-zinc-200 bg-zinc-50/70 p-3 dark:border-zinc-800 dark:bg-zinc-900/50"
                                >
                                    <div class="flex items-start gap-2">
                                        <div class="min-w-0 flex-1">
                                            <p
                                                class="flex flex-wrap items-center gap-2"
                                            >
                                                <Link
                                                    :id="`poll-card-link-${poll.id}`"
                                                    @start="
                                                        cancelScheduledFilters
                                                    "
                                                    @click="
                                                        rememberPoll(
                                                            $event,
                                                            poll.id,
                                                        )
                                                    "
                                                    :href="
                                                        withPollListReturn(
                                                            `/polls/${poll.id}`,
                                                        )
                                                    "
                                                    class="rounded text-base font-black text-zinc-900 hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 dark:hover:text-violet-300"
                                                >
                                                    {{ gameLabel(poll, group) }}
                                                </Link>
                                                <span
                                                    class="rounded-full px-2.5 py-0.5 text-xs font-black"
                                                    :class="{
                                                        'bg-zinc-200 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300':
                                                            poll.status ===
                                                            'draft',
                                                        'bg-highlight text-black':
                                                            poll.status ===
                                                            'open',
                                                        'bg-purple-100 text-purple-700 dark:bg-purple-950/40 dark:text-purple-300':
                                                            poll.status ===
                                                            'closed',
                                                    }"
                                                >
                                                    {{
                                                        statusLabel(poll.status)
                                                    }}
                                                </span>
                                                <span
                                                    v-if="
                                                        poll.has_registered_play
                                                    "
                                                    class="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-bold text-green-700 dark:bg-green-950/40 dark:text-green-300"
                                                >
                                                    ✓ Partida registrada
                                                </span>
                                            </p>
                                            <p
                                                class="premium-metadata mt-1 text-xs sm:text-sm"
                                            >
                                                <span class="whitespace-nowrap"
                                                    >{{
                                                        poll.participants_count
                                                    }}
                                                    jugadores</span
                                                >
                                                ·
                                                <span class="whitespace-nowrap"
                                                    >{{ poll.candidates_count }}
                                                    {{
                                                        poll.candidates_count ===
                                                        1
                                                            ? 'juego'
                                                            : 'juegos'
                                                    }}</span
                                                >
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            :disabled="deletingPollId !== null"
                                            :aria-disabled="
                                                poll.delete_block_reason !==
                                                null
                                                    ? 'true'
                                                    : undefined
                                            "
                                            :aria-label="
                                                poll.delete_block_reason ===
                                                null
                                                    ? `Eliminar votación ${poll.name}`
                                                    : `No se puede eliminar ${poll.name}: ${poll.delete_block_reason}`
                                            "
                                            :title="
                                                poll.delete_block_reason ??
                                                'Eliminar votación'
                                            "
                                            class="-mt-1.5 -mr-1.5 inline-flex size-11 shrink-0 items-center justify-center rounded-xl transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 disabled:opacity-50"
                                            :class="
                                                poll.delete_block_reason ===
                                                null
                                                    ? 'text-zinc-400 hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40 dark:hover:text-red-300'
                                                    : 'text-zinc-300 hover:bg-zinc-100 dark:text-zinc-600 dark:hover:bg-zinc-800'
                                            "
                                            @click="requestPollDeletion(poll)"
                                        >
                                            <Trash2
                                                class="size-4.5"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>

                                    <div
                                        class="mt-2.5 grid gap-2"
                                        :class="
                                            canRegisterPlay(poll)
                                                ? 'grid-cols-2'
                                                : 'grid-cols-1'
                                        "
                                    >
                                        <Link
                                            @start="cancelScheduledFilters"
                                            @click="
                                                rememberPoll($event, poll.id)
                                            "
                                            :href="
                                                withPollListReturn(
                                                    `/polls/${poll.id}`,
                                                )
                                            "
                                            class="premium-primary inline-flex min-h-11 items-center justify-center rounded-xl px-3 py-2 text-center text-sm font-bold"
                                        >
                                            {{ primaryActionLabel(poll) }}
                                        </Link>
                                        <Link
                                            v-if="canRegisterPlay(poll)"
                                            @start="cancelScheduledFilters"
                                            @click="
                                                rememberPoll($event, poll.id)
                                            "
                                            :href="
                                                withPollListReturn(
                                                    `/polls/${poll.id}/register-play`,
                                                )
                                            "
                                            class="inline-flex min-h-11 items-center justify-center rounded-xl bg-highlight px-2 py-2 text-center text-sm font-black text-black transition hover:brightness-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                        >
                                            Registrar partida
                                        </Link>
                                    </div>
                                </li>

                                <li
                                    v-if="group.pendingSecondGameUrl"
                                    class="flex items-center justify-between gap-3 rounded-xl border border-dashed border-amber-300 p-3 dark:border-amber-800"
                                >
                                    <p class="min-w-0">
                                        <span
                                            class="block text-base font-black text-zinc-900 dark:text-zinc-100"
                                            >Juego 2</span
                                        >
                                        <span
                                            class="text-xs text-amber-900 sm:text-sm dark:text-amber-200"
                                            >Sin preparar</span
                                        >
                                    </p>
                                    <Link
                                        @start="cancelScheduledFilters"
                                        :href="group.pendingSecondGameUrl"
                                        class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-highlight px-3 py-2 text-sm font-black text-black hover:brightness-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                    >
                                        Preparar votación
                                    </Link>
                                </li>
                            </ul>
                        </article>

                        <article
                            v-for="poll in group.kind === 'single'
                                ? group.polls
                                : []"
                            :key="poll.id"
                            class="poll-premium-card group rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm transition-all duration-200 focus-within:ring-2 focus-within:ring-violet-500/30 hover:border-violet-400 hover:shadow-lg hover:shadow-violet-500/10 motion-safe:hover:-translate-y-0.5 sm:p-5 dark:border-zinc-800 dark:bg-zinc-950 dark:hover:border-violet-500"
                        >
                            <div
                                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-5"
                            >
                                <div class="min-w-0">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <div
                                            class="flex basis-full items-start gap-2"
                                        >
                                            <h2
                                                class="premium-heading min-w-0 flex-1 text-lg font-black tracking-tight sm:text-xl"
                                            >
                                                <Link
                                                    :id="`poll-card-link-${poll.id}`"
                                                    @start="
                                                        cancelScheduledFilters
                                                    "
                                                    @click="
                                                        rememberPoll(
                                                            $event,
                                                            poll.id,
                                                        )
                                                    "
                                                    :href="
                                                        withPollListReturn(
                                                            `/polls/${poll.id}`,
                                                        )
                                                    "
                                                    class="inline-block max-w-full rounded break-words text-zinc-900 transition-colors duration-200 hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:text-zinc-100 dark:hover:text-violet-300"
                                                >
                                                    {{ poll.name }}
                                                </Link>
                                            </h2>
                                            <button
                                                type="button"
                                                :disabled="
                                                    deletingPollId !== null
                                                "
                                                :aria-disabled="
                                                    poll.delete_block_reason !==
                                                    null
                                                        ? 'true'
                                                        : undefined
                                                "
                                                :aria-label="
                                                    poll.delete_block_reason ===
                                                    null
                                                        ? `Eliminar votación ${poll.name}`
                                                        : `No se puede eliminar ${poll.name}: ${poll.delete_block_reason}`
                                                "
                                                :title="
                                                    poll.delete_block_reason ??
                                                    'Eliminar votación'
                                                "
                                                class="-mt-1.5 -mr-2 inline-flex size-11 shrink-0 items-center justify-center rounded-xl transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 disabled:opacity-50"
                                                :class="
                                                    poll.delete_block_reason ===
                                                    null
                                                        ? 'text-zinc-400 hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40 dark:hover:text-red-300'
                                                        : 'text-zinc-300 hover:bg-zinc-100 dark:text-zinc-600 dark:hover:bg-zinc-800'
                                                "
                                                @click="
                                                    requestPollDeletion(poll)
                                                "
                                            >
                                                <Trash2
                                                    class="size-4.5"
                                                    aria-hidden="true"
                                                />
                                            </button>
                                        </div>

                                        <span
                                            v-if="
                                                poll.tie_break_for_poll_id !==
                                                null
                                            "
                                            class="rounded-full border border-orange-200 bg-orange-50 px-3 py-1 text-xs font-bold text-orange-900 dark:border-orange-800 dark:bg-orange-950/30 dark:text-orange-200"
                                        >
                                            Ronda de desempate
                                        </span>

                                        <span
                                            v-if="poll.session_position"
                                            class="rounded-full border border-violet-200 bg-violet-50 px-3 py-1 text-xs font-black text-brand-ink dark:border-violet-800 dark:bg-violet-950/40 dark:text-violet-200"
                                        >
                                            Juego {{ poll.session_position }} de
                                            2
                                        </span>

                                        <span
                                            v-if="
                                                poll.can_prepare_second_game ||
                                                poll.prepare_second_meetup_game_url
                                            "
                                            class="rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-bold text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                                        >
                                            Juego 2 pendiente
                                        </span>

                                        <span
                                            class="rounded-full px-3 py-1 text-xs font-black"
                                            :class="{
                                                'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300':
                                                    poll.status === 'draft',

                                                'bg-highlight text-black':
                                                    poll.status === 'open',

                                                'bg-purple-100 text-purple-700 dark:bg-purple-950/40 dark:text-purple-300':
                                                    poll.status === 'closed',
                                            }"
                                        >
                                            {{ statusLabel(poll.status) }}
                                        </span>

                                        <span
                                            v-if="poll.has_registered_play"
                                            class="rounded-full bg-green-100 px-3 py-1 text-xs font-bold text-green-700 dark:bg-green-950/40 dark:text-green-300"
                                        >
                                            ✓ Partida registrada
                                        </span>
                                    </div>

                                    <div
                                        class="premium-metadata mt-3 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs sm:text-sm"
                                    >
                                        <span class="whitespace-nowrap">
                                            <UsersRound
                                                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-brand-ink-soft"
                                                :stroke-width="2.2"
                                                role="img"
                                                aria-label="Jugadores"
                                            />
                                            {{ poll.participants_count }}
                                            jugadores
                                        </span>

                                        <span
                                            class="inline-flex items-center gap-1.5"
                                        >
                                            <PlayingCardsFanIcon
                                                class="size-4 shrink-0 text-violet-600 dark:text-[#BBA6FF]"
                                                aria-hidden="true"
                                            />
                                            {{ poll.candidates_count }}
                                            {{
                                                poll.candidates_count === 1
                                                    ? 'juego'
                                                    : 'juegos'
                                            }}
                                        </span>

                                        <span
                                            class="inline-flex items-center gap-1.5"
                                        >
                                            <CalendarHeart
                                                class="size-4 shrink-0 text-violet-600 dark:text-[#BBA6FF]"
                                                :stroke-width="2.2"
                                                aria-hidden="true"
                                            />
                                            {{
                                                poll.meetup_date
                                                    ? formatDate(
                                                          `${poll.meetup_date}T12:00:00`,
                                                      )
                                                    : formatDate(
                                                          poll.created_at,
                                                      )
                                            }}
                                        </span>
                                    </div>
                                </div>

                                <!-- ACCIONES -->

                                <div
                                    class="poll-list-actions grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-stretch"
                                >
                                    <Link
                                        @start="cancelScheduledFilters"
                                        @click="rememberPoll($event, poll.id)"
                                        :href="
                                            withPollListReturn(
                                                `/polls/${poll.id}`,
                                            )
                                        "
                                        class="premium-primary inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2.5 text-center text-sm font-bold"
                                        :class="
                                            secondaryActionCount(poll) === 1
                                                ? ''
                                                : 'max-sm:col-span-2'
                                        "
                                    >
                                        {{
                                            poll.status === 'closed'
                                                ? 'Ver resultados'
                                                : poll.status === 'open'
                                                  ? 'Gestionar votos'
                                                  : 'Ver votación'
                                        }}
                                    </Link>

                                    <Link
                                        @start="cancelScheduledFilters"
                                        @click="rememberPoll($event, poll.id)"
                                        v-if="
                                            poll.can_prepare_second_game ||
                                            poll.prepare_second_meetup_game_url
                                        "
                                        :href="
                                            poll.prepare_second_meetup_game_url ??
                                            withPollListReturn(
                                                `/polls/create?parent_poll_id=${poll.id}`,
                                            )
                                        "
                                        class="inline-flex min-h-11 items-center justify-center rounded-xl bg-highlight px-2 py-2.5 text-center text-sm font-black text-black transition hover:brightness-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:px-4"
                                    >
                                        Preparar segunda votación
                                    </Link>

                                    <Link
                                        @start="cancelScheduledFilters"
                                        @click="rememberPoll($event, poll.id)"
                                        v-if="
                                            poll.tie_break_for_poll_id !== null
                                        "
                                        :href="
                                            withPollListReturn(
                                                `/polls/${poll.tie_break_for_poll_id}`,
                                            )
                                        "
                                        class="inline-flex min-h-11 items-center justify-center rounded-xl border border-violet-300 px-2 py-2.5 text-center text-sm font-bold text-brand-ink hover:bg-violet-50 sm:px-4 dark:border-violet-700 dark:text-violet-300"
                                    >
                                        Ver votación original
                                    </Link>

                                    <Link
                                        @start="cancelScheduledFilters"
                                        @click="rememberPoll($event, poll.id)"
                                        v-if="poll.linked_poll_id"
                                        :href="
                                            withPollListReturn(
                                                `/polls/${poll.linked_poll_id}`,
                                            )
                                        "
                                        class="premium-outline poll-list-linked inline-flex min-h-11 flex-col items-center justify-center gap-0.5 rounded-xl border border-violet-300 px-2 py-2.5 text-center text-sm font-bold text-brand-ink transition hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:px-4 dark:border-violet-700 dark:text-violet-300 dark:hover:bg-violet-950"
                                    >
                                        <span>{{
                                            poll.session_position === 1
                                                ? 'Ver juego 2'
                                                : 'Ver juego 1'
                                        }}</span>
                                        <span
                                            v-if="linkedPollStatusLabel(poll)"
                                            class="text-xs leading-tight font-medium"
                                        >
                                            {{ linkedPollStatusLabel(poll) }}
                                        </span>
                                    </Link>

                                    <Link
                                        @start="cancelScheduledFilters"
                                        @click="rememberPoll($event, poll.id)"
                                        v-if="
                                            poll.status === 'closed' &&
                                            !poll.has_registered_play &&
                                            poll.tie_break_for_poll_id === null
                                        "
                                        :href="
                                            withPollListReturn(
                                                `/polls/${poll.id}/register-play`,
                                            )
                                        "
                                        class="inline-flex min-h-11 items-center justify-center rounded-xl bg-highlight px-2 py-2.5 text-center text-sm font-black text-black transition-all duration-200 hover:shadow-md hover:brightness-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:px-4"
                                    >
                                        <span>Registrar partida</span>
                                    </Link>
                                </div>
                            </div>
                        </article>
                    </template>
                </div>

                <!-- SIN RESULTADOS -->

                <div
                    v-if="filterStatus === 'idle' && filteredCount === 0"
                    class="mt-8 rounded-2xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700"
                >
                    <p class="text-lg font-black">
                        {{
                            hasNoPolls
                                ? 'Todavía no hay votaciones'
                                : 'No hay votaciones que coincidan'
                        }}
                    </p>

                    <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                        {{
                            hasNoPolls
                                ? 'Crea tu primera votación para elegir a qué jugar.'
                                : 'Prueba con otras palabras o elimina alguno de los filtros aplicados.'
                        }}
                    </p>
                </div>
            </template>
            <Dialog v-model:open="deleteDialogOpen">
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle
                            >¿Eliminar esta votación
                            definitivamente?</DialogTitle
                        >
                        <DialogDescription class="pt-2">
                            Vas a eliminar «{{ pollToDelete?.name }}». Esta
                            acción no se puede deshacer.
                        </DialogDescription>
                    </DialogHeader>

                    <div
                        class="space-y-3 text-sm leading-6 text-zinc-700 dark:text-zinc-300"
                    >
                        <p>
                            Se eliminarán los votos, candidatos y participantes
                            asociados a esta votación.
                        </p>

                        <p
                            v-if="pollToDelete?.votes_count"
                            class="font-semibold text-red-700 dark:text-red-300"
                        >
                            Contiene {{ pollToDelete?.votes_count }}
                            registros de voto, incluidas las preferencias.
                        </p>

                        <p>
                            Los juegos del catálogo, tus jugadores y las
                            partidas registradas se conservarán.
                        </p>

                        <p
                            v-if="pollToDelete?.session_position === 2"
                            class="font-semibold"
                        >
                            La votación del primer juego de la sesión no se
                            eliminará.
                        </p>
                    </div>

                    <div v-if="requiresDeletionWord" class="mt-2">
                        <label
                            for="delete-poll-confirmation"
                            class="block text-sm font-semibold text-zinc-800 dark:text-zinc-200"
                        >
                            Escribe ELIMINAR para confirmar
                        </label>
                        <input
                            id="delete-poll-confirmation"
                            v-model="deletionConfirmation"
                            type="text"
                            autocomplete="off"
                            class="mt-2 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 text-zinc-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                            placeholder="ELIMINAR"
                        />
                    </div>

                    <DialogFooter class="mt-3 gap-2">
                        <button
                            type="button"
                            :disabled="deletingPollId !== null"
                            class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold dark:border-zinc-700"
                            @click="deleteDialogOpen = false"
                        >
                            Cancelar
                        </button>

                        <button
                            type="button"
                            :disabled="!canConfirmDeletion"
                            class="rounded-xl bg-red-600 px-5 py-3 font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                            @click="confirmPollDeletion"
                        >
                            {{
                                deletingPollId !== null
                                    ? 'Eliminando...'
                                    : 'Eliminar definitivamente'
                            }}
                        </button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <ScrollToTopProgress
                :position-context="pollPositionContext"
                @position-restored="restorePoll"
                compact-on-mobile
            />
        </div>
    </AppLayout>
</template>
