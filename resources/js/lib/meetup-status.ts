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
const registradas = (count: number) =>
    `${count} ${partidas(count)} ${count === 1 ? 'registrada' : 'registradas'}`;
const turnos = (count: number) => (count === 1 ? 'turno' : 'turnos');

/**
 * Partidas de una sesión: las previstas mientras no se ha jugado; después,
 * las registradas de verdad. Una votación puede dar varias partidas, así
 * que los turnos resueltos se dicen aparte cuando no cuadran.
 */
export function meetupPlaysLabel(
    planned: number,
    played: number,
    // Turnos con su partida; null sin votación, donde las partidas no van
    // ligadas a ningún turno.
    resolved: number | null,
    { past, cancelled }: { past: boolean; cancelled: boolean },
): string {
    if (cancelled || (!past && played === 0))
        return `${planned} ${partidas(planned)}`;

    if (played === 0) return 'Sin partidas registradas';

    if (resolved === null) return registradas(played);

    if (resolved >= planned)
        return played === planned
            ? registradas(played)
            : `${registradas(played)} en ${planned} ${turnos(planned)}`;

    return `${registradas(played)} · ${resolved} de ${planned} ${turnos(planned)}`;
}

/**
 * Estilo de la etiqueta de estado: completada, pasada o con el registro a
 * medias, discretas, como una sesión cerrada; en marcha o pendiente de registrar,
 * el verde de abierta; si no, el de su estado (borrador, cancelada…).
 */
export function meetupStatusStyle(
    phaseLabel: string | null | undefined,
    completed: boolean | undefined,
    displayStatus: string,
): string {
    if (completed && phaseLabel === 'Completada') return 'completed';

    if (phaseLabel === 'Registro incompleto' || phaseLabel === 'Pasada')
        return 'closed';

    return phaseLabel ? 'open' : displayStatus;
}
