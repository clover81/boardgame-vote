<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Sun, Moon, Utensils, RefreshCw, ChartNoAxesColumn } from '@lucide/vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import MeetupGameSuggestions from '@/components/MeetupGameSuggestions.vue';
import { Toaster } from '@/components/ui/sonner';
import AccountHomeLink from '@/components/AccountHomeLink.vue';
import { pushDescription } from '@/lib/push-copy';
import GuestAccountCta from '@/components/GuestAccountCta.vue';
import PushOptIn from '@/components/PushOptIn.vue';
import MeetupJourney from '@/components/MeetupJourney.vue';
import MeetupJourneyPlays from '@/components/MeetupJourneyPlays.vue';
import MeetupCalendarLinks from '@/components/meetup-public/MeetupCalendarLinks.vue';
import MeetupGroupAttendance from '@/components/meetup-public/MeetupGroupAttendance.vue';
import MeetupInviteHeader from '@/components/meetup-public/MeetupInviteHeader.vue';
import MeetupPersonalLink from '@/components/meetup-public/MeetupPersonalLink.vue';
import MeetupPlayedWishlist from '@/components/meetup-public/MeetupPlayedWishlist.vue';
import MeetupResponseForm from '@/components/meetup-public/MeetupResponseForm.vue';
import MeetupSavedResponse from '@/components/meetup-public/MeetupSavedResponse.vue';
import MeetupSchedule from '@/components/meetup-public/MeetupSchedule.vue';
import MeetupWaitingNotice from '@/components/meetup-public/MeetupWaitingNotice.vue';
import { focusWasLost } from '@/lib/focus';
import { meetupDateLabel } from '@/lib/meetup-public';
import type {
    MeetupJourney as Journey,
    MeetupJourneyView,
    PlayedWishlist,
} from '@/types/meetup-journey';
import type {
    MeetupActivity,
    MeetupAnswer as Answer,
    MeetupAttendanceProgress,
    MeetupOwnResponse as OwnResponse,
} from '@/types/meetup-public';

const props = defineProps<{
    meetup: {
        name: string;
        starts_on: string;
        first_game_time: string | null;
        has_second_game: boolean;
        second_game_time: string | null;
        has_dinner: boolean;
        dinner_time: string | null;
        description: string | null;
        status: string;
        accepting_responses: boolean;
        response_deadline: string | null;
    };
    responseVersion: string;
    ownResponse: OwnResponse;
    hasResponded: boolean;
    attendanceProgress: MeetupAttendanceProgress | null;
    suggestionSlots: {
        slot: number;
        game_ids: number[];
        save_url: string | null;
    }[];
    responseUrl: string;
    calendarUrl: string | null;
    googleCalendarUrl: string | null;
    personalLink: string | null;
    journey?: Journey | null;
    journeyView?: MeetupJourneyView | null;
    playedWishlist?: PlayedWishlist | null;
}>();

const viewMode = computed(() => props.journeyView?.mode ?? 'attendance');

const editing = ref(!props.hasResponded);
const savedResponse = ref<InstanceType<typeof MeetupSavedResponse> | null>(
    null,
);
const responseForm = ref<InstanceType<typeof MeetupResponseForm> | null>(null);
const networkError = ref('');
const refreshingProgress = ref(false);
const savingProposals = ref(false);
const loadingProposalCatalog = ref(false);
const proposalsBusy = computed(
    () => savingProposals.value || loadingProposalCatalog.value,
);
const progressMessage = ref('');
const refreshSource = ref<'attendance' | 'suggestions'>('attendance');

// El botón de actualizar de las propuestas se desactiva mientras trabaja:
// al terminar, devolverle el foco (el de la asistencia lo hace su panel).
const suggestionsRefreshButton = ref<HTMLButtonElement | null>(null);

const refreshProgress = (source: 'attendance' | 'suggestions') => {
    if (refreshingProgress.value || proposalsBusy.value || form.processing)
        return;

    refreshingProgress.value = true;
    refreshSource.value = source;
    progressMessage.value = '';
    router.reload({
        only: [
            'meetup',
            'ownResponse',
            'responseVersion',
            'hasResponded',
            'attendanceProgress',
            'suggestionSlots',
            'calendarUrl',
            'googleCalendarUrl',
        ],
        onSuccess: () => {
            progressMessage.value = 'Asistencia actualizada.';
        },
        onNetworkError: () => {
            progressMessage.value = 'No se ha podido actualizar la asistencia.';
            return false;
        },
        onFinish: async () => {
            refreshingProgress.value = false;

            if (source !== 'suggestions') return;
            await nextTick();
            if (focusWasLost()) {
                suggestionsRefreshButton.value?.focus({ preventScroll: true });
            }
        },
    });
};

const form = useForm({
    response_version: props.responseVersion,
    first_game: props.ownResponse?.first_game ?? (null as Answer),
    second_game: props.ownResponse?.second_game ?? (null as Answer),
    dinner: props.ownResponse?.dinner ?? (null as Answer),
    comment: props.ownResponse?.comment ?? '',
});

const page = usePage();
const flash = computed(
    () =>
        (page.props.flash as
            | { success?: string | null; error?: string | null }
            | undefined) ?? {},
);
const justSaved = computed(
    () => flash.value.success === 'Tu respuesta está guardada.',
);
const pushAfterResponse = computed(
    () => viewMode.value === 'attendance' && props.meetup.accepting_responses,
);

// El aviso de notificaciones va debajo de lo principal: de la respuesta
// guardada mientras se puede confirmar y de «Así fue la partida» al final.
const pushBelowContent = computed(
    () => pushAfterResponse.value || viewMode.value === 'play',
);

const showSavedResponse = computed(
    () =>
        props.hasResponded &&
        (!editing.value || !props.meetup.accepting_responses),
);

const activities = computed<MeetupActivity[]>(() =>
    [
        {
            key: 'first_game' as const,
            label: 'Primera partida',
            icon: Sun,
            time: props.meetup.first_game_time,
            visible: true,
        },
        {
            key: 'second_game' as const,
            label: 'Segunda partida',
            icon: Moon,
            time: props.meetup.second_game_time,
            visible: props.meetup.has_second_game,
        },
        {
            key: 'dinner' as const,
            label: '¿Te quedas a cenar?',
            icon: Utensils,
            time: props.meetup.dinner_time,
            visible: props.meetup.has_dinner,
        },
    ].filter((activity) => activity.visible),
);

const dateLabel = computed(() => meetupDateLabel(props.meetup.starts_on));

const answeredCount = computed(
    () =>
        activities.value.filter((activity) => form[activity.key] !== null)
            .length,
);

const ready = computed(
    () =>
        props.meetup.accepting_responses &&
        !form.errors.response_version &&
        activities.value.every((activity) => form[activity.key] !== null),
);

const submit = () => {
    if (
        !ready.value ||
        form.processing ||
        refreshingProgress.value ||
        proposalsBusy.value
    )
        return;

    networkError.value = '';

    form.post(props.responseUrl, {
        preserveState: props.hasResponded ? true : 'errors',
        preserveScroll: 'errors',
        onSuccess: () => {
            editing.value = false;
        },
        onNetworkError: () => {
            networkError.value =
                'No hemos podido confirmar el guardado. Revisa tu conexión y vuelve a intentarlo.';
            return false;
        },
    });
};

const startEditing = async () => {
    form.clearErrors();
    networkError.value = '';
    form.defaults({
        response_version: props.responseVersion,
        first_game: props.ownResponse.first_game,
        second_game: props.ownResponse.second_game,
        dinner: props.ownResponse.dinner,
        comment: props.ownResponse.comment ?? '',
    });
    form.reset();
    editing.value = true;
    await nextTick();
    responseForm.value?.heading?.focus();
};

const cancelEditing = async () => {
    if (form.processing) return;
    form.reset();
    form.clearErrors();
    networkError.value = '';
    editing.value = false;
    await nextTick();
    savedResponse.value?.editButton?.focus();
};
</script>

<template>
    <Head title="Quedadas · Clover" />

    <main class="clover-vote-premium meetup-public min-h-screen text-zinc-900">
        <div
            class="mx-auto box-border w-full max-w-2xl min-w-0 px-3 pt-3 pb-16 sm:px-6 sm:pt-6"
        >
            <AccountHomeLink :url="journey?.account_home_url" />

            <MeetupInviteHeader
                :guest-name="ownResponse.display_name"
                :meetup-name="meetup.name"
                :date-label="dateLabel"
            />

            <!-- Mientras se puede confirmar, el aviso de notificaciones va
                 debajo de la respuesta guardada: primero, apuntarse. -->
            <MeetupJourney
                v-if="journey"
                :journey="journey"
                :hide-push="pushBelowContent"
                class="mt-3"
            />

            <!-- Fase en espera: el organizador aún no ha desbloqueado este paso -->
            <MeetupWaitingNotice
                v-if="viewMode === 'waiting' && journeyView?.waiting"
                :title="journeyView.waiting.title"
                :text="journeyView.waiting.text"
            />

            <template v-else-if="viewMode === 'play' && journeyView">
                <MeetupJourneyPlays :plays="journeyView.plays" />
                <MeetupPlayedWishlist
                    v-if="playedWishlist"
                    :plays="journeyView.plays"
                    :wishlist="playedWishlist"
                />
                <!-- Primero la partida; las propuestas, al final. -->
                <PushOptIn
                    v-if="journey?.push"
                    :public-key="journey.push.public_key"
                    :url="journey.push.url"
                    :description="pushDescription('play')"
                />
                <GuestAccountCta
                    v-if="journey?.account_url"
                    :url="journey.account_url"
                />
                <a
                    v-if="journey?.statistics_url"
                    :href="journey.statistics_url"
                    class="vote-premium-outline mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-violet-200 px-4 text-sm font-bold text-brand-ink"
                >
                    <ChartNoAxesColumn class="size-4" aria-hidden="true" />
                    Ver mis estadísticas
                </a>
            </template>

            <template v-if="viewMode === 'attendance'">
                <MeetupSchedule
                    v-if="
                        meetup.status !== 'cancelled' &&
                        !showSavedResponse &&
                        !meetup.accepting_responses
                    "
                    :activities="activities"
                />

                <div
                    v-if="meetup.status === 'cancelled'"
                    role="status"
                    class="mt-4 rounded-2xl border border-red-200 bg-red-50 p-4 text-red-900"
                >
                    <h2 class="text-lg font-black">Quedada cancelada</h2>
                    <p class="mt-2 text-sm leading-6">
                        El organizador ha cancelado esta reunión. Ya no se
                        admiten nuevas respuestas.
                    </p>
                </div>

                <section
                    v-if="meetup.description"
                    class="vote-premium-panel mt-3 rounded-2xl border bg-white p-3 sm:p-4"
                >
                    <p
                        v-if="meetup.description"
                        class="text-sm leading-6 wrap-anywhere whitespace-pre-line"
                    >
                        {{ meetup.description }}
                    </p>
                </section>

                <p
                    v-if="flash.error"
                    role="alert"
                    class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-900"
                >
                    {{ flash.error }}
                </p>

                <MeetupSavedResponse
                    v-if="showSavedResponse"
                    ref="savedResponse"
                    :activities="activities"
                    :own-response="ownResponse"
                    :just-saved="justSaved"
                    :accepting-responses="meetup.accepting_responses"
                    :cancelled="meetup.status === 'cancelled'"
                    :response-deadline="meetup.response_deadline"
                    :push="pushAfterResponse ? journey?.push : null"
                    @edit="startEditing"
                />

                <MeetupResponseForm
                    v-else-if="meetup.accepting_responses"
                    ref="responseForm"
                    v-model:first-game="form.first_game"
                    v-model:second-game="form.second_game"
                    v-model:dinner="form.dinner"
                    v-model:comment="form.comment"
                    :activities="activities"
                    :has-responded="hasResponded"
                    :response-deadline="meetup.response_deadline"
                    :answered-count="answeredCount"
                    :ready="ready"
                    :processing="form.processing"
                    :busy="refreshingProgress || proposalsBusy"
                    :has-errors="form.hasErrors"
                    :errors="form.errors"
                    :network-error="networkError"
                    @submit="submit"
                    @reload="startEditing"
                    @cancel="cancelEditing"
                />

                <section
                    v-else-if="meetup.status !== 'cancelled'"
                    class="vote-premium-panel mt-4 rounded-2xl border bg-white p-6 text-center"
                >
                    <h2 class="text-xl font-black">Confirmaciones cerradas</h2>
                    <p class="mt-2 text-sm text-zinc-600">
                        Ya no se admiten nuevas respuestas.
                    </p>
                </section>

                <MeetupCalendarLinks
                    v-if="googleCalendarUrl && calendarUrl"
                    :google-url="googleCalendarUrl"
                    :ics-url="calendarUrl"
                />

                <MeetupGroupAttendance
                    v-if="attendanceProgress"
                    :progress="attendanceProgress"
                    :refreshing="refreshingProgress"
                    :disabled="
                        refreshingProgress || proposalsBusy || form.processing
                    "
                    :message="
                        refreshSource === 'attendance' ? progressMessage : ''
                    "
                    @refresh="refreshProgress('attendance')"
                />

                <MeetupGameSuggestions
                    v-if="attendanceProgress && suggestionSlots.length"
                    v-model:saving="savingProposals"
                    v-model:loading="loadingProposalCatalog"
                    :attendance-busy="refreshingProgress || form.processing"
                    :slots="suggestionSlots"
                    :turns="attendanceProgress.turns"
                    :guest-count="attendanceProgress.total"
                >
                    <template #refresh>
                        <button
                            ref="suggestionsRefreshButton"
                            type="button"
                            class="vote-premium-outline inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-violet-200 px-2.5 text-sm font-bold text-brand-ink disabled:opacity-60"
                            :disabled="
                                refreshingProgress ||
                                proposalsBusy ||
                                form.processing
                            "
                            @click="refreshProgress('suggestions')"
                        >
                            <RefreshCw
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{
                                refreshingProgress
                                    ? 'Actualizando…'
                                    : 'Actualizar'
                            }}
                        </button>
                        <p
                            v-if="
                                progressMessage &&
                                refreshSource === 'suggestions'
                            "
                            class="basis-full text-xs text-zinc-600"
                            role="status"
                        >
                            {{ progressMessage }}
                        </p>
                    </template>
                </MeetupGameSuggestions>

                <MeetupPersonalLink
                    v-if="
                        personalLink &&
                        showSavedResponse &&
                        !journey?.account_home_url
                    "
                    :link="personalLink"
                />
            </template>

            <footer
                class="mt-6 text-center text-xs font-semibold text-zinc-500"
            >
                Clover · Buenos juegos, mejor compañía.
            </footer>
        </div>

        <Toaster position="bottom-center" :visible-toasts="2" />

        <ScrollToTopProgress
            :remember-position="false"
            compact-on-mobile
            hide-near-bottom
            :hide-near-bottom-distance="96"
        />
    </main>
</template>
