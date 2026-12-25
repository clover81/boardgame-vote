<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PhotoHero from '@/components/PhotoHero.vue';
import { Plus, SearchX, Vote } from '@lucide/vue';
import { useListFilters } from '@/composables/useListFilters';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';
import { CalendarPlus } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { computed, nextTick, ref } from 'vue';

import { Head, Link, router, usePage } from '@inertiajs/vue3';

import InvitedMeetups from '@/components/InvitedMeetups.vue';
import type { InvitedMeetup } from '@/components/InvitedMeetups.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import RollingDicesIcon from '@/components/icons/RollingDicesIcon.vue';
import PollDeleteDialog from '@/components/polls/PollDeleteDialog.vue';
import PollGroupCard from '@/components/polls/PollGroupCard.vue';
import PollListFilters from '@/components/polls/PollListFilters.vue';
import PollListStatusTabs from '@/components/polls/PollListStatusTabs.vue';
import PollSingleCard from '@/components/polls/PollSingleCard.vue';
import { groupPollList } from '@/lib/poll-list';
import type {
    PollListCollection,
    PollListFilters as Filters,
    PollListPoll as Poll,
    PollListStatusFilter as StatusFilter,
} from '@/types/poll-list';

const props = withDefaults(
    defineProps<{
        polls: Poll[];

        collections?: PollListCollection[];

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

const allPollGroups = computed(() => groupPollList(props.polls));

const pollGroups = computed(() => {
    if (statusFilter.value === 'all') return allPollGroups.value;

    return allPollGroups.value.filter((group) =>
        group.polls.some((poll) => poll.status === statusFilter.value),
    );
});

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

let deleteTrigger: HTMLElement | null = null;
let deleteFallbackId: number | undefined;

// El botón de la votación borrada desaparece: el foco pasa a la siguiente.
const restoreDeleteFocus = (event: Event) => {
    event.preventDefault();

    const target = deleteTrigger?.isConnected
        ? deleteTrigger
        : (document.getElementById(`poll-card-link-${deleteFallbackId}`) ??
          pollListHeading.value);

    target?.focus({ preventScroll: true });
    deleteTrigger = null;
    deleteFallbackId = undefined;
};

const requestPollDeletion = (poll: Poll, event?: MouseEvent) => {
    if (deletingPollId.value !== null) {
        return;
    }

    if (poll.delete_block_reason !== null) {
        toast.info('No se puede eliminar todavía', {
            description: poll.delete_block_reason,
        });

        return;
    }

    deleteTrigger = (event?.currentTarget as HTMLElement | null) ?? null;
    const visible = pollGroups.value.flatMap((group) => group.polls);
    const index = visible.findIndex((item) => item.id === poll.id);
    deleteFallbackId = visible[index + 1]?.id ?? visible[index - 1]?.id;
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
                    ? 'Vota a qué jugar en cada sesión.'
                    : 'Elegid a qué jugar en cada sesión.'
            "
            :kicker="guestOnly ? 'Grupo' : 'Organizar'"
            :icon="Vote"
        />

        <!-- Sin ninguna votación, el aviso vacío ya ofrece «Nueva votación»:
             ni el botón repetido, ni pestañas a cero, ni buscador. -->
        <div
            v-if="!guestOnly && !hasNoPolls"
            class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <Link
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
            hint="Votaciones de sesiones a las que te han invitado."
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
                <span>¿Quieres organizar tú una sesión de juegos?</span>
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
            <PollListStatusTabs
                v-if="!hasNoPolls"
                :status="statusFilter"
                :total="polls.length"
                :counts="statusCounts"
                @select="selectStatus"
            />

            <!-- ================================================== -->
            <!-- FILTROS                                            -->
            <!-- ================================================== -->

            <PollListFilters
                v-if="!hasNoPolls"
                v-model:search="search"
                v-model:collection-id="collectionId"
                :collections="collections"
                :filter-status="filterStatus"
                :filtered-count="filteredCount"
                :has-active-filters="hasActiveFilters"
                @search-input="scheduleSearch"
                @flush="flushScheduledFilters"
                @apply="applyFilters"
                @clear="clearFilters"
            />

            <!-- ================================================== -->
            <!-- VOTACIONES                                         -->
            <!-- ================================================== -->

            <div
                v-if="pollGroups.length"
                class="mt-4 space-y-3 sm:mt-6 sm:space-y-4"
            >
                <template v-for="group in pollGroups" :key="group.key">
                    <PollGroupCard
                        v-if="group.kind !== 'single'"
                        :group="group"
                        :deleting="deletingPollId !== null"
                        :list-return="withPollListReturn"
                        :list-url="pollListUrl"
                        :status-filter="statusFilter"
                        @leave="cancelScheduledFilters"
                        @remember="rememberPoll"
                        @delete="requestPollDeletion"
                    />

                    <PollSingleCard
                        v-for="poll in group.kind === 'single'
                            ? group.polls
                            : []"
                        :key="poll.id"
                        :poll="poll"
                        :deleting="deletingPollId !== null"
                        :list-return="withPollListReturn"
                        @leave="cancelScheduledFilters"
                        @remember="rememberPoll"
                        @delete="requestPollDeletion"
                    />
                </template>
            </div>

            <!-- SIN RESULTADOS -->

            <EmptyState
                v-if="filterStatus === 'idle' && filteredCount === 0"
                :class="hasNoPolls ? 'mt-4' : 'mt-8'"
                :filtered="!hasNoPolls"
                :icon="hasNoPolls ? Vote : SearchX"
                :title="
                    hasNoPolls
                        ? 'Todavía no hay votaciones'
                        : 'No hay votaciones que coincidan'
                "
                :text="
                    hasNoPolls
                        ? 'Elige juegos de tu colección y que tus amigos voten a cuál jugar.'
                        : 'Prueba con otras palabras o elimina alguno de los filtros aplicados.'
                "
            >
                <Link
                    v-if="hasNoPolls"
                    :href="withPollListReturn('/polls/create')"
                    class="premium-primary inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-5 text-sm font-bold"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    Nueva votación
                </Link>
            </EmptyState>
        </template>
        <PollDeleteDialog
            v-model:open="deleteDialogOpen"
            v-model:confirmation="deletionConfirmation"
            :poll="pollToDelete"
            :requires-word="requiresDeletionWord"
            :can-confirm="canConfirmDeletion"
            :deleting="deletingPollId !== null"
            @confirm="confirmPollDeletion"
            @close-auto-focus="restoreDeleteFocus"
        />

        <ScrollToTopProgress
            :position-context="pollPositionContext"
            @position-restored="restorePoll"
            compact-on-mobile
        />
    </div>
</template>
