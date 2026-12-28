export const meetupStatusLabels: Record<string, string> = {
    draft: 'Borrador',
    open: 'Abierta',
    expired: 'Plazo vencido',
    closed: 'Cerrada',
    cancelled: 'Cancelada',
};

export function meetupDisplayStatus(
    status: string,
    acceptingResponses: boolean,
): string {
    return status === 'open' && !acceptingResponses ? 'expired' : status;
}

const partidas = (count: number) => (count === 1 ? 'partida' : 'partidas');

/**
 * Partidas de una sesión en el listado: las previstas mientras no se ha
 * jugado; después, las registradas de verdad frente a las previstas.
 */
export function meetupPlaysLabel(
    planned: number,
    played: number,
    { past, cancelled }: { past: boolean; cancelled: boolean },
): string {
    if (cancelled || (!past && played === 0))
        return `${planned} ${partidas(planned)}`;

    if (played > planned)
        return `${played} partidas registradas (${planned} ${planned === 1 ? 'prevista' : 'previstas'})`;

    return `${played} de ${planned} ${partidas(planned)} ${planned === 1 ? 'registrada' : 'registradas'}`;
}

/**
 * Estilo de la etiqueta de estado: completada, con el aspecto de una sesión
 * cerrada; en marcha o pendiente de registrar, el verde de abierta; si no,
 * el de su estado (borrador, cancelada…).
 */
export function meetupStatusStyle(
    phaseLabel: string | null | undefined,
    completed: boolean | undefined,
    displayStatus: string,
): string {
    if (completed && phaseLabel === 'Completada') return 'completed';

    return phaseLabel ? 'open' : displayStatus;
}
