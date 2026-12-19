import { isBggRateLimitMessage } from './bgg-errors';
import type { BggSyncItem, Collection } from '@/types/collections';

/*
|--------------------------------------------------------------------------
| Sincronización con BGG: textos y cálculos sin estado
|--------------------------------------------------------------------------
*/

export const collectionSyncInProgress = (collection: Collection): boolean =>
    collection.bgg_sync_status === 'pending' ||
    collection.bgg_sync_status === 'running';

export const bggStatusLabels: Record<string, string> = {
    idle: 'Sin sincronizaciones registradas',
    pending: 'Pendiente',
    running: 'Sincronizando...',
    completed: 'Sincronización completada',
    partial: 'Quedan juegos por añadir',
    failed: 'Falló el último intento',
};

export const explainBggError = (message: string): string => {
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

export const explainBggItemError = (message?: string): string => {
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

export type BggImportErrorItem = BggSyncItem & { category: string };

/** Errores por elemento de la última importación fallida. */
export const bggImportErrorItems = (
    collection: Collection | undefined,
): BggImportErrorItem[] => {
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
};

/** Mensaje del error de sincronización que se muestra en el panel. */
export const bggSyncErrorText = (
    message: string,
    importErrorCount: number,
): string => {
    if (
        importErrorCount > 0 &&
        /^Error importando (juegos|expansiones) BGG:/i.test(message) &&
        !isBggRateLimitMessage(message)
    ) {
        return 'La sincronización se interrumpió al importar algunos elementos. Consulta el detalle de los errores más abajo.';
    }

    return explainBggError(message);
};

/** Minutos que faltan, redondeando hacia arriba, hasta una marca Unix. */
export const minutesUntil = (until: number | null | undefined, now: number) =>
    until ? Math.max(0, Math.ceil((until * 1000 - now) / 60000)) : 0;

const bggSyncDateFormatter = new Intl.DateTimeFormat('es-ES', {
    dateStyle: 'short',
    timeStyle: 'medium',
});

/** Fecha de la última sincronización en hora local. */
export const bggSyncLocalTime = (
    timestamp: string | null | undefined,
): string | null => {
    if (!timestamp) return null;

    // Laravel envía esta fecha en UTC, sin indicar la zona horaria.
    const utcDate = new Date(timestamp.replace(' ', 'T') + 'Z');
    return Number.isNaN(utcDate.getTime())
        ? null
        : bggSyncDateFormatter.format(utcDate);
};

/** El panel se abre solo si hay algo en curso o pendiente de revisar. */
export const bggPanelNeedsAttention = (
    status: Collection['bgg_sync_status'] | undefined,
    expansionsPending = 0,
    gameRemovals = 0,
    expansionRemovals = 0,
): boolean =>
    status === 'pending' ||
    status === 'running' ||
    status === 'failed' ||
    status === 'partial' ||
    (status === 'completed' &&
        (expansionsPending > 0 || gameRemovals > 0 || expansionRemovals > 0));

/** Aviso tras consultar BGG sin importar. */
export const bggPreviewDoneText = (fromCache: unknown, hour: string): string =>
    fromCache === true
        ? `Consulta completada a las ${hour} · datos en caché (máximo 5 min).`
        : fromCache === false
          ? `Consulta completada a las ${hour} · datos obtenidos de BGG.`
          : `Consulta completada a las ${hour}.`;

/** Aviso al terminar una sincronización. */
export const bggCompletedSyncText = (pending: number): string =>
    pending > 0
        ? `Sincronización finalizada con ${pending} expansiones pendientes de revisar. ` +
          'Las incorporaciones realizadas se conservan. Revisa el resumen inferior.'
        : 'Sincronización completada. Revisa las incorporaciones y las posibles bajas detectadas. No se ha retirado ningún elemento automáticamente.';
