<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';

import { focusWasLost } from '@/lib/focus';
import type { BggPreview, Collection } from '@/types/collections';

const props = defineProps<{
    previewFeedback: string;
    collections: Collection[];
    selectDisabled: boolean;
    syncBlocked: boolean;
    syncing: boolean;
    retryMinutes: number;
    syncWaitMinutes: number;
    collection: Collection | undefined;
    previewBlocked: boolean;
    loading: boolean;
    importInProgress: boolean;
    preview: BggPreview | null;
}>();

const collectionId = defineModel<number | ''>('collectionId', {
    required: true,
});

const emit = defineEmits<{
    sync: [];
    preview: [];
}>();

// Mientras trabaja, el botón se desactiva y el foco se pierde: al terminar,
// devolverlo al botón para seguir desde ahí con el teclado o el lector.
const syncButton = ref<HTMLButtonElement | null>(null);
const previewButton = ref<HTMLButtonElement | null>(null);

const refocusWhenDone = (
    busy: () => boolean,
    button: () => HTMLButtonElement | null,
) =>
    watch(busy, async (isBusy, wasBusy) => {
        if (isBusy || !wasBusy) return;

        await nextTick();

        if (focusWasLost()) button()?.focus({ preventScroll: true });
    });

refocusWhenDone(
    () => props.syncing,
    () => syncButton.value,
);
refocusWhenDone(
    () => props.loading,
    () => previewButton.value,
);
</script>

<template>
    <div class="mt-5 flex flex-wrap gap-3">
        <div
            v-if="collections.length === 1"
            class="premium-pill flex min-w-0 flex-1 flex-col justify-center rounded-xl px-4 py-3"
        >
            <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">
                Colección vinculada
            </span>
            <span
                class="mt-0.5 font-semibold break-words text-zinc-900 dark:text-zinc-100"
            >
                {{ collections[0]?.name }}
            </span>
            <span class="text-xs text-zinc-500 dark:text-zinc-400">
                Cuenta BGG:
                {{ collections[0]?.bgg_username }}
            </span>
        </div>
        <select
            v-else-if="collections.length > 1"
            v-model.number="collectionId"
            :disabled="selectDisabled"
            aria-label="Colección vinculada a BoardGameGeek"
            class="premium-control min-w-0 flex-1 rounded-xl px-4 py-3 disabled:cursor-not-allowed disabled:opacity-60"
        >
            <option value="">Selecciona una colección</option>
            <option
                v-for="collection in collections"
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
            No hay colecciones vinculadas a BGG. La consulta y la sincronización
            estarán disponibles cuando se vincule una colección.
        </p>

        <button
            ref="syncButton"
            type="button"
            :disabled="syncBlocked"
            class="min-h-12 w-full min-w-0 rounded-xl bg-emerald-700 px-4 py-3 text-center font-bold text-white transition hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 disabled:cursor-not-allowed disabled:opacity-50 @min-[38rem]/collections:w-auto @min-[38rem]/collections:flex-1"
            @click="emit('sync')"
        >
            {{
                syncing
                    ? 'Enviando sincronización...'
                    : retryMinutes > 0
                      ? `Reintentar en ${retryMinutes} min`
                      : collection?.bgg_sync_status === 'pending'
                        ? 'Sincronización pendiente'
                        : collection?.bgg_sync_status === 'running'
                          ? 'Sincronización en curso'
                          : syncWaitMinutes > 0
                            ? `Disponible en ${syncWaitMinutes} min`
                            : collection?.bgg_sync_status === 'failed'
                              ? 'Reintentar sincronización'
                              : collection?.bgg_sync_status === 'partial'
                                ? 'Continuar sincronización'
                                : 'Sincronizar con BGG'
            }}
        </button>
    </div>

    <details
        class="group mt-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700"
    >
        <summary class="premium-metadata cursor-pointer text-sm font-semibold">
            Opciones avanzadas
        </summary>
        <p class="premium-metadata mt-2 text-sm">
            Consulta el estado de BGG sin incorporar juegos ni expansiones.
        </p>
        <div class="mt-3">
            <button
                ref="previewButton"
                type="button"
                :disabled="previewBlocked"
                :aria-busy="loading || undefined"
                class="premium-outline inline-flex min-h-12 w-full min-w-0 items-center justify-center gap-2 rounded-xl px-4 py-3 text-center font-bold @min-[38rem]/collections:w-auto @min-[38rem]/collections:flex-1"
                :class="loading ? 'cursor-wait' : 'disabled:opacity-50'"
                @click="emit('preview')"
            >
                <LoaderCircle
                    v-if="loading"
                    class="size-5 shrink-0 animate-spin motion-reduce:animate-none"
                    aria-hidden="true"
                />
                {{
                    loading
                        ? 'Consultando...'
                        : retryMinutes > 0
                          ? `Disponible en ${retryMinutes} min`
                          : importInProgress
                            ? 'Importación en curso'
                            : 'Consultar sin importar'
                }}
            </button>
            <!-- El aviso va junto al botón: arriba del panel no se veía en el móvil. -->
            <p
                role="status"
                aria-live="polite"
                class="premium-metadata text-sm"
                :class="previewFeedback ? 'mt-3' : 'sr-only'"
            >
                {{ previewFeedback }}
                <span v-if="!loading && preview" class="sr-only">
                    Juegos: {{ preview.summary.games }}. Expansiones:
                    {{ preview.summary.expansions }}.
                </span>
            </p>
        </div>
    </details>
</template>
