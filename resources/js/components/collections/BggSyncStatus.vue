<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import BggSyncResultCard from '@/components/BggSyncResultCard.vue';
import type { BggSyncItem, Collection } from '@/types/collections';

defineProps<{
    collection: Collection;
    statusLabels: Record<string, string>;
    importErrors: Array<BggSyncItem & { category: string }>;
    lastSyncLocalTime: string | null;
    explainItemError: (message?: string) => string;
}>();
</script>

<template>
    <div class="premium-panel mt-4 rounded-2xl p-3 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <!-- Es el resultado de la última importación, no de una consulta en curso. -->
            <h3 class="font-bold">
                {{
                    ['pending', 'running'].includes(collection.bgg_sync_status)
                        ? 'Estado de sincronización'
                        : 'Última sincronización'
                }}
            </h3>

            <span
                role="status"
                class="rounded-full px-3 py-1 text-xs font-bold"
                :class="{
                    'bg-amber-100 text-amber-800':
                        collection.bgg_sync_status === 'pending' ||
                        collection.bgg_sync_status === 'partial' ||
                        (collection.bgg_sync_status === 'completed' &&
                            collection.bgg_sync_expansions_pending > 0),
                    'bg-blue-100 text-blue-800':
                        collection.bgg_sync_status === 'running',
                    'bg-emerald-100 text-emerald-800':
                        collection.bgg_sync_status === 'completed' &&
                        collection.bgg_sync_expansions_pending === 0,
                    'bg-red-100 text-red-800':
                        collection.bgg_sync_status === 'failed',
                    'bg-zinc-100 text-zinc-700':
                        collection.bgg_sync_status === 'idle',
                }"
            >
                {{
                    collection.bgg_sync_status === 'completed' &&
                    collection.bgg_sync_expansions_pending > 0
                        ? 'Finalizada con pendientes'
                        : (statusLabels[collection.bgg_sync_status] ??
                          'Estado desconocido')
                }}
            </span>
        </div>

        <p
            v-if="['pending', 'running'].includes(collection.bgg_sync_status)"
            class="mt-3 text-sm text-blue-700 dark:text-blue-300"
        >
            {{
                collection.bgg_sync_status === 'pending'
                    ? 'La importación está en cola y empezará automáticamente.'
                    : 'Se están importando las novedades de BGG.'
            }}
            El estado se actualiza automáticamente.
        </p>

        <template
            v-if="
                ['completed', 'partial', 'failed'].includes(
                    collection.bgg_sync_status,
                )
            "
        >
            <div
                class="mt-3 grid grid-cols-1 items-start gap-2 @min-[38rem]/collections:grid-cols-3"
            >
                <BggSyncResultCard
                    :key="`${collection.id}-games`"
                    kind="games"
                    :count="collection.bgg_sync_games_added"
                    :entries="collection.bgg_sync_report?.games_added"
                    :has-report="collection.bgg_sync_report !== null"
                />
                <BggSyncResultCard
                    :key="`${collection.id}-expansions`"
                    kind="expansions"
                    :count="collection.bgg_sync_expansions_added"
                    :entries="collection.bgg_sync_report?.expansions_added"
                    :has-report="collection.bgg_sync_report !== null"
                />
                <BggSyncResultCard
                    :key="`${collection.id}-pending`"
                    kind="pending"
                    :count="collection.bgg_sync_expansions_pending"
                    :entries="collection.bgg_sync_report?.expansions_pending"
                    :has-report="collection.bgg_sync_report !== null"
                />
            </div>

            <details
                v-if="
                    (collection.bgg_sync_report?.games_inactive?.length ?? 0) >
                    0
                "
                class="group mt-4 rounded-xl border border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40"
            >
                <summary
                    class="flex cursor-pointer list-none items-center justify-between gap-3 p-4 font-semibold text-amber-950 dark:text-amber-200 [&::-webkit-details-marker]:hidden"
                >
                    <span>
                        Fichas desactivadas pendientes de revisión ({{
                            collection.bgg_sync_report?.games_inactive?.length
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
                        Están en tu BGG, pero su ficha está desactivada en la
                        aplicación. No se han añadido ni reactivado.
                    </p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        <li
                            v-for="item in collection.bgg_sync_report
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
                v-if="importErrors.length > 0"
                class="group mt-4 rounded-xl border border-red-300 bg-red-50/70 dark:border-red-800 dark:bg-red-950/30"
            >
                <summary
                    class="flex cursor-pointer list-none items-center justify-between gap-3 p-4 font-semibold text-red-900 dark:text-red-200 [&::-webkit-details-marker]:hidden"
                >
                    <span>
                        Ver errores de importación ({{ importErrors.length }})
                    </span>
                    <ChevronDown
                        class="size-5 shrink-0 transition-transform group-open:rotate-180"
                        aria-hidden="true"
                    />
                </summary>

                <div class="border-t border-red-300 p-4 dark:border-red-800">
                    <p
                        class="mb-3 text-sm leading-6 text-red-900 dark:text-red-200"
                    >
                        Los elementos importados correctamente se conservan. Los
                        siguientes no se pudieron incorporar.
                    </p>

                    <ul class="max-h-80 space-y-3 overflow-y-auto">
                        <li
                            v-for="(item, index) in importErrors"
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
                                {{ explainItemError(item.error) }}
                            </p>
                        </li>
                    </ul>
                </div>
            </details>

            <p
                v-if="collection.bgg_sync_status === 'partial'"
                role="status"
                class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm font-medium text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
            >
                {{
                    collection.bgg_sync_error ||
                    'Quedan juegos por añadir. Vuelve a sincronizar para seguir: lo ya añadido no se repite.'
                }}
                La revisión de bajas llegará cuando termine una sincronización
                completa.
            </p>

            <p
                v-if="
                    collection.bgg_sync_status === 'completed' &&
                    collection.bgg_sync_expansions_pending > 0
                "
                role="status"
                class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm font-medium text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
            >
                La sincronización ha terminado, pero hay expansiones que no se
                han podido incorporar. Puede faltar su juego base, haber varios
                juegos base posibles o no haber recibido los detalles de BGG.
                Los registros existentes se conservan. Estas expansiones se
                revisarán de nuevo en la próxima sincronización.
            </p>

            <p
                v-if="
                    collection.bgg_sync_status === 'completed' &&
                    lastSyncLocalTime
                "
                class="mt-3 text-xs text-zinc-500 dark:text-zinc-400"
            >
                Última sincronización:
                {{ lastSyncLocalTime }}
            </p>
        </template>

        <details
            v-if="
                collection.bgg_sync_status === 'failed' &&
                collection.bgg_sync_error &&
                importErrors.length === 0
            "
            :key="collection.id"
            class="mt-3 text-sm text-zinc-600 dark:text-zinc-400"
        >
            <summary class="cursor-pointer font-semibold">
                Ver detalle del último intento
            </summary>
            <p class="mt-2">
                {{ collection.bgg_sync_error }}
            </p>
        </details>
    </div>
</template>
