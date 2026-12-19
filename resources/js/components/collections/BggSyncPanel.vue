<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

import BggPanelHeader from '@/components/collections/BggPanelHeader.vue';
import BggPreviewPanel from '@/components/collections/BggPreviewPanel.vue';
import BggRemovalReview from '@/components/collections/BggRemovalReview.vue';
import BggRemoveExpansionDialog from '@/components/collections/BggRemoveExpansionDialog.vue';
import BggRemoveGameDialog from '@/components/collections/BggRemoveGameDialog.vue';
import BggSyncControls from '@/components/collections/BggSyncControls.vue';
import BggSyncNotices from '@/components/collections/BggSyncNotices.vue';
import BggSyncStatus from '@/components/collections/BggSyncStatus.vue';
import {
    bggCompletedSyncText,
    bggImportErrorItems as buildBggImportErrorItems,
    bggPanelNeedsAttention,
    bggPreviewDoneText,
    bggStatusLabels,
    bggSyncErrorText,
    bggSyncLocalTime,
    collectionSyncInProgress,
    explainBggError,
    explainBggItemError,
    minutesUntil,
} from '@/lib/bgg-sync';
import type { BggPreview, Collection } from '@/types/collections';

/*
|--------------------------------------------------------------------------
| Sincronización con BGG
|--------------------------------------------------------------------------
*/

const props = defineProps<{
    collections: Collection[];
}>();

// Solo mostramos el selector cuando hay varias colecciones vinculadas a BGG.
const bggCollections = computed(() =>
    props.collections.filter((collection) => Boolean(collection.bgg_username)),
);

// Al recargar durante una sincronización, recuperar la colección activa
// si es inequívoca. No seleccionar una cuenta arbitraria si hay varias.
const initialActiveBggCollections = bggCollections.value.filter(
    collectionSyncInProgress,
);
const bggCollectionId = ref<number | ''>(
    bggCollections.value.length === 1
        ? bggCollections.value[0]!.id
        : initialActiveBggCollections.length === 1
          ? initialActiveBggCollections[0]!.id
          : '',
);
const bggPreview = ref<BggPreview | null>(null);
const bggLoading = ref(false);
let bggPreviewRequest: AbortController | null = null;
const bggError = ref('');
const bggPreviewFeedback = ref('');
const bggTab = ref<'games' | 'expansions'>('games');
const bggPreviewItems = computed(() => bggPreview.value?.[bggTab.value] ?? []);
const bggPanelOpen = ref(false);

const bggSyncing = ref(false);
const bggSyncMessage = ref('');
const bggSyncError = ref('');

const bggRemovalError = ref<{
    kind: 'game' | 'expansion';
    id: number;
    message: string;
} | null>(null);

const revealBggRemovalError = async (
    kind: 'game' | 'expansion',
    id: number,
    message: string,
) => {
    bggRemovalError.value = { kind, id, message };

    await nextTick();

    const alert = document.getElementById(`bgg-removal-error-${kind}-${id}`);

    const details = alert?.closest('details');
    if (details) details.open = true;

    alert?.focus({ preventScroll: true });
    alert?.scrollIntoView({
        behavior: 'auto',
        block: 'center',
    });
};

// Si BGG responde con un error antes de que termine de cerrarse el diálogo,
// el diálogo no debe devolver el foco al botón y quitárselo al aviso.
const keepBggRemovalErrorFocus = (event: Event) => {
    const error = bggRemovalError.value;
    if (!error) return;

    const alert = document.getElementById(
        `bgg-removal-error-${error.kind}-${error.id}`,
    );
    if (!alert) return;

    event.preventDefault();
    alert.focus({ preventScroll: true });
};

// Si cambian las colecciones tras una visita Inertia, mantenemos una selección válida.
watch(bggCollections, (linkedCollections) => {
    if (linkedCollections.length === 1) {
        bggCollectionId.value = linkedCollections[0]!.id;
    } else if (
        !linkedCollections.some(
            (collection) => collection.id === bggCollectionId.value,
        )
    ) {
        bggCollectionId.value = '';
    }
});

// La vista previa corresponde exclusivamente a la colección seleccionada.
watch(bggCollectionId, () => {
    bggPreviewRequest?.abort();
    bggPreviewRequest = null;
    bggLoading.value = false;

    bggPreview.value = null;
    bggError.value = '';
    bggPreviewFeedback.value = '';
    bggSyncMessage.value = '';
    bggSyncError.value = '';
    bggRemovalError.value = null;
});

const page = usePage();

const selectedBggCollection = computed(() => {
    const collectionsData = page.props.collections as Collection[] | undefined;

    return collectionsData?.find(
        (collection) => Number(collection.id) === Number(bggCollectionId.value),
    );
});

const bggSavedRemovalReport = computed(() => {
    const collection = selectedBggCollection.value;
    return collection?.bgg_sync_status === 'completed'
        ? collection.bgg_sync_report
        : null;
});

const bggRemovalReviewUnavailable = computed(() =>
    bggPreview.value !== null
        ? bggPreview.value.removal_review_unavailable === true
        : bggSavedRemovalReport.value?.removal_review_unavailable === true,
);

const bggRemovalReviewAvailable = computed(() => {
    if (bggRemovalReviewUnavailable.value) return false;

    return (
        bggPreview.value !== null ||
        (bggSavedRemovalReport.value?.removal_candidates !== undefined &&
            bggSavedRemovalReport.value?.expansion_removal_candidates !==
                undefined)
    );
});

const bggRemovalCandidates = computed(
    () =>
        bggPreview.value?.removal_candidates ??
        bggSavedRemovalReport.value?.removal_candidates ??
        [],
);

const bggExpansionRemovalCandidates = computed(
    () =>
        bggPreview.value?.expansion_removal_candidates ??
        bggSavedRemovalReport.value?.expansion_removal_candidates ??
        [],
);

const lastBggSyncLocalTime = computed(() =>
    bggSyncLocalTime(selectedBggCollection.value?.bgg_last_synced_at),
);

watch(
    () =>
        [
            selectedBggCollection.value?.bgg_sync_status,
            selectedBggCollection.value?.bgg_sync_expansions_pending,
            bggSavedRemovalReport.value?.removal_candidates?.length,
            bggSavedRemovalReport.value?.expansion_removal_candidates?.length,
        ] as const,
    ([status, pending, gameRemovals, expansionRemovals]) => {
        if (
            bggPanelNeedsAttention(
                status,
                pending,
                gameRemovals,
                expansionRemovals,
            )
        ) {
            bggPanelOpen.value = true;
        }
    },
    { immediate: true },
);

const bggImportErrorItems = computed(() =>
    buildBggImportErrorItems(selectedBggCollection.value),
);

const activeBggSyncError = computed(() => {
    const saved =
        selectedBggCollection.value?.bgg_sync_status === 'failed'
            ? selectedBggCollection.value.bgg_sync_error
            : null;

    return bggSyncErrorText(
        bggSyncError.value || saved || '',
        bggImportErrorItems.value.length,
    );
});

const bggNow = ref(Date.now());

const bggRetryMinutes = computed(() =>
    minutesUntil(selectedBggCollection.value?.bgg_retry_until, bggNow.value),
);

const bggSyncWaitMinutes = computed(() =>
    minutesUntil(selectedBggCollection.value?.bgg_sync_until, bggNow.value),
);

let bggPollTimer: ReturnType<typeof setInterval> | undefined;
let bggPollInFlight = false;

// Visitas que cambian datos (borrar, dar de baja, sincronizar...). Una recarga
// simultánea puede guardar la sesión encima de la suya y perder sus errores,
// y entonces la página daba por buena una baja que BGG no había confirmado.
const changesInFlight = new Set<object>();
const stopWatchingStart = router.on('start', (event) => {
    if (event.detail.visit.method !== 'get') {
        changesInFlight.add(event.detail.visit);
    }
});
const stopWatchingFinish = router.on('finish', (event) => {
    changesInFlight.delete(event.detail.visit);
});

// Consultar el estado de BGG únicamente cuando la pestaña esté visible.
const refreshBggSyncStatus = () => {
    bggNow.value = Date.now();

    if (document.hidden || bggPollInFlight || changesInFlight.size > 0) return;

    // Una sola recarga actualiza todas las colecciones, incluso si se cambia el selector.
    if (!bggCollections.value.some(collectionSyncInProgress)) return;

    bggPollInFlight = true;

    router.reload({
        only: ['collections'],
        onFinish: () => {
            bggPollInFlight = false;
        },
    });
};

onMounted(() => {
    bggPollTimer = setInterval(refreshBggSyncStatus, 5000);

    // Al volver a la pestaña, comprobar inmediatamente el estado.
    document.addEventListener('visibilitychange', refreshBggSyncStatus);
});

onUnmounted(() => {
    stopWatchingStart();
    stopWatchingFinish();
    bggPreviewRequest?.abort();
    document.removeEventListener('visibilitychange', refreshBggSyncStatus);

    if (bggPollTimer !== undefined) {
        clearInterval(bggPollTimer);
    }
});

const syncBggCollection = () => {
    const collectionId = bggCollectionId.value;
    if (collectionId === '' || bggSyncBlocked.value) return;

    bggSyncing.value = true;
    bggSyncMessage.value = '';
    bggSyncError.value = '';
    bggRemovalError.value = null;

    router.post(
        `/collections/${collectionId}/bgg/sync`,
        {},
        {
            preserveScroll: true,

            onSuccess: () => {
                if (bggCollectionId.value !== collectionId) return;
                const status = selectedBggCollection.value?.bgg_sync_status;
                if (status === 'completed') {
                    showCompletedBggSync();
                    return;
                }
                if (status === 'failed') {
                    bggSyncError.value =
                        selectedBggCollection.value?.bgg_sync_error ||
                        'No se ha podido completar la sincronización con BGG.';
                    return;
                }
            },

            onError: (errors) => {
                if (bggCollectionId.value !== collectionId) return;
                bggSyncError.value =
                    errors.bgg ||
                    Object.values(errors)[0] ||
                    'No se pudo iniciar la sincronización.';
            },

            onFinish: () => {
                bggSyncing.value = false;
            },
        },
    );
};

const bggRemovingId = ref<number | null>(null);

const bggGameToRemove = ref<{
    id: number;
    bgg_id: number;
    name: string;
} | null>(null);

const bggRemoveDialogOpen = ref(false);

const confirmBggRemoval = (game: {
    id: number;
    bgg_id: number;
    name: string;
}) => {
    if (bggChangesBlocked.value) return;

    bggGameToRemove.value = game;
    bggRemoveDialogOpen.value = true;
};

const removeSelectedBggGame = () => {
    if (!bggGameToRemove.value) return;

    const game = bggGameToRemove.value;

    bggRemoveDialogOpen.value = false;
    bggGameToRemove.value = null;

    executeBggRemoval(game);
};

const executeBggRemoval = (game: {
    id: number;
    bgg_id: number;
    name: string;
}) => {
    const collectionId = bggCollectionId.value;
    if (collectionId === '' || bggChangesBlocked.value) return;

    bggRemovingId.value = game.id;
    bggSyncError.value = '';
    bggSyncMessage.value = '';
    bggRemovalError.value = null;

    router.post(
        `/collections/${collectionId}/bgg/remove/${game.id}`,
        {},
        {
            preserveScroll: true,

            onSuccess: () => {
                if (bggCollectionId.value !== collectionId) return;
                bggSyncMessage.value = `"${game.name}" se ha retirado de tu colección en esta aplicación.`;

                // Actualizar la lista visible.
                if (bggPreview.value) {
                    bggPreview.value.removal_candidates =
                        bggPreview.value.removal_candidates.filter(
                            (item) => item.id !== game.id,
                        );
                }
            },

            onError: (errors) => {
                if (bggCollectionId.value !== collectionId) return;
                bggSyncError.value =
                    errors.bgg ||
                    Object.values(errors)[0] ||
                    'No se pudo confirmar la baja.';

                void revealBggRemovalError(
                    'game',
                    game.id,
                    `No se ha retirado "${game.name}". ${explainBggError(bggSyncError.value)}`,
                );
            },

            onFinish: () => {
                bggRemovingId.value = null;
            },
        },
    );
};

const bggRemovingExpansionId = ref<number | null>(null);
const bggRemoving = computed(
    () => bggRemovingId.value !== null || bggRemovingExpansionId.value !== null,
);

const bggImportInProgress = computed(() => {
    const collection = selectedBggCollection.value;
    return (
        bggSyncing.value ||
        (collection !== undefined && collectionSyncInProgress(collection))
    );
});

const bggPreviewBlocked = computed(
    () =>
        bggLoading.value ||
        bggImportInProgress.value ||
        bggRemoving.value ||
        bggCollectionId.value === '' ||
        bggRetryMinutes.value > 0,
);

const bggChangesBlocked = computed(
    () =>
        bggRetryMinutes.value > 0 ||
        bggCollectionId.value === '' ||
        bggLoading.value ||
        bggImportInProgress.value ||
        bggRemoving.value,
);

const bggSyncBlocked = computed(
    () => bggChangesBlocked.value || bggSyncWaitMinutes.value > 0,
);

const bggExpansionToRemove = ref<{
    id: number;
    bgg_id: number;
    name: string;
    game_id: number;
} | null>(null);

const bggExpansionRemoveDialogOpen = ref(false);

const confirmBggExpansionRemoval = (expansion: {
    id: number;
    bgg_id: number;
    name: string;
    game_id: number;
}) => {
    if (bggChangesBlocked.value) return;

    bggExpansionToRemove.value = expansion;
    bggExpansionRemoveDialogOpen.value = true;
};

const removeSelectedBggExpansion = () => {
    if (!bggExpansionToRemove.value) return;

    const expansion = bggExpansionToRemove.value;

    bggExpansionRemoveDialogOpen.value = false;
    bggExpansionToRemove.value = null;

    executeBggExpansionRemoval(expansion);
};

const executeBggExpansionRemoval = (expansion: {
    id: number;
    bgg_id: number;
    name: string;
    game_id: number;
}) => {
    const collectionId = bggCollectionId.value;
    if (collectionId === '' || bggChangesBlocked.value) return;

    bggRemovingExpansionId.value = expansion.id;
    bggSyncError.value = '';
    bggSyncMessage.value = '';
    bggRemovalError.value = null;

    router.post(
        `/collections/${collectionId}/bgg/remove-expansion/${expansion.id}`,
        {},
        {
            preserveScroll: true,

            onSuccess: () => {
                if (bggCollectionId.value !== collectionId) return;
                bggSyncMessage.value = `"${expansion.name}" se ha retirado de tu colección en esta aplicación.`;

                if (bggPreview.value) {
                    bggPreview.value.expansion_removal_candidates =
                        bggPreview.value.expansion_removal_candidates.filter(
                            (item) => item.id !== expansion.id,
                        );
                }
            },

            onError: (errors) => {
                if (bggCollectionId.value !== collectionId) return;
                bggSyncError.value =
                    errors.bgg ||
                    Object.values(errors)[0] ||
                    'No se pudo confirmar la baja de la expansión.';

                void revealBggRemovalError(
                    'expansion',
                    expansion.id,
                    `No se ha retirado "${expansion.name}". ${explainBggError(bggSyncError.value)}`,
                );
            },

            onFinish: () => {
                bggRemovingExpansionId.value = null;
            },
        },
    );
};

const loadBggPreview = async () => {
    if (bggPreviewBlocked.value) return;
    const request = new AbortController();
    bggPreviewRequest = request;

    bggLoading.value = true;
    bggError.value = '';
    bggPreviewFeedback.value =
        'Consultando tu colección en BGG… Puede tardar unos segundos.';

    // Conservar los resultados anteriores mientras se actualizan.
    // Evita que desaparezca el bloque y salte el desplazamiento.
    try {
        const response = await fetch(
            `/collections/${bggCollectionId.value}/bgg/preview`,
            {
                signal: request.signal,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                },
            },
        );

        const result = await response.json().catch(() => null);
        if (request.signal.aborted) return;

        if (!response.ok) {
            bggPreviewFeedback.value =
                'No se pudo actualizar la consulta. Revisa el error indicado.';

            if (response.status === 429) {
                router.reload({
                    only: ['collections'],
                });
            }

            bggError.value =
                response.status === 401
                    ? 'Tu sesión ha caducado. Vuelve a iniciar sesión para consultar BGG.'
                    : (typeof result?.message === 'string' && result.message) ||
                      'No se pudo consultar BGG.';
            return;
        }

        if (
            !result?.summary ||
            !Array.isArray(result.games) ||
            !Array.isArray(result.expansions)
        ) {
            bggPreviewFeedback.value = 'La respuesta de BGG no es válida.';
            bggError.value =
                'No se pudo cargar la vista previa de BGG. Vuelve a intentarlo.';
            return;
        }

        bggPreview.value = result as BggPreview;
        if (bggRemovalError.value) {
            bggRemovalError.value = null;
            bggSyncError.value = '';
        }

        const hour = new Date().toLocaleTimeString('es-ES', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
        });

        bggPreviewFeedback.value = bggPreviewDoneText(result.from_cache, hour);
    } catch {
        if (request.signal.aborted) return;
        bggPreviewFeedback.value = 'No se pudo actualizar la consulta.';
        bggError.value =
            'No se pudo conectar para consultar BGG. Vuelve a intentarlo.';
    } finally {
        if (bggPreviewRequest === request) {
            bggPreviewRequest = null;
            bggLoading.value = false;
        }
    }
};

const showCompletedBggSync = () => {
    const pending =
        selectedBggCollection.value?.bgg_sync_expansions_pending ?? 0;

    const message = bggCompletedSyncText(pending);

    bggPreviewRequest?.abort();
    bggPreviewRequest = null;
    bggLoading.value = false;
    bggSyncMessage.value = message;
    bggPreview.value = null;
    bggPreviewFeedback.value = '';
    bggError.value = '';
};

watch(
    [
        () => selectedBggCollection.value?.id,
        () => selectedBggCollection.value?.bgg_sync_status,
        () => selectedBggCollection.value?.bgg_last_synced_at,
    ],
    (
        [currentId, currentStatus, currentSync],
        [previousId, previousStatus, previousSync],
    ) => {
        if (currentId !== previousId) return;

        const wasSyncing =
            previousStatus === 'pending' || previousStatus === 'running';

        if (
            !wasSyncing &&
            (currentStatus === 'pending' || currentStatus === 'running')
        ) {
            bggPreviewRequest?.abort();
            bggPreviewRequest = null;
            bggLoading.value = false;
            bggPreview.value = null;
            bggPreviewFeedback.value = '';
            bggError.value = '';
        }

        if (wasSyncing && currentStatus === 'failed') {
            bggSyncMessage.value = '';
            bggSyncError.value =
                selectedBggCollection.value?.bgg_sync_error ||
                'No se ha podido completar la sincronización con BGG.';
        }

        if (
            currentStatus === 'completed' &&
            (wasSyncing || currentSync !== previousSync)
        ) {
            showCompletedBggSync();
        }
    },
);
</script>

<template>
    <section class="premium-panel mt-6 rounded-2xl p-4 sm:mt-8 sm:p-6">
        <BggPanelHeader
            v-model:open="bggPanelOpen"
            :collection="selectedBggCollection"
            :status-labels="bggStatusLabels"
        />

        <div id="bgg-panel-content" v-show="bggPanelOpen">
            <BggSyncControls
                v-model:collection-id="bggCollectionId"
                :preview-feedback="bggPreviewFeedback"
                :collections="bggCollections"
                :select-disabled="
                    bggSyncing ||
                    bggRemovingId !== null ||
                    bggRemovingExpansionId !== null
                "
                :sync-blocked="bggSyncBlocked"
                :syncing="bggSyncing"
                :retry-minutes="bggRetryMinutes"
                :sync-wait-minutes="bggSyncWaitMinutes"
                :collection="selectedBggCollection"
                :preview-blocked="bggPreviewBlocked"
                :loading="bggLoading"
                :import-in-progress="bggImportInProgress"
                :preview="bggPreview"
                @sync="syncBggCollection"
                @preview="loadBggPreview"
            />

            <BggSyncNotices
                :error="bggError"
                :explain-error="explainBggError"
                :has-preview="bggPreview !== null"
                :retry-minutes="bggRetryMinutes"
                :sync-wait-minutes="bggSyncWaitMinutes"
                :import-in-progress="bggImportInProgress"
                :sync-message="bggSyncMessage"
                :sync-error="activeBggSyncError"
                :collection="selectedBggCollection"
            />

            <BggSyncStatus
                v-if="selectedBggCollection"
                :collection="selectedBggCollection"
                :status-labels="bggStatusLabels"
                :import-errors="bggImportErrorItems"
                :last-sync-local-time="lastBggSyncLocalTime"
                :explain-item-error="explainBggItemError"
            />

            <BggPreviewPanel
                v-if="bggPreview"
                v-model:tab="bggTab"
                :preview="bggPreview"
                :items="bggPreviewItems"
            />

            <BggRemovalReview
                v-if="bggRemovalReviewAvailable"
                :key="selectedBggCollection?.id"
                :games="bggRemovalCandidates"
                :expansions="bggExpansionRemovalCandidates"
                :changes-blocked="bggChangesBlocked"
                :removing-game-id="bggRemovingId"
                :removing-expansion-id="bggRemovingExpansionId"
                :removal-error="bggRemovalError"
                @review-game="confirmBggRemoval"
                @review-expansion="confirmBggExpansionRemoval"
            />
            <p
                v-else-if="
                    bggRemovalReviewUnavailable ||
                    selectedBggCollection?.bgg_sync_status === 'completed'
                "
                class="premium-metadata mt-4 text-sm"
            >
                {{
                    bggRemovalReviewUnavailable
                        ? 'BGG no ha devuelto juegos propios. No se puede verificar un informe fiable de bajas.'
                        : 'Sincroniza de nuevo para obtener el informe de posibles bajas.'
                }}
            </p>
        </div>
    </section>
    <BggRemoveGameDialog
        v-model:open="bggRemoveDialogOpen"
        :name="bggGameToRemove?.name"
        :blocked="bggChangesBlocked"
        @confirm="removeSelectedBggGame"
        @close-auto-focus="keepBggRemovalErrorFocus"
    />
    <BggRemoveExpansionDialog
        v-model:open="bggExpansionRemoveDialogOpen"
        :name="bggExpansionToRemove?.name"
        :blocked="bggChangesBlocked"
        @confirm="removeSelectedBggExpansion"
        @close-auto-focus="keepBggRemovalErrorFocus"
    />
</template>
