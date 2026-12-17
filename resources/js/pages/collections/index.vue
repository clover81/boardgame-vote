<script setup lang="ts">
import { isBggRateLimitMessage } from '@/lib/bgg-errors';
import PhotoHero from '@/components/PhotoHero.vue';
import { LibraryBig } from '@lucide/vue';
import { BuildingComplexPlus } from '@lucide/vue';
import { Link as ChainIcon } from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

import AppLayout from '@/layouts/AppLayout.vue';
import {
    ChevronDown,
    FolderUser,
    Globe2,
    LockKeyhole,
    MoreHorizontal,
    Star,
    Trash2,
} from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import BggSyncResultCard from '@/components/BggSyncResultCard.vue';
import { rememberListCard, restoreListCard } from '@/lib/list-card-return';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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

interface FriendCollection {
    id: number;
    name: string;
    owner_name: string;
    games_count: number;
}

interface BggSyncItem {
    id?: number;
    bgg_id?: number;
    game_id?: number;
    name?: string;
    base_game?: string;
    reason?: string;
    error?: string;
    reused?: boolean;
}

interface BggSyncReport {
    games_added: BggSyncItem[];
    expansions_added: BggSyncItem[];
    expansions_pending: BggSyncItem[];
    games_errors?: BggSyncItem[];
    games_inactive?: BggSyncItem[];
    expansions_errors?: BggSyncItem[];
    removal_candidates?: BggPreview['removal_candidates'];
    expansion_removal_candidates?: BggPreview['expansion_removal_candidates'];
    removal_review_unavailable?: boolean;
}

interface Collection {
    id: number;
    name: string;
    bgg_username: string | null;
    bgg_sync_status:
        | 'idle'
        | 'pending'
        | 'running'
        | 'completed'
        | 'partial'
        | 'failed';
    bgg_sync_started_at: string | null;
    bgg_last_synced_at: string | null;
    bgg_sync_error: string | null;
    bgg_retry_until: number | null;
    bgg_sync_until: number | null;
    bgg_sync_games_added: number;
    bgg_sync_expansions_added: number;
    bgg_sync_expansions_pending: number;
    bgg_sync_report: BggSyncReport | null;

    is_default: boolean;
    is_public: boolean;

    games_count: number;
}

const props = defineProps<{
    collections: Collection[];
    friendCollections: FriendCollection[];
    publicCatalogPath: string | null;
}>();

const collectionReturnKey = `collection-card-return:${usePage().props.auth.user?.id}`;
const rememberCollection = (event: MouseEvent, collectionId: number) =>
    rememberListCard(collectionReturnKey, 'collections', event, collectionId);
const restoreCollection = () =>
    restoreListCard(
        collectionReturnKey,
        'collections',
        'collection-games-link-',
    );

/*
|--------------------------------------------------------------------------
| Nueva colección
|--------------------------------------------------------------------------
*/

const showCreateForm = ref(false);
const createCollectionButton = ref<HTMLButtonElement | null>(null);
const collectionNameInput = ref<HTMLInputElement | null>(null);

const form = useForm({
    name: '',
});

const toggleCreateForm = async () => {
    if (form.processing) return;

    showCreateForm.value = !showCreateForm.value;
    if (showCreateForm.value) {
        await nextTick();
        collectionNameInput.value?.focus();
    }
};

const submit = () => {
    if (form.processing) return;

    form.post('/collections', {
        preserveScroll: true,

        onSuccess: async () => {
            form.reset();
            showCreateForm.value = false;
            await nextTick();
            createCollectionButton.value?.focus();
        },

        onError: async () => {
            await nextTick();
            collectionNameInput.value?.focus();
        },
    });
};

/*
|--------------------------------------------------------------------------
| Predeterminada
|--------------------------------------------------------------------------
*/

const makeDefault = (collection: Collection) => {
    if (collection.is_default) {
        return;
    }

    router.patch(
        `/collections/${collection.id}/default`,
        {},
        {
            preserveScroll: true,
        },
    );
};

const changingVisibility = ref(false);

const togglePublic = (collection: Collection) => {
    if (changingVisibility.value) return;

    router.patch(
        `/collections/${collection.id}/public`,
        { is_public: !collection.is_public },
        {
            preserveScroll: true,
            onStart: () => {
                changingVisibility.value = true;
            },
            onFinish: () => {
                changingVisibility.value = false;
            },
        },
    );
};

/*
|--------------------------------------------------------------------------
| Eliminar
|--------------------------------------------------------------------------
*/

const collectionToDelete = ref<Collection | null>(null);
const deleteCollectionDialogOpen = ref(false);
const deletingCollection = ref(false);
const deleteCollectionError = ref('');

const collectionSyncInProgress = (collection: Collection): boolean =>
    collection.bgg_sync_status === 'pending' ||
    collection.bgg_sync_status === 'running';

const selectedCollectionSyncInProgress = computed(() =>
    props.collections.some(
        (collection) =>
            collection.id === collectionToDelete.value?.id &&
            collectionSyncInProgress(collection),
    ),
);

const deleteCollection = (collection: Collection) => {
    if (
        collection.is_default ||
        deletingCollection.value ||
        selectedCollectionSyncInProgress.value ||
        collectionSyncInProgress(collection)
    ) {
        return;
    }

    deleteCollectionError.value = '';
    collectionToDelete.value = collection;
    deleteCollectionDialogOpen.value = true;
};

const confirmDeleteCollection = () => {
    const collection = collectionToDelete.value;

    if (!collection || collection.is_default || deletingCollection.value) {
        return;
    }

    router.delete(`/collections/${collection.id}`, {
        preserveScroll: true,

        onStart: () => {
            deletingCollection.value = true;
        },

        onSuccess: () => {
            deleteCollectionDialogOpen.value = false;
            collectionToDelete.value = null;
        },

        onError: (errors) => {
            deleteCollectionError.value =
                errors.collection ?? 'No se ha podido eliminar la colección.';
        },

        onFinish: () => {
            deletingCollection.value = false;
        },
    });
};
const copiedCatalogLink = ref(false);

const copyLinkDialogOpen = ref(false);
const fallbackCatalogUrl = ref('');

const selectCatalogLink = (event: FocusEvent) => {
    const input = event.target;

    if (input instanceof HTMLInputElement) {
        input.select();
    }
};

const copyCatalogLink = async () => {
    if (!props.publicCatalogPath) return;

    const url = new URL(props.publicCatalogPath, window.location.origin).href;

    try {
        await navigator.clipboard.writeText(url);
        copiedCatalogLink.value = true;
    } catch {
        fallbackCatalogUrl.value = url;
        copyLinkDialogOpen.value = true;
    }
};

interface BggPreviewItem {
    bgg_id: number;
    name: string;
    status: 'new' | 'existing';
}

interface BggPreview {
    username: string;
    removal_review_unavailable?: boolean;
    summary: {
        games: number;
        games_existing: number;
        games_new: number;
        expansions: number;
        expansions_existing: number;
        expansions_new: number;
    };
    games: BggPreviewItem[];
    expansions: BggPreviewItem[];
    removal_candidates: {
        id: number;
        bgg_id: number;
        name: string;
    }[];
    expansion_removal_candidates: {
        id: number;
        bgg_id: number;
        name: string;
        game_id: number;
    }[];
}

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

const bggSyncDateFormatter = new Intl.DateTimeFormat('es-ES', {
    dateStyle: 'short',
    timeStyle: 'medium',
});

const lastBggSyncLocalTime = computed(() => {
    const timestamp = selectedBggCollection.value?.bgg_last_synced_at;
    if (!timestamp) return null;

    // Laravel envía esta fecha en UTC, sin indicar la zona horaria.
    const utcDate = new Date(timestamp.replace(' ', 'T') + 'Z');
    return Number.isNaN(utcDate.getTime())
        ? null
        : bggSyncDateFormatter.format(utcDate);
});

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
            status === 'pending' ||
            status === 'running' ||
            status === 'failed' ||
            status === 'partial' ||
            (status === 'completed' &&
                ((pending ?? 0) > 0 ||
                    (gameRemovals ?? 0) > 0 ||
                    (expansionRemovals ?? 0) > 0))
        ) {
            bggPanelOpen.value = true;
        }
    },
    { immediate: true },
);

const bggStatusLabels: Record<string, string> = {
    idle: 'Sin sincronizaciones registradas',
    pending: 'Pendiente',
    running: 'Sincronizando...',
    completed: 'Sincronización completada',
    partial: 'Quedan juegos por añadir',
    failed: 'Falló el último intento',
};

const explainBggError = (message: string): string => {
    if (!message) return '';

    if (isBggRateLimitMessage(message)) {
        return (
            'BoardGameGeek está limitando las consultas (HTTP 429). ' +
            'Es recomendable esperar unos 15 minutos antes de reintentarlo. ' +
            'BGG no garantiza un plazo exacto.'
        );
    }

    if (/HTTP 202|sigue preparando la colección/i.test(message)) {
        return (
            'BoardGameGeek todavía está preparando tu colección. ' +
            'Inténtalo más tarde; no se ha eliminado ningún juego.'
        );
    }

    if (/HTTP 401|HTTP 403|autorización/i.test(message)) {
        return (
            'BoardGameGeek ha rechazado la autorización. ' +
            'Hay que revisar la configuración del acceso a BGG.'
        );
    }

    if (
        /timeout|timed out|tiempo de espera|no se pudo conectar/i.test(message)
    ) {
        return (
            'No se ha podido completar la conexión con BGG. ' +
            'Comprueba el servicio e inténtalo más tarde.'
        );
    }

    if (/^Error importando (juegos|expansiones) BGG:/i.test(message)) {
        return 'La importación se ha interrumpido. Revisa los elementos con errores y vuelve a intentarlo cuando corresponda.';
    }

    return message;
};

const bggImportErrorItems = computed(() => {
    const collection = selectedBggCollection.value;

    if (!collection || collection.bgg_sync_status !== 'failed') {
        return [];
    }

    const report = collection.bgg_sync_report;

    return [
        ...(report?.games_errors ?? []).map((item) => ({
            ...item,
            category: 'Juego',
        })),
        ...(report?.expansions_errors ?? []).map((item) => ({
            ...item,
            category: 'Expansión',
        })),
    ];
});

const explainBggItemError = (message?: string): string => {
    if (!message) return 'No se ha especificado el motivo.';

    if (isBggRateLimitMessage(message)) {
        return 'BGG ha limitado temporalmente las consultas (HTTP 429). Espera antes de reintentar.';
    }

    if (/HTTP 5\d\d/i.test(message)) {
        return 'BGG ha respondido con un error temporal del servidor. Prueba más adelante.';
    }

    if (/HTTP 202\b/i.test(message)) {
        return 'BGG todavía está preparando los datos. Prueba en unos minutos.';
    }

    if (/timeout|timed out|tiempo de espera/i.test(message)) {
        return 'La conexión con BGG ha agotado el tiempo de espera.';
    }

    if (/HTTP 401|HTTP 403/i.test(message)) {
        return 'BGG ha rechazado la autorización. Hay que revisar la configuración de acceso.';
    }

    if (
        /datos esperados|XML válido|no tiene nombre|rango válido de jugadores/i.test(
            message,
        )
    ) {
        return message;
    }

    return 'No se pudo procesar este elemento. Si vuelve a fallar, habrá que revisar los registros del servidor.';
};

const activeBggSyncError = computed(() => {
    const saved =
        selectedBggCollection.value?.bgg_sync_status === 'failed'
            ? selectedBggCollection.value.bgg_sync_error
            : null;

    const message = bggSyncError.value || saved || '';

    if (
        bggImportErrorItems.value.length > 0 &&
        /^Error importando (juegos|expansiones) BGG:/i.test(message) &&
        !isBggRateLimitMessage(message)
    ) {
        return 'La sincronización se interrumpió al importar algunos elementos. Consulta el detalle de los errores más abajo.';
    }

    return explainBggError(message);
});

const bggNow = ref(Date.now());

const bggRetryMinutes = computed(() => {
    const until = selectedBggCollection.value?.bgg_retry_until;

    if (!until) return 0;

    return Math.max(0, Math.ceil((until * 1000 - bggNow.value) / 60000));
});

const bggSyncWaitMinutes = computed(() => {
    const until = selectedBggCollection.value?.bgg_sync_until;

    if (!until) return 0;

    return Math.max(0, Math.ceil((until * 1000 - bggNow.value) / 60000));
});

let bggPollTimer: ReturnType<typeof setInterval> | undefined;
let bggPollInFlight = false;

// Consultar el estado de BGG únicamente cuando la pestaña esté visible.
const refreshBggSyncStatus = () => {
    bggNow.value = Date.now();

    if (document.hidden || bggPollInFlight) return;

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
    bggPreviewFeedback.value = 'Consultando BGG...';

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

        bggPreviewFeedback.value =
            result.from_cache === true
                ? `Consulta completada a las ${hour} · datos en caché (máximo 5 min).`
                : result.from_cache === false
                  ? `Consulta completada a las ${hour} · datos obtenidos de BGG.`
                  : `Consulta completada a las ${hour}.`;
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

    const message =
        pending > 0
            ? `Sincronización finalizada con ${pending} expansiones pendientes de revisar. ` +
              'Las incorporaciones realizadas se conservan. Revisa el resumen inferior.'
            : 'Sincronización completada. Revisa las incorporaciones y las posibles bajas detectadas. No se ha retirado ningún elemento automáticamente.';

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
    <Head title="Colecciones" />

    <AppLayout>
        <div
            class="clover-premium collections-premium @container/collections mx-auto w-full max-w-7xl px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
        >
            <!-- ================================================== -->
            <!-- CABECERA                                           -->
            <!-- ================================================== -->

            <PhotoHero
                title="Mis colecciones"
                subtitle="Organiza tus juegos en colecciones."
                kicker="Ludoteca · Clover"
                :icon="LibraryBig"
            />

            <div
                class="mt-3 flex flex-col gap-4 @min-[38rem]/collections:flex-row @min-[38rem]/collections:items-center @min-[38rem]/collections:justify-between"
            >
                <button
                    type="button"
                    class="premium-primary inline-flex min-h-11 w-full items-center justify-center rounded-xl px-5 py-2.5 font-bold sm:py-3 @min-[38rem]/collections:w-auto"
                    ref="createCollectionButton"
                    :aria-expanded="showCreateForm"
                    :aria-disabled="form.processing"
                    @click="toggleCreateForm"
                >
                    {{ showCreateForm ? 'Cancelar' : '+ Nueva colección' }}
                </button>
            </div>

            <!-- ================================================== -->
            <!-- NUEVA COLECCIÓN                                    -->
            <!-- ================================================== -->

            <form
                v-if="showCreateForm"
                class="premium-panel mt-4 rounded-2xl p-4 sm:mt-8 sm:p-6"
                @submit.prevent="submit"
            >
                <h2 class="text-lg font-bold text-zinc-900 dark:text-zinc-100">
                    Crear colección
                </h2>

                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    Por ejemplo: "Colección de Ana" o "Juegos del grupo".
                </p>

                <div class="mt-5 flex flex-col gap-3 sm:flex-row">
                    <div class="flex-1">
                        <input
                            ref="collectionNameInput"
                            v-model="form.name"
                            type="text"
                            aria-label="Nombre de la colección"
                            :aria-invalid="Boolean(form.errors.name)"
                            :aria-describedby="
                                form.errors.name
                                    ? 'collection-name-error'
                                    : undefined
                            "
                            class="premium-control min-h-11 w-full rounded-xl px-4 py-3"
                            placeholder="Nombre de la colección"
                        />

                        <InputError
                            id="collection-name-error"
                            :message="form.errors.name"
                        />
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-xl bg-highlight px-5 py-3 font-bold text-black transition hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50 dark:focus-visible:outline-highlight"
                    >
                        {{ form.processing ? 'Creando...' : 'Crear' }}
                    </button>
                </div>
            </form>

            <!-- ================================================== -->
            <!-- ERROR GENERAL                                      -->
            <!-- ================================================== -->

            <div
                v-if="$page.props.errors.collection"
                class="mt-6 rounded-xl bg-red-50 p-4 text-sm font-semibold text-red-700 dark:bg-red-950/30 dark:text-red-300"
            >
                {{ $page.props.errors.collection }}
            </div>

            <!-- ================================================== -->
            <!-- LISTADO                                            -->
            <!-- ================================================== -->

            <div
                v-if="collections.length"
                class="mt-4 space-y-3 sm:mt-6 sm:space-y-4"
            >
                <article
                    v-for="collection in collections"
                    :key="collection.id"
                    class="premium-card collection-premium-card group rounded-2xl p-3.5 transition-[border-color,box-shadow,transform] duration-200 motion-safe:hover:-translate-y-0.5 sm:p-6"
                >
                    <div
                        class="flex flex-col gap-3 sm:gap-5 @min-[38rem]/collections:flex-row @min-[38rem]/collections:items-center @min-[38rem]/collections:justify-between"
                    >
                        <!-- INFO -->

                        <div class="flex min-w-0 items-start gap-3">
                            <span
                                class="premium-pill collection-premium-icon flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl text-xl shadow-sm transition-colors duration-200"
                                aria-hidden="true"
                            >
                                <FolderUser
                                    class="size-6 text-current"
                                    aria-hidden="true"
                                />
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2
                                        class="premium-heading min-w-0 text-xl font-bold wrap-anywhere"
                                    >
                                        {{ collection.name }}
                                    </h2>
                                    <span
                                        v-if="collection.is_default"
                                        class="premium-ideal rounded-full px-3 py-1 text-xs font-bold"
                                    >
                                        Predeterminada
                                    </span>
                                </div>
                                <div
                                    class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1"
                                >
                                    <p
                                        class="premium-metadata text-sm font-medium"
                                    >
                                        <PlayingCardsFanIcon
                                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                            aria-hidden="true"
                                        />
                                        {{ collection.games_count }}
                                        {{
                                            collection.games_count === 1
                                                ? 'juego'
                                                : 'juegos'
                                        }}
                                    </p>
                                    <p
                                        class="inline-flex items-center gap-1.5 text-xs font-semibold"
                                        :class="
                                            collection.is_public
                                                ? 'text-emerald-700 dark:text-emerald-300'
                                                : 'text-zinc-500 dark:text-zinc-400'
                                        "
                                    >
                                        <Globe2
                                            v-if="collection.is_public"
                                            class="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <LockKeyhole
                                            v-else
                                            class="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            collection.is_public
                                                ? 'Pública'
                                                : 'Privada'
                                        }}</span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- ACCIÓN PRINCIPAL + OPCIONES DE ADMINISTRACIÓN -->
                        <div
                            class="flex w-full items-center gap-2 @min-[38rem]/collections:w-auto @min-[38rem]/collections:shrink-0 @min-[38rem]/collections:justify-end"
                        >
                            <Link
                                :id="`collection-games-link-${collection.id}`"
                                :href="`/games?collection_id=${collection.id}`"
                                @click="
                                    rememberCollection($event, collection.id)
                                "
                                :aria-label="`Ver juegos de ${collection.name}`"
                                class="premium-primary inline-flex min-h-11 flex-1 items-center justify-center rounded-xl px-5 py-2 text-sm font-bold @min-[38rem]/collections:flex-initial"
                            >
                                Ver juegos
                            </Link>

                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <button
                                        type="button"
                                        :aria-label="`Opciones de ${collection.name}`"
                                        class="premium-outline inline-flex size-11 shrink-0 items-center justify-center rounded-xl"
                                    >
                                        <MoreHorizontal
                                            class="size-5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" class="w-64">
                                    <DropdownMenuItem
                                        v-if="!collection.is_default"
                                        @select="makeDefault(collection)"
                                    >
                                        <Star
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        Marcar como predeterminada
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        :disabled="changingVisibility"
                                        @select="togglePublic(collection)"
                                    >
                                        <LockKeyhole
                                            v-if="collection.is_public"
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        <Globe2
                                            v-else
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        {{
                                            collection.is_public
                                                ? 'Hacer privada'
                                                : 'Publicar colección'
                                        }}
                                    </DropdownMenuItem>
                                    <template v-if="!collection.is_default">
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            variant="destructive"
                                            :disabled="
                                                collectionSyncInProgress(
                                                    collection,
                                                )
                                            "
                                            @select="
                                                deleteCollection(collection)
                                            "
                                        >
                                            <Trash2
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            {{
                                                collectionSyncInProgress(
                                                    collection,
                                                )
                                                    ? 'Eliminar (BGG en curso)'
                                                    : 'Eliminar colección'
                                            }}
                                        </DropdownMenuItem>
                                    </template>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </div>
                </article>
            </div>

            <!-- SIN COLECCIONES -->

            <div
                v-else
                class="mt-8 rounded-2xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700"
            >
                <p class="text-lg font-bold text-zinc-900 dark:text-zinc-100">
                    No tienes colecciones
                </p>

                <p class="mt-2 text-zinc-500 dark:text-zinc-400">
                    Crea la primera para empezar a organizar tus juegos.
                </p>
            </div>
            <!-- Colecciones de otros usuarios: SOLO LECTURA. -->
            <section
                id="friend-collections"
                v-if="friendCollections.length"
                class="mt-10 scroll-mt-24"
            >
                <h2
                    class="premium-heading mb-4 text-2xl font-black tracking-tight"
                >
                    De otros usuarios
                </h2>

                <div class="space-y-4">
                    <article
                        v-for="friendCollection in friendCollections"
                        :key="friendCollection.id"
                        class="premium-card collection-premium-card rounded-2xl p-4 sm:p-6"
                    >
                        <div
                            class="flex flex-col gap-4 @min-[38rem]/collections:flex-row @min-[38rem]/collections:items-center @min-[38rem]/collections:justify-between"
                        >
                            <div class="min-w-0">
                                <h3
                                    class="premium-heading text-lg font-bold wrap-anywhere"
                                >
                                    {{ friendCollection.name }}
                                </h3>
                                <p
                                    class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                                >
                                    De {{ friendCollection.owner_name }} ·
                                    {{ friendCollection.games_count }}
                                    {{
                                        friendCollection.games_count === 1
                                            ? 'juego'
                                            : 'juegos'
                                    }}
                                </p>
                                <p
                                    class="mt-1 text-xs font-semibold text-violet-600 dark:text-violet-300"
                                >
                                    Solo consulta
                                </p>
                            </div>
                            <Link
                                :id="`collection-games-link-${friendCollection.id}`"
                                :href="`/friends/collections/${friendCollection.id}`"
                                @click="
                                    rememberCollection(
                                        $event,
                                        friendCollection.id,
                                    )
                                "
                                :aria-label="`Ver juegos de ${friendCollection.name}`"
                                class="premium-primary inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl px-5 py-2 text-sm font-bold"
                            >
                                Ver juegos
                            </Link>
                        </div>
                    </article>
                </div>
            </section>

            <!-- COMPARTIR CATÁLOGO -->
            <section
                v-if="publicCatalogPath"
                class="premium-panel collection-premium-share mt-6 rounded-2xl p-4 sm:mt-8 sm:p-6"
            >
                <h2 class="text-xl font-bold text-zinc-900 dark:text-white">
                    Compartir mi catálogo
                </h2>

                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                    Este enlace permite consultar tus colecciones públicas sin
                    iniciar sesión. Las privadas no se muestran.
                </p>

                <div class="mt-5 flex flex-wrap gap-3">
                    <a
                        :href="publicCatalogPath"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="premium-primary inline-flex min-h-11 items-center rounded-xl px-4 py-2.5 text-sm font-bold"
                    >
                        Ver mi catálogo
                        <ChainIcon
                            class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                            aria-hidden="true"
                        />
                    </a>

                    <button
                        type="button"
                        class="premium-outline inline-flex min-h-11 items-center rounded-xl px-4 py-2.5 text-sm font-bold"
                        @click="copyCatalogLink"
                    >
                        {{
                            copiedCatalogLink
                                ? '✓ Enlace copiado'
                                : 'Copiar enlace'
                        }}
                    </button>
                </div>
            </section>

            <!-- SINCRONIZACIÓN BGG -->
            <section class="premium-panel mt-6 rounded-2xl p-4 sm:mt-8 sm:p-6">
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <h2
                            class="text-xl font-bold text-zinc-900 dark:text-zinc-100"
                        >
                            <PlayingCardsFanIcon
                                class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                                aria-hidden="true"
                            />
                            Sincronización con BGG
                        </h2>
                        <p
                            class="mt-2 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            Actualiza tus juegos y expansiones en Clover sin
                            modificar tu cuenta de BGG.
                        </p>
                        <p
                            v-if="selectedBggCollection && !bggPanelOpen"
                            class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
                        >
                            Estado:
                            {{
                                bggStatusLabels[
                                    selectedBggCollection.bgg_sync_status
                                ] ?? 'Sin información'
                            }}
                        </p>
                    </div>
                    <button
                        type="button"
                        :aria-expanded="bggPanelOpen"
                        aria-controls="bgg-panel-content"
                        class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl border border-zinc-300 px-4 py-2 text-sm font-semibold text-zinc-700 transition-colors hover:border-brand hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:border-zinc-700 dark:text-zinc-200"
                        @click="bggPanelOpen = !bggPanelOpen"
                    >
                        {{
                            bggPanelOpen ? 'Ocultar detalles' : 'Gestionar BGG'
                        }}
                        <ChevronDown
                            class="size-4 transition-transform"
                            :class="bggPanelOpen ? 'rotate-180' : ''"
                            aria-hidden="true"
                        />
                    </button>
                </div>

                <div id="bgg-panel-content" v-show="bggPanelOpen">
                    <p
                        role="status"
                        aria-live="polite"
                        class="premium-metadata text-sm"
                        :class="bggPreviewFeedback ? 'mt-3' : 'sr-only'"
                    >
                        {{ bggPreviewFeedback }}
                    </p>

                    <div class="mt-5 flex flex-wrap gap-3">
                        <div
                            v-if="bggCollections.length === 1"
                            class="premium-pill flex min-w-0 flex-1 flex-col justify-center rounded-xl px-4 py-3"
                        >
                            <span
                                class="text-xs font-medium text-zinc-500 dark:text-zinc-400"
                            >
                                Colección vinculada
                            </span>
                            <span
                                class="mt-0.5 font-semibold break-words text-zinc-900 dark:text-zinc-100"
                            >
                                {{ bggCollections[0]?.name }}
                            </span>
                            <span
                                class="text-xs text-zinc-500 dark:text-zinc-400"
                            >
                                Cuenta BGG:
                                {{ bggCollections[0]?.bgg_username }}
                            </span>
                        </div>
                        <select
                            v-else-if="bggCollections.length > 1"
                            v-model.number="bggCollectionId"
                            :disabled="
                                bggSyncing ||
                                bggRemovingId !== null ||
                                bggRemovingExpansionId !== null
                            "
                            aria-label="Colección vinculada a BoardGameGeek"
                            class="premium-control min-w-0 flex-1 rounded-xl px-4 py-3 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <option value="">Selecciona una colección</option>
                            <option
                                v-for="collection in bggCollections"
                                :key="collection.id"
                                :value="collection.id"
                            >
                                {{ collection.name }} ·
                                {{ collection.bgg_username }}
                            </option>
                        </select>
                        <p
                            v-else
                            role="status"
                            class="flex min-w-48 flex-1 items-center rounded-xl border border-dashed border-zinc-300 px-4 py-3 text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400"
                        >
                            No hay colecciones vinculadas a BGG. La consulta y
                            la sincronización estarán disponibles cuando se
                            vincule una colección.
                        </p>

                        <button
                            type="button"
                            :disabled="bggSyncBlocked"
                            class="min-h-12 w-full min-w-0 rounded-xl bg-emerald-700 px-4 py-3 text-center font-bold text-white transition hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 disabled:cursor-not-allowed disabled:opacity-50 @min-[38rem]/collections:w-auto @min-[38rem]/collections:flex-1"
                            @click="syncBggCollection"
                        >
                            {{
                                bggSyncing
                                    ? 'Enviando sincronización...'
                                    : bggRetryMinutes > 0
                                      ? `Reintentar en ${bggRetryMinutes} min`
                                      : selectedBggCollection?.bgg_sync_status ===
                                          'pending'
                                        ? 'Sincronización pendiente'
                                        : selectedBggCollection?.bgg_sync_status ===
                                            'running'
                                          ? 'Sincronización en curso'
                                          : bggSyncWaitMinutes > 0
                                            ? `Disponible en ${bggSyncWaitMinutes} min`
                                            : selectedBggCollection?.bgg_sync_status ===
                                                'failed'
                                              ? 'Reintentar sincronización'
                                              : selectedBggCollection?.bgg_sync_status ===
                                                  'partial'
                                                ? 'Continuar sincronización'
                                                : 'Sincronizar con BGG'
                            }}
                        </button>
                    </div>

                    <details
                        class="group mt-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700"
                    >
                        <summary
                            class="premium-metadata cursor-pointer text-sm font-semibold"
                        >
                            Opciones avanzadas
                        </summary>
                        <p class="premium-metadata mt-2 text-sm">
                            Consulta el estado de BGG sin incorporar juegos ni
                            expansiones.
                        </p>
                        <div class="mt-3">
                            <button
                                type="button"
                                :disabled="bggPreviewBlocked"
                                class="premium-outline min-h-12 w-full min-w-0 rounded-xl px-4 py-3 text-center font-bold disabled:opacity-50 @min-[38rem]/collections:w-auto @min-[38rem]/collections:flex-1"
                                @click="loadBggPreview"
                            >
                                {{
                                    bggLoading
                                        ? 'Consultando...'
                                        : bggRetryMinutes > 0
                                          ? `Disponible en ${bggRetryMinutes} min`
                                          : bggImportInProgress
                                            ? 'Importación en curso'
                                            : 'Consultar sin importar'
                                }}
                            </button>
                            <span role="status" class="sr-only">
                                <template v-if="bggLoading">
                                    Consultando la colección en BoardGameGeek…
                                </template>
                                <template v-else-if="bggPreview">
                                    Vista previa lista. Juegos:
                                    {{ bggPreview.summary.games }}. Expansiones:
                                    {{ bggPreview.summary.expansions }}.
                                </template>
                            </span>
                        </div>
                    </details>

                    <p
                        v-if="bggError"
                        role="alert"
                        class="mt-4 rounded-xl bg-red-50 p-4 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"
                    >
                        {{ explainBggError(bggError) }}
                        <span v-if="bggPreview" class="mt-2 block font-medium">
                            Se siguen mostrando los resultados de la última
                            consulta correcta, que pueden estar desactualizados.
                        </span>
                    </p>

                    <p
                        v-if="bggRetryMinutes > 0"
                        role="status"
                        class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                    >
                        BGG ha limitado temporalmente las consultas. Podrás
                        volver a consultar o sincronizar en aproximadamente
                        {{ bggRetryMinutes }} minutos. El plazo es preventivo y
                        BGG podría seguir limitando las peticiones.
                    </p>

                    <p
                        v-if="
                            bggSyncWaitMinutes > 0 &&
                            bggRetryMinutes === 0 &&
                            !bggImportInProgress
                        "
                        role="status"
                        class="premium-metadata mt-3 text-sm"
                    >
                        La colección se ha sincronizado recientemente. Podrás
                        volver a sincronizar cuando termine la espera
                        preventiva.
                    </p>

                    <!-- MENSAJE DE SINCRONIZACIÓN -->
                    <div
                        v-if="bggSyncMessage"
                        role="status"
                        class="mt-4 flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-900 shadow-sm dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-200"
                    >
                        <span
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-xl dark:bg-emerald-900"
                            aria-hidden="true"
                        >
                            ✓
                        </span>

                        <div class="min-w-0">
                            <p class="font-bold">
                                Información de sincronización
                            </p>
                            <p class="mt-1 text-sm leading-6">
                                {{ bggSyncMessage }}
                            </p>
                        </div>
                    </div>

                    <!-- ERROR DE SINCRONIZACIÓN -->
                    <div
                        v-if="activeBggSyncError"
                        role="alert"
                        class="mt-4 flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 p-4 text-red-900 shadow-sm dark:border-red-900 dark:bg-red-950/30 dark:text-red-200"
                    >
                        <span
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-red-100 text-xl dark:bg-red-900"
                            aria-hidden="true"
                        >
                            !
                        </span>

                        <div class="min-w-0">
                            <p class="font-bold">
                                No se ha podido completar la operación
                            </p>
                            <p class="mt-1 text-sm leading-6">
                                {{ activeBggSyncError }}
                            </p>
                            <p
                                v-if="
                                    selectedBggCollection?.bgg_sync_status ===
                                        'failed' &&
                                    ((selectedBggCollection?.bgg_sync_games_added ??
                                        0) > 0 ||
                                        (selectedBggCollection?.bgg_sync_expansions_added ??
                                            0) > 0)
                                "
                                class="mt-3 text-sm leading-6 font-semibold"
                            >
                                Importación parcial: se han conservado
                                {{
                                    selectedBggCollection?.bgg_sync_games_added ??
                                    0
                                }}
                                {{
                                    (selectedBggCollection?.bgg_sync_games_added ??
                                        0) === 1
                                        ? 'juego'
                                        : 'juegos'
                                }}
                                y
                                {{
                                    selectedBggCollection?.bgg_sync_expansions_added ??
                                    0
                                }}
                                {{
                                    (selectedBggCollection?.bgg_sync_expansions_added ??
                                        0) === 1
                                        ? 'expansión'
                                        : 'expansiones'
                                }}
                                incorporados antes del error. Podrás reintentar
                                la sincronización cuando BGG lo permita sin
                                perder esos registros.
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="selectedBggCollection"
                        class="premium-panel mt-4 rounded-2xl p-3 sm:p-5"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <h3 class="font-bold">Estado de sincronización</h3>

                            <span
                                role="status"
                                class="rounded-full px-3 py-1 text-xs font-bold"
                                :class="{
                                    'bg-amber-100 text-amber-800':
                                        selectedBggCollection.bgg_sync_status ===
                                            'pending' ||
                                        selectedBggCollection.bgg_sync_status ===
                                            'partial' ||
                                        (selectedBggCollection.bgg_sync_status ===
                                            'completed' &&
                                            selectedBggCollection.bgg_sync_expansions_pending >
                                                0),
                                    'bg-blue-100 text-blue-800':
                                        selectedBggCollection.bgg_sync_status ===
                                        'running',
                                    'bg-emerald-100 text-emerald-800':
                                        selectedBggCollection.bgg_sync_status ===
                                            'completed' &&
                                        selectedBggCollection.bgg_sync_expansions_pending ===
                                            0,
                                    'bg-red-100 text-red-800':
                                        selectedBggCollection.bgg_sync_status ===
                                        'failed',
                                    'bg-zinc-100 text-zinc-700':
                                        selectedBggCollection.bgg_sync_status ===
                                        'idle',
                                }"
                            >
                                {{
                                    selectedBggCollection.bgg_sync_status ===
                                        'completed' &&
                                    selectedBggCollection.bgg_sync_expansions_pending >
                                        0
                                        ? 'Finalizada con pendientes'
                                        : (bggStatusLabels[
                                              selectedBggCollection
                                                  .bgg_sync_status
                                          ] ?? 'Estado desconocido')
                                }}
                            </span>
                        </div>

                        <p
                            v-if="
                                ['pending', 'running'].includes(
                                    selectedBggCollection.bgg_sync_status,
                                )
                            "
                            class="mt-3 text-sm text-blue-700 dark:text-blue-300"
                        >
                            {{
                                selectedBggCollection.bgg_sync_status ===
                                'pending'
                                    ? 'La importación está en cola y empezará automáticamente.'
                                    : 'Se están importando las novedades de BGG.'
                            }}
                            El estado se actualiza automáticamente.
                        </p>

                        <template
                            v-if="
                                ['completed', 'partial', 'failed'].includes(
                                    selectedBggCollection.bgg_sync_status,
                                )
                            "
                        >
                            <div
                                class="mt-3 grid grid-cols-1 items-start gap-2 @min-[38rem]/collections:grid-cols-3"
                            >
                                <BggSyncResultCard
                                    :key="`${selectedBggCollection.id}-games`"
                                    kind="games"
                                    :count="
                                        selectedBggCollection.bgg_sync_games_added
                                    "
                                    :entries="
                                        selectedBggCollection.bgg_sync_report
                                            ?.games_added
                                    "
                                    :has-report="
                                        selectedBggCollection.bgg_sync_report !==
                                        null
                                    "
                                />
                                <BggSyncResultCard
                                    :key="`${selectedBggCollection.id}-expansions`"
                                    kind="expansions"
                                    :count="
                                        selectedBggCollection.bgg_sync_expansions_added
                                    "
                                    :entries="
                                        selectedBggCollection.bgg_sync_report
                                            ?.expansions_added
                                    "
                                    :has-report="
                                        selectedBggCollection.bgg_sync_report !==
                                        null
                                    "
                                />
                                <BggSyncResultCard
                                    :key="`${selectedBggCollection.id}-pending`"
                                    kind="pending"
                                    :count="
                                        selectedBggCollection.bgg_sync_expansions_pending
                                    "
                                    :entries="
                                        selectedBggCollection.bgg_sync_report
                                            ?.expansions_pending
                                    "
                                    :has-report="
                                        selectedBggCollection.bgg_sync_report !==
                                        null
                                    "
                                />
                            </div>

                            <details
                                v-if="
                                    (selectedBggCollection.bgg_sync_report
                                        ?.games_inactive?.length ?? 0) > 0
                                "
                                class="group mt-4 rounded-xl border border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40"
                            >
                                <summary
                                    class="flex cursor-pointer list-none items-center justify-between gap-3 p-4 font-semibold text-amber-950 dark:text-amber-200 [&::-webkit-details-marker]:hidden"
                                >
                                    <span>
                                        Fichas desactivadas pendientes de
                                        revisión ({{
                                            selectedBggCollection
                                                .bgg_sync_report?.games_inactive
                                                ?.length
                                        }})
                                    </span>
                                    <ChevronDown
                                        class="size-5 shrink-0 transition-transform group-open:rotate-180"
                                        aria-hidden="true"
                                    />
                                </summary>
                                <div
                                    class="border-t border-amber-300 p-4 text-sm leading-6 text-amber-950 dark:border-amber-800 dark:text-amber-200"
                                >
                                    <p>
                                        Están en tu BGG, pero su ficha está
                                        desactivada en la aplicación. No se han
                                        añadido ni reactivado.
                                    </p>
                                    <ul class="mt-2 list-disc space-y-1 pl-5">
                                        <li
                                            v-for="item in selectedBggCollection
                                                .bgg_sync_report
                                                ?.games_inactive ?? []"
                                            :key="item.bgg_id"
                                            class="wrap-break-word"
                                        >
                                            {{ item.name }}
                                        </li>
                                    </ul>
                                </div>
                            </details>

                            <details
                                v-if="bggImportErrorItems.length > 0"
                                class="group mt-4 rounded-xl border border-red-300 bg-red-50/70 dark:border-red-800 dark:bg-red-950/30"
                            >
                                <summary
                                    class="flex cursor-pointer list-none items-center justify-between gap-3 p-4 font-semibold text-red-900 dark:text-red-200 [&::-webkit-details-marker]:hidden"
                                >
                                    <span>
                                        Ver errores de importación ({{
                                            bggImportErrorItems.length
                                        }})
                                    </span>
                                    <ChevronDown
                                        class="size-5 shrink-0 transition-transform group-open:rotate-180"
                                        aria-hidden="true"
                                    />
                                </summary>

                                <div
                                    class="border-t border-red-300 p-4 dark:border-red-800"
                                >
                                    <p
                                        class="mb-3 text-sm leading-6 text-red-900 dark:text-red-200"
                                    >
                                        Los elementos importados correctamente
                                        se conservan. Los siguientes no se
                                        pudieron incorporar.
                                    </p>

                                    <ul
                                        class="max-h-80 space-y-3 overflow-y-auto"
                                    >
                                        <li
                                            v-for="(
                                                item, index
                                            ) in bggImportErrorItems"
                                            :key="`${item.category}-${item.bgg_id ?? index}`"
                                            class="border-b border-red-200 pb-3 last:border-0 dark:border-red-900"
                                        >
                                            <p
                                                class="font-semibold wrap-break-word text-zinc-900 dark:text-white"
                                            >
                                                {{ item.category }}:
                                                {{
                                                    item.name ||
                                                    `BGG ${item.bgg_id ?? 'sin identificar'}`
                                                }}
                                            </p>
                                            <p
                                                class="mt-1 text-sm leading-6 text-zinc-700 dark:text-zinc-300"
                                            >
                                                Motivo:
                                                {{
                                                    explainBggItemError(
                                                        item.error,
                                                    )
                                                }}
                                            </p>
                                        </li>
                                    </ul>
                                </div>
                            </details>

                            <p
                                v-if="
                                    selectedBggCollection.bgg_sync_status ===
                                    'partial'
                                "
                                role="status"
                                class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm font-medium text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                            >
                                {{
                                    selectedBggCollection.bgg_sync_error ||
                                    'Quedan juegos por añadir. Vuelve a sincronizar para seguir: lo ya añadido no se repite.'
                                }}
                                La revisión de bajas llegará cuando termine una
                                sincronización completa.
                            </p>

                            <p
                                v-if="
                                    selectedBggCollection.bgg_sync_status ===
                                        'completed' &&
                                    selectedBggCollection.bgg_sync_expansions_pending >
                                        0
                                "
                                role="status"
                                class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm font-medium text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                            >
                                La sincronización ha terminado, pero hay
                                expansiones que no se han podido incorporar.
                                Puede faltar su juego base, haber varios juegos
                                base posibles o no haber recibido los detalles
                                de BGG. Los registros existentes se conservan.
                                Estas expansiones se revisarán de nuevo en la
                                próxima sincronización.
                            </p>

                            <p
                                v-if="
                                    selectedBggCollection.bgg_sync_status ===
                                        'completed' && lastBggSyncLocalTime
                                "
                                class="mt-3 text-xs text-zinc-500 dark:text-zinc-400"
                            >
                                Última sincronización:
                                {{ lastBggSyncLocalTime }}
                            </p>
                        </template>

                        <details
                            v-if="
                                selectedBggCollection.bgg_sync_status ===
                                    'failed' &&
                                selectedBggCollection.bgg_sync_error &&
                                bggImportErrorItems.length === 0
                            "
                            :key="selectedBggCollection.id"
                            class="mt-3 text-sm text-zinc-600 dark:text-zinc-400"
                        >
                            <summary class="cursor-pointer font-semibold">
                                Ver detalle del último intento
                            </summary>
                            <p class="mt-2">
                                {{ selectedBggCollection.bgg_sync_error }}
                            </p>
                        </details>
                    </div>

                    <div v-if="bggPreview" class="mt-7">
                        <p class="mb-4 text-sm text-zinc-500">
                            Cuenta: <strong>{{ bggPreview.username }}</strong>
                        </p>

                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div
                                class="rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900"
                            >
                                <p class="text-xs text-zinc-500">
                                    Juegos nuevos
                                </p>
                                <p class="mt-1 text-2xl font-black">
                                    {{ bggPreview.summary.games_new }}
                                </p>
                            </div>

                            <div
                                class="rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900"
                            >
                                <p class="text-xs text-zinc-500">
                                    Juegos existentes
                                </p>
                                <p class="mt-1 text-2xl font-black">
                                    {{ bggPreview.summary.games_existing }}
                                </p>
                            </div>

                            <div
                                class="rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900"
                            >
                                <p class="text-xs text-zinc-500">
                                    Expansiones nuevas
                                </p>
                                <p class="mt-1 text-2xl font-black">
                                    {{ bggPreview.summary.expansions_new }}
                                </p>
                            </div>

                            <div
                                class="rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900"
                            >
                                <p class="text-xs text-zinc-500">
                                    Expansiones existentes
                                </p>
                                <p class="mt-1 text-2xl font-black">
                                    {{ bggPreview.summary.expansions_existing }}
                                </p>
                            </div>
                        </div>

                        <p
                            class="mt-3 text-sm text-zinc-600 dark:text-zinc-400"
                        >
                            Las fichas existentes se reutilizan al importar a
                            esta colección.
                        </p>

                        <div class="mt-6 flex flex-wrap gap-3">
                            <button
                                type="button"
                                class="rounded-lg px-4 py-2 text-sm font-bold"
                                :class="
                                    bggTab === 'games'
                                        ? 'bg-brand text-white'
                                        : 'bg-zinc-100 text-zinc-700'
                                "
                                :aria-pressed="bggTab === 'games'"
                                @click="bggTab = 'games'"
                            >
                                Juegos ({{ bggPreview.summary.games }})
                            </button>

                            <button
                                type="button"
                                class="rounded-lg px-4 py-2 text-sm font-bold"
                                :class="
                                    bggTab === 'expansions'
                                        ? 'bg-brand text-white'
                                        : 'bg-zinc-100 text-zinc-700'
                                "
                                :aria-pressed="bggTab === 'expansions'"
                                @click="bggTab = 'expansions'"
                            >
                                Expansiones ({{
                                    bggPreview.summary.expansions
                                }})
                            </button>
                        </div>

                        <div
                            :key="bggTab"
                            :tabindex="bggPreviewItems.length ? 0 : undefined"
                            role="region"
                            :aria-label="
                                bggTab === 'games'
                                    ? 'Juegos de BGG'
                                    : 'Expansiones de BGG'
                            "
                            class="mt-4 max-h-96 overflow-y-auto rounded-xl border border-zinc-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:border-zinc-700"
                        >
                            <p
                                v-if="!bggPreviewItems.length"
                                class="px-4 py-5 text-sm text-zinc-600 dark:text-zinc-400"
                            >
                                {{
                                    bggTab === 'games'
                                        ? 'BGG no ha devuelto juegos para esta colección.'
                                        : 'BGG no ha devuelto expansiones para esta colección.'
                                }}
                            </p>
                            <div
                                v-for="item in bggPreviewItems"
                                :key="item.bgg_id"
                                class="flex flex-col items-start gap-2 border-b border-zinc-100 px-4 py-3 last:border-0 sm:flex-row sm:items-center sm:justify-between sm:gap-3 dark:border-zinc-800"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="text-sm font-semibold wrap-break-word"
                                    >
                                        {{ item.name }}
                                    </p>
                                    <p class="text-xs text-zinc-500">
                                        BGG ID: {{ item.bgg_id }}
                                    </p>
                                </div>

                                <span
                                    class="shrink-0 rounded-full px-3 py-1 text-xs font-bold"
                                    :class="
                                        item.status === 'existing'
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-violet-100 text-violet-800'
                                    "
                                >
                                    {{
                                        item.status === 'existing'
                                            ? 'Ficha existente'
                                            : 'Ficha nueva'
                                    }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="bggRemovalReviewAvailable"
                        :key="selectedBggCollection?.id"
                        class="mt-4"
                    >
                        <h3 class="font-bold">Revisión de posibles bajas</h3>
                        <p class="premium-metadata mt-1 text-sm">
                            No se ha retirado nada automáticamente. Revisa solo
                            los elementos que ya no posees en BGG. Se
                            verificarán de nuevo antes de confirmar cada baja.
                        </p>
                        <!-- JUEGOS RETIRADOS DE BGG -->
                        <details
                            v-if="bggRemovalCandidates.length"
                            class="group mt-3 rounded-xl border border-amber-500/40 bg-amber-500/5"
                        >
                            <summary
                                class="flex min-h-12 cursor-pointer list-none items-center gap-2 rounded-xl p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 sm:p-4 [&::-webkit-details-marker]:hidden"
                            >
                                <span class="min-w-0 flex-1 text-sm font-bold">
                                    Posibles bajas de juegos
                                </span>
                                <span
                                    class="shrink-0 rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800 tabular-nums dark:bg-amber-950 dark:text-amber-200"
                                >
                                    {{ bggRemovalCandidates.length }}
                                </span>
                                <ChevronDown
                                    class="size-4 shrink-0 transition-transform group-open:rotate-180 motion-reduce:transition-none"
                                    aria-hidden="true"
                                />
                            </summary>
                            <div
                                class="border-t border-amber-500/30 p-3 sm:p-4"
                            >
                                <p class="premium-metadata text-sm">
                                    Estos juegos siguen en tu colección de
                                    Clover, pero no aparecieron como propios en
                                    la última consulta de BGG.
                                </p>

                                <div class="mt-3 space-y-2">
                                    <div
                                        v-for="game in bggRemovalCandidates"
                                        :key="game.id"
                                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-900"
                                    >
                                        <div class="min-w-0 flex-[1_1_8rem]">
                                            <p
                                                class="text-sm font-semibold wrap-break-word text-zinc-900 dark:text-white"
                                            >
                                                {{ game.name }}
                                            </p>
                                            <p
                                                class="text-xs text-zinc-600 dark:text-zinc-400"
                                            >
                                                BGG ID: {{ game.bgg_id }}
                                            </p>
                                        </div>

                                        <button
                                            type="button"
                                            :disabled="bggChangesBlocked"
                                            class="min-h-11 max-w-full shrink-0 rounded-lg border border-amber-500/60 px-3 py-2 text-sm font-semibold text-amber-800 transition hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 disabled:cursor-not-allowed disabled:opacity-50 dark:text-amber-200 dark:hover:bg-amber-950"
                                            @click="confirmBggRemoval(game)"
                                        >
                                            {{
                                                bggRemovingId === game.id
                                                    ? 'Verificando con BGG...'
                                                    : 'Revisar baja'
                                            }}
                                        </button>
                                        <p
                                            v-if="
                                                bggRemovalError?.kind ===
                                                    'game' &&
                                                bggRemovalError.id === game.id
                                            "
                                            :id="`bgg-removal-error-game-${game.id}`"
                                            role="alert"
                                            tabindex="-1"
                                            class="w-full scroll-mt-24 rounded-xl border border-red-300 bg-red-50 p-3 text-sm font-semibold text-red-900 outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200"
                                        >
                                            {{ bggRemovalError.message }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </details>

                        <p
                            v-else
                            class="mt-3 text-sm text-emerald-600 dark:text-emerald-400"
                        >
                            ✓ No hay posibles bajas de juegos detectadas.
                        </p>

                        <!-- EXPANSIONES RETIRADAS DE BGG -->
                        <details
                            v-if="bggExpansionRemovalCandidates.length"
                            class="group mt-3 rounded-xl border border-amber-500/40 bg-amber-500/5"
                        >
                            <summary
                                class="flex min-h-12 cursor-pointer list-none items-center gap-2 rounded-xl p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 sm:p-4 [&::-webkit-details-marker]:hidden"
                            >
                                <span class="min-w-0 flex-1 text-sm font-bold">
                                    Posibles bajas de expansiones
                                </span>
                                <span
                                    class="shrink-0 rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800 tabular-nums dark:bg-amber-950 dark:text-amber-200"
                                >
                                    {{ bggExpansionRemovalCandidates.length }}
                                </span>
                                <ChevronDown
                                    class="size-4 shrink-0 transition-transform group-open:rotate-180 motion-reduce:transition-none"
                                    aria-hidden="true"
                                />
                            </summary>
                            <div
                                class="border-t border-amber-500/30 p-3 sm:p-4"
                            >
                                <p class="premium-metadata text-sm">
                                    Estas expansiones siguen en tu colección de
                                    Clover, pero no aparecieron como propias en
                                    la última consulta de BGG.
                                </p>

                                <div class="mt-3 space-y-2">
                                    <div
                                        v-for="expansion in bggExpansionRemovalCandidates"
                                        :key="expansion.id"
                                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-900"
                                    >
                                        <div class="min-w-0 flex-[1_1_8rem]">
                                            <p
                                                class="text-sm font-semibold wrap-break-word"
                                            >
                                                {{ expansion.name }}
                                            </p>

                                            <p class="text-xs text-zinc-500">
                                                BGG ID: {{ expansion.bgg_id }}
                                            </p>
                                        </div>

                                        <button
                                            type="button"
                                            :disabled="bggChangesBlocked"
                                            class="min-h-11 max-w-full shrink-0 rounded-lg border border-amber-500/60 px-3 py-2 text-sm font-semibold text-amber-800 transition hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 disabled:cursor-not-allowed disabled:opacity-50 dark:text-amber-200 dark:hover:bg-amber-950"
                                            @click="
                                                confirmBggExpansionRemoval(
                                                    expansion,
                                                )
                                            "
                                        >
                                            {{
                                                bggRemovingExpansionId ===
                                                expansion.id
                                                    ? 'Verificando con BGG...'
                                                    : 'Revisar baja'
                                            }}
                                        </button>
                                        <p
                                            v-if="
                                                bggRemovalError?.kind ===
                                                    'expansion' &&
                                                bggRemovalError.id ===
                                                    expansion.id
                                            "
                                            :id="`bgg-removal-error-expansion-${expansion.id}`"
                                            role="alert"
                                            tabindex="-1"
                                            class="w-full scroll-mt-24 rounded-xl border border-red-300 bg-red-50 p-3 text-sm font-semibold text-red-900 outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200"
                                        >
                                            {{ bggRemovalError.message }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </details>

                        <p
                            v-else
                            class="mt-4 text-sm text-emerald-600 dark:text-emerald-400"
                        >
                            ✓ No hay bajas de expansiones pendientes.
                        </p>

                        <p class="premium-metadata mt-3 text-xs">
                            Las fichas, otras colecciones y el historial se
                            conservan al confirmar una baja.
                        </p>
                    </div>
                    <p
                        v-else-if="
                            bggRemovalReviewUnavailable ||
                            selectedBggCollection?.bgg_sync_status ===
                                'completed'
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
        </div>
        <Dialog v-model:open="deleteCollectionDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <div
                        class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-red-100 text-2xl dark:bg-red-950"
                        aria-hidden="true"
                    >
                        🗂️
                    </div>

                    <DialogTitle class="text-xl font-black">
                        ¿Eliminar esta colección?
                    </DialogTitle>

                    <DialogDescription class="pt-2 text-sm leading-6">
                        Vas a eliminar la colección
                        <strong class="font-bold text-foreground">
                            {{ collectionToDelete?.name }} </strong
                        >.
                    </DialogDescription>
                </DialogHeader>

                <div
                    class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                >
                    <p class="font-bold">⚠️ La colección desaparecerá.</p>

                    <p class="mt-2">
                        Los juegos no se eliminarán y seguirán disponibles en
                        las demás colecciones a las que pertenezcan.
                    </p>
                </div>

                <p
                    v-if="
                        selectedCollectionSyncInProgress ||
                        deleteCollectionError
                    "
                    role="alert"
                    class="mt-3 rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-700 dark:bg-red-950/30 dark:text-red-300"
                >
                    {{
                        selectedCollectionSyncInProgress
                            ? 'No puedes eliminar la colección mientras BGG la sincroniza.'
                            : deleteCollectionError
                    }}
                </p>

                <DialogFooter class="mt-3 gap-2 sm:gap-3">
                    <button
                        type="button"
                        :disabled="deletingCollection"
                        class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold transition hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        @click="deleteCollectionDialogOpen = false"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        :disabled="
                            deletingCollection ||
                            selectedCollectionSyncInProgress
                        "
                        class="rounded-xl bg-red-600 px-5 py-3 font-bold text-white transition hover:bg-red-700 disabled:opacity-50"
                        @click="confirmDeleteCollection"
                    >
                        {{
                            deletingCollection
                                ? 'Eliminando...'
                                : 'Sí, eliminar colección'
                        }}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="bggRemoveDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <div
                        class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-purple-100 text-2xl dark:bg-purple-950"
                        aria-hidden="true"
                    >
                        <PlayingCardsFanIcon
                            class="mr-1 inline-block size-6 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                            aria-hidden="true"
                        />
                    </div>

                    <DialogTitle class="text-xl font-black">
                        ¿Quitar este juego de tu colección?
                    </DialogTitle>

                    <DialogDescription class="pt-2 text-sm leading-6">
                        Vas a retirar
                        <strong class="font-bold text-foreground">
                            {{ bggGameToRemove?.name }}
                        </strong>
                        de tu colección en esta aplicación.
                    </DialogDescription>
                </DialogHeader>

                <div
                    class="rounded-xl border border-purple-200 bg-purple-50 p-4 text-sm leading-6 text-purple-900 dark:border-purple-900 dark:bg-purple-950/40 dark:text-purple-200"
                >
                    <p class="font-bold">✓ No perderás los datos del juego.</p>

                    <p class="mt-2">
                        Su ficha, partidas registradas y datos de votaciones se
                        conservarán.
                    </p>

                    <p class="mt-2">
                        Sus expansiones seguirán en tu colección: si aún las
                        tienes en BGG quedarán pendientes de su juego base; si
                        no, podrás retirarlas desde la revisión de bajas.
                    </p>
                </div>

                <DialogFooter class="mt-3 gap-2 sm:gap-3">
                    <button
                        type="button"
                        class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold transition hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        @click="bggRemoveDialogOpen = false"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        :disabled="bggChangesBlocked"
                        class="rounded-xl bg-brand px-5 py-3 font-bold text-white transition hover:bg-brand-hover disabled:cursor-not-allowed disabled:opacity-50"
                        @click="removeSelectedBggGame"
                    >
                        Sí, quitar juego
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="bggExpansionRemoveDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <div
                        class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-purple-100 text-2xl dark:bg-purple-950"
                        aria-hidden="true"
                    >
                        <BuildingComplexPlus
                            class="inline-block size-6 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                            :stroke-width="2"
                            aria-hidden="true"
                        />
                    </div>

                    <DialogTitle class="text-xl font-black">
                        ¿Quitar esta expansión de tu colección?
                    </DialogTitle>

                    <DialogDescription class="pt-2 text-sm leading-6">
                        Vas a retirar
                        <strong class="font-bold text-foreground">
                            {{ bggExpansionToRemove?.name }}
                        </strong>
                        de tu colección en esta aplicación.
                    </DialogDescription>
                </DialogHeader>

                <div
                    class="rounded-xl border border-purple-200 bg-purple-50 p-4 text-sm leading-6 text-purple-900 dark:border-purple-900 dark:bg-purple-950/40 dark:text-purple-200"
                >
                    <p class="font-bold">
                        ✓ No perderás los datos de la expansión.
                    </p>

                    <p class="mt-2">
                        Su ficha, el juego base y el historial de partidas se
                        conservarán.
                    </p>
                </div>

                <DialogFooter class="mt-3 gap-2 sm:gap-3">
                    <button
                        type="button"
                        class="rounded-xl border border-zinc-300 px-5 py-3 font-semibold transition hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800"
                        @click="bggExpansionRemoveDialogOpen = false"
                    >
                        Cancelar
                    </button>

                    <button
                        type="button"
                        :disabled="bggChangesBlocked"
                        class="rounded-xl bg-brand px-5 py-3 font-bold text-white transition hover:bg-brand-hover disabled:cursor-not-allowed disabled:opacity-50"
                        @click="removeSelectedBggExpansion"
                    >
                        Sí, quitar expansión
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="copyLinkDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <div
                        class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-purple-100 text-2xl dark:bg-purple-950"
                        aria-hidden="true"
                    >
                        <ChainIcon
                            class="inline-block h-7 w-7 shrink-0 align-[-0.15em]"
                            aria-hidden="true"
                        />
                    </div>

                    <DialogTitle class="text-xl font-black">
                        Comparte tu colección
                    </DialogTitle>

                    <DialogDescription class="pt-2 leading-6">
                        No hemos podido copiar el enlace automáticamente, pero
                        puedes copiarlo manualmente.
                    </DialogDescription>
                </DialogHeader>

                <div class="mt-3 space-y-3">
                    <label
                        for="catalog-share-url"
                        class="text-sm font-semibold"
                    >
                        Enlace de tu catálogo
                    </label>

                    <input
                        id="catalog-share-url"
                        type="text"
                        readonly
                        :value="fallbackCatalogUrl"
                        class="w-full rounded-xl border border-zinc-300 bg-zinc-50 px-4 py-3 text-sm text-zinc-800 outline-none focus:border-brand dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                        @focus="selectCatalogLink"
                    />

                    <p class="text-xs text-muted-foreground">
                        Pulsa sobre el enlace para seleccionarlo y utiliza
                        Ctrl+C para copiarlo.
                    </p>
                </div>

                <DialogFooter class="mt-4">
                    <button
                        type="button"
                        class="rounded-xl bg-brand px-6 py-3 font-bold text-white transition hover:bg-brand-hover"
                        @click="copyLinkDialogOpen = false"
                    >
                        Entendido
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <ScrollToTopProgress
            :remember-position="false"
            @position-restored="restoreCollection"
            compact-on-mobile
        />
    </AppLayout>
</template>
