<script setup lang="ts">
import type { Collection } from '@/types/collections';

defineProps<{
    error: string;
    explainError: (message: string) => string;
    hasPreview: boolean;
    retryMinutes: number;
    syncWaitMinutes: number;
    importInProgress: boolean;
    syncMessage: string;
    syncError: string;
    collection: Collection | undefined;
}>();
</script>

<template>
    <p
        v-if="error"
        role="alert"
        class="mt-4 rounded-xl bg-red-50 p-4 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"
    >
        {{ explainError(error) }}
        <span v-if="hasPreview" class="mt-2 block font-medium">
            Se siguen mostrando los resultados de la última consulta correcta,
            que pueden estar desactualizados.
        </span>
    </p>

    <p
        v-if="retryMinutes > 0"
        role="status"
        class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
    >
        BGG ha limitado temporalmente las consultas. Podrás volver a consultar o
        sincronizar en aproximadamente
        {{ retryMinutes }} minutos. El plazo es preventivo y BGG podría seguir
        limitando las peticiones.
    </p>

    <p
        v-if="syncWaitMinutes > 0 && retryMinutes === 0 && !importInProgress"
        role="status"
        class="premium-metadata mt-3 text-sm"
    >
        La colección se ha sincronizado recientemente. Podrás volver a
        sincronizar cuando termine la espera preventiva.
    </p>

    <!-- MENSAJE DE SINCRONIZACIÓN -->
    <div
        v-if="syncMessage"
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
            <p class="font-bold">Información de sincronización</p>
            <p class="mt-1 text-sm leading-6">
                {{ syncMessage }}
            </p>
        </div>
    </div>

    <!-- ERROR DE SINCRONIZACIÓN -->
    <div
        v-if="syncError"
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
            <p class="font-bold">No se ha podido completar la operación</p>
            <p class="mt-1 text-sm leading-6">
                {{ syncError }}
            </p>
            <p
                v-if="
                    collection?.bgg_sync_status === 'failed' &&
                    ((collection?.bgg_sync_games_added ?? 0) > 0 ||
                        (collection?.bgg_sync_expansions_added ?? 0) > 0)
                "
                class="mt-3 text-sm leading-6 font-semibold"
            >
                Importación parcial: se han conservado
                {{ collection?.bgg_sync_games_added ?? 0 }}
                {{
                    (collection?.bgg_sync_games_added ?? 0) === 1
                        ? 'juego'
                        : 'juegos'
                }}
                y
                {{ collection?.bgg_sync_expansions_added ?? 0 }}
                {{
                    (collection?.bgg_sync_expansions_added ?? 0) === 1
                        ? 'expansión'
                        : 'expansiones'
                }}
                incorporados antes del error. Podrás reintentar la
                sincronización cuando BGG lo permita sin perder esos registros.
            </p>
        </div>
    </div>
</template>
